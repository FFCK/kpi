<script setup lang="ts">
import type { ScopeModalTarget } from '~/utils/designations'
import type {
  CompetitionTeam,
  CompetitionTeamInfo,
  CompetitionTeamsResponse,
  HistoricalTeam,
  TeamComposition,
  TeamAddFormData,
  TeamColorsFormData,
  DuplicateFormData,
  RegionalCommittee,
  DepartmentalCommittee,
  Club,
  RankingSourceCompetition,
  RankingSourceResponse
} from '~/types/teams'
import type { IneligibleSummary } from '~/types/presence'
import { canManageScrutineering, isScrutineerProfile } from '~/utils/scrutineering'
import { canGetAdminPdf } from '~/utils/pdf'

definePageMeta({
  layout: 'admin',
  middleware: 'auth'
})

const { t } = useI18n()
const route = useRoute()
const pdf = usePdf()
const api = useApi()
const authStore = useAuthStore()
const workContext = useWorkContextStore()
// Responsable de l'équipe (FEATURE_DESIGNATIONS.md D8, ticket 08) : profils 1 et 2
const designationsTarget = ref<ScopeModalTarget | null>(null)
const openDesignations = (team: { id: number, libelle: string }) => {
  designationsTarget.value = { season: workContext.season, scopeType: 'EQUIPE', scopeId: team.id, label: team.libelle }
}
const config = useRuntimeConfig()
const toast = useToast()
const { notifyIneligible } = useEligibilityMessages()
const imageVersionStore = useImageVersionStore()

// State
const loading = ref(false)
const teams = ref<CompetitionTeam[]>([])
const total = ref(0)
const competitionInfo = ref<CompetitionTeamInfo | null>(null)

// Selection state
const selectedIds = ref<number[]>([])
const selectAll = ref(false)

// Inline editing state
const editingCell = ref<{ id: number; field: 'poule' | 'tirage' } | null>(null)
const editingValue = ref('')
const editingOriginalValue = ref('')

// Bulk actions dropdown state
const bulkActionsOpen = ref(false)
const bulkActionsRef = ref<HTMLDivElement | null>(null)

// Presence sheet dropdown state
const openDropdownId = ref<number | null>(null)
const dropdownStyle = ref<{ top: string; left: string }>({ top: '0px', left: '0px' })

const togglePresenceDropdown = (teamId: number, event: MouseEvent) => {
  if (openDropdownId.value === teamId) {
    openDropdownId.value = null
    return
  }
  const btn = event.currentTarget as HTMLElement
  const rect = btn.getBoundingClientRect()
  const dropdownHeight = 160
  const spaceBelow = window.innerHeight - rect.bottom
  const openAbove = spaceBelow < dropdownHeight + 8
  dropdownStyle.value = {
    top: openAbove ? `${rect.top - dropdownHeight - 4}px` : `${rect.bottom + 4}px`,
    left: `${Math.min(rect.left, window.innerWidth - 200)}px`,
  }
  openDropdownId.value = teamId
}

const closePresenceDropdown = () => {
  openDropdownId.value = null
}

// Global PDF dropdown state (competition-level PDFs)
const globalPdfOpen = ref(false)
const globalPdfStyle = ref<{ top: string; left: string }>({ top: '0px', left: '0px' })

const toggleGlobalPdf = (event: MouseEvent) => {
  if (globalPdfOpen.value) { globalPdfOpen.value = false; return }
  const btn = event.currentTarget as HTMLElement
  const rect = btn.getBoundingClientRect()
  const dropdownHeight = 260
  const spaceBelow = window.innerHeight - rect.bottom
  const openAbove = spaceBelow < dropdownHeight + 8
  globalPdfStyle.value = {
    top: openAbove ? `${rect.top - dropdownHeight - 4}px` : `${rect.bottom + 4}px`,
    left: `${Math.min(rect.left, window.innerWidth - 220)}px`,
  }
  globalPdfOpen.value = true
}

const handleClickOutsideDropdown = (e: MouseEvent) => {
  const target = e.target as HTMLElement
  if (openDropdownId.value !== null) {
    if (!target.closest('.presence-dropdown-trigger') && !target.closest('.presence-dropdown-menu')) {
      closePresenceDropdown()
    }
  }
  if (globalPdfOpen.value) {
    if (!target.closest('.global-pdf-trigger') && !target.closest('.global-pdf-menu')) {
      globalPdfOpen.value = false
    }
  }
  if (bulkActionsOpen.value && bulkActionsRef.value && !bulkActionsRef.value.contains(target)) {
    bulkActionsOpen.value = false
  }
}
onMounted(() => document.addEventListener('click', handleClickOutsideDropdown))
onUnmounted(() => document.removeEventListener('click', handleClickOutsideDropdown))

// Add modal state
const addModalOpen = ref(false)
const addFormTab = ref<'manual' | 'history' | 'ranking'>('history')
const addFormData = ref<TeamAddFormData>(getDefaultAddFormData())
const addFormError = ref('')
const addFormSaving = ref(false)

// Club search for manual add
const clubSearchQuery = ref('')
const clubSearchResults = ref<Club[]>([])
const clubSearchLoading = ref(false)
let clubSearchTimeout: ReturnType<typeof setTimeout> | null = null

// Club filters (CR/CD cascade)
const regionalCommittees = ref<RegionalCommittee[]>([])
const departmentalCommittees = ref<DepartmentalCommittee[]>([])
const filteredClubs = ref<Club[]>([])
const selectedCR = ref('')
const selectedCD = ref('')

// Historical team search
const historySearchQuery = ref('')
const historySearchResults = ref<HistoricalTeam[]>([])
const historySearchLoading = ref(false)
let historySearchTimeout: ReturnType<typeof setTimeout> | null = null

// Previous ranking tab
const rankingSeason = ref('')
const rankingCompetitions = ref<RankingSourceCompetition[]>([])
const rankingCompetition = ref('')
const rankingData = ref<RankingSourceResponse | null>(null)
const rankingLoading = ref(false)
const rankingSelectedNumbers = ref<number[]>([])
const rankingCopyComposition = ref(false)

// Composition copy state
const showCopyComposition = ref(false)
const compositions = ref<TeamComposition[]>([])
const compositionsLoading = ref(false)

// Edit colors modal state
const editModalOpen = ref(false)
const editingTeam = ref<CompetitionTeam | null>(null)
const colorsFormData = ref<TeamColorsFormData>(getDefaultColorsFormData())
const colorsFormSaving = ref(false)

// Debounced logo preview in edit modal
const logoPreviewPath = ref('')
let logoPreviewTimer: ReturnType<typeof setTimeout> | null = null
watch(() => colorsFormData.value.logo, (val) => {
  if (logoPreviewTimer) clearTimeout(logoPreviewTimer)
  logoPreviewTimer = setTimeout(() => { logoPreviewPath.value = val || '' }, 400)
})

const logoPreviewUrl = computed(() => {
  const path = logoPreviewPath.value.trim()
  if (!path) return null
  const isNation = editingTeam.value?.codeClub && editingTeam.value.codeClub.length !== 4
  const v = isNation ? imageVersionStore.get('logo_nation') : imageVersionStore.get('logo_club')
  if (path.includes('/')) return `${legacyBase.value}/img/${path}?v=${v}`
  if (isNation) return `${legacyBase.value}/img/Nations/${path}?v=${v}`
  return `${legacyBase.value}/img/KIP/logo/${path}?v=${v}`
})

// Duplicate modal state
const duplicateModalOpen = ref(false)
const duplicateFormData = ref<DuplicateFormData>(getDefaultDuplicateFormData())
const duplicateFormSaving = ref(false)

// Delete modal state
const deleteModalOpen = ref(false)
const teamToDelete = ref<CompetitionTeam | null>(null)
const bulkDeleteModalOpen = ref(false)
const isDeleting = ref(false)

// Confirm modals for special operations
const initStartersModalOpen = ref(false)
const updateLogosModalOpen = ref(false)
const specialOpLoading = ref(false)

// Permission checks

// A competition is read-only when locked or ended (statut END). Ending a
// competition also sets the lock, so the teams can no longer be modified.
const isReadOnly = computed(() => !!competitionInfo.value?.verrou || competitionInfo.value?.statut === 'END')
const canEditInline = computed(() => authStore.can('teams.edit') && !isReadOnly.value)
const canManageSpecialOps = computed(() => authStore.can('teams.specialOps') && !isReadOnly.value)
const canAddDelete = computed(() => authStore.can('teams.addDelete') && !isReadOnly.value)
const canEditProperties = computed(() => authStore.can('teams.properties') && !isReadOnly.value)
// Profiles 1–2 and 10 (PAGE_SCRUTINEERING.md § 1.1); the profile 10 only reads the teams (no club, no competition PDF)
const canScrutineer = computed(() => canManageScrutineering(authStore.profile))
// PDF links shown to the profiles api2 allows (PDF_GOTENBERG.md § 7, I1, I2)
const canPrintVisa = computed(() => canGetAdminPdf(authStore.profile, 'presence', 'visa'))
const canPrintControl = computed(() => canGetAdminPdf(authStore.profile, 'scrutineering-control'))
const isScrutineer = computed(() => isScrutineerProfile(authStore.profile))
const showPoolDrawColumns = computed(() => authStore.can('teams.poolDraw') || competitionInfo.value?.statut !== 'ATT')

// Computed: teams grouped by pool
const teamsByPool = computed(() => {
  const groups: Record<string, CompetitionTeam[]> = {}
  for (const team of teams.value) {
    const pool = team.poule || ''
    if (!groups[pool]) {
      groups[pool] = []
    }
    groups[pool].push(team)
  }
  // Sort pools: named pools first (A, B, C...), then empty pool last
  const sortedKeys = Object.keys(groups).sort((a, b) => {
    if (a === '' && b !== '') return 1
    if (a !== '' && b === '') return -1
    return a.localeCompare(b)
  })
  return sortedKeys.map(key => ({
    pool: key,
    label: key ? t('teams_page.pool_header', { letter: key }) : t('teams_page.no_pool'),
    teams: groups[key]
  }))
})

// Computed: competition options for duplicate source
const duplicateSourceOptions = computed(() => {
  if (!workContext.contextCompetitions) return []
  return workContext.contextCompetitions.filter(c => c.code !== workContext.pageCompetitionCode)
})

// Legacy base URL for PDF links
const legacyBase = computed(() => config.public.legacyBaseUrl)

// Default form data factories
function getDefaultAddFormData(): TeamAddFormData {
  return {
    mode: 'history',
    libelle: '',
    codeClub: '',
    teamNumbers: [],
    poule: '',
    tirage: 0,
    copyComposition: null
  }
}

function getDefaultColorsFormData(): TeamColorsFormData {
  return {
    logo: '',
    color1: '#000000',
    color2: '#FFFFFF',
    colortext: '#FFFFFF',
    propagateNext: false,
    propagatePrevious: false,
    propagateClub: false
  }
}

function getDefaultDuplicateFormData(): DuplicateFormData {
  return {
    sourceCompetition: '',
    sourceSeason: workContext.season || '',
    mode: 'append',
    copyPlayers: false
  }
}

