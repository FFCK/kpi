<script setup lang="ts">
import type {
  RankingCompetitionInfo,
  RankingTypeOption,
  RankingTeam,
  RankingPhase,
  RankingPhaseTeam,
  RankingPhaseMatch,
  RankingResponse,
  TransferResult,
  TransferCompetition
} from '~/types/rankings'
import type { CompetitionStatus, CompetitionType } from '~/types/competitions'

definePageMeta({
  layout: 'admin',
  middleware: 'auth'
})

const { t, locale } = useI18n()
const pdf = usePdf()
const api = useApi()
const authStore = useAuthStore()
const workContext = useWorkContextStore()
const config = useRuntimeConfig()
const toast = useToast()
const { notifyIneligible } = useEligibilityMessages()
const imageVersionStore = useImageVersionStore()

// State
const loading = ref(false)
const competitionInfo = ref<RankingCompetitionInfo | null>(null)
const rankingTypes = ref<RankingTypeOption[]>([])
const ranking = ref<RankingTeam[]>([])
const phases = ref<RankingPhase[]>([])

// Selected ranking type (profil ≤ 3 can change it)
const selectedType = ref<CompetitionType | ''>('')

// Compute options
const includeUnlocked = ref(
  typeof localStorage !== 'undefined'
    ? localStorage.getItem('kpi_admin_ranking_include_unlocked') !== 'false'
    : true
)
watch(includeUnlocked, (v) => {
  localStorage.setItem('kpi_admin_ranking_include_unlocked', String(v))
})

// Action loading states
const computing = ref(false)
const publishing = ref(false)
const unpublishing = ref(false)

// Selection state (for transfer)
const selectedIds = ref<number[]>([])
const selectAll = ref(false)

// Inline editing state
const editingCell = ref<{ id: number; field: string; journeeId?: number } | null>(null)
const editingValue = ref('')
const editingOriginalValue = ref('')

// Transfer state
const transferSeason = ref('')
const transferCompetitions = ref<TransferCompetition[]>([])
const transferCompetition = ref('')
const transferring = ref(false)
const transferCompetitionsLoading = ref(false)
const transferIncludePlayers = ref(true)

// Confirm modal state
const confirmModal = ref<{ open: boolean; title: string; message: string; action: () => void }>({
  open: false,
  title: '',
  message: '',
  action: () => {}
})

// Transfer modal state
const transferModalOpen = ref(false)

// PDF dropdown state
const pdfDropdownOpen = ref(false)
const pdfDropdownStyle = ref<Record<string, string>>({})
const pdfDropdownMode = ref<'admin' | 'public'>('admin')

const tiesDropdownOpen = ref(false)
const tiesDropdownStyle = ref<Record<string, string>>({})

// Permission checks
const canViewComputed = computed(() => authStore.can('rankings.computed'))
const canCompute = computed(() => authStore.can('rankings.computed'))
const canEditInline = computed(() => authStore.can('rankings.edit') && competitionInfo.value?.statut === 'ON')
const canRemovePhaseTeam = computed(() => authStore.can('rankings.removePhaseTeam') && competitionInfo.value?.statut === 'ON')
const canPublish = computed(() => authStore.can('rankings.publish') && competitionInfo.value?.statut === 'ON')
const canUnpublish = computed(() => authStore.can('rankings.unpublish') && competitionInfo.value?.statut === 'ON')
const canConsolidate = computed(() => authStore.can('rankings.consolidate') && competitionInfo.value?.statut === 'ON')
// Assigning teams from a ranking is only meaningful once the competition is over
const canTransfer = computed(() => authStore.can('rankings.transfer') && competitionInfo.value?.statut === 'END')
const canChangeType = computed(() => authStore.can('rankings.changeType'))
// Past seasons (older than the active one) are read-only for profiles > 2, so
// only profiles <= 2 may change a competition status there (PROMPTS.md).
const isPastSeason = computed(() => {
  const active = workContext.activeSeason?.code
  return !!active && !!workContext.season && workContext.season < active
})
const canChangeStatus = computed(() =>
  authStore.can(isPastSeason.value ? 'rankings.changeStatusPastSeason' : 'rankings.changeStatus')
)
const canAccessInitial = computed(() => authStore.can('rankings.initial'))
const isStatusOn = computed(() => competitionInfo.value?.statut === 'ON')

// Current effective type
const effectiveType = computed<CompetitionType>(() => {
  if (selectedType.value) return selectedType.value
  return competitionInfo.value?.codeTypeclt || 'CHPT'
})

// Is international competition?

// Is ranking different from published?
const isRankingDifferent = computed(() => {
  if (!competitionInfo.value?.dateCalcul || !competitionInfo.value?.datePublication) return false
  return competitionInfo.value.dateCalcul !== competitionInfo.value.datePublicationCalcul
    || competitionInfo.value.modeCalcul !== competitionInfo.value.modePublicationCalcul
})

// Phases sorted by niveau ASC (first round at top, final at bottom)
const sortedPhases = computed(() => [...phases.value].sort((a, b) => a.niveau - b.niveau))

// Published ranking, sorted by the published columns.
// The backend returns `ranking` ordered by the *calculated* rank; the published
// table must be ordered by the *published* rank (cltPubli / cltNiveauPubli),
// otherwise a manual edit of the calculated ranking can make the published
// table show teams out of order (e.g. 5th before 4th).
const publishedRanking = computed<RankingTeam[]>(() => {
  const list = [...ranking.value]
  if (effectiveType.value === 'CP') {
    list.sort((a, b) =>
      (a.cltNiveauPubli - b.cltNiveauPubli)
      || (b.diffPubli - a.diffPubli)
      || (b.plusPubli - a.plusPubli)
      || a.libelle.localeCompare(b.libelle))
  } else if (effectiveType.value === 'MULTI') {
    list.sort((a, b) =>
      (b.ptsPubli - a.ptsPubli)
      || (b.jPubli - a.jPubli)
      || a.libelle.localeCompare(b.libelle))
  } else {
    list.sort((a, b) =>
      (a.cltPubli - b.cltPubli)
      || (b.ptsPubli - a.ptsPubli)
      || (b.diffPubli - a.diffPubli)
      || (b.plusPubli - a.plusPubli)
      || a.libelle.localeCompare(b.libelle))
  }
  return list
})

// Teams of a phase (CP "Progress" tables), sorted by their *published* columns.
// Like `publishedRanking`, the backend returns `phase.teams` ordered by the
// *calculated* rank (cej.Clt); the published progress tables must follow the
// *published* rank (cltPubli) instead.
const publishedPhaseTeams = (teams: RankingPhaseTeam[]): RankingPhaseTeam[] =>
  [...teams].sort((a, b) =>
    (a.cltPubli - b.cltPubli)
    || (b.ptsPubli - a.ptsPubli)
    || (b.diffPubli - a.diffPubli)
    || a.libelle.localeCompare(b.libelle))

// Legacy base URL
const legacyBase = computed(() => config.public.legacyBaseUrl)

// Whether the computed / published ranking includes unlocked (non-validated) games.
// 'tous' = all games (incl. unlocked), 'verr' = locked/validated only.
const computedIncludesUnlocked = computed(() => competitionInfo.value?.modeCalcul === 'tous')
const publishedIncludesUnlocked = computed(() => competitionInfo.value?.modePublicationCalcul === 'tous')

// Elimination matches (type E): decide how to render an unvalidated game.
//  - validated game            → show score + designate winner/loser (bold).
//  - unvalidated, mode 'tous'  → show score as provisional, NO winner/loser.
//  - unvalidated, mode 'verr'  → hide the score entirely (game not counted yet).
const showPhaseMatchScore = (match: RankingPhaseMatch, includesUnlocked: boolean): boolean =>
  match.scoreA !== null && (match.validated || includesUnlocked)

// A winner/loser may only be highlighted once the game is validated.
const phaseMatchHasWinner = (match: RankingPhaseMatch): boolean => match.validated

// Winner/loser text styling for elimination phase matches (name + score).
const phaseMatchSideClass = (match: RankingPhaseMatch, includesUnlocked: boolean, isSideA: boolean): string => {
  if (!showPhaseMatchScore(match, includesUnlocked) || !phaseMatchHasWinner(match)) return 'text-header-900 dark:text-header-50'
  const isWinner = isSideA ? match.scoreA! > match.scoreB! : match.scoreB! > match.scoreA!
  return isWinner
    ? 'font-bold text-success-700 dark:text-success-300'
    : 'text-header-600 dark:text-header-300'
}

// Score chip of an elimination match: the loser is dimmed once the game is validated (no winner while provisional)
const phaseMatchScoreClass = (match: RankingPhaseMatch, isSideA: boolean): string[] => {
  if (!phaseMatchHasWinner(match) || match.scoreA === match.scoreB) return ['score-chip']
  const isLoser = isSideA ? match.scoreA! < match.scoreB! : match.scoreB! < match.scoreA!
  return isLoser ? ['score-chip', 'score-chip--loser'] : ['score-chip']
}

// Status badge colors (same as teams page)
const getStatusColor = (status: string) => {
  switch (status) {
    case 'ATT': return 'bg-[#888888] text-[#CCEEDD] italic'
    case 'ON': return 'bg-[#008800] text-[#CCEEDD] italic'
    case 'END': return 'bg-[#334F64] text-[#CCEEDD]'
    default: return 'bg-[#888888] text-[#CCEEDD]'
  }
}

const getLevelColor = (level: string) => {
  switch (level) {
    case 'INT': return 'bg-purple-100 dark:bg-purple-900 text-purple-800 dark:text-purple-200'
    case 'NAT': return 'bg-primary-100 dark:bg-primary-900 text-primary-800 dark:text-primary-200'
    case 'REG': return 'bg-orange-100 dark:bg-orange-900 text-orange-800 dark:text-orange-200'
    default: return 'bg-header-200 dark:bg-header-700 text-header-900 dark:text-header-50'
  }
}

// Logo URL - club logos and international flags
const getLogoUrl = (team: RankingTeam) => {
  const isNation = team.codeClub && team.codeClub.length !== 4
  const vClub = imageVersionStore.get('logo_club')
  const vNation = imageVersionStore.get('logo_nation')

  if (team.logo) {
    if (team.logo.includes('/')) {
      const v = isNation ? vNation : vClub
      return `${legacyBase.value}/img/${team.logo}?v=${v}`
    }
    if (isNation) {
      return `${legacyBase.value}/img/Nations/${team.codeClub!.substring(0, 3)}.png?v=${vNation}`
    }
    return `${legacyBase.value}/img/KIP/logo/${team.logo}?v=${vClub}`
  }
  if (team.codeClub) {
    if (!isNation) return `${legacyBase.value}/img/KIP/logo/${team.codeClub}-logo.png?v=${vClub}`
    return `${legacyBase.value}/img/Nations/${team.codeClub.substring(0, 3)}.png?v=${vNation}`
  }
  return null
}

// Qualified/eliminated indicator
const getQualifiedStatus = (index: number, totalTeams: number) => {
  if (!competitionInfo.value) return null
  if (competitionInfo.value.qualifies > 0 && index < competitionInfo.value.qualifies) return 'qualified'
  if (competitionInfo.value.elimines > 0 && index >= totalTeams - competitionInfo.value.elimines) return 'eliminated'
  return null
}

// Format date + time based on current locale.
// French: DD/MM/YYYY HH:mm — English: YYYY-MM-DD HH:mm (ISO, like other pages).
const formatDate = (dateStr: string | null) => {
  if (!dateStr) return null
  const d = new Date(dateStr)
  const hh = String(d.getHours()).padStart(2, '0')
  const mm = String(d.getMinutes()).padStart(2, '0')
  if (locale.value === 'fr') {
    const day = String(d.getDate()).padStart(2, '0')
    const month = String(d.getMonth() + 1).padStart(2, '0')
    return `${day}/${month}/${d.getFullYear()} ${hh}:${mm}`
  }
  const month = String(d.getMonth() + 1).padStart(2, '0')
  const day = String(d.getDate()).padStart(2, '0')
  return `${d.getFullYear()}-${month}-${day} ${hh}:${mm}`
}