// Load teams for selected competition
const loadTeams = async () => {
  if (!workContext.initialized || !workContext.season || !workContext.pageCompetitionCode) return

  loading.value = true
  try {
    const response = await api.get<CompetitionTeamsResponse>('/admin/competition-teams', {
      season: workContext.season,
      competition: workContext.pageCompetitionCode
    })
    teams.value = response.teams
    competitionInfo.value = response.competition
    total.value = response.total
    selectedIds.value = []
    selectAll.value = false
  } catch (error: unknown) {
    const message = (error as { message?: string })?.message || t('teams_page.error_load')
    toast.add({ title: t('common.error'), description: message, color: 'error', duration: 3000 })
  } finally {
    loading.value = false
  }
}

// Watch page competition changes (triggered by CompetitionSingleSelect component)
watch(
  () => workContext.pageCompetitionCode,
  (code) => {
    if (code) {
      loadTeams()
    }
    else {
      teams.value = []
      competitionInfo.value = null
      total.value = 0
    }
  },
)

// Competition change handler from selector component
function onCompetitionChange() {
  // Watch above handles the reload
}

// Load on mount
onMounted(async () => {
  await workContext.initContext()
  // Deep link (Competitions tab): ?competition=CODE selects that competition
  const linked = route.query.competition
  if (typeof linked === 'string' && linked && linked !== workContext.pageCompetitionCode) {
    // The pageCompetitionCode watcher loads the teams
    workContext.setPageCompetition(linked)
    return
  }
  // Load teams if competition is already selected
  if (workContext.pageCompetitionCode) {
    await loadTeams()
  }
})

onActivated(async () => {
  if (workContext.pageCompetitionCode) {
    await loadTeams()
  }
})

// Selection handlers
const toggleSelectAll = () => {
  if (selectAll.value) {
    selectedIds.value = teams.value.map(t => t.id)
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
  selectAll.value = selectedIds.value.length === teams.value.length
}

// Inline editing
const startEdit = (team: CompetitionTeam, field: 'poule' | 'tirage') => {
  if (!canEditInline.value) return
  editingCell.value = { id: team.id, field }
  const val = field === 'poule' ? team.poule : String(team.tirage)
  editingValue.value = val
  editingOriginalValue.value = val
  nextTick(() => {
    const desktopEl = document.getElementById(`inline-edit-${team.id}-${field}`)
    const mobileEl = document.getElementById(`mobile-edit-${team.id}-${field}`)
    // Focus the visible one (desktop is inside hidden lg:block, mobile is inside lg:hidden)
    const el = mobileEl && mobileEl.offsetParent !== null ? mobileEl : desktopEl
    if (el) {
      el.focus()
      if (el instanceof HTMLInputElement) {
        el.select()
      }
    }
  })
}

const saveInlineEdit = async () => {
  if (!editingCell.value) return

  const { id, field } = editingCell.value
  const team = teams.value.find(t => t.id === id)
  if (!team) return

  const poule = field === 'poule' ? editingValue.value.toUpperCase().trim() : team.poule
  const tirage = field === 'tirage' ? parseInt(editingValue.value) || 0 : team.tirage

  // Close editing
  editingCell.value = null

  // Only PATCH if value actually changed
  const newVal = field === 'poule' ? poule : String(tirage)
  if (newVal === editingOriginalValue.value) return

  try {
    await api.patch(`/admin/competition-teams/${id}/pool-draw`, { poule, tirage })
    team.poule = poule
    team.tirage = tirage
    toast.add({ title: t('common.success'), description: t('teams_page.success_updated'), color: 'success', duration: 2000 })
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message || t('teams_page.error_save'), color: 'error', duration: 3000 })
  }
}

const cancelInlineEdit = () => {
  editingCell.value = null
}

const handleInlineKeydown = (e: KeyboardEvent) => {
  if (e.key === 'Enter') {
    saveInlineEdit()
  } else if (e.key === 'Escape') {
    cancelInlineEdit()
  }
}

// Focus helpers for search inputs
const focusHistorySearch = () => {
  nextTick(() => {
    const el = document.getElementById('history-search-input')
    if (el) el.focus()
  })
}

const focusManualLibelle = () => {
  nextTick(() => {
    const el = document.getElementById('manual-libelle-input')
    if (el) el.focus()
  })
}

// Add modal
const openAddModal = () => {
  addFormData.value = getDefaultAddFormData()
  addFormError.value = ''
  addFormTab.value = 'history'
  clubSearchQuery.value = ''
  clubSearchResults.value = []
  historySearchQuery.value = ''
  historySearchResults.value = []
  showCopyComposition.value = false
  compositions.value = []
  selectedCR.value = ''
  selectedCD.value = ''
  rankingSelectedNumbers.value = []
  rankingCopyComposition.value = false
  addModalOpen.value = true
  loadRegionalCommittees()
  focusHistorySearch()
}

const loadRegionalCommittees = async () => {
  try {
    regionalCommittees.value = await api.get<RegionalCommittee[]>('/admin/regional-committees')
  } catch {
    // Ignore
  }
}

const loadDepartmentalCommittees = async () => {
  if (!selectedCR.value) {
    departmentalCommittees.value = []
    return
  }
  try {
    departmentalCommittees.value = await api.get<DepartmentalCommittee[]>('/admin/departmental-committees', { cr: selectedCR.value })
  } catch {
    // Ignore
  }
}

const loadFilteredClubs = async () => {
  if (!selectedCD.value) {
    filteredClubs.value = []
    return
  }
  try {
    filteredClubs.value = await api.get<Club[]>('/admin/clubs', { cd: selectedCD.value })
  } catch {
    // Ignore
  }
}

watch(selectedCR, () => {
  selectedCD.value = ''
  filteredClubs.value = []
  loadDepartmentalCommittees()
})

watch(selectedCD, () => {
  loadFilteredClubs()
})

// Club autocomplete search
const searchClubs = () => {
  if (clubSearchTimeout) clearTimeout(clubSearchTimeout)
  clubSearchTimeout = setTimeout(async () => {
    if (clubSearchQuery.value.length < 2) {
      clubSearchResults.value = []
      return
    }
    clubSearchLoading.value = true
    try {
      const params: Record<string, string> = { q: clubSearchQuery.value }
      if (selectedCR.value) params.cr = selectedCR.value
      if (selectedCD.value) params.cd = selectedCD.value
      clubSearchResults.value = await api.get<Club[]>('/admin/clubs/search', params)
    } catch {
      clubSearchResults.value = []
    } finally {
      clubSearchLoading.value = false
    }
  }, 300)
}

const clearClubSearch = () => {
  clubSearchQuery.value = ''
  clubSearchResults.value = []
  addFormData.value.codeClub = ''
}

const selectClub = (club: Club) => {
  addFormData.value.codeClub = club.code
  clubSearchQuery.value = `${club.code} - ${club.libelle}`
  clubSearchResults.value = []
}

// History search
const searchHistoryTeams = () => {
  if (historySearchTimeout) clearTimeout(historySearchTimeout)
  historySearchTimeout = setTimeout(async () => {
    if (historySearchQuery.value.length < 2) {
      historySearchResults.value = []
      return
    }
    historySearchLoading.value = true
    try {
      historySearchResults.value = await api.get<HistoricalTeam[]>('/admin/teams/search', { q: historySearchQuery.value })
    } catch {
      historySearchResults.value = []
    } finally {
      historySearchLoading.value = false
    }
  }, 300)
}

const toggleHistoryTeam = (numero: number) => {
  const index = addFormData.value.teamNumbers.indexOf(numero)
  if (index > -1) {
    addFormData.value.teamNumbers.splice(index, 1)
  } else {
    addFormData.value.teamNumbers.push(numero)
  }
}

const isHistoryTeamSelected = (numero: number) => addFormData.value.teamNumbers.includes(numero)

// Previous ranking tab
const seasonOptions = computed(() => [...workContext.seasons].map(s => s.code).sort().reverse())

// Numeros of the teams already in the current competition (cannot be added again)
const currentTeamNumbers = computed(() => new Set(teams.value.map(tm => tm.numero)))

// Teams of the source ranking that can still be added
const rankingSelectableNumbers = computed(() =>
  (rankingData.value?.teams ?? []).map(tm => tm.numero).filter(n => !currentTeamNumbers.value.has(n))
)

const allRankingTeamsSelected = computed(() =>
  rankingSelectableNumbers.value.length > 0
  && rankingSelectableNumbers.value.every(n => rankingSelectedNumbers.value.includes(n))
)

const openRankingTab = () => {
  addFormTab.value = 'ranking'
  addFormData.value.mode = 'history'
  if (!rankingSeason.value) {
    // Default to the season preceding the working season
    rankingSeason.value = seasonOptions.value.find(code => code < workContext.season) || workContext.season
  }
}

const loadRankingCompetitions = async () => {
  rankingCompetitions.value = []
  rankingCompetition.value = ''
  if (!rankingSeason.value) return
  try {
    rankingCompetitions.value = await api.get<RankingSourceCompetition[]>('/admin/competition-teams/ranking-sources', { season: rankingSeason.value })
  } catch {
    // Ignore
  }
}

const loadRankingSource = async () => {
  rankingData.value = null
  rankingSelectedNumbers.value = []
  if (!rankingSeason.value || !rankingCompetition.value) return
  rankingLoading.value = true
  try {
    rankingData.value = await api.get<RankingSourceResponse>('/admin/competition-teams/ranking-source', {
      season: rankingSeason.value,
      competition: rankingCompetition.value
    })
  } catch {
    rankingData.value = null
  } finally {
    rankingLoading.value = false
  }
}

watch(rankingSeason, loadRankingCompetitions)
watch(rankingCompetition, loadRankingSource)

// Promoted (▲) / relegated (▼) status, same rule as the rankings page
const getRankingQualifiedStatus = (index: number) => {
  const data = rankingData.value
  if (!data) return null
  const { qualifies, elimines } = data.competition
  if (qualifies > 0 && index < qualifies) return 'qualified'
  if (elimines > 0 && index >= data.teams.length - elimines) return 'eliminated'
  return null
}

const toggleRankingTeam = (numero: number) => {
  if (currentTeamNumbers.value.has(numero)) return
  const index = rankingSelectedNumbers.value.indexOf(numero)
  if (index > -1) {
    rankingSelectedNumbers.value.splice(index, 1)
  } else {
    rankingSelectedNumbers.value.push(numero)
  }
}

const toggleAllRankingTeams = () => {
  rankingSelectedNumbers.value = allRankingTeamsSelected.value ? [] : [...rankingSelectableNumbers.value]
}

// Load compositions for selected team (history mode)
const loadCompositions = async (numero: number) => {
  if (!workContext.season) return
  compositionsLoading.value = true
  try {
    compositions.value = await api.get<TeamComposition[]>(`/admin/teams/${numero}/compositions`, { season: workContext.season })
  } catch {
    compositions.value = []
  } finally {
    compositionsLoading.value = false
  }
}

// Save add form
const saveAddForm = async (keepOpen = false) => {
  addFormError.value = ''

  if (addFormData.value.mode === 'manual') {
    if (!addFormData.value.libelle.trim()) {
      addFormError.value = 'Le nom de l\'équipe est obligatoire'
      return
    }
  } else if (addFormTab.value === 'ranking') {
    if (rankingSelectedNumbers.value.length === 0) {
      addFormError.value = 'Sélectionnez au moins une équipe'
      return
    }
  } else {
    if (addFormData.value.teamNumbers.length === 0) {
      addFormError.value = 'Sélectionnez au moins une équipe'
      return
    }
  }

  addFormSaving.value = true
  try {
    const body: Record<string, unknown> = {
      season: workContext.season,
      competition: workContext.pageCompetitionCode,
      mode: addFormData.value.mode,
      poule: addFormData.value.poule,
      tirage: addFormData.value.tirage
    }

    if (addFormData.value.mode === 'manual') {
      body.libelle = addFormData.value.libelle
      body.codeClub = addFormData.value.codeClub
    } else if (addFormTab.value === 'ranking') {
      body.teamNumbers = rankingSelectedNumbers.value
      if (rankingCopyComposition.value) {
        body.copyComposition = { season: rankingSeason.value, competition: rankingCompetition.value }
      }
    } else {
      body.teamNumbers = addFormData.value.teamNumbers
      if (addFormData.value.copyComposition) {
        body.copyComposition = addFormData.value.copyComposition
      }
    }

    const result = await api.post<{ ineligible?: IneligibleSummary }>('/admin/competition-teams', body)
    toast.add({ title: t('common.success'), description: t('teams_page.success_added'), color: 'success', duration: 3000 })
    notifyIneligible(result.ineligible)
    loadTeams()
    if (keepOpen) {
      const currentTab = addFormTab.value
      const currentPoule = addFormData.value.poule
      const currentTirage = addFormData.value.tirage
      addFormData.value = { ...getDefaultAddFormData(), poule: currentPoule, tirage: currentTirage }
      addFormTab.value = currentTab
      clubSearchQuery.value = ''
      clubSearchResults.value = []
      historySearchQuery.value = ''
      historySearchResults.value = []
      showCopyComposition.value = false
      compositions.value = []
      rankingSelectedNumbers.value = []
      if (currentTab === 'history') {
        focusHistorySearch()
      } else {
        focusManualLibelle()
      }
    } else {
      addModalOpen.value = false
    }
  } catch (error: unknown) {
    addFormError.value = (error as { message?: string })?.message || t('teams_page.error_save')
  } finally {
    addFormSaving.value = false
  }
}

// Edit colors modal
const openEditModal = (team: CompetitionTeam) => {
  editingTeam.value = team
  colorsFormData.value = {
    logo: team.logo || '',
    color1: team.color1 || '#000000',
    color2: team.color2 || '#FFFFFF',
    colortext: team.colortext || '#FFFFFF',
    propagateNext: false,
    propagatePrevious: false,
    propagateClub: false
  }
  logoPreviewPath.value = team.logo || ''
  editModalOpen.value = true
}

const saveColorsForm = async () => {
  if (!editingTeam.value) return

  colorsFormSaving.value = true
  try {
    await api.patch(`/admin/competition-teams/${editingTeam.value.id}/colors`, colorsFormData.value)
    // Update local state
    const team = teams.value.find(t => t.id === editingTeam.value!.id)
    if (team) {
      team.logo = colorsFormData.value.logo || null
      team.color1 = colorsFormData.value.color1 || null
      team.color2 = colorsFormData.value.color2 || null
      team.colortext = colorsFormData.value.colortext || null
    }
    toast.add({ title: t('common.success'), description: t('teams_page.success_updated'), color: 'success', duration: 3000 })
    editModalOpen.value = false
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message || t('teams_page.error_save'), color: 'error', duration: 3000 })
  } finally {
    colorsFormSaving.value = false
  }
}

// Duplicate modal
const openDuplicateModal = () => {
  duplicateFormData.value = getDefaultDuplicateFormData()
  duplicateModalOpen.value = true
}

const saveDuplicateForm = async () => {
  if (!duplicateFormData.value.sourceCompetition) return

  duplicateFormSaving.value = true
  try {
    const result = await api.post<{ ineligible?: IneligibleSummary }>('/admin/competition-teams/duplicate', {
      season: workContext.season,
      targetCompetition: workContext.pageCompetitionCode,
      sourceCompetition: duplicateFormData.value.sourceCompetition,
      sourceSeason: duplicateFormData.value.sourceSeason || workContext.season,
      mode: duplicateFormData.value.mode,
      copyPlayers: duplicateFormData.value.copyPlayers
    })
    toast.add({ title: t('common.success'), description: t('teams_page.success_duplicated'), color: 'success', duration: 3000 })
    notifyIneligible(result.ineligible)
    duplicateModalOpen.value = false
    loadTeams()
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message || t('teams_page.error_save'), color: 'error', duration: 3000 })
  } finally {
    duplicateFormSaving.value = false
  }
}

// Delete handlers
const openDeleteModal = (team: CompetitionTeam) => {
  teamToDelete.value = team
  deleteModalOpen.value = true
}

const confirmDelete = async () => {
  if (!teamToDelete.value) return

  isDeleting.value = true
  try {
    await api.del(`/admin/competition-teams/${teamToDelete.value.id}`)
    toast.add({ title: t('common.success'), description: t('teams_page.success_deleted'), color: 'success', duration: 3000 })
    deleteModalOpen.value = false
    teamToDelete.value = null
    loadTeams()
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message || t('teams_page.error_delete'), color: 'error', duration: 3000 })
  } finally {
    isDeleting.value = false
  }
}

const openBulkDeleteModal = () => {
  if (selectedIds.value.length === 0) return
  bulkDeleteModalOpen.value = true
}

const confirmBulkDelete = async () => {
  if (selectedIds.value.length === 0) return

  isDeleting.value = true
  try {
    await api.post('/admin/competition-teams/bulk-delete', {
      ids: selectedIds.value,
      season: workContext.season,
      competition: workContext.pageCompetitionCode
    })
    toast.add({ title: t('common.success'), description: t('teams_page.success_deleted'), color: 'success', duration: 3000 })
    bulkDeleteModalOpen.value = false
    selectedIds.value = []
    selectAll.value = false
    loadTeams()
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message || t('teams_page.error_delete'), color: 'error', duration: 3000 })
  } finally {
    isDeleting.value = false
  }
}

// Special operations
const confirmInitStarters = async () => {
  specialOpLoading.value = true
  try {
    const body: Record<string, unknown> = {
      season: workContext.season,
      competition: workContext.pageCompetitionCode
    }
    if (selectedIds.value.length > 0) {
      body.ids = selectedIds.value
    }
    const result = await api.post<{ count: number; matchCount: number }>('/admin/competition-teams/init-starters', body)
    const desc = t('teams_page.success_init_starters_detail', { teams: result.count, matches: result.matchCount })
    toast.add({ title: t('common.success'), description: desc, color: 'success', duration: 4000 })
    initStartersModalOpen.value = false
    loadTeams()
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message || t('teams_page.error_save'), color: 'error', duration: 3000 })
  } finally {
    specialOpLoading.value = false
  }
}

const confirmUpdateLogos = async () => {
  specialOpLoading.value = true
  try {
    await api.post('/admin/competition-teams/update-logos', {
      season: workContext.season,
      competition: workContext.pageCompetitionCode
    })
    toast.add({ title: t('common.success'), description: t('teams_page.success_update_logos'), color: 'success', duration: 3000 })
    updateLogosModalOpen.value = false
    loadTeams()
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message || t('teams_page.error_save'), color: 'error', duration: 3000 })
  } finally {
    specialOpLoading.value = false
  }
}

// Toggle competition lock
const toggleLock = async () => {
  if (!competitionInfo.value) return
  try {
    const response = await api.patch<{ verrou: boolean }>('/admin/competition-teams/toggle-lock', {
      season: workContext.season,
      competition: workContext.pageCompetitionCode
    })
    competitionInfo.value.verrou = response.verrou
    toast.add({
      title: t('common.success'),
      description: competitionInfo.value.verrou ? t('teams_page.locked') : t('teams_page.unlocked'),
      color: 'success',
      duration: 2000
    })
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message || 'Erreur', color: 'error', duration: 3000 })
  }
}

// Global PDF URLs (competition-level)
const globalPdfParams = computed(() => {
  const compet = workContext.pageCompetitionCode || ''
  const season = workContext.season || ''
  const tz = Intl.DateTimeFormat().resolvedOptions().timeZone
  return `compet=${encodeURIComponent(compet)}&season=${encodeURIComponent(season)}&tz=${encodeURIComponent(tz)}`
})
// Teams by pool: PDF of api2 (teams-groups), reference document of the admin charter (PDF_GOTENBERG.md § 8.6)
const openPoolsPdf = () => {
  globalPdfOpen.value = false
  void pdf.openDocument('teams-groups', {
    season: workContext.season || '',
    competition: workContext.pageCompetitionCode || '',
  })
}
const globalPdfPresenceUrl = computed(() => `${legacyBase.value}/admin/FeuillePresence.php?${globalPdfParams.value}`)
const globalPdfPresenceCatUrl = computed(() => `${legacyBase.value}/admin/FeuillePresenceCat.php?${globalPdfParams.value}`)
const globalPdfPresencePhotoUrl = computed(() => {
  const base = competitionInfo.value?.code === 'POOL' ? 'FeuillePresencePhotoRef' : 'FeuillePresencePhoto'
  return `${legacyBase.value}/admin/${base}.php?${globalPdfParams.value}`
})
const globalPdfVisaUrl = computed(() => `${legacyBase.value}/admin/FeuillePresenceVisa.php?${globalPdfParams.value}`)
const globalPdfControlUrl = computed(() => `${legacyBase.value}/admin/FeuilleControle.php?${globalPdfParams.value}`)

// Status badge colors
const getStatusColor = (status: string) => {
  switch (status) {
    case 'ATT': return 'bg-header-600 text-header-50 italic'
    case 'ON': return 'bg-success-500 text-success-50 italic'
    case 'END': return 'bg-primary-900 text-primary-50 italic'
    default: return 'bg-header-600 text-header-50'
  }
}

const getLevelColor = (level: string) => {
  switch (level) {
    case 'INT': return 'bg-purple-100 dark:bg-purple-900 text-purple-800 dark:text-purple-100'
    case 'NAT': return 'bg-primary-100 dark:bg-primary-900 text-primary-800 dark:text-primary-100'
    case 'REG': return 'bg-orange-100 dark:bg-orange-900 text-orange-800 dark:text-orange-100'
    default: return 'bg-header-200 dark:bg-header-700 text-header-900 dark:text-header-50'
  }
}

// Legacy PDF links
const getPresenceUrl = (team: CompetitionTeam) =>
  `${legacyBase.value}/admin/FeuillePresence.php?equipe=${team.id}&${globalPdfParams.value}`