// Display points (÷ 100)
const displayPts = (pts: number) => {
  if (pts % 100 === 0) return String(pts / 100)
  return (pts / 100).toFixed(2).replace(/\.?0+$/, '')
}

// Load rankings
const loadRankings = async () => {
  if (!workContext.initialized || !workContext.season || !workContext.pageCompetitionCode) return

  loading.value = true
  try {
    const params: Record<string, string> = {
      season: workContext.season,
      competition: workContext.pageCompetitionCode
    }
    if (selectedType.value) {
      params.type = selectedType.value
    }
    const response = await api.get<RankingResponse>('/admin/rankings', params)
    competitionInfo.value = response.competition
    rankingTypes.value = response.types
    ranking.value = response.ranking
    phases.value = response.phases

    // Set selected type from response if not already set
    if (!selectedType.value) {
      const sel = response.types.find(t => t.selected)
      if (sel) selectedType.value = sel.code
    }

    // Reset selection
    selectedIds.value = []
    selectAll.value = false
  } catch (error: unknown) {
    const message = (error as { message?: string })?.message || t('rankings.error_load')
    toast.add({ title: t('common.error'), description: message, color: 'error', duration: 3000 })
  } finally {
    loading.value = false
  }
}

// Watch page competition changes
watch(
  () => workContext.pageCompetitionCode,
  (code) => {
    if (code) {
      selectedType.value = ''
      loadRankings()
    } else {
      competitionInfo.value = null
      ranking.value = []
      phases.value = []
    }
  }
)

// Tutoriel guidé de la page (profils <= 4, 1re visite). Voir DOC/specs/TUTORIEL_ADMIN2.md
const { maybeAutoStart: maybeAutoStartRankingsTour } = useGuidedTour('rankings')

// Load on mount
onMounted(async () => {
  await workContext.initContext()
  if (workContext.pageCompetitionCode) {
    await loadRankings()
  }
  // Après le chargement : les ancres (case « Consolider », bouton « Égalités »)
  // n'existent dans le DOM qu'une fois le classement rendu.
  await nextTick()
  maybeAutoStartRankingsTour()
})

// Competition change handler
function onCompetitionChange() {
  // Watch above handles the reload
}

// Type change handler
function onTypeChange() {
  loadRankings()
}

// Selection handlers
const toggleSelectAll = () => {
  if (selectAll.value) {
    selectedIds.value = ranking.value.map(t => t.id)
  } else {
    selectedIds.value = []
  }
}

const isSelected = (id: number) => selectedIds.value.includes(id)

const toggleSelect = (id: number) => {
  const index = selectedIds.value.indexOf(id)
  if (index > -1) {
    selectedIds.value.splice(index, 1)
  } else {
    selectedIds.value.push(id)
  }
  selectAll.value = selectedIds.value.length === ranking.value.length
}

// Inline editing
const startEdit = (teamId: number, field: string, currentValue: number | string, journeeId?: number) => {
  if (!canEditInline.value) return
  editingCell.value = { id: teamId, field, journeeId }
  const val = String(currentValue)
  editingValue.value = val
  editingOriginalValue.value = val
  nextTick(() => {
    const suffix = journeeId ? `-${journeeId}` : ''
    const el = document.getElementById(`inline-edit-${teamId}-${field}${suffix}`)
    if (el) {
      el.focus()
      if (el instanceof HTMLInputElement) el.select()
    }
  })
}

const saveInlineEdit = async () => {
  if (!editingCell.value) return

  const { id, field, journeeId } = editingCell.value
  editingCell.value = null

  if (editingValue.value === editingOriginalValue.value) return

  let value = parseInt(editingValue.value) || 0
  // Pts field: multiply by 100 for storage
  if (field === 'Pts') {
    value = Math.round(parseFloat(editingValue.value || '0') * 100)
  }

  try {
    await api.patch(`/admin/rankings/${id}/inline`, {
      field,
      value,
      journeeId: journeeId || null
    })
    // Reload to get updated data
    await loadRankings()
    toast.add({ title: t('common.success'), description: t('rankings.success_saved'), color: 'success', duration: 2000 })
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message || t('rankings.error_save'), color: 'error', duration: 3000 })
  }
}

const cancelInlineEdit = () => {
  editingCell.value = null
}

const handleInlineKeydown = (e: KeyboardEvent) => {
  if (e.key === 'Enter') saveInlineEdit()
  else if (e.key === 'Escape') cancelInlineEdit()
}

// Compute ranking
const computeRanking = async () => {
  if (!competitionInfo.value || !workContext.season) return

  computing.value = true
  try {
    const response = await api.post<RankingResponse>('/admin/rankings/compute', {
      season: workContext.season,
      competition: competitionInfo.value.code,
      includeUnlocked: includeUnlocked.value
    })
    competitionInfo.value = response.competition
    ranking.value = response.ranking
    phases.value = response.phases
    toast.add({ title: t('common.success'), description: t('rankings.success_computed'), color: 'success', duration: 2000 })
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message || t('rankings.error_compute'), color: 'error', duration: 3000 })
  } finally {
    computing.value = false
  }
}

// Publish ranking
const publishRanking = async () => {
  if (!competitionInfo.value || !workContext.season) return

  publishing.value = true
  try {
    await api.post('/admin/rankings/publish', {
      season: workContext.season,
      competition: competitionInfo.value.code
    })
    await loadRankings()
    toast.add({ title: t('common.success'), description: t('rankings.success_published'), color: 'success', duration: 2000 })
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message || t('rankings.error_publish'), color: 'error', duration: 3000 })
  } finally {
    publishing.value = false
  }
}

// Unpublish ranking
const unpublishRanking = async () => {
  if (!competitionInfo.value || !workContext.season) return

  unpublishing.value = true
  try {
    await api.del('/admin/rankings/publish', {
      season: workContext.season,
      competition: competitionInfo.value.code
    })
    await loadRankings()
    toast.add({ title: t('common.success'), description: t('rankings.success_unpublished'), color: 'success', duration: 2000 })
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message || t('rankings.error_publish'), color: 'error', duration: 3000 })
  } finally {
    unpublishing.value = false
  }
}

// Consolidation toggle
const toggleConsolidation = async (phase: RankingPhase) => {
  if (!canConsolidate.value) return

  const newValue = !phase.consolidation
  try {
    await api.patch(`/admin/rankings/consolidation/${phase.idJournee}`, {
      consolidation: newValue
    })
    phase.consolidation = newValue
    const msg = newValue ? t('rankings.success_consolidated') : t('rankings.success_unconsolidated')
    toast.add({ title: t('common.success'), description: msg, color: 'success', duration: 2000 })
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message || t('rankings.error_save'), color: 'error', duration: 3000 })
  }
}

// Remove team from phase
const removePhaseTeam = async (phase: RankingPhase, team: RankingPhaseTeam) => {
  if (!canRemovePhaseTeam.value) return

  try {
    await api.del(`/admin/rankings/phase-team/${phase.idJournee}/${team.id}`)
    phase.teams = phase.teams.filter(t => t.id !== team.id)
    toast.add({ title: t('common.success'), description: t('rankings.success_team_removed'), color: 'success', duration: 2000 })
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message || t('rankings.error_save'), color: 'error', duration: 3000 })
  }
}

// Status cycle (ATT → ON → END → ATT)
const cycleStatus = async () => {
  if (!canChangeStatus.value || !competitionInfo.value || !workContext.season) return

  const statusMap: Record<CompetitionStatus, CompetitionStatus> = { 'ATT': 'ON', 'ON': 'END', 'END': 'ATT' }
  const nextStatus = statusMap[competitionInfo.value.statut]

  try {
    await api.patch(`/admin/competitions/${competitionInfo.value.code}/status?season=${workContext.season}`, { statut: nextStatus })
    competitionInfo.value.statut = nextStatus
    toast.add({ title: t('common.success'), description: t('competitions.success_status'), color: 'success', duration: 2000 })
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message || '', color: 'error', duration: 3000 })
  }
}

// Transfer: load competitions for selected season
const loadTransferCompetitions = async () => {
  if (!transferSeason.value) {
    transferCompetitions.value = []
    return
  }
  transferCompetitionsLoading.value = true
  try {
    transferCompetitions.value = await api.get<TransferCompetition[]>('/admin/rankings/transfer-competitions', {
      season: transferSeason.value
    })
  } catch {
    transferCompetitions.value = []
  } finally {
    transferCompetitionsLoading.value = false
  }
}

watch(transferSeason, () => {
  transferCompetition.value = ''
  loadTransferCompetitions()
})

// Transfer teams
const doTransfer = async () => {
  if (selectedIds.value.length === 0) {
    toast.add({ title: t('common.error'), description: t('rankings.transfer.nothing_selected'), color: 'error', duration: 3000 })
    return
  }
  if (!transferSeason.value) {
    toast.add({ title: t('common.error'), description: t('rankings.transfer.select_season'), color: 'error', duration: 3000 })
    return
  }
  if (!transferCompetition.value) {
    toast.add({ title: t('common.error'), description: t('rankings.transfer.select_competition'), color: 'error', duration: 3000 })
    return
  }

  transferring.value = true
  try {
    const result = await api.post<TransferResult>('/admin/rankings/transfer', {
      teamIds: selectedIds.value,
      targetSeason: transferSeason.value,
      targetCompetition: transferCompetition.value,
      includePlayers: transferIncludePlayers.value
    })
    let msg = t('rankings.transfer.success', { count: result.transferred })
    if (result.skipped > 0) {
      msg += ' - ' + t('rankings.transfer.skipped', { count: result.skipped })
    }
    toast.add({ title: t('common.success'), description: msg, color: 'success', duration: 4000 })
    notifyIneligible(result.ineligible)
    selectedIds.value = []
    selectAll.value = false
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message || '', color: 'error', duration: 3000 })
  } finally {
    transferring.value = false
  }
}

// Confirm modal helpers
const showConfirm = (title: string, message: string, action: () => void) => {
  confirmModal.value = { open: true, title, message, action }
}

const executeConfirm = () => {
  confirmModal.value.action()
  confirmModal.value.open = false
}

// PDF dropdown
const togglePdfDropdown = (e: MouseEvent, mode: 'admin' | 'public') => {
  if (pdfDropdownOpen.value && pdfDropdownMode.value === mode) {
    pdfDropdownOpen.value = false
    return
  }
  const btn = (e.currentTarget as HTMLElement)
  const rect = btn.getBoundingClientRect()
  pdfDropdownStyle.value = {
    position: 'fixed',
    top: `${rect.bottom + 4}px`,
    right: `${window.innerWidth - rect.right}px`
  }
  pdfDropdownMode.value = mode
  pdfDropdownOpen.value = true
}

const toggleTiesDropdown = (e: MouseEvent) => {
  if (tiesDropdownOpen.value) {
    tiesDropdownOpen.value = false
    return
  }
  const rect = (e.currentTarget as HTMLElement).getBoundingClientRect()
  tiesDropdownStyle.value = {
    position: 'fixed',
    top: `${rect.bottom + 4}px`,
    right: `${window.innerWidth - rect.right}px`
  }
  // Close the PDF dropdown if open, so only one menu shows at a time.
  pdfDropdownOpen.value = false
  tiesDropdownOpen.value = true
}

const handleClickOutsideDropdown = (e: MouseEvent) => {
  const target = e.target as HTMLElement
  if (pdfDropdownOpen.value) {
    if (!target.closest('.pdf-dropdown-trigger') && !target.closest('.pdf-dropdown-menu')) {
      pdfDropdownOpen.value = false
    }
  }
  if (tiesDropdownOpen.value) {
    if (!target.closest('.ties-dropdown-trigger') && !target.closest('.ties-dropdown-menu')) {
      tiesDropdownOpen.value = false
    }
  }
}

onMounted(() => document.addEventListener('click', handleClickOutsideDropdown))
onUnmounted(() => document.removeEventListener('click', handleClickOutsideDropdown))

// PDF URLs
const pdfUrls = computed(() => {
  if (!competitionInfo.value) return null
  const code = competitionInfo.value.code
  const saison = workContext.season
  const base = legacyBase.value
  const type = effectiveType.value
  const qs = `Compet=${code}&S=${saison}`
  // Published general ranking: public PDF of api2 (PDF_GOTENBERG.md § 7.4)
  const publicRanking = pdf.publicUrl('ranking', { season: saison, competition: code })

  const urls: Record<string, { admin?: string; public?: string }> = {}

  if (type === 'CHPT') {
    urls.general = { admin: `${base}/admin/FeuilleCltChpt.php?${qs}`, public: publicRanking }
    urls.detail = { admin: `${base}/admin/FeuilleCltChptDetail.php?${qs}`, public: pdf.publicHref(`${base}/PdfCltChptDetail.php?${qs}`) }
    urls.matches = { admin: `${base}/admin/FeuilleListeMatchs.php?${qs}`, public: pdf.publicHref(`${base}/PdfListeMatchs.php?${qs}`) }
  } else if (type === 'CP') {
    urls.general = { admin: `${base}/admin/FeuilleCltNiveau.php?${qs}`, public: publicRanking }
    urls.progress = { admin: `${base}/admin/FeuilleCltNiveauPhase.php?${qs}`, public: pdf.publicHref(`${base}/PdfCltNiveauPhase.php?${qs}`) }
    urls.detail = { admin: `${base}/admin/FeuilleCltNiveauDetail.php?${qs}`, public: pdf.publicHref(`${base}/PdfCltNiveauDetail.php?${qs}`) }
    urls.matches = { admin: `${base}/admin/FeuilleListeMatchs.php?${qs}`, public: pdf.publicHref(`${base}/PdfListeMatchs.php?${qs}`) }
  } else if (type === 'MULTI') {
    urls.general = { admin: `${base}/admin/FeuilleCltMulti.php?${qs}`, public: publicRanking }
  }

  return urls
})

// Tie-break justification (api2 PDF) — visible only when at least one group of
// teams shares the same points (CHPT = whole ranking; CP = within a poule, type C).
const hasTies = computed(() => {
  const type = effectiveType.value
  if (type === 'CHPT') {
    const seen = new Set<number>()
    for (const t of ranking.value) {
      if (seen.has(t.pts)) return true
      seen.add(t.pts)
    }
    return false
  }
  if (type === 'CP') {
    for (const ph of phases.value) {
      if (ph.type !== 'C') continue
      const seen = new Set<number>()
      for (const t of ph.teams) {
        if (seen.has(t.pts)) return true
        seen.add(t.pts)
      }
    }
    return false
  }
  return false
})

// Première phase consolidable (type C) : porte l'ancre du tutoriel guidé, pour
// que `[data-tour="phase-consolidation"]` ne matche qu'un seul élément.
const firstConsolidablePhaseId = computed(
  () => sortedPhases.value.find(ph => ph.type === 'C')?.idJournee ?? null
)

const justificationLoading = ref(false)

const openJustificationPdf = async () => {
  if (!competitionInfo.value || justificationLoading.value) return
  justificationLoading.value = true
  try {
    const code = competitionInfo.value.code
    const saison = workContext.season
    const type = effectiveType.value
    const tz = Intl.DateTimeFormat().resolvedOptions().timeZone || 'Europe/Paris'
    const qs = `season=${encodeURIComponent(saison)}&competition=${encodeURIComponent(code)}&type=${type}&format=pdf&timezone=${encodeURIComponent(tz)}&locale=${encodeURIComponent(locale.value)}`
    const buffer = await api.getBlob(`/admin/rankings/justification?${qs}`)
    const blob = new Blob([buffer], { type: 'application/pdf' })
    const url = URL.createObjectURL(blob)
    // Open in a new tab; fall back to a download if the popup is blocked
    // (window.open after an await is no longer in the click gesture).
    const win = window.open(url, '_blank')
    if (!win) {
      const a = document.createElement('a')
      a.href = url
      a.download = `justification_departage_${code}.pdf`
      a.click()
    }
    // Revoke later so the new tab/download has time to read the document.
    setTimeout(() => URL.revokeObjectURL(url), 60000)
  } catch {
    // Errors already surfaced by useApi (toast).
  } finally {
    justificationLoading.value = false
  }
}

// Get column label for MULTI structure type
const structureLabel = computed(() => {
  if (!competitionInfo.value?.rankingStructureType) return t('rankings.table.team')
  const key = competitionInfo.value.rankingStructureType
  const labels: Record<string, string> = {
    team: t('rankings.table.team'),
    club: t('rankings.table.club'),
    cd: t('rankings.table.cd'),
    cr: t('rankings.table.cr'),
    nation: t('rankings.table.nation')
  }
  return labels[key] || t('rankings.table.team')
})

// Map field name to team property
const fieldToTeamProp = (field: string, team: RankingTeam, published: boolean): number => {
  const map: Record<string, string> = {
    'Clt': published ? 'cltPubli' : 'clt',
    'Pts': published ? 'ptsPubli' : 'pts',
    'J': published ? 'jPubli' : 'j',
    'G': published ? 'gPubli' : 'g',
    'N': published ? 'nPubli' : 'n',
    'P': published ? 'pPubli' : 'p',
    'F': published ? 'fPubli' : 'f',
    'Plus': published ? 'plusPubli' : 'plus',
    'Moins': published ? 'moinsPubli' : 'moins',
    'Diff': published ? 'diffPubli' : 'diff',
    'CltNiveau': published ? 'cltNiveauPubli' : 'cltNiveau',
    'PtsNiveau': published ? 'ptsNiveauPubli' : 'ptsNiveau'
  }
  const prop = map[field] || field
  return (team as unknown as Record<string, unknown>)[prop] as number
}

// Display value for a field (handles Pts ÷ 100)
const displayFieldValue = (field: string, value: number): string => {
  if (field === 'Pts') return displayPts(value)
  return String(value)
}

// Edit value for a field (handles Pts ÷ 100 for input)
const editValueForField = (field: string, value: number): string => {
  if (field === 'Pts') return displayPts(value)
  return String(value)
}
</script>