const getPresencePhotoUrl = (team: CompetitionTeam) =>
  `${legacyBase.value}/admin/FeuillePresencePhoto.php?equipe=${team.id}&${globalPdfParams.value}`

const getVisaUrl = (team: CompetitionTeam) =>
  `${legacyBase.value}/admin/FeuillePresenceVisa.php?equipe=${team.id}&${globalPdfParams.value}`

const getControlUrl = (team: CompetitionTeam) =>
  `${legacyBase.value}/admin/FeuilleControle.php?equipe=${team.id}&${globalPdfParams.value}`

const getLogoUrl = (team: CompetitionTeam) => {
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
</script>

<template>
  <div>
    <!-- Page header -->
    <AdminPageHeader
      :title="t('teams_page.title')"
      :competition-filtered-codes="workContext.pageFilteredCompetitionCodes"
      :has-notices="!!competitionInfo?.verrou"
      @competition-change="onCompetitionChange"
    >
      <template #badges>
        <div v-if="competitionInfo" class="flex items-center gap-2 flex-wrap">
          <span
            class="px-2 py-1 text-sm font-medium rounded"
            :class="getLevelColor(competitionInfo.codeNiveau)"
          >
            {{ competitionInfo.codeNiveau }}
          </span>
          <span class="px-2 py-1 text-sm font-medium rounded bg-header-200 dark:bg-header-700 text-header-900 dark:text-header-50">
            {{ competitionInfo.codeTypeclt }}
          </span>
          <span
            class="px-2 py-1 text-sm font-medium rounded uppercase"
            :class="getStatusColor(competitionInfo.statut)"
          >
            {{ t(`competitions.status.${competitionInfo.statut}`) }}
          </span>

          <!-- Lock toggle -->
          <button
            v-if="canManageSpecialOps"
            class="p-1.5 rounded-lg transition-colors"
            :class="competitionInfo.verrou ? 'text-danger-600 hover:bg-danger-50' : 'text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800'"
            :title="competitionInfo.verrou ? t('teams_page.locked') : t('teams_page.unlocked')"
            @click="toggleLock"
          >
            <UIcon
              :name="competitionInfo.verrou ? 'heroicons:lock-closed-solid' : 'heroicons:lock-open-solid'"
              class="w-5 h-5"
            />
          </button>
          <UIcon
            v-else-if="competitionInfo.verrou"
            name="heroicons:lock-closed-solid"
            class="w-6 h-6 text-danger-600 dark:text-danger-300"
          />
        </div>
      </template>
      <template #notices>
        <div
          v-if="competitionInfo?.verrou"
          class="flex items-center gap-2 p-2 bg-amber-50 dark:bg-amber-950 border border-amber-200 dark:border-amber-800 rounded text-sm text-amber-800 dark:text-amber-200"
        >
          <UIcon name="heroicons:exclamation-triangle" class="w-6 h-6 shrink-0" />
          {{ t('teams_page.competition_locked_notice') }}
        </div>
      </template>
    </AdminPageHeader>

    <!-- No competition selected -->
    <div v-if="!workContext.pageCompetitionCode" class="bg-white dark:bg-header-900 rounded-lg shadow p-8 text-center text-header-900 dark:text-header-50">
      {{ t('teams_page.no_competition') }}
    </div>

    <!-- Teams content -->
    <template v-if="workContext.pageCompetitionCode">
      <!-- Toolbar -->
      <div class="mb-4 bg-white dark:bg-header-900 rounded-lg shadow p-4">
        <div class="flex flex-wrap items-center gap-2">
          <!-- Select all checkbox + bulk actions dropdown (left) -->
          <template v-if="canAddDelete && teams.length > 0">
            <label class="flex items-center gap-2 cursor-pointer select-none text-sm text-header-900 dark:text-header-50">
              <input
                v-model="selectAll"
                type="checkbox"
                class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600 cursor-pointer"
                @change="toggleSelectAll"
              >
              {{ t('teams_page.select_all') }}
            </label>

            <!-- Bulk actions dropdown -->
            <div v-if="selectedIds.length > 0" ref="bulkActionsRef" class="relative">
              <button
                class="flex items-center gap-1.5 px-3 py-2 text-sm font-medium text-primary-700 dark:text-primary-200 bg-primary-50 dark:bg-primary-950 border border-primary-200 dark:border-primary-800 rounded-lg hover:bg-primary-100 dark:hover:bg-primary-900"
                @click="bulkActionsOpen = !bulkActionsOpen"
              >
                <UIcon name="heroicons:bolt" class="w-5 h-5" />
                {{ t('teams_page.bulk.actions') }}
                <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-sm font-medium bg-primary-100 dark:bg-primary-900 text-primary-900 dark:text-primary-100">
                  {{ selectedIds.length }}
                </span>
                <UIcon name="heroicons:chevron-down" class="w-4 h-4 transition-transform" :class="{ 'rotate-180': bulkActionsOpen }" />
              </button>
              <div v-show="bulkActionsOpen" class="absolute z-20 mt-1 w-56 bg-white dark:bg-header-900 border border-header-200 dark:border-header-700 rounded-lg shadow-lg py-1 left-0">
                <button
                  v-if="canManageSpecialOps"
                  class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
                  @click="initStartersModalOpen = true; bulkActionsOpen = false"
                >
                  <UIcon name="heroicons:user-group" class="w-5 h-5 text-primary-600" />
                  {{ t('teams_page.bulk.init_starters') }}
                </button>
                <div class="border-t border-header-100 dark:border-header-800 my-1" />
                <button
                  class="w-full flex items-center gap-2 px-4 py-2 text-sm text-danger-600 hover:bg-danger-50 dark:hover:bg-danger-950"
                  @click="openBulkDeleteModal(); bulkActionsOpen = false"
                >
                  <UIcon name="heroicons:trash" class="w-5 h-5" />
                  {{ t('teams_page.bulk.delete') }}
                </button>
              </div>
            </div>
          </template>

          <div class="flex-1" />

          <!-- Common actions (right) -->

          <!-- Init starters (all teams) -->
          <RightsBadge v-if="canManageSpecialOps && teams.length > 0 && selectedIds.length === 0" perm="teams.specialOps" />
          <button
            v-if="canManageSpecialOps && teams.length > 0 && selectedIds.length === 0"
            class="px-3 py-2 border border-header-300 dark:border-header-700 text-header-900 dark:text-header-50 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 transition-colors text-sm flex items-center gap-1"
            @click="initStartersModalOpen = true"
          >
            <UIcon name="heroicons:user-group" class="w-5 h-5" />
            {{ t('teams_page.init_starters') }}
          </button>

          <!-- Update logos -->
          <RightsBadge v-if="canEditProperties" perm="teams.properties" />
          <button
            v-if="canEditProperties"
            class="px-3 py-2 border border-header-300 dark:border-header-700 text-header-900 dark:text-header-50 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 transition-colors text-sm"
            @click="updateLogosModalOpen = true"
          >
            {{ t('teams_page.update_logos') }}
          </button>

          <!-- Scrutineering overview of the event -->
          <RightsBadge v-if="canScrutineer" perm="scrutineering.manage" />
          <NuxtLink
            v-if="canScrutineer"
            to="/scrutineering"
            class="px-3 py-2 border border-header-300 dark:border-header-700 text-header-900 dark:text-header-50 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 transition-colors text-sm flex items-center gap-1"
            data-testid="teams-scrutineering"
          >
            <UIcon name="heroicons:clipboard-document-check" class="w-6 h-6 text-primary-600 dark:text-primary-300" />
            {{ t('menu.scrutineering') }}
          </NuxtLink>

          <!-- Global PDF dropdown -->
          <button
            v-if="teams.length > 0 && !isScrutineer"
            class="global-pdf-trigger px-3 py-2 border border-header-300 dark:border-header-700 text-header-900 dark:text-header-50 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 transition-colors text-sm flex items-center gap-1"
            @click="toggleGlobalPdf($event)"
          >
            <UIcon name="heroicons:document-text" class="w-6 h-6" />
            {{ t('teams_page.global_pdf') }}
            <UIcon name="heroicons:chevron-down" class="w-4 h-4" />
          </button>

          <!-- Duplicate button -->
          <RightsBadge v-if="canAddDelete" perm="teams.addDelete" />
          <button
            v-if="canAddDelete"
            class="px-3 py-2 bg-header-600 text-white rounded-lg hover:bg-header-700 transition-colors text-sm flex items-center gap-1"
            @click="openDuplicateModal"
          >
            <UIcon name="heroicons:document-duplicate" class="w-6 h-6" />
            {{ t('teams_page.duplicate') }}
          </button>

          <!-- Add button -->
          <RightsBadge v-if="canAddDelete" perm="teams.addDelete" />
          <button
            v-if="canAddDelete"
            class="px-3 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 transition-colors text-sm flex items-center gap-1"
            @click="openAddModal"
          >
            <UIcon name="heroicons:plus" class="w-6 h-6" />
            {{ t('teams_page.add') }}
          </button>
        </div>
      </div>

      <!-- Loading state -->
      <div v-if="loading && teams.length === 0" class="bg-white dark:bg-header-900 rounded-lg shadow p-8 text-center text-header-900 dark:text-header-50">
        <UIcon name="heroicons:arrow-path" class="w-6 h-6 animate-spin mx-auto mb-2" />
        {{ t('common.loading') }}
      </div>

      <!-- Empty state -->
      <div v-else-if="teams.length === 0" class="bg-white dark:bg-header-900 rounded-lg shadow p-8 text-center text-header-900 dark:text-header-50">
        {{ t('teams_page.empty') }}
      </div>

      <!-- Teams grouped by pool -->
      <div v-else class="space-y-4">
        <div v-for="group in teamsByPool" :key="group.pool" class="bg-white dark:bg-header-900 rounded-lg shadow">
          <!-- Pool header -->
          <div class="px-4 py-2 rounded-t-lg bg-header-200 dark:bg-header-700 border-b border-header-200 dark:border-header-700">
            <h3 class="text-sm font-semibold text-header-900 dark:text-header-50">
              {{ group.label }}
            </h3>
          </div>

          <!-- Desktop table -->
          <div class="hidden lg:block sticky-thead">
            <table class="min-w-full divide-y divide-header-200 dark:divide-header-700">
              <thead class="bg-header-50 dark:bg-header-900">
                <tr>
                  <th v-if="canAddDelete" class="px-3 py-2">
                    <span class="sr-only">Select</span>
                  </th>
                  <th v-if="showPoolDrawColumns" class="px-3 py-2 text-left text-sm font-medium text-header-900 dark:text-header-50 uppercase">
                    {{ t('teams_page.columns.poule') }}
                    <RightsBadge perm="teams.poolDraw" />
                  </th>
                  <th v-if="showPoolDrawColumns" class="px-3 py-2 text-left text-sm font-medium text-header-900 dark:text-header-50 uppercase">
                    {{ t('teams_page.columns.tirage') }}
                  </th>
                  <th class="px-3 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">
                    {{ t('teams_page.columns.logo') }}
                  </th>
                  <th class="px-3 py-2 text-left text-sm font-medium text-header-900 dark:text-header-50 uppercase">
                    {{ t('teams_page.columns.equipe') }}
                  </th>
                  <th class="px-3 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">
                    {{ t('teams_page.columns.club') }}
                  </th>
                  <th class="px-3 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">
                    {{ t('teams_page.columns.joueurs') }}
                  </th>
                  <th class="px-3 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">
                    {{ t('teams_page.columns.matchs') }}
                  </th>
                  <th class="px-3 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase">
                    {{ t('teams_page.columns.pdf') }}
                  </th>                </tr>
              </thead>
              <tbody class="divide-y divide-header-200 dark:divide-header-700 align-middle">
                <tr
                  v-for="team in group.teams"
                  :key="team.id"
                  class="hover:bg-header-50 dark:hover:bg-header-800"
                  :class="{ 'bg-primary-50 dark:bg-primary-950': isSelected(team.id) }"
                >
                  <!-- Checkbox -->
                  <td v-if="canAddDelete" class="px-3 py-2">
                    <input
                      :checked="isSelected(team.id)"
                      type="checkbox"
                      class="w-5 h-5 rounded border-header-300 dark:border-header-700 text-primary-600 focus:ring-2 focus:ring-primary-500 cursor-pointer"
                      @change="toggleSelect(team.id)"
                    >
                  </td>

                  <!-- Poule (inline editable) -->
                  <td v-if="showPoolDrawColumns" class="px-3 py-2 text-sm">
                    <template v-if="editingCell?.id === team.id && editingCell.field === 'poule'">
                      <input
                        :id="`inline-edit-${team.id}-poule`"
                        v-model="editingValue"
                        type="text"
                        maxlength="5"
                        class="w-12 px-1 py-0.5 border border-primary-400 rounded text-center text-sm uppercase focus:ring-2 focus:ring-primary-500"
                        @keydown="handleInlineKeydown"
                        @blur="saveInlineEdit"
                      >
                    </template>
                    <template v-else>
                      <span
                        :class="canEditInline ? 'editable-cell' : ''"
                        @click="startEdit(team, 'poule')"
                      >
                        {{ team.poule || '-' }}
                      </span>
                    </template>
                  </td>

                  <!-- Tirage (inline editable) -->
                  <td v-if="showPoolDrawColumns" class="px-3 py-2 text-sm">
                    <template v-if="editingCell?.id === team.id && editingCell.field === 'tirage'">
                      <input
                        :id="`inline-edit-${team.id}-tirage`"
                        v-model="editingValue"
                        type="number"
                        min="0"
                        max="99"
                        class="w-14 px-1 py-0.5 border border-primary-400 rounded text-center text-sm focus:ring-2 focus:ring-primary-500"
                        @keydown="handleInlineKeydown"
                        @blur="saveInlineEdit"
                      >
                    </template>
                    <template v-else>
                      <span
                        :class="canEditInline ? 'editable-cell' : ''"
                        @click="startEdit(team, 'tirage')"
                      >
                        {{ team.tirage }}
                      </span>
                    </template>
                  </td>

                  <!-- Logo + Colors -->
                  <td
                    class="px-3 py-0 text-center"
                    :class="canEditProperties ? 'cursor-pointer hover:bg-primary-50 dark:hover:bg-primary-950' : ''"
                    @click="canEditProperties && openEditModal(team)"
                  >
                    <div class="flex items-center justify-center gap-2">
                      <img
                        v-if="getLogoUrl(team)"
                        :src="getLogoUrl(team)!"
                        :alt="team.libelle"
                        class="w-20 h-12 object-contain shrink-0"
                        @error="($event.target as HTMLImageElement).style.display = 'none'"
                      >
                      <span v-else class="w-20 h-12 shrink-0" />
                      <span
                        v-if="team.color1 || team.color2"
                        class="inline-flex items-center justify-center w-8 h-8 rounded-sm aspect-square font-bold shrink-0"
                        :style="{
                          backgroundColor: team.color1 || '#000',
                          borderColor: team.color2 || 'transparent',
                          borderWidth: '5px',
                          borderStyle: 'solid',
                          color: team.colortext || '#FFF',
                          boxSizing: 'border-box'
                        }"
                      >
                        1
                      </span>
                      <span v-else class="w-8 h-8 shrink-0" />
                    </div>
                  </td>

                  <!-- Team name -->
                  <td class="px-3 py-2 text-sm font-medium text-header-900 dark:text-header-50">
                    {{ team.libelle }}
                  </td>

                  <!-- Club -->
                  <td class="px-3 py-2 text-sm text-header-600 dark:text-header-300 text-center">
                    <span v-if="isScrutineer">{{ team.codeClub }}</span>
                    <NuxtLink
                      v-else
                      :to="`/clubs?code=${team.codeClub}`"
                      class="link-value"
                      :title="t('teams_page.columns.club')"
                    >
                      {{ team.codeClub }}
                    </NuxtLink>
                  </td>

                  <!-- Actions -->
                  <td class="px-3 py-2">
                    <div class="flex items-center justify-center gap-1">
                      <!-- Players link -->
                      <NuxtLink
                        :to="`/presence/team/${team.id}`"
                        class="p-1 text-purple-600 dark:text-purple-300 hover:bg-purple-50 dark:hover:bg-purple-950 rounded"
                        :title="t('teams_page.presence_sheet')"
                      >
                        <UIcon name="heroicons:user-group" class="w-6 h-6" />
                      </NuxtLink>
                      <NuxtLink
                        v-if="canScrutineer"
                        :to="`/scrutineering/team/${team.id}`"
                        class="p-1 text-primary-600 dark:text-primary-300 hover:bg-primary-50 dark:hover:bg-primary-950 rounded"
                        :title="t('menu.scrutineering')"
                      >
                        <UIcon name="heroicons:clipboard-document-check" class="w-6 h-6" />
                      </NuxtLink>
                      <button
                        v-if="authStore.can('teams.properties')"
                        type="button"
                        class="p-1 text-primary-600 dark:text-primary-300 hover:bg-primary-50 dark:hover:bg-primary-950 rounded"
                        :title="t('designations.block.button')"
                        :aria-label="t('designations.block.title', { line: team.libelle })"
                        @click="openDesignations(team)"
                      >
                        <UIcon name="heroicons:users-solid" class="w-6 h-6" />
                      </button>
                    </div>
                  </td>

                  <!-- Matches -->
                  <td class="px-3 py-2 text-sm text-center text-header-900 dark:text-header-50">
                    {{ team.nbMatchs }}
                  </td>
                  <td class="px-3 py-2">
                    <div class="flex items-center justify-center gap-1">
                      <!-- Presence sheet dropdown -->
                      <button
                        class="presence-dropdown-trigger p-1 text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800 rounded"
                        :title="t('teams_page.columns.pdf')"
                        @click="togglePresenceDropdown(team.id, $event)"
                      >
                        <UIcon name="heroicons:document-text" class="w-6 h-6" />
                      </button>

                      <!-- Delete or placeholder to keep PDF centered -->
                      <button
                        v-if="canAddDelete && team.nbMatchs === 0"
                        class="p-1 text-danger-600 dark:text-danger-300 hover:bg-danger-50 dark:hover:bg-danger-950 rounded"
                        :title="t('common.delete')"
                        @click="openDeleteModal(team)"
                      >
                        <UIcon name="heroicons:trash-solid" class="w-6 h-6" />
                      </button>
                      <span v-else-if="canAddDelete" class="inline-block w-8 h-8" />
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Mobile cards -->
          <div class="lg:hidden divide-y divide-header-200 dark:divide-header-700">
            <div
              v-for="team in group.teams"
              :key="team.id"
              class="p-4"
              :class="{ 'bg-primary-50 dark:bg-primary-950': isSelected(team.id) }"
            >
              <div class="flex items-start gap-3">
                <!-- Checkbox -->
                <input
                  v-if="canAddDelete"
                  :checked="isSelected(team.id)"
                  type="checkbox"
                  class="w-5 h-5 rounded border-header-300 dark:border-header-700 text-primary-600 mt-0.5 cursor-pointer"
                  @change="toggleSelect(team.id)"
                >

                <!-- Logo + Color swatch (clickable to edit) -->
                <div
                  class="flex flex-col items-center gap-1 shrink-0"
                  :class="canEditProperties ? 'cursor-pointer' : ''"
                  @click="canEditProperties && openEditModal(team)"
                >
                  <img
                    v-if="getLogoUrl(team)"
                    :src="getLogoUrl(team)!"
                    :alt="team.libelle"
                    class="w-8 h-8 object-contain"
                    @error="($event.target as HTMLImageElement).style.display = 'none'"
                  >
                  <span
                    v-if="team.color1 || team.color2"
                    class="inline-flex items-center justify-center w-6 h-6 rounded-sm aspect-square text-xs font-bold"
                    :style="{
                      backgroundColor: team.color1 || '#000',
                      borderColor: team.color2 || 'transparent',
                      borderWidth: '3px',
                      borderStyle: 'solid',
                      color: team.colortext || '#FFF',
                      boxSizing: 'border-box'
                    }"
                  >
                    1
                  </span>
                </div>

                <div class="flex-1 min-w-0">
                  <div class="font-medium text-header-900 dark:text-header-50">{{ team.libelle }}</div>
                  <div class="flex flex-wrap items-center gap-2 text-sm text-header-600 dark:text-header-300 mt-1">
                    <!-- Poule inline edit (mobile) -->
                    <template v-if="showPoolDrawColumns">
                      <template v-if="editingCell?.id === team.id && editingCell.field === 'poule'">
                        <input
                          :id="`mobile-edit-${team.id}-poule`"
                          v-model="editingValue"
                          type="text"
                          maxlength="5"
                          class="w-12 px-1 py-0.5 border border-primary-400 rounded text-center text-sm uppercase focus:ring-2 focus:ring-primary-500"
                          @keydown="handleInlineKeydown"
                          @blur="saveInlineEdit"
                        >
                      </template>
                      <span
                        v-else
                        :class="canEditInline ? 'editable-cell' : ''"
                        @click="canEditInline && startEdit(team, 'poule')"
                      >
                        {{ t('teams_page.columns.poule') }}: {{ team.poule || '-' }}
                      </span>
                      <span>|</span>
                      <!-- Tirage inline edit (mobile) -->
                      <template v-if="editingCell?.id === team.id && editingCell.field === 'tirage'">
                        <input
                          :id="`mobile-edit-${team.id}-tirage`"
                          v-model="editingValue"
                          type="number"
                          min="0"
                          max="99"
                          class="w-14 px-1 py-0.5 border border-primary-400 rounded text-center text-sm focus:ring-2 focus:ring-primary-500"
                          @keydown="handleInlineKeydown"
                          @blur="saveInlineEdit"
                        >
                      </template>
                      <span
                        v-else
                        :class="canEditInline ? 'editable-cell' : ''"
                        @click="canEditInline && startEdit(team, 'tirage')"
                      >
                        #{{ team.tirage }}
                      </span>
                      <span>|</span>
                    </template>
                    <span>{{ team.codeClub }}</span>
                    <span>|</span>
                    <span>{{ team.nbMatchs }} {{ t('teams_page.columns.matchs') }}</span>
                  </div>
                </div>

                <!-- Actions -->
                <div class="flex items-center gap-1">
                  <NuxtLink
                    :to="`/presence/team/${team.id}`"
                    class="p-1 text-purple-600 dark:text-purple-300"
                  >
                    <UIcon name="heroicons:user-group" class="w-6 h-6" />
                  </NuxtLink>
                  <NuxtLink
                    v-if="canScrutineer"
                    :to="`/scrutineering/team/${team.id}`"
                    class="p-1 text-primary-600 dark:text-primary-300"
                    :title="t('menu.scrutineering')"
                  >
                    <UIcon name="heroicons:clipboard-document-check" class="w-6 h-6" />
                  </NuxtLink>
                  <button
                    v-if="authStore.can('teams.properties')"
                    type="button"
                    class="p-1 text-primary-600 dark:text-primary-300"
                    :aria-label="t('designations.block.title', { line: team.libelle })"
                    @click="openDesignations(team)"
                  >
                    <UIcon name="heroicons:users-solid" class="w-6 h-6" />
                  </button>
                  <button
                    class="presence-dropdown-trigger p-1 text-header-900 dark:text-header-50"
                    :title="t('teams_page.presence_sheet')"
                    @click="togglePresenceDropdown(team.id, $event)"
                  >
                    <UIcon name="heroicons:document-text" class="w-6 h-6" />
                  </button>
                  <button
                    v-if="canAddDelete && team.nbMatchs === 0"
                    class="p-1 text-danger-600 dark:text-danger-300"
                    @click="openDeleteModal(team)"
                  >
                    <UIcon name="heroicons:trash-solid" class="w-6 h-6" />
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Bottom total -->
        <div class="text-center text-sm text-header-900 dark:text-header-50 py-2">
          {{ t('teams_page.total', { count: total }) }}
        </div>
      </div>
    </template>

    <!-- Presence sheet dropdown (teleported to body to avoid overflow clipping) -->
    <Teleport to="body">
      <div
        v-if="openDropdownId !== null"
        class="presence-dropdown-menu fixed w-48 bg-white dark:bg-header-900 rounded-lg shadow-lg border border-header-200 dark:border-header-700 z-50"
        :style="dropdownStyle"
      >
        <a :href="getPresenceUrl({ id: openDropdownId } as CompetitionTeam)" target="_blank" class="block px-3 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800" @click="closePresenceDropdown">
          {{ t('teams_page.presence_sheet') }}
        </a>
        <a :href="getPresencePhotoUrl({ id: openDropdownId } as CompetitionTeam)" target="_blank" class="block px-3 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800" @click="closePresenceDropdown">
          {{ t('teams_page.presence_sheet_photo') }}
        </a>
        <div v-if="canPrintVisa || canScrutineer" class="border-t border-header-100 dark:border-header-800" />
        <a
          v-if="canPrintVisa"
          :href="getVisaUrl({ id: openDropdownId } as CompetitionTeam)"
          target="_blank"
          class="block px-3 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
          @click="closePresenceDropdown"
        >
          {{ t('teams_page.visa_sheet') }}
        </a>
        <a
          v-if="canScrutineer"
          :href="getControlUrl({ id: openDropdownId } as CompetitionTeam)"
          target="_blank"
          class="block px-3 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800 rounded-b-lg"
          @click="closePresenceDropdown"
        >
          {{ t('teams_page.control_sheet') }}
        </a>
      </div>
    </Teleport>

    <!-- Global PDF dropdown (teleported to body) -->
    <Teleport to="body">
      <div
        v-if="globalPdfOpen"
        class="global-pdf-menu fixed w-52 bg-white dark:bg-header-900 rounded-lg shadow-lg border border-header-200 dark:border-header-700 z-50"
        :style="globalPdfStyle"
      >
        <a href="#" class="block px-3 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800 rounded-t-lg" @click.prevent="openPoolsPdf">
          {{ t('teams_page.pdf_pools') }}
        </a>
        <a :href="globalPdfPresenceUrl" target="_blank" class="block px-3 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800" @click="globalPdfOpen = false">
          {{ t('teams_page.presence_sheet') }}
        </a>
        <a :href="globalPdfPresenceCatUrl" target="_blank" class="block px-3 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800" @click="globalPdfOpen = false">
          {{ t('teams_page.presence_sheet_cat') }}
        </a>
        <a :href="globalPdfPresencePhotoUrl" target="_blank" class="block px-3 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800" @click="globalPdfOpen = false">
          {{ t('teams_page.presence_sheet_photo') }}
        </a>
        <div v-if="canPrintVisa || canPrintControl" class="border-t border-header-100 dark:border-header-800" />
        <a
          v-if="canPrintVisa"
          :href="globalPdfVisaUrl"
          target="_blank"
          class="block px-3 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
          @click="globalPdfOpen = false"
        >
          {{ t('teams_page.visa_sheet') }}
        </a>
        <a
          v-if="canPrintControl"
          :href="globalPdfControlUrl"
          target="_blank"
          class="block px-3 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800 rounded-b-lg"
          @click="globalPdfOpen = false"
        >
          {{ t('teams_page.control_sheet') }}
        </a>
      </div>
    </Teleport>

    <!-- ========================================= -->
    <!-- MODALS -->
    <!-- ========================================= -->

    <!-- Add Team Modal -->
    <AdminModal
      :open="addModalOpen"
      :title="t('teams_page.add_modal.title')"
      max-width="xl"
      @close="addModalOpen = false"
    >
      <form @submit.prevent="saveAddForm(false)">
        <div class="space-y-4 max-h-[70vh] overflow-y-auto px-1">
          <!-- Error -->
          <div
            v-if="addFormError"
            class="flex items-start gap-3 p-4 bg-danger-50 dark:bg-danger-950 border border-danger-200 dark:border-danger-800 rounded-lg text-danger-800 dark:text-danger-200"
          >
            <UIcon name="heroicons:exclamation-triangle" class="w-6 h-6 shrink-0 mt-0.5" />
            <span class="text-sm">{{ addFormError }}</span>
          </div>

          <!-- Tab selector -->
          <div class="flex border-b border-header-200 dark:border-header-700">
            <button
              type="button"
              class="px-4 py-2 text-sm font-medium border-b-2 transition-colors"
              :class="addFormTab === 'history' ? 'border-primary-600 text-primary-600' : 'border-transparent text-header-600 dark:text-header-300 hover:text-header-900 dark:hover:text-header-50'"
              @click="addFormTab = 'history'; addFormData.mode = 'history'; focusHistorySearch()"
            >
              {{ t('teams_page.add_modal.tab_history') }}
            </button>
            <button
              type="button"
              class="px-4 py-2 text-sm font-medium border-b-2 transition-colors"
              :class="addFormTab === 'ranking' ? 'border-primary-600 text-primary-600' : 'border-transparent text-header-600 dark:text-header-300 hover:text-header-900 dark:hover:text-header-50'"
              @click="openRankingTab()"
            >
              {{ t('teams_page.add_modal.tab_ranking') }}
            </button>
            <button
              type="button"
              class="px-4 py-2 text-sm font-medium border-b-2 transition-colors"
              :class="addFormTab === 'manual' ? 'border-primary-600 text-primary-600' : 'border-transparent text-header-600 dark:text-header-300 hover:text-header-900 dark:hover:text-header-50'"
              @click="addFormTab = 'manual'; addFormData.mode = 'manual'; focusManualLibelle()"
            >
              {{ t('teams_page.add_modal.tab_manual') }}
            </button>
          </div>

          <!-- Manual creation tab -->
          <template v-if="addFormTab === 'manual'">
            <!-- Team name -->
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
                {{ t('teams_page.add_modal.libelle') }} <span class="text-danger-600">*</span>
              </label>
              <div class="relative">
                <input
                  id="manual-libelle-input"
                  v-model="addFormData.libelle"
                  type="text"
                  :placeholder="t('teams_page.add_modal.libelle_placeholder')"
                  maxlength="30"
                  required
                  class="w-full px-3 py-2 pr-8 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                >
                <button
                  v-if="addFormData.libelle"
                  type="button"
                  class="absolute right-2 top-1/2 -translate-y-1/2 text-header-600 dark:text-header-300 hover:text-header-900 dark:hover:text-header-50 p-2"
                  @click="addFormData.libelle = ''; focusManualLibelle()"
                >
                  <UIcon name="heroicons:x-mark" class="w-5 h-5" />
                </button>
              </div>
            </div>

            <!-- Club autocomplete -->
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
                {{ t('teams_page.add_modal.club') }}
              </label>
              <div class="relative">
                <input
                  v-model="clubSearchQuery"
                  type="text"
                  :placeholder="t('teams_page.add_modal.search_club')"
                  class="w-full px-3 py-2 pr-8 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                  @input="searchClubs"
                >
                <button
                  v-if="clubSearchQuery"
                  type="button"
                  class="absolute right-2 top-1/2 -translate-y-1/2 text-header-600 dark:text-header-300 hover:text-header-900 dark:hover:text-header-50 p-2"
                  @click="clearClubSearch"
                >
                  <UIcon name="heroicons:x-mark" class="w-5 h-5" />
                </button>
                <div
                  v-if="clubSearchResults.length > 0"
                  class="absolute z-10 w-full mt-1 bg-white dark:bg-header-900 border border-header-300 dark:border-header-700 rounded-lg shadow-lg max-h-48 overflow-y-auto"
                >
                  <button
                    v-for="club in clubSearchResults"
                    :key="club.code"
                    type="button"
                    class="w-full text-left px-3 py-2 text-sm hover:bg-primary-50 dark:hover:bg-primary-950 border-b border-header-100 dark:border-header-800 last:border-0"
                    @click="selectClub(club)"
                  >
                    <span class="font-medium">{{ club.code }}</span> - {{ club.libelle }}
                  </button>
                </div>
              </div>

              <!-- Club filters (collapsible) -->
              <details class="mt-2">
                <summary class="text-sm text-header-600 dark:text-header-300 cursor-pointer hover:text-header-900 dark:hover:text-header-50">
                  {{ t('teams_page.add_modal.filter_cr') }} / {{ t('teams_page.add_modal.filter_cd') }}
                </summary>
                <div class="mt-2 grid grid-cols-3 gap-2">
                  <select
                    v-model="selectedCR"
                    class="px-2 py-1 border border-header-300 dark:border-header-700 rounded text-sm"
                  >
                    <option value="">{{ t('teams_page.add_modal.all') }}</option>
                    <option v-for="cr in regionalCommittees" :key="cr.code" :value="cr.code">
                      {{ cr.libelle }}
                    </option>
                  </select>
                  <select
                    v-model="selectedCD"
                    class="px-2 py-1 border border-header-300 dark:border-header-700 rounded text-sm"
                    :disabled="!selectedCR"
                  >
                    <option value="">{{ t('teams_page.add_modal.all') }}</option>
                    <option v-for="cd in departmentalCommittees" :key="cd.code" :value="cd.code">
                      {{ cd.libelle }}
                    </option>
                  </select>
                  <select
                    class="px-2 py-1 border border-header-300 dark:border-header-700 rounded text-sm"
                    :disabled="!selectedCD"
                    @change="(e) => { const v = (e.target as HTMLSelectElement).value; if (v) { addFormData.codeClub = v; const club = filteredClubs.find(c => c.code === v); if (club) clubSearchQuery = `${club.code} - ${club.libelle}`; } }"
                  >
                    <option value="">{{ t('teams_page.add_modal.all') }}</option>
                    <option v-for="club in filteredClubs" :key="club.code" :value="club.code">
                      {{ club.code }} - {{ club.libelle }}
                    </option>
                  </select>
                </div>
              </details>
            </div>
          </template>

          <!-- History tab -->
          <template v-if="addFormTab === 'history'">
            <!-- Search teams -->
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
                {{ t('teams_page.add_modal.search_team') }}
              </label>
              <div class="relative">
                <input
                  id="history-search-input"
                  v-model="historySearchQuery"
                  type="text"
                  :placeholder="t('teams_page.add_modal.search_team')"
                  class="w-full px-3 py-2 pr-8 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                  @input="searchHistoryTeams"
                >
                <button
                  v-if="historySearchQuery"
                  type="button"
                  class="absolute right-2 top-1/2 -translate-y-1/2 text-header-600 dark:text-header-300 hover:text-header-900 dark:hover:text-header-50 p-2"
                  @click="historySearchQuery = ''; historySearchResults = []; focusHistorySearch()"
                >
                  <UIcon name="heroicons:x-mark" class="w-5 h-5" />
                </button>
              </div>
            </div>

            <!-- Search results -->
            <div v-if="historySearchResults.length > 0" class="border border-header-200 dark:border-header-700 rounded-lg max-h-60 overflow-y-auto">
              <!-- France teams -->
              <div v-if="historySearchResults.filter(t => !t.international).length > 0">
                <div class="px-3 py-1 bg-header-50 dark:bg-header-900 text-sm font-medium text-header-600 dark:text-header-300 uppercase sticky top-0">
                  {{ t('teams_page.add_modal.france') }}
                </div>
                <div
                  v-for="ht in historySearchResults.filter(t => !t.international)"
                  :key="ht.numero"
                  class="flex items-center gap-2 px-3 py-2 hover:bg-primary-50 dark:hover:bg-primary-950 cursor-pointer border-b border-header-100 dark:border-header-800"
                  @click="toggleHistoryTeam(ht.numero)"
                >
                  <input
                    :checked="isHistoryTeamSelected(ht.numero)"
                    type="checkbox"
                    class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600 pointer-events-none"
                  >
                  <span class="text-sm flex-1">{{ ht.libelle }}</span>
                  <span class="text-sm text-header-600 dark:text-header-300">{{ ht.codeClub }}</span>
                </div>
              </div>

              <!-- International teams -->
              <div v-if="historySearchResults.filter(t => t.international).length > 0">
                <div class="px-3 py-1 bg-header-50 dark:bg-header-900 text-sm font-medium text-header-900 dark:text-header-50 uppercase sticky top-0">
                  {{ t('teams_page.add_modal.international') }}
                </div>
                <div
                  v-for="ht in historySearchResults.filter(t => t.international)"
                  :key="ht.numero"
                  class="flex items-center gap-2 px-3 py-2 hover:bg-primary-50 dark:hover:bg-primary-950 cursor-pointer border-b border-header-100 dark:border-header-800"
                  @click="toggleHistoryTeam(ht.numero)"
                >
                  <input
                    :checked="isHistoryTeamSelected(ht.numero)"
                    type="checkbox"
                    class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600 pointer-events-none"
                  >
                  <span class="text-sm flex-1">{{ ht.libelle }}</span>
                  <span class="text-sm text-header-600 dark:text-header-300">{{ ht.codeClub }}</span>
                </div>
              </div>
            </div>

            <!-- Selected teams summary -->
            <div v-if="addFormData.teamNumbers.length > 0" class="text-sm text-primary-600 font-medium">
              {{ t('teams_page.add_modal.selected_teams', { count: addFormData.teamNumbers.length }) }}
            </div>

            <!-- Copy composition -->
            <div v-if="addFormData.teamNumbers.length === 1">
              <label class="flex items-center gap-2 cursor-pointer">
                <input
                  v-model="showCopyComposition"
                  type="checkbox"
                  class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600"
                  @change="showCopyComposition && loadCompositions(addFormData.teamNumbers[0]!)"
                >
                <span class="text-sm">{{ t('teams_page.add_modal.copy_composition') }}</span>
              </label>

              <div v-if="showCopyComposition" class="mt-2 ml-6">
                <select
                  class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg text-sm"
                  @change="(e) => {
                    const val = (e.target as HTMLSelectElement).value
                    if (val) {
                      const [s, c] = val.split('|')
                      addFormData.copyComposition = { season: s!, competition: c! }
                    } else {
                      addFormData.copyComposition = null
                    }
                  }"
                >
                  <option value="">{{ t('teams_page.add_modal.select_source') }}</option>
                  <option
                    v-for="comp in compositions"
                    :key="`${comp.season}-${comp.competition}`"
                    :value="`${comp.season}|${comp.competition}`"
                  >
                    {{ comp.season }} - {{ comp.competition }} - {{ comp.competitionLibelle }} ({{ t('teams_page.add_modal.players', { count: comp.playerCount }) }})
                  </option>
                </select>
                <p v-if="compositions.length === 0 && !compositionsLoading" class="text-sm text-header-600 dark:text-header-300 mt-1">
                  {{ t('teams_page.add_modal.no_compositions') }}
                </p>
              </div>
            </div>
          </template>

          <!-- Previous ranking tab -->
          <template v-if="addFormTab === 'ranking'">
            <div class="grid grid-cols-3 gap-2">
              <div>
                <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
                  {{ t('teams_page.add_modal.ranking_season') }}
                </label>
                <select
                  v-model="rankingSeason"
                  class="w-full px-3 py-2 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 rounded-lg text-sm"
                >
                  <option v-for="code in seasonOptions" :key="code" :value="code">{{ code }}</option>
                </select>
              </div>
              <div class="col-span-2">
                <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
                  {{ t('teams_page.add_modal.ranking_competition') }}
                </label>
                <select
                  v-model="rankingCompetition"
                  class="w-full px-3 py-2 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 rounded-lg text-sm"
                  :disabled="rankingCompetitions.length === 0"
                >
                  <option value="">
                    {{ rankingCompetitions.length === 0 ? t('teams_page.add_modal.ranking_no_competition') : t('teams_page.add_modal.ranking_select_competition') }}
                  </option>
                  <option v-for="comp in rankingCompetitions" :key="comp.code" :value="comp.code">
                    {{ comp.code }} - {{ comp.libelle }}
                  </option>
                </select>
              </div>
            </div>

            <div v-if="rankingLoading" class="text-center py-4 text-header-600 dark:text-header-300">
              <UIcon name="heroicons:arrow-path" class="w-5 h-5 animate-spin" />
            </div>

            <template v-else-if="rankingData">
              <p v-if="rankingData.teams.length === 0" class="text-sm text-header-600 dark:text-header-300">
                {{ t('teams_page.add_modal.ranking_no_team') }}
              </p>
              <template v-else>
                <div class="flex items-center justify-between">
                  <button
                    type="button"
                    class="text-sm text-primary-600 dark:text-primary-300 hover:underline disabled:opacity-50 disabled:no-underline"
                    :disabled="rankingSelectableNumbers.length === 0"
                    @click="toggleAllRankingTeams"
                  >
                    {{ t('teams_page.add_modal.ranking_toggle_all') }}
                  </button>
                  <span class="text-sm text-header-600 dark:text-header-300">
                    {{ t(`teams_page.add_modal.ranking_type_${rankingData.competition.codeTypeclt}`) }}
                  </span>
                </div>
                <div class="border border-header-200 dark:border-header-700 rounded-lg max-h-72 overflow-y-auto">
                  <div
                    v-for="(rt, idx) in rankingData.teams"
                    :key="rt.numero"
                    class="flex items-center gap-2 px-3 py-2 border-b border-header-100 dark:border-header-800 last:border-0"
                    :class="currentTeamNumbers.has(rt.numero)
                      ? 'opacity-50 cursor-not-allowed'
                      : 'hover:bg-primary-50 dark:hover:bg-primary-950 cursor-pointer'"
                    @click="toggleRankingTeam(rt.numero)"
                  >
                    <input
                      :checked="rankingSelectedNumbers.includes(rt.numero)"
                      :disabled="currentTeamNumbers.has(rt.numero)"
                      type="checkbox"
                      class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600 pointer-events-none"
                    >
                    <span class="w-4 text-center text-sm">
                      <span
                        v-if="getRankingQualifiedStatus(idx) === 'qualified'"
                        class="text-success-700"
                        :title="t('rankings.qualified')"
                      >▲</span>
                      <span
                        v-else-if="getRankingQualifiedStatus(idx) === 'eliminated'"
                        class="text-danger-600 dark:text-danger-300"
                        :title="t('rankings.eliminated')"
                      >▼</span>
                    </span>
                    <span class="w-6 text-right text-sm font-medium text-header-900 dark:text-header-50">{{ rt.rank || '-' }}</span>
                    <span class="text-sm flex-1">{{ rt.libelle }}</span>
                    <span v-if="currentTeamNumbers.has(rt.numero)" class="text-sm italic text-header-600 dark:text-header-300">
                      {{ t('teams_page.add_modal.ranking_already_added') }}
                    </span>
                    <span v-else class="text-sm text-header-600 dark:text-header-300">{{ rt.codeClub }}</span>
                  </div>
                </div>
              </template>
            </template>

            <div v-if="rankingSelectedNumbers.length > 0" class="text-sm text-primary-600 font-medium">
              {{ t('teams_page.add_modal.selected_teams', { count: rankingSelectedNumbers.length }) }}
            </div>

            <!-- Copy composition from the source competition -->
            <label v-if="rankingData && rankingData.teams.length > 0" class="flex items-center gap-2 cursor-pointer">
              <input
                v-model="rankingCopyComposition"
                type="checkbox"
                class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600"
              >
              <span class="text-sm">{{ t('teams_page.add_modal.copy_composition') }}</span>
            </label>
          </template>

          <!-- Common fields: Poule and Tirage -->
          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('teams_page.add_modal.poule') }}</label>
              <input
                v-model="addFormData.poule"
                type="text"
                :placeholder="t('teams_page.add_modal.poule_placeholder')"
                maxlength="5"
                class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 uppercase"
              >
            </div>
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('teams_page.add_modal.tirage') }}</label>
              <input
                v-model.number="addFormData.tirage"
                type="number"
                min="0"
                max="99"
                class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
              >
            </div>
          </div>
        </div>

        <!-- Footer -->
        <div class="flex justify-end gap-2 mt-6 pt-4 border-t border-header-200 dark:border-header-700">
          <button
            type="button"
            class="px-4 py-2 text-header-900 dark:text-header-50 border border-header-300 dark:border-header-700 hover:bg-header-200 rounded-lg transition-colors"
            @click="addModalOpen = false"
          >
            {{ t('common.cancel') }}
          </button>
          <button
            type="button"
            class="px-4 py-2 border border-primary-600 text-primary-600 rounded-lg hover:bg-primary-50 dark:hover:bg-primary-950 transition-colors disabled:opacity-50"
            :disabled="addFormSaving"
            @click="saveAddForm(true)"
          >
            <span v-if="addFormSaving" class="flex items-center gap-2">
              <UIcon name="heroicons:arrow-path" class="w-6 h-6 animate-spin" />
              {{ t('presence.save_and_add') }}
            </span>
            <span v-else>{{ t('presence.save_and_add') }}</span>
          </button>
          <button
            type="submit"
            class="px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
            :disabled="addFormSaving"
          >
            <span v-if="addFormSaving" class="flex items-center gap-2">
              <UIcon name="heroicons:arrow-path" class="w-6 h-6 animate-spin" />
              {{ t('presence.save_and_close') }}
            </span>
            <span v-else>{{ t('presence.save_and_close') }}</span>
          </button>
        </div>
      </form>
    </AdminModal>

    <!-- Edit Colors Modal -->
    <AdminModal
      :open="editModalOpen"
      :title="t('teams_page.edit_modal.title')"
      max-width="md"
      @close="editModalOpen = false"
    >
      <form @submit.prevent="saveColorsForm">
        <div class="space-y-4">
          <!-- Team name (read only) -->
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('teams_page.columns.equipe') }}</label>
            <div class="px-3 py-2 bg-header-200 dark:bg-header-700 rounded-lg font-medium">{{ editingTeam?.libelle }}</div>
          </div>

          <!-- Logo -->
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('teams_page.edit_modal.logo') }}</label>
            <input
              v-model="colorsFormData.logo"
              type="text"
              :placeholder="t('teams_page.edit_modal.logo_placeholder')"
              maxlength="50"
              class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
            >
            <div v-if="logoPreviewUrl" class="mt-2 flex flex-col items-center gap-1">
              <img
                :key="logoPreviewUrl"
                :src="logoPreviewUrl"
                :alt="colorsFormData.logo"
                class="h-30 max-w-30 object-contain border border-header-100 dark:border-header-800 rounded"
                @error="($event.target as HTMLImageElement).style.opacity = '0.3'"
              >
              <div class="text-sm text-header-600 dark:text-header-300">{{ colorsFormData.logo }}</div>
            </div>
          </div>

          <!-- Colors -->
          <div class="grid grid-cols-3 gap-4 items-end">
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('teams_page.edit_modal.color1') }}</label>
              <input
                v-model="colorsFormData.color1"
                type="color"
                class="w-full h-10 border border-header-300 dark:border-header-700 rounded-lg cursor-pointer"
              >
            </div>
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('teams_page.edit_modal.color2') }}</label>
              <input
                v-model="colorsFormData.color2"
                type="color"
                class="w-full h-10 border border-header-300 dark:border-header-700 rounded-lg cursor-pointer"
              >
            </div>
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('teams_page.edit_modal.colortext') }}</label>
              <input
                v-model="colorsFormData.colortext"
                type="color"
                class="w-full h-10 border border-header-300 dark:border-header-700 rounded-lg cursor-pointer"
              >
            </div>
          </div>

          <!-- Preview -->
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('teams_page.edit_modal.preview') }}</label>
            <div class="flex items-center gap-4">
              <span
                class="inline-flex items-center justify-center w-14 h-14 rounded-lg text-2xl font-bold"
                :style="{
                  backgroundColor: colorsFormData.color1,
                  borderColor: colorsFormData.color2,
                  borderWidth: '6px',
                  borderStyle: 'solid',
                  color: colorsFormData.colortext,
                }"
              >
                1
              </span>
              <span class="font-medium text-header-900 dark:text-header-50">{{ editingTeam?.libelle }}</span>
            </div>
          </div>

          <!-- Propagation options -->
          <div class="border border-header-200 dark:border-header-700 rounded-lg p-3 space-y-2">
            <label class="flex items-center gap-2 cursor-pointer">
              <input v-model="colorsFormData.propagateNext" type="checkbox" class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600" >
              <span class="text-sm">{{ t('teams_page.edit_modal.propagate_next') }}</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer">
              <input v-model="colorsFormData.propagatePrevious" type="checkbox" class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600" >
              <span class="text-sm">{{ t('teams_page.edit_modal.propagate_previous') }}</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer text-amber-900">
              <input v-model="colorsFormData.propagateClub" type="checkbox" class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-amber-700" >
              <span class="text-sm font-medium">{{ t('teams_page.edit_modal.propagate_club') }}</span>
            </label>
          </div>
        </div>

        <!-- Footer -->
        <div class="flex justify-end gap-2 mt-6 pt-4 border-t border-header-200 dark:border-header-700">
          <button
            type="button"
            class="px-4 py-2 text-header-900 dark:text-header-50 border border-header-300 dark:border-header-700 hover:bg-header-200 rounded-lg transition-colors"
            @click="editModalOpen = false"
          >
            {{ t('common.cancel') }}
          </button>
          <button
            type="submit"
            class="px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
            :disabled="colorsFormSaving"
          >
            <span v-if="colorsFormSaving" class="flex items-center gap-2">
              <UIcon name="heroicons:arrow-path" class="w-6 h-6 animate-spin" />
              {{ t('common.save') }}
            </span>
            <span v-else>{{ t('common.save') }}</span>
          </button>
        </div>
      </form>
    </AdminModal>

    <!-- Duplicate Modal -->
    <AdminModal
      :open="duplicateModalOpen"
      :title="t('teams_page.duplicate_modal.title')"
      max-width="md"
      @close="duplicateModalOpen = false"
    >
      <form @submit.prevent="saveDuplicateForm">
        <div class="space-y-4">
          <!-- Source competition -->
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
              {{ t('teams_page.duplicate_modal.source_competition') }}
            </label>
            <select
              v-model="duplicateFormData.sourceCompetition"
              class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
            >
              <option value="">{{ t('teams_page.duplicate_modal.source_competition_placeholder') }}</option>
              <option v-for="comp in duplicateSourceOptions" :key="comp.code" :value="comp.code">
                {{ comp.code }} - {{ comp.libelle }}
              </option>
            </select>
          </div>

          <!-- Mode -->
          <div class="space-y-2">
            <label class="flex items-center gap-2 cursor-pointer">
              <input v-model="duplicateFormData.mode" type="radio" value="append" class="w-4 h-4 text-primary-600" >
              <span class="text-sm">{{ t('teams_page.duplicate_modal.mode_append') }}</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer">
              <input v-model="duplicateFormData.mode" type="radio" value="replace" class="w-4 h-4 text-primary-600" >
              <span class="text-sm">{{ t('teams_page.duplicate_modal.mode_replace') }}</span>
            </label>
          </div>

          <!-- Warning for replace mode -->
          <div
            v-if="duplicateFormData.mode === 'replace'"
            class="flex items-start gap-3 p-3 bg-amber-50 dark:bg-amber-950 border border-amber-200 dark:border-amber-800 rounded-lg text-amber-800 dark:text-amber-200"
          >
            <UIcon name="heroicons:exclamation-triangle" class="w-6 h-6 shrink-0 mt-0.5" />
            <span class="text-sm">{{ t('teams_page.duplicate_modal.warning_replace') }}</span>
          </div>

          <!-- Copy players -->
          <label class="flex items-center gap-2 cursor-pointer">
            <input v-model="duplicateFormData.copyPlayers" type="checkbox" class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600" >
            <span class="text-sm">{{ t('teams_page.duplicate_modal.copy_players') }}</span>
          </label>
        </div>

        <!-- Footer -->
        <div class="flex justify-end gap-2 mt-6 pt-4 border-t border-header-200 dark:border-header-700">
          <button
            type="button"
            class="px-4 py-2 text-header-900 dark:text-header-50 border border-header-300 dark:border-header-700 hover:bg-header-200 rounded-lg transition-colors"
            @click="duplicateModalOpen = false"
          >
            {{ t('common.cancel') }}
          </button>
          <button
            type="submit"
            class="px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
            :disabled="duplicateFormSaving || !duplicateFormData.sourceCompetition"
          >
            <span v-if="duplicateFormSaving" class="flex items-center gap-2">
              <UIcon name="heroicons:arrow-path" class="w-6 h-6 animate-spin" />
              {{ t('teams_page.duplicate') }}
            </span>
            <span v-else>{{ t('teams_page.duplicate') }}</span>
          </button>
        </div>
      </form>
    </AdminModal>

    <!-- Delete Confirmation Modal -->
    <AdminConfirmModal
      :open="deleteModalOpen"
      :title="t('common.delete')"
      :message="t('teams_page.confirm_delete', { name: teamToDelete?.libelle || '' })"
      :item-name="teamToDelete?.libelle"
      :confirm-text="t('common.delete')"
      :cancel-text="t('common.cancel')"
      :loading="isDeleting"
      danger
      @close="deleteModalOpen = false"
      @confirm="confirmDelete"
    />

    <!-- Bulk Delete Confirmation Modal -->
    <AdminConfirmModal
      :open="bulkDeleteModalOpen"
      :title="t('teams_page.delete_selected')"
      :message="t('teams_page.confirm_delete_multiple', { count: selectedIds.length })"
      :confirm-text="t('common.delete')"
      :cancel-text="t('common.cancel')"
      :loading="isDeleting"
      danger
      @close="bulkDeleteModalOpen = false"
      @confirm="confirmBulkDelete"
    />

    <!-- Init Starters Confirmation Modal -->
    <AdminConfirmModal
      :open="initStartersModalOpen"
      :title="t('teams_page.init_starters')"
      :message="selectedIds.length > 0 ? t('teams_page.confirm_init_starters_selected', { count: selectedIds.length }) : t('teams_page.confirm_init_starters')"
      :confirm-text="t('common.confirm')"
      :cancel-text="t('common.cancel')"
      :loading="specialOpLoading"
      @close="initStartersModalOpen = false"
      @confirm="confirmInitStarters"
    />

    <!-- Update Logos Confirmation Modal -->
    <AdminConfirmModal
      :open="updateLogosModalOpen"
      :title="t('teams_page.update_logos')"
      :message="t('teams_page.confirm_update_logos')"
      :confirm-text="t('common.confirm')"
      :cancel-text="t('common.cancel')"
      :loading="specialOpLoading"
      @close="updateLogosModalOpen = false"
      @confirm="confirmUpdateLogos"
    />

    <!-- Scroll to top -->
    <AdminScrollToTop :title="t('common.scroll_to_top')" />
    <DesignationsScopeModal :target="designationsTarget" @close="designationsTarget = null" />
  </div>
</template>