<template>
  <div>
    <!-- Page header -->
    <AdminPageHeader
      :title="t('rankings.title')"
      :competition-filtered-codes="workContext.pageFilteredCompetitionCodes"
      :has-notices="false"
      @competition-change="onCompetitionChange"
    >
      <template #filters>
        <!-- Type selector (profil ≤ 2) -->
        <RightsBadge v-if="canChangeType && rankingTypes.length > 0" perm="rankings.changeType" />
        <div v-if="canChangeType && rankingTypes.length > 0">
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('rankings.type.label') }}</label>
          <select
            v-model="selectedType"
            class="w-full px-3 py-1.5 border border-header-300 dark:border-header-700 rounded-lg text-sm bg-white dark:bg-header-900 text-header-900 dark:text-header-50 focus:ring-2 focus:ring-primary-500"
            @change="onTypeChange"
          >
            <option v-for="rt in rankingTypes" :key="rt.code" :value="rt.code">
              {{ t(`rankings.type.${rt.code}`) }}
            </option>
          </select>
        </div>

        <!-- Refresh button -->
        <button
          v-if="workContext.pageCompetitionCode"
          class="flex items-center gap-1.5 px-3 py-2 text-sm font-medium text-header-900 dark:text-header-50 bg-white dark:bg-header-900 border border-header-300 dark:border-header-700 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 disabled:opacity-50"
          :title="t('common.refresh')"
          :disabled="loading"
          @click="loadRankings"
        >
          <UIcon name="heroicons:arrow-path" class="w-5 h-5 text-header-900 dark:text-header-50" :class="{ 'animate-spin': loading }" />
        </button>
      </template>
      <template #badges>
        <div v-if="competitionInfo" class="flex items-center gap-2 flex-wrap">
          <!-- Level badge -->
          <span
            class="px-2 py-1 text-sm font-medium rounded uppercase"
            :class="getLevelColor(competitionInfo.codeNiveau)"
          >
            {{ competitionInfo.codeNiveau }}
          </span>
          <!-- Type badge -->
          <span class="px-2 py-1 text-sm font-medium rounded uppercase bg-header-200 dark:bg-header-700 text-header-900 dark:text-header-50">
            {{ competitionInfo.codeTypeclt }}
          </span>
          <!-- Status badge (clickable for profil ≤ 3) -->
          <span
            class="px-2 py-1 text-sm font-medium rounded uppercase flex items-center gap-1"
            :class="[getStatusColor(competitionInfo.statut), canChangeStatus ? 'cursor-pointer' : '']"
            @click="canChangeStatus && cycleStatus()"
          >
            <UIcon
              :name="competitionInfo.statut === 'ON' ? 'heroicons:lock-open' : 'heroicons:lock-closed'"
              class="w-3 h-3"
            />
            {{ t(`competitions.status.${competitionInfo.statut}`) }}
          </span>
          <!-- Goal-average info -->
          <span class="text-sm text-header-900 dark:text-header-50">
            {{ t('rankings.goalaverage.label') }} : {{ t(`rankings.goalaverage.${competitionInfo.goalaverage || 'gen'}`) }}
          </span>
        </div>
      </template>
      <template #notices />
    </AdminPageHeader>

    <!-- No competition selected -->
    <div v-if="!workContext.pageCompetitionCode" class="bg-white dark:bg-header-900 rounded-lg shadow p-8 text-center text-header-900 dark:text-header-50">
      {{ t('teams_page.no_competition') }}
    </div>

    <template v-if="workContext.pageCompetitionCode && competitionInfo">
      <!-- Two-column layout for admins (stacked on mobile, side-by-side on desktop) -->
      <RightsBadge v-if="canViewComputed" perm="rankings.computed" />
      <div v-if="canViewComputed" class="mb-4 flex flex-col lg:flex-row gap-4 lg:items-start">

        <!-- ═══ LEFT: COMPUTED COLUMN ═══ -->
        <div id="computed-ranking" class="scroll-mt-20 flex-1 min-w-0 bg-white dark:bg-header-900 rounded-lg shadow">
          <!-- Column header -->
          <div class="px-4 py-3 bg-primary-700 rounded-t-lg flex items-center justify-between gap-2">
            <span class="text-sm font-medium text-white">{{ t('rankings.tabs.computed') }}</span>
            <a
              v-if="competitionInfo.datePublication"
              href="#published-ranking"
              class="lg:hidden text-sm text-white underline hover:text-primary-100 flex items-center gap-1"
            >
              {{ t('rankings.tabs.published') }}
              <UIcon name="heroicons:arrow-down" class="w-3 h-3" />
            </a>
          </div>
          <div class="p-4">
          <!-- Compute info + Toolbar on same line -->
          <div class="mb-4 flex flex-wrap items-center gap-3">
            <!-- LEFT: Compute info -->
            <div class="p-3 bg-header-50 dark:bg-header-900 rounded-lg">
              <div v-if="competitionInfo.dateCalcul" class="text-sm text-header-900 dark:text-header-50">
                <span class="font-medium">{{ t('rankings.compute.date') }}</span> :
                {{ formatDate(competitionInfo.dateCalcul) }}
                ({{ t('rankings.compute.by') }} {{ competitionInfo.userNameCalcul }})
                <span v-if="competitionInfo.modeCalcul" class="ml-2 text-sm text-header-900 dark:text-header-50">
                  — {{ competitionInfo.modeCalcul === 'tous' ? t('rankings.compute.mode_all') : t('rankings.compute.mode_locked') }}
                </span>
              </div>
              <div v-else class="text-sm text-header-900 dark:text-header-50 italic">
                {{ t('rankings.compute.not_computed') }}
              </div>
            </div>

            <div class="flex-1" />

            <!-- RIGHT: Action buttons -->
            <!-- PDF dropdown -->
            <div v-if="pdfUrls" class="relative">
              <button
                class="pdf-dropdown-trigger px-3 py-1.5 border border-header-300 dark:border-header-700 text-header-900 dark:text-header-50 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 transition-colors text-sm flex items-center gap-1"
                @click="togglePdfDropdown($event, 'admin')"
              >
                <UIcon name="heroicons:document-text" class="w-4 h-4" />
                {{ t('rankings.pdf.title') }}
                <UIcon name="heroicons:chevron-down" class="w-3 h-3" />
              </button>
            </div>

            <!-- "Égalités" dropdown — only when teams are tied (poules or general ranking) -->
            <div v-if="hasTies" class="relative" data-tour="ties-justification">
              <button
                class="ties-dropdown-trigger px-3 py-1.5 border border-warning-400 dark:border-warning-600 text-warning-700 dark:text-warning-300 rounded-lg hover:bg-warning-50 dark:hover:bg-warning-950 transition-colors text-sm flex items-center gap-1"
                @click="toggleTiesDropdown($event)"
              >
                <UIcon name="heroicons:scale" class="w-4 h-4" />
                {{ t('rankings.ties.title') }}
                <UIcon name="heroicons:chevron-down" class="w-3 h-3" />
              </button>
            </div>

            <NuxtLink
              v-if="canAccessInitial && effectiveType === 'CHPT'"
              :to="`/rankings/initial?competition=${competitionInfo.code}&season=${workContext.season}`"
              class="px-3 py-1.5 border border-header-300 dark:border-header-700 text-header-900 dark:text-header-50 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 transition-colors text-sm"
            >
              {{ t('rankings.initial.button') }}
            </NuxtLink>
            <template v-if="canCompute && isStatusOn">
              <label class="flex items-center gap-2 text-sm">
                {{ t('rankings.compute.include_unlocked') }}
                <input
                  v-model="includeUnlocked"
                  type="checkbox"
                  class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600 dark:text-primary-300 focus:ring-2 focus:ring-primary-500"
                >
              </label>
              <button
                class="px-3 py-1.5 bg-primary-600 text-white rounded-lg hover:bg-primary-700 transition-colors text-sm disabled:opacity-50 disabled:cursor-not-allowed"
                :disabled="computing"
                @click="showConfirm(t('rankings.compute.title'), t('rankings.confirm_compute'), computeRanking)"
              >
                <template v-if="computing">{{ t('rankings.compute.computing') }}</template>
                <template v-else>{{ t('rankings.compute.button') }}</template>
              </button>
            </template>

            <RightsBadge v-if="canPublish" perm="rankings.publish" />
            <button
              v-if="canPublish"
              class="px-3 py-1.5 bg-success-500 text-white rounded-lg hover:bg-success-700 transition-colors text-sm disabled:opacity-50 disabled:cursor-not-allowed"
              :disabled="publishing"
              @click="showConfirm(t('rankings.publish.title'), t('rankings.confirm_publish'), publishRanking)"
            >
              <template v-if="publishing">{{ t('rankings.publish.publishing') }}</template>
              <template v-else>{{ t('rankings.publish.button') }}</template>
            </button>
          </div>

          <!-- Loading -->
          <div v-if="loading && ranking.length === 0" class="p-8 text-center text-header-900 dark:text-header-50">
            <UIcon name="heroicons:arrow-path" class="w-6 h-6 animate-spin mx-auto mb-2" />
            {{ t('common.loading') }}
          </div>

          <!-- Empty -->
          <div v-else-if="ranking.length === 0" class="p-8 text-center text-header-900 dark:text-header-50">
            {{ t('rankings.no_teams') }}
          </div>

          <template v-else>
            <div class="flex flex-col">
            <!-- ── Phase Progression first in CP, general ranking second ── -->
            <!-- ── General Ranking Table ── -->
            <div class="mb-4 w-full" :class="effectiveType === 'CP' ? 'order-2' : 'order-1'">
              <h3 class="text-sm font-semibold text-header-900 dark:text-header-50 mb-2">{{ t('rankings.pdf.general') }}</h3>

              <!-- Desktop table -->
              <div class="hidden lg:block overflow-x-auto rounded-lg">
                <table class="font-ops min-w-full divide-y divide-header-200 dark:divide-header-700 bg-primary-100 dark:bg-primary-900">
                  <thead>
                    <tr class="bg-primary-200 dark:bg-primary-800">
                      <th class="px-2 py-2"/>
                      <th/>
                      <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.rank') }}</th>
                      <th class="px-2 py-2 text-left text-sm font-medium text-header-900 dark:text-header-50 uppercase">
                        {{ effectiveType === 'MULTI' ? structureLabel : t('rankings.table.team') }}
                      </th>
                      <!-- CHPT columns -->
                      <template v-if="effectiveType === 'CHPT'">
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.pts') }}</th>
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.j') }}</th>
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.g') }}</th>
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.n') }}</th>
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.p') }}</th>
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.f') }}</th>
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.plus') }}</th>
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.minus') }}</th>
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.diff') }}</th>
                      </template>
                      <!-- CP columns: only J -->
                      <template v-else-if="effectiveType === 'CP'">
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.j') }}</th>
                      </template>
                      <!-- MULTI columns -->
                      <template v-else-if="effectiveType === 'MULTI'">
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.pts') }}</th>
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.j') }}</th>
                      </template>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-header-200 dark:divide-header-700">
                    <tr
                      v-for="(team, idx) in ranking"
                      :key="team.id"
                      class="hover:bg-header-50 dark:hover:bg-header-800"
                    >
                      <!-- Flag -->
                      <td class="px-2 py-1.5">
                        <img
                          v-if="getLogoUrl(team)"
                          :src="getLogoUrl(team)!"
                          :alt="team.codeClub"
                          class="w-8 h-8 object-contain"
                          @error="($event.target as HTMLImageElement).style.display = 'none'"
                        >
                      </td>
                      <!-- Qualified/Eliminated indicator + Rank -->
                      <td class="px-2 py-1.5 text-center text-sm">
                        <div class="flex items-center justify-center gap-1">
                          <span
                            v-if="getQualifiedStatus(idx, ranking.length) === 'qualified'"
                            class="text-success-700 text-sm"
                            :title="t('rankings.qualified')"
                          >▲</span>
                          <span
                            v-else-if="getQualifiedStatus(idx, ranking.length) === 'eliminated'"
                            class="text-danger-600 dark:text-danger-300 text-sm"
                            :title="t('rankings.eliminated')"
                          >▼</span>
                        </div>
                      </td>
                      <td class="px-2 py-1.5 text-center text-sm">
                        <div class="px-2 py-1.5 text-center text-sm">
                          <!-- Rank value -->
                          <template v-if="editingCell?.id === team.id && editingCell.field === (effectiveType === 'CP' ? 'CltNiveau' : 'Clt') && !editingCell.journeeId">
                            <input
                              :id="`inline-edit-${team.id}-${effectiveType === 'CP' ? 'CltNiveau' : 'Clt'}`"
                              v-model="editingValue"
                              type="tel"
                              maxlength="3"
                              class="w-10 px-1 py-0.5 border border-primary-400 rounded text-center text-sm focus:ring-2 focus:ring-primary-500"
                              @keydown="handleInlineKeydown"
                              @blur="saveInlineEdit"
                            >
                          </template>
                          <span
                            v-else
                            :class="canEditInline ? 'editable-cell' : ''"
                            @click="canEditInline && startEdit(team.id, effectiveType === 'CP' ? 'CltNiveau' : 'Clt', effectiveType === 'CP' ? team.cltNiveau : team.clt)"
                          >
                            {{ effectiveType === 'CP' ? team.cltNiveau : team.clt }}
                          </span>
                        </div>
                      </td>
                      <!-- Team name -->
                      <td class="px-2 py-1.5 text-sm font-medium text-header-900 dark:text-header-50">
                        {{ team.libelle }}
                      </td>
                      <!-- CHPT specific columns -->
                      <template v-if="effectiveType === 'CHPT'">
                        <td v-for="field in ['Pts', 'J', 'G', 'N', 'P', 'F', 'Plus', 'Moins', 'Diff']" :key="field" class="px-2 py-1.5 text-center text-sm">
                          <template v-if="editingCell?.id === team.id && editingCell.field === field && !editingCell.journeeId">
                            <input
                              :id="`inline-edit-${team.id}-${field}`"
                              v-model="editingValue"
                              type="tel"
                              maxlength="5"
                              class="w-12 px-1 py-0.5 border border-primary-400 rounded text-center text-sm focus:ring-2 focus:ring-primary-500"
                              @keydown="handleInlineKeydown"
                              @blur="saveInlineEdit"
                            >
                          </template>
                          <span
                            v-else
                            :class="canEditInline ? 'editable-cell' : ''"
                            @click="canEditInline && startEdit(team.id, field, editValueForField(field, fieldToTeamProp(field, team, false)))"
                          >
                            {{ displayFieldValue(field, fieldToTeamProp(field, team, false)) }}
                          </span>
                        </td>
                      </template>
                      <!-- CP: only J -->
                      <template v-else-if="effectiveType === 'CP'">
                        <td class="px-2 py-1.5 text-center text-sm">
                          <template v-if="editingCell?.id === team.id && editingCell.field === 'J' && !editingCell.journeeId">
                            <input
                              :id="`inline-edit-${team.id}-J`"
                              v-model="editingValue"
                              type="tel"
                              maxlength="3"
                              class="w-10 px-1 py-0.5 border border-primary-400 rounded text-center text-sm focus:ring-2 focus:ring-primary-500"
                              @keydown="handleInlineKeydown"
                              @blur="saveInlineEdit"
                            >
                          </template>
                          <span
                            v-else
                            :class="canEditInline ? 'editable-cell' : ''"
                            @click="canEditInline && startEdit(team.id, 'J', team.j)"
                          >
                            {{ team.j }}
                          </span>
                        </td>
                      </template>
                      <!-- MULTI: Pts + J -->
                      <template v-else-if="effectiveType === 'MULTI'">
                        <td class="px-2 py-1.5 text-center text-sm">
                          <template v-if="editingCell?.id === team.id && editingCell.field === 'Pts' && !editingCell.journeeId">
                            <input
                              :id="`inline-edit-${team.id}-Pts`"
                              v-model="editingValue"
                              type="tel"
                              maxlength="5"
                              class="w-12 px-1 py-0.5 border border-primary-400 rounded text-center text-sm focus:ring-2 focus:ring-primary-500"
                              @keydown="handleInlineKeydown"
                              @blur="saveInlineEdit"
                            >
                          </template>
                          <span
                            v-else
                            :class="canEditInline ? 'editable-cell' : ''"
                            @click="canEditInline && startEdit(team.id, 'Pts', editValueForField('Pts', team.pts))"
                          >
                            {{ displayPts(team.pts) }}
                          </span>
                        </td>
                        <td class="px-2 py-1.5 text-center text-sm">
                          <template v-if="editingCell?.id === team.id && editingCell.field === 'J' && !editingCell.journeeId">
                            <input
                              :id="`inline-edit-${team.id}-J`"
                              v-model="editingValue"
                              type="tel"
                              maxlength="3"
                              class="w-10 px-1 py-0.5 border border-primary-400 rounded text-center text-sm focus:ring-2 focus:ring-primary-500"
                              @keydown="handleInlineKeydown"
                              @blur="saveInlineEdit"
                            >
                          </template>
                          <span
                            v-else
                            :class="canEditInline ? 'editable-cell' : ''"
                            @click="canEditInline && startEdit(team.id, 'J', team.j)"
                          >
                            {{ team.j }}
                          </span>
                        </td>
                      </template>
                    </tr>
                  </tbody>
                </table>
              </div>

              <!-- Mobile cards -->
              <div class="lg:hidden divide-y divide-header-200 dark:divide-header-700">
                <div
                  v-for="(team, idx) in ranking"
                  :key="team.id"
                  class="p-3"
                >
                  <div class="flex items-start gap-2">
                    <img
                      v-if="getLogoUrl(team)"
                      :src="getLogoUrl(team)!"
                      :alt="team.codeClub"
                      class="w-8 h-8 object-contain mt-0.5"
                      @error="($event.target as HTMLImageElement).style.display = 'none'"
                    >
                    <span
                      v-if="getQualifiedStatus(idx, ranking.length) === 'qualified'"
                      class="text-success-700 text-sm mt-0.5"
                    >▲</span>
                    <span
                      v-else-if="getQualifiedStatus(idx, ranking.length) === 'eliminated'"
                      class="text-danger-600 dark:text-danger-300 text-sm mt-0.5"
                    >▼</span>
                    <div class="flex-1 min-w-0">
                      <div class="font-medium text-header-900 dark:text-header-50">{{ team.libelle }}</div>
                      <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-header-900 dark:text-header-50 mt-1">
                        <span>{{ t('rankings.table.rank') }}: {{ effectiveType === 'CP' ? team.cltNiveau : team.clt }}</span>
                        <template v-if="effectiveType === 'CHPT'">
                          <span>{{ t('rankings.table.pts') }}: {{ displayPts(team.pts) }}</span>
                          <span>{{ t('rankings.table.j') }}: {{ team.j }}</span>
                          <span>{{ t('rankings.table.g') }}: {{ team.g }}</span>
                          <span>{{ t('rankings.table.n') }}: {{ team.n }}</span>
                          <span>{{ t('rankings.table.p') }}: {{ team.p }}</span>
                          <span>{{ t('rankings.table.diff') }}: {{ team.diff }}</span>
                        </template>
                        <template v-else-if="effectiveType === 'CP'">
                          <span>{{ t('rankings.table.j') }}: {{ team.j }}</span>
                        </template>
                        <template v-else-if="effectiveType === 'MULTI'">
                          <span>{{ t('rankings.table.pts') }}: {{ displayPts(team.pts) }}</span>
                          <span>{{ t('rankings.table.j') }}: {{ team.j }}</span>
                        </template>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- ── Phase Progression (CP only, sorted by niveau ASC) ── -->
            <div v-if="effectiveType === 'CP' && sortedPhases.length > 0" class="mb-4 w-full order-1">
              <h3 class="text-sm font-semibold text-header-900 dark:text-header-50 mb-2">{{ t('rankings.phases.title') }}</h3>

              <div v-for="phase in sortedPhases" :key="phase.idJournee" class="mb-4 border border-header-200 dark:border-header-700 rounded-lg overflow-hidden">
                <!-- Phase header: name on left, consolidation/elimination on right -->
                <div class="px-4 py-2 bg-primary-300 dark:bg-primary-800 border-b border-header-200 dark:border-header-700 flex flex-wrap items-center justify-between gap-3">
                  <span class="font-medium text-sm text-header-900 dark:text-header-50">
                    {{ phase.phase }}
                    <!-- <span v-if="phase.lieu" class="text-header-900 dark:text-header-50">({{ phase.lieu }})</span> -->
                  </span>
                  <!-- Consolidation checkbox (type C only) - on the right -->
                  <!-- data-tour posé sur la 1re phase consolidable seulement : le
                       sélecteur du tutoriel doit rester unique dans la page. -->
                  <label
                    v-if="phase.type === 'C'"
                    :data-tour="phase.idJournee === firstConsolidablePhaseId ? 'phase-consolidation' : undefined"
                    class="flex items-center gap-2 text-sm"
                  >
                    <input
                      :checked="phase.consolidation"
                      type="checkbox"
                      class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600 dark:text-primary-300"
                      :disabled="!canConsolidate"
                      @change="toggleConsolidation(phase)"
                    >
                    <span :class="phase.consolidation ? 'font-medium text-primary-700 dark:text-primary-300' : 'text-header-900 dark:text-header-50'">
                      {{ phase.consolidation ? t('rankings.phases.consolidated') : t('rankings.phases.consolidate') }}
                    </span>
                  </label>
                  <span v-if="phase.type === 'E'" class="text-sm text-header-900 dark:text-header-50 italic">
                    {{ t('rankings.phases.elimination') }}
                  </span>
                </div>

                <!-- Phase type C: classification table -->
                <template v-if="phase.type === 'C'">
                  <!-- Desktop table -->
                  <div class="hidden lg:block overflow-x-auto">
                    <table class="font-ops min-w-full divide-y divide-header-200 dark:divide-header-700 bg-primary-100 dark:bg-primary-900">
                      <thead class="bg-header-50 dark:bg-header-900">
                        <tr class="bg-primary-200 dark:bg-primary-800">
                          <th v-if="canRemovePhaseTeam && !phase.consolidation" class="px-2 py-2">
                            <RightsBadge perm="rankings.removePhaseTeam" />
                          </th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.rank') }}</th>
                          <th class="px-2 py-2 text-left text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.team') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.pts') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.j') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.g') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.n') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.p') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.f') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.plus') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.minus') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.diff') }}</th>
                        </tr>
                      </thead>
                      <tbody class="divide-y divide-header-200 dark:divide-header-700">
                        <tr v-for="pTeam in phase.teams" :key="pTeam.id" class="hover:bg-header-50 dark:hover:bg-header-800">
                          <!-- Delete button (if J=0 and editable) -->
                          <td v-if="canRemovePhaseTeam && !phase.consolidation" class="px-2 py-1.5">
                            <button
                              v-if="pTeam.j === 0"
                              class="p-0.5 text-danger-600 hover:text-danger-600 dark:hover:text-danger-300 rounded"
                              :title="t('common.delete')"
                              @click="showConfirm(t('common.delete'), t('rankings.confirm_delete_phase_team'), () => removePhaseTeam(phase, pTeam))"
                            >
                              <UIcon name="heroicons:trash-solid" class="w-4 h-4" />
                            </button>
                          </td>
                          <!-- Clt -->
                          <td class="px-2 py-1.5 text-center text-sm">
                            <template v-if="editingCell?.id === pTeam.id && editingCell.field === 'Clt' && editingCell.journeeId === phase.idJournee">
                              <input
                                :id="`inline-edit-${pTeam.id}-Clt-${phase.idJournee}`"
                                v-model="editingValue"
                                type="tel"
                                maxlength="3"
                                class="w-10 px-1 py-0.5 border border-primary-400 rounded text-center text-sm focus:ring-2 focus:ring-primary-500"
                                @keydown="handleInlineKeydown"
                                @blur="saveInlineEdit"
                              >
                            </template>
                            <span
                              v-else
                              :class="canEditInline && !phase.consolidation ? 'editable-cell' : ''"
                              @click="canEditInline && !phase.consolidation && startEdit(pTeam.id, 'Clt', pTeam.clt, phase.idJournee)"
                            >
                              {{ pTeam.clt }}
                            </span>
                          </td>
                          <!-- Team -->
                          <td class="px-2 py-1.5 text-sm font-medium text-header-900 dark:text-header-50">{{ pTeam.libelle }}</td>
                          <!-- Pts (editable if not consolidated) -->
                          <td class="px-2 py-1.5 text-center text-sm">
                            <template v-if="editingCell?.id === pTeam.id && editingCell.field === 'Pts' && editingCell.journeeId === phase.idJournee">
                              <input
                                :id="`inline-edit-${pTeam.id}-Pts-${phase.idJournee}`"
                                v-model="editingValue"
                                type="tel"
                                maxlength="5"
                                class="w-12 px-1 py-0.5 border border-primary-400 rounded text-center text-sm focus:ring-2 focus:ring-primary-500"
                                @keydown="handleInlineKeydown"
                                @blur="saveInlineEdit"
                              >
                            </template>
                            <span
                              v-else
                              :class="canEditInline && !phase.consolidation ? 'editable-cell' : ''"
                              @click="canEditInline && !phase.consolidation && startEdit(pTeam.id, 'Pts', displayPts(pTeam.pts), phase.idJournee)"
                            >
                              {{ displayPts(pTeam.pts) }}
                            </span>
                          </td>
                          <!-- J, G, N, P, F (read-only in phases) -->
                          <td class="px-2 py-1.5 text-center text-sm text-header-900 dark:text-header-50">{{ pTeam.j }}</td>
                          <td class="px-2 py-1.5 text-center text-sm text-header-900 dark:text-header-50">{{ pTeam.g }}</td>
                          <td class="px-2 py-1.5 text-center text-sm text-header-900 dark:text-header-50">{{ pTeam.n }}</td>
                          <td class="px-2 py-1.5 text-center text-sm text-header-900 dark:text-header-50">{{ pTeam.p }}</td>
                          <td class="px-2 py-1.5 text-center text-sm text-header-900 dark:text-header-50">{{ pTeam.f }}</td>
                          <!-- Plus (editable if not consolidated) -->
                          <td class="px-2 py-1.5 text-center text-sm">
                            <template v-if="editingCell?.id === pTeam.id && editingCell.field === 'Plus' && editingCell.journeeId === phase.idJournee">
                              <input
                                :id="`inline-edit-${pTeam.id}-Plus-${phase.idJournee}`"
                                v-model="editingValue"
                                type="tel"
                                maxlength="3"
                                class="w-10 px-1 py-0.5 border border-primary-400 rounded text-center text-sm focus:ring-2 focus:ring-primary-500"
                                @keydown="handleInlineKeydown"
                                @blur="saveInlineEdit"
                              >
                            </template>
                            <span
                              v-else
                              :class="canEditInline && !phase.consolidation ? 'editable-cell' : ''"
                              @click="canEditInline && !phase.consolidation && startEdit(pTeam.id, 'Plus', pTeam.plus, phase.idJournee)"
                            >
                              {{ pTeam.plus }}
                            </span>
                          </td>
                          <!-- Moins (editable if not consolidated) -->
                          <td class="px-2 py-1.5 text-center text-sm">
                            <template v-if="editingCell?.id === pTeam.id && editingCell.field === 'Moins' && editingCell.journeeId === phase.idJournee">
                              <input
                                :id="`inline-edit-${pTeam.id}-Moins-${phase.idJournee}`"
                                v-model="editingValue"
                                type="tel"
                                maxlength="3"
                                class="w-10 px-1 py-0.5 border border-primary-400 rounded text-center text-sm focus:ring-2 focus:ring-primary-500"
                                @keydown="handleInlineKeydown"
                                @blur="saveInlineEdit"
                              >
                            </template>
                            <span
                              v-else
                              :class="canEditInline && !phase.consolidation ? 'editable-cell' : ''"
                              @click="canEditInline && !phase.consolidation && startEdit(pTeam.id, 'Moins', pTeam.moins, phase.idJournee)"
                            >
                              {{ pTeam.moins }}
                            </span>
                          </td>
                          <!-- Diff (editable if not consolidated) -->
                          <td class="px-2 py-1.5 text-center text-sm">
                            <template v-if="editingCell?.id === pTeam.id && editingCell.field === 'Diff' && editingCell.journeeId === phase.idJournee">
                              <input
                                :id="`inline-edit-${pTeam.id}-Diff-${phase.idJournee}`"
                                v-model="editingValue"
                                type="tel"
                                maxlength="4"
                                class="w-12 px-1 py-0.5 border border-primary-400 rounded text-center text-sm focus:ring-2 focus:ring-primary-500"
                                @keydown="handleInlineKeydown"
                                @blur="saveInlineEdit"
                              >
                            </template>
                            <span
                              v-else
                              :class="canEditInline && !phase.consolidation ? 'editable-cell' : ''"
                              @click="canEditInline && !phase.consolidation && startEdit(pTeam.id, 'Diff', pTeam.diff, phase.idJournee)"
                            >
                              {{ pTeam.diff }}
                            </span>
                          </td>
                        </tr>
                      </tbody>
                    </table>
                  </div>

                  <!-- Mobile cards for phase type C -->
                  <div class="lg:hidden divide-y divide-header-200 dark:divide-header-700">
                    <div v-for="pTeam in phase.teams" :key="pTeam.id" class="p-3">
                      <div class="font-medium text-header-900 dark:text-header-50 text-sm">{{ pTeam.libelle }}</div>
                      <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-header-900 dark:text-header-50 mt-1">
                        <span>{{ t('rankings.table.rank') }}: {{ pTeam.clt }}</span>
                        <span>{{ t('rankings.table.pts') }}: {{ displayPts(pTeam.pts) }}</span>
                        <span>{{ t('rankings.table.j') }}: {{ pTeam.j }}</span>
                        <span>{{ t('rankings.table.g') }}: {{ pTeam.g }}</span>
                        <span>{{ t('rankings.table.n') }}: {{ pTeam.n }}</span>
                        <span>{{ t('rankings.table.p') }}: {{ pTeam.p }}</span>
                        <span>+{{ pTeam.plus }} / -{{ pTeam.moins }} = {{ pTeam.diff }}</span>
                      </div>
                    </div>
                  </div>
                </template>

                <!-- Phase type E: elimination matches -->
                <template v-if="phase.type === 'E'">
                  <div class="p-3 bg-primary-100 dark:bg-primary-900 space-y-2">
                    <template v-if="phase.matches && phase.matches.length > 0">
                      <div v-for="match in phase.matches" :key="match.id" class="flex items-center gap-1 py-1">
                        <span
                          class="flex-1 text-sm text-right truncate"
                          :class="phaseMatchSideClass(match, computedIncludesUnlocked, true)"
                        >{{ match.equipeA }}</span>
                        <span class="relative flex w-32 shrink-0 items-center justify-center gap-1 text-sm whitespace-nowrap">
                          <template v-if="showPhaseMatchScore(match, computedIncludesUnlocked)">
                            <span :class="phaseMatchScoreClass(match, true)">{{ match.scoreA }}</span>
                            <span class="text-header-900 dark:text-header-50">-</span>
                            <span :class="phaseMatchScoreClass(match, false)">{{ match.scoreB }}</span><span v-if="!match.validated" :title="t('rankings.provisional')" class="absolute right-1 text-warning-600 dark:text-warning-300">*</span>
                          </template>
                          <template v-else><span class="text-header-900 dark:text-header-50">—</span></template>
                        </span>
                        <span
                          class="flex-1 text-sm truncate"
                          :class="phaseMatchSideClass(match, computedIncludesUnlocked, false)"
                        >{{ match.equipeB }}</span>
                      </div>
                    </template>
                    <!-- Fallback: teams without match data -->
                    <template v-else>
                      <div v-for="pTeam in phase.teams" :key="pTeam.id" class="flex items-center gap-2 py-1">
                        <template v-if="pTeam.g > 0">
                          <span class="text-sm font-bold text-success-700 dark:text-success-300 w-20">{{ t('rankings.winner') }}</span>
                          <span class="font-bold text-sm text-header-900 dark:text-header-50">{{ pTeam.libelle }}</span>
                        </template>
                        <template v-else-if="pTeam.p > 0">
                          <span class="text-sm italic text-danger-600 dark:text-danger-300 w-20">{{ t('rankings.loser') }}</span>
                          <span class="italic text-sm text-header-900 dark:text-header-50">{{ pTeam.libelle }}</span>
                        </template>
                        <template v-else>
                          <span class="text-sm text-header-900 dark:text-header-50 w-20">—</span>
                          <span class="text-sm text-header-900 dark:text-header-50">{{ pTeam.libelle }}</span>
                          <button
                            v-if="canRemovePhaseTeam && !phase.consolidation && pTeam.j === 0"
                            class="p-0.5 text-danger-600 hover:text-danger-600 dark:hover:text-danger-300 rounded ml-auto"
                            @click="showConfirm(t('common.delete'), t('rankings.confirm_delete_phase_team'), () => removePhaseTeam(phase, pTeam))"
                          >
                            <UIcon name="heroicons:trash-solid" class="w-4 h-4" />
                          </button>
                        </template>
                      </div>
                    </template>
                  </div>
                </template>
              </div>
            </div>

            </div><!-- /lg:flex -->
          </template>
        </div>
        </div><!-- /computed column -->

        <!-- ═══ RIGHT: PUBLISHED COLUMN ═══ -->
        <div id="published-ranking" class="scroll-mt-20 flex-1 min-w-0 bg-white dark:bg-header-900 rounded-lg shadow">
          <!-- Column header -->
          <div class="px-4 py-3 bg-success-700 rounded-t-lg flex items-center justify-between gap-2">
            <div class="flex items-center gap-2">
              <span class="text-sm font-medium text-white">{{ t('rankings.tabs.published') }}</span>
              <span
                v-if="isRankingDifferent"
                class="flex items-center gap-1 px-2 py-0.5 bg-amber-50 dark:bg-amber-950 border border-amber-200 dark:border-amber-800 rounded text-sm text-amber-800 dark:text-amber-200"
                :title="t('rankings.publish.different')"
              >
                <UIcon name="heroicons:exclamation-triangle" class="w-4 h-4 shrink-0" />
                {{ t('rankings.publish.different_short') }}
              </span>
            </div>
            <a
              href="#computed-ranking"
              class="lg:hidden text-sm text-success-700 hover:text-white flex items-center gap-1"
            >
              <UIcon name="heroicons:arrow-up" class="w-3 h-3" />
              {{ t('rankings.tabs.computed') }}
            </a>
          </div>
          <div class="p-4">
          <!-- Publication info + Toolbar on same line -->
          <div class="mb-4 flex flex-wrap items-center gap-3">
            <!-- LEFT: Publication info -->
            <div class="p-3 bg-header-50 dark:bg-header-900 rounded-lg">
              <template v-if="competitionInfo.datePublication">
                <div class="text-sm text-header-900 dark:text-header-50">
                  <span class="font-medium">{{ t('rankings.publish.date_compute') }}</span> :
                  {{ formatDate(competitionInfo.datePublicationCalcul) }}
                  <span v-if="competitionInfo.modePublicationCalcul" class="ml-2 text-sm text-header-900 dark:text-header-50">
                    — {{ competitionInfo.modePublicationCalcul === 'tous' ? t('rankings.compute.mode_all') : t('rankings.compute.mode_locked') }}
                  </span>
                </div>
                <div class="text-sm text-header-900 dark:text-header-50 mt-1">
                  <span class="font-medium">{{ t('rankings.publish.date_publish') }}</span> :
                  {{ formatDate(competitionInfo.datePublication) }}
                  ({{ t('rankings.compute.by') }} {{ competitionInfo.userNamePublication }})
                </div>
              </template>
              <div v-else class="text-sm text-header-900 dark:text-header-50 italic">
                {{ t('rankings.publish.not_published') }}
              </div>
            </div>

            <div class="flex-1" />

            <!-- RIGHT: Action buttons -->
            <!-- PDF dropdown (public) -->
            <div v-if="pdfUrls" class="relative">
              <button
                class="pdf-dropdown-trigger px-3 py-1.5 border border-header-300 dark:border-header-700 text-header-900 dark:text-header-50 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 transition-colors text-sm flex items-center gap-1"
                @click="togglePdfDropdown($event, 'public')"
              >
                <UIcon name="heroicons:document-text" class="w-4 h-4" />
                {{ t('rankings.pdf.title') }}
                <UIcon name="heroicons:chevron-down" class="w-3 h-3" />
              </button>
            </div>

            <RightsBadge v-if="canUnpublish" perm="rankings.unpublish" />
            <button
              v-if="canUnpublish"
              class="px-3 py-1.5 bg-danger-600 text-white rounded-lg hover:bg-danger-700 transition-colors text-sm disabled:opacity-50 disabled:cursor-not-allowed"
              :disabled="unpublishing"
              @click="showConfirm(t('rankings.publish.title'), t('rankings.confirm_unpublish'), unpublishRanking)"
            >
              <template v-if="unpublishing">{{ t('rankings.publish.unpublishing') }}</template>
              <template v-else>{{ t('rankings.publish.unpublish') }}</template>
            </button>
          </div>

          <!-- Published ranking content -->
          <template v-if="competitionInfo.datePublication && ranking.length > 0">

            <div class="flex flex-col">
            <!-- Published general ranking table -->
            <div class="mb-4 w-full" :class="effectiveType === 'CP' ? 'order-2' : 'order-1'">
              <h3 class="text-sm font-semibold text-header-900 dark:text-header-50 mb-2">{{ t('rankings.pdf.general') }}</h3>

              <!-- Desktop table -->
              <div class="hidden lg:block overflow-x-auto rounded-lg">
                <table class="font-ops min-w-full divide-y divide-header-200 dark:divide-header-700 bg-success-100 dark:bg-success-900">
                  <thead>
                    <tr class="bg-success-200 dark:bg-success-800">
                      <th v-if="canTransfer" class="px-2 py-2 text-left">
                        <input
                          v-model="selectAll"
                          type="checkbox"
                          class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600 dark:text-primary-300"
                          @change="toggleSelectAll()"
                        >
                      </th>
                      <th class="px-2 py-2"/>
                      <th/>
                      <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.rank') }}</th>
                      <th class="px-2 py-2 text-left text-sm font-medium text-header-900 dark:text-header-50 uppercase">
                        {{ effectiveType === 'MULTI' ? structureLabel : t('rankings.table.team') }}
                      </th>
                      <template v-if="effectiveType === 'CHPT'">
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.pts') }}</th>
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.j') }}</th>
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.g') }}</th>
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.n') }}</th>
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.p') }}</th>
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.f') }}</th>
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.plus') }}</th>
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.minus') }}</th>
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.diff') }}</th>
                      </template>
                      <template v-else-if="effectiveType === 'CP'">
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.j') }}</th>
                      </template>
                      <template v-else-if="effectiveType === 'MULTI'">
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.pts') }}</th>
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.j') }}</th>
                      </template>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-header-200 dark:divide-header-700">
                    <tr
                      v-for="(team, idx) in publishedRanking"
                      :key="team.id"
                      class="hover:bg-header-50 dark:hover:bg-header-800"
                      :class="{ 'bg-primary-50 dark:bg-primary-950': isSelected(team.id) }"
                    >
                      <td v-if="canTransfer" class="px-2 py-1.5">
                        <input
                          :checked="isSelected(team.id)"
                          type="checkbox"
                          class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600 dark:text-primary-300 cursor-pointer"
                          @change="toggleSelect(team.id)"
                        >
                      </td>
                      <td class="px-2 py-1.5">
                        <img
                          v-if="getLogoUrl(team)"
                          :src="getLogoUrl(team)!"
                          :alt="team.codeClub"
                          class="w-8 h-8 object-contain"
                          @error="($event.target as HTMLImageElement).style.display = 'none'"
                        >
                      </td>
                      <td class="px-2 py-1.5 text-center text-sm">
                        <div class="flex items-center justify-center gap-1">
                          <span
                            v-if="getQualifiedStatus(idx, ranking.length) === 'qualified'"
                            class="text-success-700 text-sm"
                          >▲</span>
                          <span
                            v-else-if="getQualifiedStatus(idx, ranking.length) === 'eliminated'"
                            class="text-danger-600 dark:text-danger-300 text-sm"
                          >▼</span>
                        </div>
                      </td>
                      <td class="px-2 py-1.5 text-center text-sm">
                        <div class="flex items-center justify-center gap-1">
                          {{ effectiveType === 'CP' ? team.cltNiveauPubli : team.cltPubli }}
                        </div>
                      </td>
                      <td class="px-2 py-1.5 text-sm font-medium text-header-900 dark:text-header-50">{{ team.libelle }}</td>
                      <template v-if="effectiveType === 'CHPT'">
                        <td class="px-2 py-1.5 text-center text-sm">{{ displayPts(team.ptsPubli) }}</td>
                        <td class="px-2 py-1.5 text-center text-sm">{{ team.jPubli }}</td>
                        <td class="px-2 py-1.5 text-center text-sm">{{ team.gPubli }}</td>
                        <td class="px-2 py-1.5 text-center text-sm">{{ team.nPubli }}</td>
                        <td class="px-2 py-1.5 text-center text-sm">{{ team.pPubli }}</td>
                        <td class="px-2 py-1.5 text-center text-sm">{{ team.fPubli }}</td>
                        <td class="px-2 py-1.5 text-center text-sm">{{ team.plusPubli }}</td>
                        <td class="px-2 py-1.5 text-center text-sm">{{ team.moinsPubli }}</td>
                        <td class="px-2 py-1.5 text-center text-sm">{{ team.diffPubli }}</td>
                      </template>
                      <template v-else-if="effectiveType === 'CP'">
                        <td class="px-2 py-1.5 text-center text-sm">{{ team.jPubli }}</td>
                      </template>
                      <template v-else-if="effectiveType === 'MULTI'">
                        <td class="px-2 py-1.5 text-center text-sm">{{ displayPts(team.ptsPubli) }}</td>
                        <td class="px-2 py-1.5 text-center text-sm">{{ team.jPubli }}</td>
                      </template>
                    </tr>
                  </tbody>
                </table>
              </div>

              <!-- Mobile cards (published) -->
              <div class="lg:hidden divide-y divide-header-200 dark:divide-header-700">
                <div
                  v-for="(team, idx) in publishedRanking"
                  :key="team.id"
                  class="p-3"
                  :class="{ 'bg-primary-50 dark:bg-primary-950': isSelected(team.id) }"
                >
                  <div class="flex items-start gap-2">
                    <input
                      v-if="canTransfer"
                      :checked="isSelected(team.id)"
                      type="checkbox"
                      class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600 dark:text-primary-300 mt-0.5 cursor-pointer"
                      @change="toggleSelect(team.id)"
                    >
                    <img
                      v-if="getLogoUrl(team)"
                      :src="getLogoUrl(team)!"
                      :alt="team.codeClub"
                      class="w-8 h-8 object-contain mt-0.5"
                      @error="($event.target as HTMLImageElement).style.display = 'none'"
                    >
                    <span
                      v-if="getQualifiedStatus(idx, ranking.length) === 'qualified'"
                      class="text-success-700 text-sm mt-0.5"
                    >▲</span>
                    <span
                      v-else-if="getQualifiedStatus(idx, ranking.length) === 'eliminated'"
                      class="text-danger-600 dark:text-danger-300 text-sm mt-0.5"
                    >▼</span>
                    <div class="flex-1 min-w-0">
                      <div class="font-medium text-header-900 dark:text-header-50">{{ team.libelle }}</div>
                      <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-header-900 dark:text-header-50 mt-1">
                        <span>{{ t('rankings.table.rank') }}: {{ effectiveType === 'CP' ? team.cltNiveauPubli : team.cltPubli }}</span>
                        <template v-if="effectiveType === 'CHPT'">
                          <span>{{ t('rankings.table.pts') }}: {{ displayPts(team.ptsPubli) }}</span>
                          <span>{{ t('rankings.table.j') }}: {{ team.jPubli }}</span>
                          <span>{{ t('rankings.table.diff') }}: {{ team.diffPubli }}</span>
                        </template>
                        <template v-else-if="effectiveType === 'CP'">
                          <span>{{ t('rankings.table.j') }}: {{ team.jPubli }}</span>
                        </template>
                        <template v-else-if="effectiveType === 'MULTI'">
                          <span>{{ t('rankings.table.pts') }}: {{ displayPts(team.ptsPubli) }}</span>
                          <span>{{ t('rankings.table.j') }}: {{ team.jPubli }}</span>
                        </template>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Assign checked teams (right below the table, no scroll needed after selecting) -->
              <RightsBadge v-if="canTransfer" perm="rankings.transfer" />
              <div v-if="canTransfer" class="mt-2 flex justify-end">
                <button
                  class="px-3 py-1.5 bg-orange-600 text-white rounded-lg hover:bg-orange-700 transition-colors text-sm flex items-center gap-1 disabled:opacity-50 disabled:cursor-not-allowed"
                  :disabled="selectedIds.length === 0"
                  :title="selectedIds.length === 0 ? t('rankings.transfer.nothing_selected') : undefined"
                  @click="transferModalOpen = true"
                >
                  <UIcon name="heroicons:arrow-right-circle" class="w-4 h-4" />
                  {{ t('rankings.transfer.button') }} ({{ selectedIds.length }})
                </button>
              </div>
            </div>

            <!-- Published phases (CP only, read-only, sorted by niveau ASC) -->
            <div v-if="effectiveType === 'CP' && sortedPhases.length > 0" class="mb-4 w-full order-1">
              <h3 class="text-sm font-semibold text-header-900 dark:text-header-50 mb-2">{{ t('rankings.phases.title') }}</h3>

              <div v-for="phase in sortedPhases" :key="phase.idJournee" class="mb-4 border border-header-200 dark:border-header-700 rounded-lg overflow-hidden">
                <div class="px-4 py-2 bg-success-300 dark:bg-success-800 border-b border-header-200 dark:border-header-700 flex items-center justify-between gap-3">
                  <span class="font-medium text-sm text-header-900 dark:text-header-50">
                    {{ phase.phase }}
                    <!-- <span v-if="phase.lieu" class="text-header-900 dark:text-header-50">({{ phase.lieu }})</span> -->
                  </span>
                  <span v-if="phase.type === 'E'" class="text-sm text-header-900 dark:text-header-50 italic">{{ t('rankings.phases.elimination') }}</span>
                </div>

                <!-- Phase type C (published, read-only) -->
                <template v-if="phase.type === 'C'">
                  <div class="hidden lg:block overflow-x-auto">
                    <table class="font-ops min-w-full divide-y divide-header-200 dark:divide-header-700 bg-success-100 dark:bg-success-900">
                      <thead class="bg-header-50 dark:bg-header-900">
                        <tr class="bg-success-200 dark:bg-success-800">
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.rank') }}</th>
                          <th class="px-2 py-2 text-left text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.team') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.pts') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.j') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.g') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.n') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.p') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.f') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.plus') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.minus') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.diff') }}</th>
                        </tr>
                      </thead>
                      <tbody class="divide-y divide-header-200 dark:divide-header-700">
                        <tr v-for="pTeam in publishedPhaseTeams(phase.teams)" :key="pTeam.id" class="hover:bg-header-50 dark:hover:bg-header-800">
                          <td class="px-2 py-1.5 text-center text-sm">{{ pTeam.cltPubli }}</td>
                          <td class="px-2 py-1.5 text-sm font-medium text-header-900 dark:text-header-50">{{ pTeam.libelle }}</td>
                          <td class="px-2 py-1.5 text-center text-sm">{{ displayPts(pTeam.ptsPubli) }}</td>
                          <td class="px-2 py-1.5 text-center text-sm">{{ pTeam.jPubli }}</td>
                          <td class="px-2 py-1.5 text-center text-sm">{{ pTeam.gPubli }}</td>
                          <td class="px-2 py-1.5 text-center text-sm">{{ pTeam.nPubli }}</td>
                          <td class="px-2 py-1.5 text-center text-sm">{{ pTeam.pPubli }}</td>
                          <td class="px-2 py-1.5 text-center text-sm">{{ pTeam.fPubli }}</td>
                          <td class="px-2 py-1.5 text-center text-sm">{{ pTeam.plusPubli }}</td>
                          <td class="px-2 py-1.5 text-center text-sm">{{ pTeam.moinsPubli }}</td>
                          <td class="px-2 py-1.5 text-center text-sm">{{ pTeam.diffPubli }}</td>
                        </tr>
                      </tbody>
                    </table>
                  </div>

                  <!-- Mobile cards -->
                  <div class="lg:hidden divide-y divide-header-200 dark:divide-header-700">
                    <div v-for="pTeam in publishedPhaseTeams(phase.teams)" :key="pTeam.id" class="p-3">
                      <div class="font-medium text-header-900 dark:text-header-50 text-sm">{{ pTeam.libelle }}</div>
                      <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-header-900 dark:text-header-50 mt-1">
                        <span>{{ t('rankings.table.rank') }}: {{ pTeam.cltPubli }}</span>
                        <span>{{ t('rankings.table.pts') }}: {{ displayPts(pTeam.ptsPubli) }}</span>
                        <span>{{ t('rankings.table.j') }}: {{ pTeam.jPubli }}</span>
                        <span>+{{ pTeam.plusPubli }} / -{{ pTeam.moinsPubli }} = {{ pTeam.diffPubli }}</span>
                      </div>
                    </div>
                  </div>
                </template>

                <!-- Phase type E (published, read-only) -->
                <template v-if="phase.type === 'E'">
                  <div class="p-3 space-y-2">
                    <template v-if="phase.matches && phase.matches.length > 0">
                      <div v-for="match in phase.matches" :key="match.id" class="flex items-center gap-1 py-1">
                        <span
                          class="flex-1 text-sm text-right truncate"
                          :class="phaseMatchSideClass(match, publishedIncludesUnlocked, true)"
                        >{{ match.equipeA }}</span>
                        <span class="relative flex w-32 shrink-0 items-center justify-center gap-1 text-sm whitespace-nowrap">
                          <template v-if="showPhaseMatchScore(match, publishedIncludesUnlocked)">
                            <span :class="phaseMatchScoreClass(match, true)">{{ match.scoreA }}</span>
                            <span class="text-header-900 dark:text-header-50">-</span>
                            <span :class="phaseMatchScoreClass(match, false)">{{ match.scoreB }}</span><span v-if="!match.validated" :title="t('rankings.provisional')" class="absolute right-1 text-warning-600 dark:text-warning-300">*</span>
                          </template>
                          <template v-else><span class="text-header-900 dark:text-header-50">—</span></template>
                        </span>
                        <span
                          class="flex-1 text-sm truncate"
                          :class="phaseMatchSideClass(match, publishedIncludesUnlocked, false)"
                        >{{ match.equipeB }}</span>
                      </div>
                    </template>
                    <template v-else>
                      <div v-for="pTeam in publishedPhaseTeams(phase.teams)" :key="pTeam.id" class="flex items-center gap-2 py-1">
                        <template v-if="pTeam.gPubli > 0">
                          <span class="text-sm font-bold text-success-700 dark:text-success-300 w-20">{{ t('rankings.winner') }}</span>
                          <span class="font-bold text-sm text-header-900 dark:text-header-50">{{ pTeam.libelle }}</span>
                        </template>
                        <template v-else-if="pTeam.pPubli > 0">
                          <span class="text-sm italic text-danger-600 dark:text-danger-300 w-20">{{ t('rankings.loser') }}</span>
                          <span class="italic text-sm text-header-900 dark:text-header-50">{{ pTeam.libelle }}</span>
                        </template>
                        <template v-else>
                          <span class="text-sm text-header-900 dark:text-header-50 w-20">—</span>
                          <span class="text-sm text-header-900 dark:text-header-50">{{ pTeam.libelle }}</span>
                        </template>
                      </div>
                    </template>
                  </div>
                </template>
              </div>
            </div>

            </div><!-- /lg:flex -->
          </template>

          <!-- No published ranking -->
          <div v-else-if="!competitionInfo?.datePublication" class="p-8 text-center text-header-900 dark:text-header-50">
            {{ t('rankings.publish.not_published') }}
          </div>
        </div>
        </div><!-- /published column -->
      </div><!-- /two-column layout -->

      <!-- Single published view for non-admin users -->
      <div v-else class="mb-4 bg-white dark:bg-header-900 rounded-lg shadow">
        <div class="px-4 py-3 bg-success-700 rounded-t-lg">
          <span class="text-sm font-medium text-white">{{ t('rankings.tabs.published') }}</span>
        </div>
        <div class="p-4">
          <template v-if="competitionInfo.datePublication && ranking.length > 0">
            <div class="lg:flex lg:gap-4 lg:items-start">
              <div class="mb-4" :class="effectiveType === 'CP' && sortedPhases.length > 0 ? 'lg:flex-1 lg:min-w-0' : 'w-full'">
                <div class="hidden lg:block overflow-x-auto rounded-lg">
                  <table class="font-ops min-w-full divide-y divide-header-200 dark:divide-header-700 bg-success-100 dark:bg-success-900">
                    <thead>
                      <tr class="bg-success-200 dark:bg-success-800">
                        <th class="px-2 py-2"/>
                        <th/>
                        <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.rank') }}</th>
                        <th class="px-2 py-2 text-left text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.team') }}</th>
                        <template v-if="effectiveType === 'CHPT'">
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.pts') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.j') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.g') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.n') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.p') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.f') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.plus') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.minus') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.diff') }}</th>
                        </template>
                        <template v-else-if="effectiveType === 'CP'">
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.j') }}</th>
                        </template>
                        <template v-else-if="effectiveType === 'MULTI'">
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.pts') }}</th>
                          <th class="px-2 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">{{ t('rankings.table.j') }}</th>
                        </template>
                      </tr>
                    </thead>
                    <tbody class="divide-y divide-header-200 dark:divide-header-700">
                      <tr v-for="(team, idx) in ranking" :key="team.id" class="hover:bg-header-50 dark:hover:bg-header-800">
                        <td class="px-2 py-1.5">
                          <img v-if="getLogoUrl(team)" :src="getLogoUrl(team)!" :alt="team.codeClub" class="w-8 h-8 object-contain" @error="($event.target as HTMLImageElement).style.display = 'none'">
                        </td>
                        <td class="px-2 py-1.5 text-center text-sm">
                          <span v-if="getQualifiedStatus(idx, ranking.length) === 'qualified'" class="text-success-700 text-sm">▲</span>
                          <span v-else-if="getQualifiedStatus(idx, ranking.length) === 'eliminated'" class="text-danger-600 dark:text-danger-300 text-sm">▼</span>
                        </td>
                        <td class="px-2 py-1.5 text-center text-sm">{{ effectiveType === 'CP' ? team.cltNiveauPubli : team.cltPubli }}</td>
                        <td class="px-2 py-1.5 text-sm font-medium text-header-900 dark:text-header-50">{{ team.libelle }}</td>
                        <template v-if="effectiveType === 'CHPT'">
                          <td class="px-2 py-1.5 text-center text-sm">{{ displayPts(team.ptsPubli) }}</td>
                          <td class="px-2 py-1.5 text-center text-sm">{{ team.jPubli }}</td>
                          <td class="px-2 py-1.5 text-center text-sm">{{ team.gPubli }}</td>
                          <td class="px-2 py-1.5 text-center text-sm">{{ team.nPubli }}</td>
                          <td class="px-2 py-1.5 text-center text-sm">{{ team.pPubli }}</td>
                          <td class="px-2 py-1.5 text-center text-sm">{{ team.fPubli }}</td>
                          <td class="px-2 py-1.5 text-center text-sm">{{ team.plusPubli }}</td>
                          <td class="px-2 py-1.5 text-center text-sm">{{ team.moinsPubli }}</td>
                          <td class="px-2 py-1.5 text-center text-sm">{{ team.diffPubli }}</td>
                        </template>
                        <template v-else-if="effectiveType === 'CP'">
                          <td class="px-2 py-1.5 text-center text-sm">{{ team.jPubli }}</td>
                        </template>
                        <template v-else-if="effectiveType === 'MULTI'">
                          <td class="px-2 py-1.5 text-center text-sm">{{ displayPts(team.ptsPubli) }}</td>
                          <td class="px-2 py-1.5 text-center text-sm">{{ team.jPubli }}</td>
                        </template>
                      </tr>
                    </tbody>
                  </table>
                </div>
                <div class="lg:hidden divide-y divide-header-200 dark:divide-header-700">
                  <div v-for="(team, idx) in ranking" :key="team.id" class="p-3">
                    <div class="flex items-start gap-2">
                      <img v-if="getLogoUrl(team)" :src="getLogoUrl(team)!" :alt="team.codeClub" class="w-8 h-8 object-contain mt-0.5" @error="($event.target as HTMLImageElement).style.display = 'none'">
                      <span v-if="getQualifiedStatus(idx, ranking.length) === 'qualified'" class="text-success-700 text-sm mt-0.5">▲</span>
                      <span v-else-if="getQualifiedStatus(idx, ranking.length) === 'eliminated'" class="text-danger-600 dark:text-danger-300 text-sm mt-0.5">▼</span>
                      <div class="flex-1 min-w-0">
                        <div class="font-medium text-header-900 dark:text-header-50">{{ team.libelle }}</div>
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-header-900 dark:text-header-50 mt-1">
                          <span>{{ t('rankings.table.rank') }}: {{ effectiveType === 'CP' ? team.cltNiveauPubli : team.cltPubli }}</span>
                          <template v-if="effectiveType === 'CHPT'">
                            <span>{{ t('rankings.table.pts') }}: {{ displayPts(team.ptsPubli) }}</span>
                            <span>{{ t('rankings.table.j') }}: {{ team.jPubli }}</span>
                            <span>{{ t('rankings.table.diff') }}: {{ team.diffPubli }}</span>
                          </template>
                          <template v-else-if="effectiveType === 'CP'">
                            <span>{{ t('rankings.table.j') }}: {{ team.jPubli }}</span>
                          </template>
                          <template v-else-if="effectiveType === 'MULTI'">
                            <span>{{ t('rankings.table.pts') }}: {{ displayPts(team.ptsPubli) }}</span>
                            <span>{{ t('rankings.table.j') }}: {{ team.jPubli }}</span>
                          </template>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </template>
          <div v-else-if="!competitionInfo?.datePublication" class="p-8 text-center text-header-900 dark:text-header-50">
            {{ t('rankings.publish.not_published') }}
          </div>
        </div>
      </div>

    </template>

    <!-- Transfer modal -->
    <AdminModal
      :open="transferModalOpen"
      :title="t('rankings.transfer.title')"
      max-width="lg"
      @close="transferModalOpen = false"
    >
      <div class="space-y-4">
        <p class="text-sm text-header-900 dark:text-header-50">
          {{ t('rankings.transfer.button') }} : <strong>{{ selectedIds.length }}</strong> {{ selectedIds.length > 1 ? 'équipes' : 'équipe' }}
        </p>

        <!-- Season selector -->
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('rankings.transfer.target_season') }}</label>
          <select
            v-model="transferSeason"
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg text-sm bg-white dark:bg-header-900 text-header-900 dark:text-header-50 focus:ring-2 focus:ring-primary-500"
          >
            <option value="">—</option>
            <option v-for="s in workContext.seasons" :key="s.code" :value="s.code">
              {{ s.code }}
            </option>
          </select>
        </div>

        <!-- Competition selector -->
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('rankings.transfer.target_competition') }}</label>
          <select
            v-model="transferCompetition"
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg text-sm bg-white dark:bg-header-900 text-header-900 dark:text-header-50 focus:ring-2 focus:ring-primary-500"
            :disabled="!transferSeason || transferCompetitionsLoading"
          >
            <option value="">—</option>
            <option v-for="c in transferCompetitions" :key="c.code" :value="c.code">
              {{ c.code }} - {{ c.libelle }}
            </option>
          </select>
        </div>

        <!-- Include presence sheets -->
        <label class="flex items-center gap-2 cursor-pointer">
          <input v-model="transferIncludePlayers" type="checkbox" class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600" >
          <span class="text-sm text-header-900 dark:text-header-50">{{ t('rankings.transfer.include_players') }}</span>
        </label>
      </div>

      <template #footer>
        <button
          class="px-4 py-2 text-header-900 dark:text-header-50 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 hover:bg-header-200 dark:hover:bg-header-700 rounded-lg transition-colors text-sm"
          @click="transferModalOpen = false"
        >
          {{ t('common.cancel') }}
        </button>
        <button
          class="px-4 py-2 bg-orange-600 text-white rounded-lg hover:bg-orange-700 transition-colors text-sm disabled:opacity-50 disabled:cursor-not-allowed"
          :disabled="transferring || !transferSeason || !transferCompetition"
          @click="showConfirm(
            t('rankings.transfer.title'),
            t('rankings.transfer.confirm', { count: selectedIds.length, competition: transferCompetition, season: transferSeason }),
            () => { transferModalOpen = false; doTransfer() }
          )"
        >
          <template v-if="transferring">{{ t('rankings.transfer.transferring') }}</template>
          <template v-else>{{ t('rankings.transfer.button') }}</template>
        </button>
      </template>
    </AdminModal>

    <!-- Confirm modal -->
    <AdminConfirmModal
      :open="confirmModal.open"
      :title="confirmModal.title"
      :message="confirmModal.message"
      :danger="false"
      variant="info"
      @close="confirmModal.open = false"
      @confirm="executeConfirm"
    />

    <!-- PDF dropdown (teleported) -->
    <Teleport to="body">
      <div
        v-if="pdfDropdownOpen && pdfUrls"
        class="pdf-dropdown-menu z-9999 bg-white dark:bg-header-900 rounded-lg shadow-lg border border-header-200 dark:border-header-700 py-1 min-w-50"
        :style="pdfDropdownStyle"
      >
        <div class="px-4 py-1.5 text-sm text-header-900 dark:text-header-50 font-medium select-none">
          {{ pdfDropdownMode === 'admin' ? t('rankings.pdf.computed_label') : t('rankings.pdf.published_label') }}
        </div>
        <a
          v-if="pdfDropdownMode === 'admin' ? pdfUrls.general?.admin : pdfUrls.general?.public"
          :href="pdfDropdownMode === 'admin' ? pdfUrls.general!.admin : pdfUrls.general!.public"
          target="_blank"
          class="flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
          @click="pdfDropdownOpen = false"
        >
          <UIcon name="heroicons:document-text" class="w-4 h-4 text-header-900 dark:text-header-50" />
          {{ pdfDropdownMode === 'admin' ? t('rankings.pdf.provisional') : t('rankings.pdf.general') }}
        </a>
        <a
          v-if="pdfDropdownMode === 'admin' ? pdfUrls.progress?.admin : pdfUrls.progress?.public"
          :href="pdfDropdownMode === 'admin' ? pdfUrls.progress!.admin : pdfUrls.progress!.public"
          target="_blank"
          class="flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
          @click="pdfDropdownOpen = false"
        >
          <UIcon name="heroicons:document-text" class="w-4 h-4 text-header-900 dark:text-header-50" />
          {{ t('rankings.pdf.progress') }}
        </a>
        <a
          v-if="pdfDropdownMode === 'admin' ? pdfUrls.detail?.admin : pdfUrls.detail?.public"
          :href="pdfDropdownMode === 'admin' ? pdfUrls.detail!.admin : pdfUrls.detail!.public"
          target="_blank"
          class="flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
          @click="pdfDropdownOpen = false"
        >
          <UIcon name="heroicons:document-text" class="w-4 h-4 text-header-900 dark:text-header-50" />
          {{ t('rankings.pdf.detail') }}
        </a>
        <a
          v-if="pdfDropdownMode === 'admin' ? pdfUrls.matches?.admin : pdfUrls.matches?.public"
          :href="pdfDropdownMode === 'admin' ? pdfUrls.matches!.admin : pdfUrls.matches!.public"
          target="_blank"
          class="flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
          @click="pdfDropdownOpen = false"
        >
          <UIcon name="heroicons:document-text" class="w-4 h-4 text-header-900 dark:text-header-50" />
          {{ t('rankings.pdf.matches') }}
        </a>
      </div>
    </Teleport>

    <!-- "Égalités" dropdown (teleported) — only shown when there are tied groups -->
    <Teleport to="body">
      <div
        v-if="tiesDropdownOpen"
        class="ties-dropdown-menu z-9999 bg-white dark:bg-header-900 rounded-lg shadow-lg border border-header-200 dark:border-header-700 py-1 min-w-50"
        :style="tiesDropdownStyle"
      >
        <button
          type="button"
          class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800 disabled:opacity-50 disabled:cursor-not-allowed text-left"
          :disabled="justificationLoading"
          :title="t('rankings.justification.tooltip')"
          @click="tiesDropdownOpen = false; openJustificationPdf()"
        >
          <UIcon name="heroicons:document-text" class="w-4 h-4 text-header-900 dark:text-header-50" />
          {{ justificationLoading ? t('rankings.justification.loading') : t('rankings.justification.button') }}
        </button>
      </div>
    </Teleport>
  </div>
</template>
