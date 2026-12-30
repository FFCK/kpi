<script setup lang="ts">
import { maxProfileOf } from '~/utils/permissions'
import type { Player, AddPlayerFormData, CopyCompositionFormData, AvailableComposition } from '~/types/presence'
import type { PlayerAutocomplete } from '~/types'
import { canGetAdminPdf } from '~/utils/pdf'
import { canChangeStatus, canManageSuspensions, SUSPENDED_STATUS } from '~/utils/cardSuspensions'

definePageMeta({
  layout: 'admin',
  middleware: 'auth'
})

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const api = useApi()
const toast = useToast()
const config = useRuntimeConfig()

const workContext = useWorkContextStore()
const presenceStore = usePresenceStore()

// Extract teamId from route
const teamId = computed(() => parseInt(route.params.teamId as string))

// Permissions
const { canEdit, canCopy } = usePresencePermissions(
  'team',
  computed(() => presenceStore.isLocked)
)
const authStore = useAuthStore()
// The score table (profile 9) works from the match sheets only (PAGE_PRESENCE.md § 1.2)
if (!authStore.can('presence.teamView')) {
  navigateTo('/')
}
// Eligibility rules ("joueur en règle") come from api2 (PlayerEligibilityRules.php)
const { errorLabels, notifyWarnings, notifyIneligible } = useEligibilityMessages()
const eligibility = computed(() => presenceStore.eligibility)
const minPagaie = computed(() => eligibility.value?.minPagaieECA ?? null)
const canOverride = computed(() => authStore.profile <= (eligibility.value?.forceMaxProfile ?? maxProfileOf('presence.override')))

// Errors that block: the advisory ones of the season (2027: paddle colour) are only reported
const blockingErrors = (player: Player): string[] =>
  (player.eligibilityErrors ?? []).filter(code => !(eligibility.value?.advisoryErrors ?? []).includes(code))

// Blocking rules: a non-compliant player cannot take a playing status (-, C) unless forced
const isPlayingStatusLocked = (player: Player): boolean =>
  eligibility.value?.enforcement === 'block' && !!blockingErrors(player).length && !canOverride.value

// Forced status change (profile <= forceMaxProfile) for a non-compliant player
const forceStatusTarget = ref<{ matric: number; value: string; name: string; errors: string[] } | null>(null)
const forceStatusSaving = ref(false)
const canInitStarters = computed(() => authStore.can('presence.initStarters'))

// Init starters state
const initStartersModalOpen = ref(false)
const initStartersLoading = ref(false)

const confirmInitStarters = async () => {
  if (!presenceStore.team || !presenceStore.competition) return
  initStartersLoading.value = true
  try {
    const result = await api.post<{ count: number; matchCount: number }>('/admin/competition-teams/init-starters', {
      season: presenceStore.team.codeSaison,
      competition: presenceStore.competition.code,
      ids: [teamId.value]
    })
    const desc = t('teams_page.success_init_starters_detail', { teams: result.count, matches: result.matchCount })
    toast.add({ title: t('common.success'), description: desc, color: 'success', duration: 4000 })
    initStartersModalOpen.value = false
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message || t('teams_page.error_save'), color: 'error', duration: 3000 })
  } finally {
    initStartersLoading.value = false
  }
}

// Selection state
const selectedPlayerIds = ref<number[]>([])
const selectAll = ref(false)

// Inline editing state
const editingCell = ref<{ matric: number; field: 'numero' | 'capitaine' } | null>(null)
const editingValue = ref('')
const editingOriginalValue = ref('')

// Search filter
const search = ref('')

// Add player modal
const addModalOpen = ref(false)
const addMode = ref<'existing' | 'create'>('existing')
const addFormData = ref<AddPlayerFormData>({ mode: 'existing', capitaine: '-' })
const addFormError = ref('')
const addFormSaving = ref(false)
const playerAutocompleteRef = ref<{ focus: () => void; getSearchQuery: () => string } | null>(null)
const numeroInputRef = ref<HTMLInputElement | null>(null)
const nomInputRef = ref<HTMLInputElement | null>(null)

// National validation failure state (for override flow)
const addFormValidationErrors = ref<string[]>([])
const overrideStatus = ref<'E' | 'A'>('A')

// Player search (existing players)
const selectedPlayer = ref<PlayerAutocomplete | null>(null)
const searchFilterClub = ref('')
const searchFilterSexe = ref('')
const searchFilterArbitre = ref('')

// Duplicate check for new player creation
const duplicateMatches = ref<PlayerAutocomplete[]>([])
let duplicateDebounce: ReturnType<typeof setTimeout> | null = null

const checkDuplicates = async () => {
  const nom = addFormData.value.nom?.trim() || ''
  const prenom = addFormData.value.prenom?.trim() || ''

  if (nom.length < 2 || prenom.length < 2) {
    duplicateMatches.value = []
    return
  }

  try {
    const data = await api.get<PlayerAutocomplete[]>(
      '/admin/operations/autocomplete/players',
      { q: `${nom} ${prenom}`, limit: 5 }
    )
    duplicateMatches.value = data || []
  } catch {
    duplicateMatches.value = []
  }
}

watch(
  () => [addFormData.value.nom, addFormData.value.prenom],
  () => {
    if (addMode.value !== 'create') return
    if (duplicateDebounce) clearTimeout(duplicateDebounce)
    duplicateDebounce = setTimeout(() => checkDuplicates(), 500)
  }
)

// Actions dropdown
// PDF dropdown
const pdfDropdownOpen = ref(false)
const pdfDropdownStyle = ref<{ top: string; left: string }>({ top: '0px', left: '0px' })

const togglePdfDropdown = (event: MouseEvent) => {
  if (pdfDropdownOpen.value) { pdfDropdownOpen.value = false; return }
  const btn = event.currentTarget as HTMLElement
  const rect = btn.getBoundingClientRect()
  const dropdownHeight = 160
  const spaceBelow = window.innerHeight - rect.bottom
  const openAbove = spaceBelow < dropdownHeight + 8
  pdfDropdownStyle.value = {
    top: openAbove ? `${rect.top - dropdownHeight - 4}px` : `${rect.bottom + 4}px`,
    left: `${Math.min(rect.left, window.innerWidth - 220)}px`
  }
  pdfDropdownOpen.value = true
}

const handleClickOutsideActions = (e: MouseEvent) => {
  const target = e.target as HTMLElement
  if (pdfDropdownOpen.value && !target.closest('.pdf-dropdown-trigger') && !target.closest('.pdf-dropdown-menu')) {
    pdfDropdownOpen.value = false
  }
}

// Copy composition modal
const copyModalOpen = ref(false)
const copyFormData = ref<CopyCompositionFormData>({ sourceCompetition: '', sourceSeason: '' })
const availableCompositions = ref<AvailableComposition[]>([])
const loadingCompositions = ref(false)

// Delete modal
const bulkDeleteModalOpen = ref(false)
const isDeleting = ref(false)

// Sibling teams (same competition/season) for quick navigation
const siblingTeams = ref<{ id: number; libelle: string }[]>([])

// Load sibling teams for dropdown
const loadSiblingTeams = async () => {
  if (!presenceStore.competition || !presenceStore.team) return
  try {
    const response = await api.get<{ teams: { id: number; libelle: string }[] }>('/admin/competition-teams', {
      season: presenceStore.team.codeSaison,
      competition: presenceStore.competition.code
    })
    siblingTeams.value = (response.teams || []).map(t => ({ id: t.id, libelle: t.libelle }))
  } catch (error) {
    console.error('Failed to load sibling teams:', error)
  }
}

// Navigate to another team
const navigateToTeam = (newTeamId: number) => {
  if (newTeamId === teamId.value) return
  router.push(`/presence/team/${newTeamId}`)
}

// Keep the page competition filter in sync with the team currently displayed,
// so the Competition selector reflects the real competition (and doesn't auto-navigate).
const syncCompetitionFilter = () => {
  const code = presenceStore.competition?.code
  if (code && workContext.pageCompetitionCode !== code) {
    workContext.setPageCompetition(code)
  }
}

// Competition filter changed: repopulate the Team select with the teams of the newly
// selected competition and jump to the first one.
// The header emits the event without a payload, so read the new code from the store.
// Ignore changes while the page is still initializing (the selector auto-selects on mount).
const onCompetitionChange = async () => {
  const code = workContext.pageCompetitionCode
  if (!presenceStore.initialized || !code || code === presenceStore.competition?.code) return
  try {
    const response = await api.get<{ teams: { id: number; libelle: string }[] }>('/admin/competition-teams', {
      season: workContext.season,
      competition: code
    })
    // Update the Team select immediately so it reflects the selected competition
    siblingTeams.value = (response.teams || []).map(t => ({ id: t.id, libelle: t.libelle }))
    const firstTeam = response.teams?.[0]
    if (firstTeam) {
      router.push(`/presence/team/${firstTeam.id}`)
    } else {
      toast.add({ title: t('common.error'), description: t('teams_page.empty'), color: 'error', duration: 3000 })
    }
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message || t('teams_page.error_load'), color: 'error', duration: 3000 })
  }
}

// Watch route changes to reload when navigating between teams
watch(teamId, async (newId) => {
  if (newId && presenceStore.initialized) {
    await presenceStore.initTeamMode(newId, api)
    syncCompetitionFilter()
    await loadSiblingTeams()
  }
})

// Initialize on mount
onMounted(async () => {
  await workContext.initContext()
  await presenceStore.initTeamMode(teamId.value, api)
  syncCompetitionFilter()
  await loadSiblingTeams()
  document.addEventListener('click', handleClickOutsideActions)
})

onUnmounted(() => {
  document.removeEventListener('click', handleClickOutsideActions)
})

// Computed
const filteredPlayers = computed(() => {
  if (!search.value) return presenceStore.players
  const query = search.value.toLowerCase()
  return presenceStore.players.filter(p =>
    p.nom.toLowerCase().includes(query) ||
    p.prenom.toLowerCase().includes(query) ||
    p.matric.toString().includes(query) ||
    (p.icf && p.icf.toString().includes(query))
  )
})

const activePlayers = computed(() => filteredPlayers.value.filter(p => ['-', 'C'].includes(p.capitaine)))
const coaches = computed(() => filteredPlayers.value.filter(p => p.capitaine === 'E'))
const referees = computed(() => filteredPlayers.value.filter(p => p.capitaine === 'A'))
const inactivePlayers = computed(() => filteredPlayers.value.filter(p => p.capitaine === 'X' || p.capitaine === SUSPENDED_STATUS))

// Season options for copy modal (current + 5 previous)
const seasonOptions = computed(() => {
  const current = parseInt(presenceStore.team?.codeSaison || new Date().getFullYear().toString())
  return Array.from({ length: 6 }, (_, i) => (current - i).toString())
})

// Actions
const toggleSelectAll = () => {
  if (selectAll.value) {
    selectedPlayerIds.value = filteredPlayers.value.map(p => p.matric)
  } else {
    selectedPlayerIds.value = []
  }
}

// Inline editing
const startEdit = (player: Player, field: 'numero' | 'capitaine') => {
  if (!canEdit.value) return
  // Suspended status (S): changed by profiles 1-2 only (FEATURE_CARD_SUSPENSIONS.md S18)
  if (field === 'capitaine' && !canChangeStatus(authStore.profile, player.capitaine)) return
  editingCell.value = { matric: player.matric, field }
  const val = field === 'numero' ? (player.numero || '').toString() : player.capitaine
  editingValue.value = val
  editingOriginalValue.value = val
  nextTick(() => {
    const desktopEl = document.getElementById(`inline-edit-${player.matric}-${field}`)
    const mobileEl = document.getElementById(`mobile-edit-${player.matric}-${field}`)
    // Focus the visible one (desktop is inside hidden lg:block, mobile is inside lg:hidden)
    const el = mobileEl && mobileEl.offsetParent !== null ? mobileEl : desktopEl
    if (el) {
      el.focus()
      if (el instanceof HTMLInputElement) {
        el.select()
      } else if (el instanceof HTMLSelectElement) {
        try { el.showPicker() } catch { /* ignore if unsupported */ }
      }
    }
  })
}

const saveInlineEdit = async () => {
  if (!editingCell.value) return

  const { matric, field } = editingCell.value
  const value = field === 'numero' ? parseInt(editingValue.value) || 0 : editingValue.value

  // Close editing
  editingCell.value = null

  // Only PATCH if value actually changed
  if (String(value) === editingOriginalValue.value) return

  try {
    const warnings = await presenceStore.updatePlayerInline(matric, field, value, api)
    toast.add({ title: t('common.saved'), color: 'success' })
    notifyWarnings(warnings, minPagaie.value)
  } catch (error: unknown) {
    const err = error as { message?: string; errors?: string[]; canForce?: boolean }
    if (field === 'capitaine' && err.errors?.length) {
      if (err.canForce) {
        const player = presenceStore.players.find(p => p.matric === matric)
        forceStatusTarget.value = {
          matric,
          value: String(value),
          name: player ? `${formatNom(player.nom)} ${formatPrenom(player.prenom)}` : String(matric),
          errors: err.errors
        }
      } else {
        toast.add({ title: t('presence.status_change_refused'), description: errorLabels(err.errors, minPagaie.value).join(' · '), color: 'error', duration: 6000 })
      }
      return
    }
    toast.add({ title: t('common.error'), description: err.message, color: 'error' })
  }
}

const confirmForceStatus = async () => {
  if (!forceStatusTarget.value) return
  forceStatusSaving.value = true
  try {
    await presenceStore.updatePlayerInline(forceStatusTarget.value.matric, 'capitaine', forceStatusTarget.value.value, api, true)
    toast.add({ title: t('common.saved'), color: 'success' })
    forceStatusTarget.value = null
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message, color: 'error' })
  } finally {
    forceStatusSaving.value = false
  }
}

const handleInlineKeydown = (e: KeyboardEvent) => {
  if (e.key === 'Enter') {
    saveInlineEdit()
  } else if (e.key === 'Escape') {
    editingCell.value = null
  }
}

const focusAddModalFirstField = () => {
  nextTick(() => {
    if (addMode.value === 'existing') {
      playerAutocompleteRef.value?.focus()
    } else {
      nomInputRef.value?.focus()
    }
  })
}

// Auto-focus first field when modal opens or tab changes
watch(addModalOpen, (open) => { if (open) focusAddModalFirstField() })
watch(addMode, () => focusAddModalFirstField())

// Add player - handle selection from autocomplete
const onPlayerSelected = (player: PlayerAutocomplete | null) => {
  selectedPlayer.value = player
  addFormValidationErrors.value = []
  addFormError.value = ''
  if (player) {
    addFormData.value.matric = player.matric
    nextTick(() => numeroInputRef.value?.focus())
  }
}

// Add player - submit
const addExistingPlayer = async (keepOpen = false) => {
  if (!selectedPlayer.value) return

  addFormSaving.value = true
  addFormError.value = ''
  addFormValidationErrors.value = []

  try {
    const warnings = await presenceStore.addPlayer({
      mode: 'existing',
      matric: selectedPlayer.value.matric,
      numero: addFormData.value.numero,
      capitaine: addFormData.value.capitaine
    }, api)

    toast.add({ title: t('presence.player_added'), color: 'success' })
    notifyWarnings(warnings, minPagaie.value)
    if (keepOpen) {
      resetAddForm(true)
      nextTick(() => playerAutocompleteRef.value?.focus())
    } else {
      addModalOpen.value = false
      resetAddForm()
    }
  } catch (error: unknown) {
    const err = error as { message?: string; errors?: string[] }
    if (err.errors && err.errors.length > 0) {
      addFormValidationErrors.value = err.errors
    } else {
      addFormError.value = err.message || t('presence.add_player_failed')
    }
  } finally {
    addFormSaving.value = false
  }
}

// Add player with override (profile <= 2 only, forced to E or A status)
const addWithOverride = async () => {
  if (!selectedPlayer.value) return

  addFormSaving.value = true
  addFormError.value = ''

  try {
    const warnings = await presenceStore.addPlayer({
      mode: 'existing',
      matric: selectedPlayer.value.matric,
      numero: addFormData.value.numero,
      capitaine: overrideStatus.value,
      forceAdd: true
    }, api)
    notifyWarnings(warnings, minPagaie.value)

    toast.add({ title: t('presence.player_added'), color: 'success' })
    addModalOpen.value = false
    resetAddForm()
  } catch (error: unknown) {
    const err = error as { message?: string; errors?: string[] }
    addFormError.value = err.message || t('presence.add_player_failed')
    addFormValidationErrors.value = []
  } finally {
    addFormSaving.value = false
  }
}

const createNewPlayer = async (keepOpen = false) => {
  if (!addFormData.value.nom || !addFormData.value.prenom || !addFormData.value.sexe) {
    addFormError.value = t('presence.required_fields')
    return
  }

  addFormSaving.value = true
  addFormError.value = ''

  try {
    const warnings = await presenceStore.addPlayer({
      ...addFormData.value
    }, api)

    toast.add({ title: t('presence.player_created'), color: 'success' })
    notifyWarnings(warnings, minPagaie.value)
    if (keepOpen) {
      resetAddForm(true)
      nextTick(() => nomInputRef.value?.focus())
    } else {
      addModalOpen.value = false
      resetAddForm()
    }
  } catch (error: unknown) {
    const err = error as { message?: string; errors?: string[] }
    addFormError.value = err.errors?.length
      ? errorLabels(err.errors, minPagaie.value).join(' · ')
      : err.message || t('presence.create_player_failed')
  } finally {
    addFormSaving.value = false
  }
}

// Select a duplicate match: switch to "existing" tab and pre-select the player
const selectDuplicate = (dup: PlayerAutocomplete) => {
  addMode.value = 'existing'
  addFormData.value.mode = 'existing'
  duplicateMatches.value = []
  onPlayerSelected(dup)
}

const resetAddForm = (keepMode = false) => {
  const mode = keepMode ? addMode.value : 'existing'
  addMode.value = mode as 'existing' | 'create'
  addFormData.value = { mode, capitaine: '-', sexe: undefined, arbitre: '', niveau: '' }
  selectedPlayer.value = null
  addFormError.value = ''
  addFormValidationErrors.value = []
  overrideStatus.value = 'A'
  duplicateMatches.value = []
  if (!keepMode) {
    searchFilterClub.value = ''
    searchFilterSexe.value = ''
    searchFilterArbitre.value = ''
  }
}

// Copy composition
const openCopyModal = async () => {
  copyModalOpen.value = true
  copyFormData.value.sourceSeason = presenceStore.team?.codeSaison || ''
  await loadSourceCompetitions()
}

const loadSourceCompetitions = async () => {
  loadingCompositions.value = true
  try {
    availableCompositions.value = await presenceStore.getAvailableCompositions(
      copyFormData.value.sourceSeason, api
    )
  } catch (error) {
    console.error('Failed to load compositions:', error)
  } finally {
    loadingCompositions.value = false
  }
}

const copyComposition = async () => {
  if (!copyFormData.value.sourceCompetition) return

  try {
    const ineligible = await presenceStore.copyComposition(copyFormData.value, api)
    toast.add({ title: t('presence.composition_copied'), color: 'success' })
    notifyIneligible(ineligible)
    copyModalOpen.value = false
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message, color: 'error' })
  }
}

// Delete
const singleDeleteMatric = ref<number | null>(null)
const singleDeleteModalOpen = ref(false)

// Team navigation of the event for profiles 1–2 and 10 (PAGE_SCRUTINEERING.md § 1.2); ← / → paused while a modal is open
const anyModalOpen = computed(() => addModalOpen.value || copyModalOpen.value || bulkDeleteModalOpen.value
  || singleDeleteModalOpen.value || initStartersModalOpen.value || forceStatusTarget.value !== null)
const navigation = useScrutineeringNavigation(teamId, 'presence', anyModalOpen)
const isSingleDeleting = ref(false)

const confirmBulkDelete = () => {
  if (selectedPlayerIds.value.length === 0) return
  bulkDeleteModalOpen.value = true
}

const bulkDelete = async () => {
  isDeleting.value = true
  try {
    await presenceStore.deletePlayers(selectedPlayerIds.value, api)
    toast.add({
      title: t('presence.players_deleted', { count: selectedPlayerIds.value.length }),
      color: 'success'
    })
    selectedPlayerIds.value = []
    selectAll.value = false
    bulkDeleteModalOpen.value = false
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message, color: 'error' })
  } finally {
    isDeleting.value = false
  }
}

const deletePlayer = (matric: number) => {
  singleDeleteMatric.value = matric
  singleDeleteModalOpen.value = true
}

const confirmSingleDelete = async () => {
  if (singleDeleteMatric.value === null) return
  isSingleDeleting.value = true
  try {
    await presenceStore.deletePlayers([singleDeleteMatric.value], api)
    toast.add({ title: t('presence.player_deleted'), color: 'success' })
    singleDeleteModalOpen.value = false
    singleDeleteMatric.value = null
  } catch (error: unknown) {
    toast.add({ title: t('common.error'), description: (error as { message?: string })?.message, color: 'error' })
  } finally {
    isSingleDeleting.value = false
  }
}

// Format date from "YYYY-MM-DD HH:mm:ss" to "DD/MM/YYYY HH:mm:ss"
// Status label mapping
const statusLabel = (capitaine: string): string => {
  const map: Record<string, string> = {
    '-': '',
    'C': t('presence.status_captain'),
    'E': t('presence.status_coach'),
    'A': t('presence.status_referee'),
    'X': t('presence.status_inactive'),
    'S': t('presence.status_suspended')
  }
  return map[capitaine] ?? capitaine
}

// PDF Links
const pdfLinks = computed(() => {
  if (!presenceStore.team || !presenceStore.competition) return {}

  const params = new URLSearchParams({
    team: teamId.value.toString(),
    compet: presenceStore.competition.code,
    season: presenceStore.team.codeSaison.toString(),
    tz: Intl.DateTimeFormat().resolvedOptions().timeZone
  })

  const links: Record<string, string> = {
    sheet: `${config.public.legacyBaseUrl}/admin/FeuillePresence.php?${params}`,
    photo: `${config.public.legacyBaseUrl}/admin/FeuillePresencePhoto.php?${params}`,
  }
  // Only the documents api2 allows to the profile (PDF_GOTENBERG.md § 7.6, I1 and I2)
  if (canGetAdminPdf(authStore.profile, 'presence', 'visa')) {
    links.visa = `${config.public.legacyBaseUrl}/admin/FeuillePresenceVisa.php?${params}`
  }
  if (canGetAdminPdf(authStore.profile, 'scrutineering-control')) {
    links.controle = `${config.public.legacyBaseUrl}/admin/FeuilleControle.php?${params}`
  }
  return links
})
</script>

<template>
  <div>
    <!-- Page Header -->
    <AdminPageHeader
      :title="t('presence.title_team')"
      :competition-filtered-codes="workContext.pageFilteredCompetitionCodes"
      :has-notices="!!presenceStore.isLocked"
      @competition-change="onCompetitionChange"
    >
      <template #badges>
        <div v-if="presenceStore.team" class="flex flex-wrap items-center gap-2 text-sm">
          <span class="text-header-600 dark:text-header-300">{{ presenceStore.competition?.code }} - {{ presenceStore.team.codeSaison }}</span>
          <span class="text-header-600 dark:text-header-300">&bull;</span>
          <!-- Team dropdown selector (replaced by the event team navigation when it is shown) -->
          <select
            v-if="siblingTeams.length >= 2 && navigation.teams.value.length === 0"
            :value="teamId"
            class="font-semibold text-header-900 dark:text-header-50 border border-header-300 dark:border-header-700 rounded-md px-2 py-1 text-sm bg-white dark:bg-header-900 hover:border-primary-400 focus:border-primary-500 focus:ring-2 focus:ring-primary-200 cursor-pointer max-w-xs"
            @change="navigateToTeam(Number(($event.target as HTMLSelectElement).value))"
          >
            <option
              v-for="st in siblingTeams"
              :key="st.id"
              :value="st.id"
            >
              {{ st.libelle }}
            </option>
          </select>
          <span v-else class="font-semibold text-header-900 dark:text-header-50">{{ presenceStore.team.libelle }}</span>
        </div>

        <div v-if="presenceStore.competition" class="flex items-center gap-2 flex-wrap">
          <span
            v-if="presenceStore.competition.codeNiveau"
            class="px-2 py-1 text-sm font-medium rounded bg-primary-100 dark:bg-primary-950 text-primary-800 dark:text-primary-200"
          >
            {{ presenceStore.competition.codeNiveau }}
          </span>

          <!-- National competition badge -->
          <span
            v-if="presenceStore.isNationalCompetition"
            class="px-2 py-1 text-sm font-medium rounded bg-purple-100 dark:bg-purple-950 text-purple-800 dark:text-purple-200 flex items-center gap-1"
            :title="t('presence.national_validation_required')"
          >
            <UIcon name="i-heroicons-shield-check" class="w-3 h-3" />
            {{ t('common.national') }}
          </span>

          <!-- Regional competition badge (eligibility rules as warnings only) -->
          <span
            v-if="presenceStore.isRegionalCompetition"
            class="px-2 py-1 text-sm font-medium rounded bg-amber-100 dark:bg-amber-950 text-amber-800 dark:text-amber-200 flex items-center gap-1"
            :title="t('presence.regional_validation_warning')"
          >
            <UIcon name="i-heroicons-shield-exclamation" class="w-3 h-3" />
            {{ t('presence.regional_control') }}
          </span>

          <!-- Lock indicator -->
          <div
            v-if="presenceStore.isLocked"
            class="flex items-center gap-1 px-2 py-1 rounded bg-danger-50 dark:bg-danger-950 text-danger-700 dark:text-danger-300"
            :title="t('presence.competition_locked')"
          >
            <UIcon name="heroicons:lock-closed-solid" class="w-6 h-6" />
            <span class="text-sm font-medium">{{ t('common.locked') }}</span>
          </div>
          <UIcon
            v-else
            name="heroicons:lock-open-solid"
            class="w-6 h-6 text-header-600 dark:text-header-300"
            :title="t('common.unlocked')"
          />
        </div>
      </template>

      <template #notices>
        <div
          v-if="presenceStore.isLocked"
          class="flex items-center gap-2 p-2 bg-amber-50 dark:bg-amber-950 border border-amber-200 dark:border-amber-900 rounded text-sm text-amber-800 dark:text-amber-200"
        >
          <UIcon name="heroicons:exclamation-triangle" class="w-4 h-4 shrink-0" />
          {{ t('presence.competition_locked_notice') }}
        </div>
      </template>
    </AdminPageHeader>

    <AdminScrutineeringTeamNav v-if="navigation.enabled.value" :navigation="navigation" :team-id="teamId" view="presence" />

    <!-- Toolbar -->
    <AdminToolbar
      v-model:search="search"
      :search-placeholder="t('presence.search_player')"
      :add-label="t('presence.add_player')"
      add-perm="presence.teamWrite"
      bulk-delete-perm="presence.teamWrite"
      :show-add="canEdit"
      :show-bulk-delete="canEdit"
      :bulk-delete-label="t('common.delete_selected')"
      :selected-count="selectedPlayerIds.length"
      @add="addModalOpen = true"
      @bulk-delete="confirmBulkDelete"
    >
      <template #before-search>
        <!-- Refresh button -->
        <button
          class="flex items-center gap-1.5 px-3 py-2 text-sm font-medium text-header-900 dark:text-header-50 bg-white dark:bg-header-900 border border-header-300 dark:border-header-700 rounded-lg hover:bg-header-50 dark:hover:bg-header-800"
          :title="t('common.refresh')"
          @click="presenceStore.initTeamMode(teamId, api)"
        >
          <UIcon name="heroicons:arrow-path" class="w-5 h-5 text-header-600 dark:text-header-300" />
        </button>

        <!-- PDF dropdown -->
        <button
          v-if="Object.keys(pdfLinks).length > 0"
          class="pdf-dropdown-trigger px-3 py-2 border border-header-300 dark:border-header-700 text-header-900 dark:text-header-50 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 transition-colors text-sm flex items-center gap-1"
          @click="togglePdfDropdown($event)"
        >
          <UIcon name="heroicons:document-text" class="w-5 h-5" />
          {{ t('common.pdf_editions') }}
          <UIcon name="heroicons:chevron-down" class="w-4 h-4" />
        </button>
      </template>

      <template #right>
        <!-- Init starters button -->
        <RightsBadge v-if="canInitStarters" perm="presence.initStarters" />
        <button
          v-if="canInitStarters"
          class="px-3 py-2 border border-header-300 dark:border-header-700 text-header-900 dark:text-header-50 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 transition-colors text-sm flex items-center gap-1"
          @click="initStartersModalOpen = true"
        >
          <UIcon name="heroicons:user-group" class="w-5 h-5" />
          {{ t('teams_page.init_starters') }}
        </button>

        <!-- Copy from button -->
        <button
          v-if="canCopy"
          class="px-3 py-2 border border-header-300 dark:border-header-700 text-header-900 dark:text-header-50 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 transition-colors text-sm flex items-center gap-1"
          @click="openCopyModal"
        >
          <UIcon name="heroicons:document-duplicate" class="w-5 h-5" />
          {{ t('presence.copy_from') }}
        </button>
      </template>
    </AdminToolbar>

    <!-- PDF dropdown (teleported to body to avoid overflow clipping) -->
    <Teleport to="body">
      <div
        v-if="pdfDropdownOpen"
        class="pdf-dropdown-menu fixed w-52 bg-white dark:bg-header-900 rounded-lg shadow-lg border border-header-200 dark:border-header-700 z-50"
        :style="pdfDropdownStyle"
      >
        <a
          v-for="(link, key) in pdfLinks"
          :key="key"
          :href="link"
          target="_blank"
          class="block px-3 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800 first:rounded-t-lg last:rounded-b-lg"
          @click="pdfDropdownOpen = false"
        >
          {{ t(`presence.pdf_${key}`) }}
        </a>
      </div>
    </Teleport>

    <!-- Loading state -->
    <div v-if="presenceStore.loading" class="text-center py-12">
      <UIcon name="i-heroicons-arrow-path" class="w-8 h-8 animate-spin mx-auto text-primary-600 dark:text-primary-300" />
      <p class="mt-2 text-sm text-header-600 dark:text-header-300">{{ t('common.loading') }}</p>
    </div>

    <!-- Empty state -->
    <div v-else-if="filteredPlayers.length === 0" class="text-center py-12 bg-white dark:bg-header-900 rounded-lg shadow">
      <UIcon name="i-heroicons-user-group" class="w-12 h-12 mx-auto text-header-600 dark:text-header-300" />
      <p class="mt-2 text-sm text-header-600 dark:text-header-300">{{ t('presence.no_players') }}</p>
    </div>

    <!-- Desktop Table -->
    <div v-else class="hidden lg:block bg-white dark:bg-header-900 rounded-lg shadow overflow-x-auto">
      <table class="min-w-full divide-y divide-header-200 dark:divide-header-700">
        <thead class="bg-header-50 dark:bg-header-900">
          <tr>
            <th v-if="canEdit" class="w-10 px-3 py-1">
              <input
                v-model="selectAll"
                type="checkbox"
                class="rounded border-header-300 dark:border-header-700"
                @change="toggleSelectAll"
              >
            </th>
            <th class="w-16 px-3 py-1 text-center text-sm font-medium text-header-600 dark:text-header-300 uppercase">#</th>
            <th class="w-24 px-3 py-1 text-left text-sm font-medium text-header-600 dark:text-header-300 uppercase">{{ t('presence.status') }}</th>
            <th class="px-3 py-1 text-left text-sm font-medium text-header-600 dark:text-header-300 uppercase">{{ t('common.last_name') }}</th>
            <th class="px-3 py-1 text-left text-sm font-medium text-header-600 dark:text-header-300 uppercase">{{ t('common.first_name') }}</th>
            <th class="px-3 py-1 text-center text-sm font-medium text-header-600 dark:text-header-300 uppercase">{{ t('common.license') }}</th>
            <th class="px-3 py-1 text-center text-sm font-medium text-header-600 dark:text-header-300 uppercase">{{ t('common.club') }}</th>
            <th class="px-3 py-1 text-center text-sm font-medium text-header-600 dark:text-header-300 uppercase">{{ t('common.category') }}</th>
            <th v-if="presenceStore.isNationalCompetition" class="px-3 py-1 text-center text-sm font-medium text-header-600 dark:text-header-300 uppercase" :title="t('presence.surclassement')">{{ t('presence.surclassement') }}</th>
            <th class="px-3 py-1 text-center text-sm font-medium text-header-600 dark:text-header-300 uppercase">{{ t('common.paddle') }}</th>
            <th class="px-3 py-1 text-center text-sm font-medium text-header-600 dark:text-header-300 uppercase">{{ t('common.certificate') }}</th>
            <th class="px-3 py-1 text-center text-sm font-medium text-header-600 dark:text-header-300 uppercase">{{ t('presence.status_referee') }}</th>
            <th v-if="canEdit" class="w-16 px-3 py-1"/>
          </tr>
        </thead>

        <tbody class="bg-white dark:bg-header-900 divide-y divide-header-200 dark:divide-header-700">
          <!-- Active players (-, C) -->
          <tr
            v-for="player in activePlayers"
            :key="player.matric"
            class="hover:bg-header-50 dark:hover:bg-header-800"
            :class="{ 'bg-warning-100 dark:bg-warning-900': player.capitaine === 'C' }"
          >
            <td v-if="canEdit" class="px-3 py-1">
              <input
                v-model="selectedPlayerIds"
                type="checkbox"
                :value="player.matric"
                class="rounded border-header-300 dark:border-header-700"
              >
            </td>

            <!-- Numero (inline edit) -->
            <td class="px-3 py-1 text-sm text-header-900 dark:text-header-50 text-center">
              <span
                v-if="editingCell?.matric !== player.matric || editingCell?.field !== 'numero'"
                :class="canEdit ? 'editable-cell' : ''"
                @click="canEdit && startEdit(player, 'numero')"
              >
                {{ player.numero || '-' }}
              </span>
              <input
                v-else
                :id="`inline-edit-${player.matric}-numero`"
                v-model.number="editingValue"
                type="number"
                min="0"
                max="99"
                class="w-16 px-2 py-1 border border-primary-400 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded text-sm focus:ring-2 focus:ring-primary-500"
                @keydown="handleInlineKeydown"
                @blur="saveInlineEdit"
              >
            </td>

            <!-- Capitaine (inline edit) -->
            <td class="px-3 py-1 text-sm">
              <span
                v-if="editingCell?.matric !== player.matric || editingCell?.field !== 'capitaine'"
                :class="canEdit ? 'editable-cell' : ''"
                @click="canEdit && startEdit(player, 'capitaine')"
              >
                {{ statusLabel(player.capitaine) }}
              </span>
              <select
                v-else
                :id="`inline-edit-${player.matric}-capitaine`"
                v-model="editingValue"
                class="px-2 py-1 border border-primary-400 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded text-sm focus:ring-2 focus:ring-primary-500"
                @blur="saveInlineEdit"
              >
                <option value="-" :disabled="isPlayingStatusLocked(player)">{{ t('presence.status_player') }}</option>
                <option value="C" :disabled="isPlayingStatusLocked(player)">{{ t('presence.status_captain') }}</option>
                <option value="E">{{ t('presence.status_coach') }}</option>
                <option value="A">{{ t('presence.status_referee') }}</option>
                <option value="X">{{ t('presence.status_inactive') }}</option>
                  <option v-if="canManageSuspensions(authStore.profile)" value="S">{{ t('presence.status_suspended') }}</option>
              </select>
            </td>

            <td class="px-3 py-1 text-sm font-medium text-header-900 dark:text-header-50">{{ formatNom(player.nom) }}<AdminEligibilityBadge :errors="player.eligibilityErrors" :enforcement="eligibility?.enforcement" :min-pagaie="minPagaie" :advisory-errors="eligibility?.advisoryErrors" :playing="['-', 'C'].includes(player.capitaine)" /></td>
            <td class="px-3 py-1 text-sm text-header-900 dark:text-header-50">{{ formatPrenom(player.prenom) }}</td>
            <td class="px-3 py-1 text-sm text-header-600 dark:text-header-300 font-mono text-center">
              <AdminPresenceComplianceCell :player="player" :season="presenceStore.team?.codeSaison ?? ''" :enforcement="eligibility?.enforcement" :min-pagaie="minPagaie" :advisory-errors="eligibility?.advisoryErrors" field="licence" />
            </td>
            <td class="px-3 py-1 text-sm text-header-600 dark:text-header-300 text-center">
              <NuxtLink
                :to="`/clubs?code=${player.numeroClub}`"
                class="link-value"
                :title="t('teams_page.columns.club')"
              >
                {{ player.numeroClub }}
              </NuxtLink>
            </td>
            <td class="px-3 py-1 text-sm text-header-600 dark:text-header-300 text-center"><AdminAgeCategory :code="player.categ" :sexe="player.sexe" :warnings="player.eligibilityWarnings" /></td>

            <!-- Surclassement (national competitions only) -->
            <td v-if="presenceStore.isNationalCompetition" class="px-3 py-1 text-sm text-center">
              <UIcon
                v-if="player.surclassementNeeded && !player.surclassementOk"
                name="i-heroicons-x-circle-solid"
                class="w-7 h-7 align-middle text-danger-600 dark:text-danger-300"
                :title="t('presence.surclassement_missing')"
              />
              <UIcon
                v-else-if="player.surclassementNeeded && player.surclassementOk"
                name="i-heroicons-check-circle-solid"
                class="w-7 h-7 align-middle text-success-700 dark:text-success-300"
                :title="t('presence.surclassement_ok')"
              />
            </td>

            <!-- Pagaie with validation -->
            <td class="px-3 py-1 text-sm text-center"><AdminPresenceComplianceCell :player="player" :season="presenceStore.team?.codeSaison ?? ''" :enforcement="eligibility?.enforcement" :min-pagaie="minPagaie" :advisory-errors="eligibility?.advisoryErrors" field="pagaie" /></td>

            <!-- Certificate -->
            <td class="px-3 py-1 text-sm text-center"><AdminPresenceComplianceCell :player="player" :season="presenceStore.team?.codeSaison ?? ''" :enforcement="eligibility?.enforcement" :min-pagaie="minPagaie" :advisory-errors="eligibility?.advisoryErrors" field="certif" /></td>

            <!-- Arbitre -->
            <td class="px-3 py-1 text-sm text-header-600 dark:text-header-300 text-center font-mono">
              {{ [player.arbitre, player.niveau].filter(Boolean).join('-') || '' }}
            </td>

            <!-- Actions -->
            <td v-if="canEdit" class="px-3 py-1 text-right">
              <button
                class="text-danger-600 dark:text-danger-300 hover:text-danger-800 dark:hover:text-danger-200"
                @click="deletePlayer(player.matric)"
              >
                <UIcon name="i-heroicons-trash" class="w-6 h-6" />
              </button>
            </td>
          </tr>

          <!-- Coaches (E) -->
          <template v-if="coaches.length > 0">
            <tr class="bg-header-800">
              <td :colspan="(canEdit ? 12 : 11) + (presenceStore.isNationalCompetition ? 1 : 0)" class="px-3 py-1 text-sm text-header-50 text-center">
                {{ t('presence.section_coaches') }}
              </td>
            </tr>
            <tr
              v-for="player in coaches"
              :key="player.matric"
              class="hover:bg-header-50 dark:hover:bg-header-800 bg-orange-100/50 dark:bg-orange-950/40"
            >
              <td v-if="canEdit" class="px-3 py-1">
                <input v-model="selectedPlayerIds" type="checkbox" :value="player.matric" class="rounded border-header-300 dark:border-header-700" >
              </td>
              <!-- Numero (inline edit) -->
              <td class="px-3 py-1 text-sm text-header-900 dark:text-header-50 text-center">
                <span
                  v-if="editingCell?.matric !== player.matric || editingCell?.field !== 'numero'"
                  :class="canEdit ? 'editable-cell' : ''"
                  @click="canEdit && startEdit(player, 'numero')"
                >
                  {{ player.numero || '-' }}
                </span>
                <input
                  v-else
                  :id="`inline-edit-${player.matric}-numero`"
                  v-model.number="editingValue"
                  type="number" min="0" max="99"
                  class="w-16 px-2 py-1 border border-primary-400 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded text-sm focus:ring-2 focus:ring-primary-500"
                  @keydown="handleInlineKeydown"
                  @blur="saveInlineEdit"
                >
              </td>
              <!-- Capitaine (inline edit) -->
              <td class="px-3 py-1 text-sm">
                <span
                  v-if="editingCell?.matric !== player.matric || editingCell?.field !== 'capitaine'"
                  :class="canEdit ? 'editable-cell' : ''"
                  @click="canEdit && startEdit(player, 'capitaine')"
                >
                  {{ statusLabel(player.capitaine) }}
                </span>
                <select
                  v-else
                  :id="`inline-edit-${player.matric}-capitaine`"
                  v-model="editingValue"
                  class="px-2 py-1 border border-primary-400 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded text-sm focus:ring-2 focus:ring-primary-500"
                  @change="saveInlineEdit"
                  @blur="saveInlineEdit"
                >
                  <option value="-" :disabled="isPlayingStatusLocked(player)">{{ t('presence.status_player') }}</option>
                  <option value="C" :disabled="isPlayingStatusLocked(player)">{{ t('presence.status_captain') }}</option>
                  <option value="E">{{ t('presence.status_coach') }}</option>
                  <option value="A">{{ t('presence.status_referee') }}</option>
                  <option value="X">{{ t('presence.status_inactive') }}</option>
                  <option v-if="canManageSuspensions(authStore.profile)" value="S">{{ t('presence.status_suspended') }}</option>
                </select>
              </td>
              <td class="px-3 py-1 text-sm font-medium text-header-900 dark:text-header-50">{{ formatNom(player.nom) }}<AdminEligibilityBadge :errors="player.eligibilityErrors" :enforcement="eligibility?.enforcement" :min-pagaie="minPagaie" :advisory-errors="eligibility?.advisoryErrors" :playing="['-', 'C'].includes(player.capitaine)" /></td>
              <td class="px-3 py-1 text-sm text-header-900 dark:text-header-50">{{ formatPrenom(player.prenom) }}</td>
              <td class="px-3 py-1 text-sm text-header-600 dark:text-header-300 font-mono text-center">
                <AdminPresenceComplianceCell :player="player" :season="presenceStore.team?.codeSaison ?? ''" :enforcement="eligibility?.enforcement" :min-pagaie="minPagaie" :advisory-errors="eligibility?.advisoryErrors" field="licence" />
              </td>
              <td class="px-3 py-1 text-sm text-header-600 dark:text-header-300 text-center">
                <NuxtLink
                  :to="`/clubs?code=${player.numeroClub}`"
                  class="link-value"
                  :title="t('teams_page.columns.club')"
                >
                  {{ player.numeroClub }}
                </NuxtLink>
              </td>
              <td class="px-3 py-1 text-sm text-header-600 dark:text-header-300 text-center"><AdminAgeCategory :code="player.categ" :sexe="player.sexe" :warnings="player.eligibilityWarnings" /></td>
              <td v-if="presenceStore.isNationalCompetition" class="px-3 py-1 text-sm text-center">
                <UIcon
                  v-if="player.surclassementNeeded && !player.surclassementOk"
                  name="i-heroicons-x-circle-solid"
                  class="w-7 h-7 align-middle text-danger-600 dark:text-danger-300"
                  :title="t('presence.surclassement_missing')"
                />
                <UIcon
                  v-else-if="player.surclassementNeeded && player.surclassementOk"
                  name="i-heroicons-check-circle-solid"
                  class="w-7 h-7 align-middle text-success-700 dark:text-success-300"
                  :title="t('presence.surclassement_ok')"
                />
              </td>
              <td class="px-3 py-1 text-sm text-center"><AdminPresenceComplianceCell :player="player" :season="presenceStore.team?.codeSaison ?? ''" :enforcement="eligibility?.enforcement" :min-pagaie="minPagaie" :advisory-errors="eligibility?.advisoryErrors" field="pagaie" /></td>
              <td class="px-3 py-1 text-sm text-center"><AdminPresenceComplianceCell :player="player" :season="presenceStore.team?.codeSaison ?? ''" :enforcement="eligibility?.enforcement" :min-pagaie="minPagaie" :advisory-errors="eligibility?.advisoryErrors" field="certif" /></td>
              <td class="px-3 py-1 text-sm text-header-600 dark:text-header-300 text-center font-mono">
                {{ [player.arbitre, player.niveau].filter(Boolean).join('-') || '' }}
              </td>
              <td v-if="canEdit" class="px-3 py-1 text-right">
                <button class="text-danger-600 dark:text-danger-300 hover:text-danger-800 dark:hover:text-danger-200" @click="deletePlayer(player.matric)">
                  <UIcon name="i-heroicons-trash" class="w-6 h-6" />
                </button>
              </td>
            </tr>
          </template>

          <!-- Referees (A) -->
          <template v-if="referees.length > 0">
            <tr class="bg-header-800">
              <td :colspan="(canEdit ? 12 : 11) + (presenceStore.isNationalCompetition ? 1 : 0)" class="px-3 py-1 text-sm text-header-50 text-center">
                {{ t('presence.section_referees') }}
              </td>
            </tr>
            <tr
              v-for="player in referees"
              :key="player.matric"
              class="hover:bg-header-50 dark:hover:bg-header-800 bg-primary-100 dark:bg-primary-950"
            >
              <td v-if="canEdit" class="px-3 py-1">
                <input v-model="selectedPlayerIds" type="checkbox" :value="player.matric" class="rounded border-header-300 dark:border-header-700" >
              </td>
              <!-- Numero (inline edit) -->
              <td class="px-3 py-1 text-sm text-header-900 dark:text-header-50 text-center">
                <span
                  v-if="editingCell?.matric !== player.matric || editingCell?.field !== 'numero'"
                  :class="canEdit ? 'editable-cell' : ''"
                  @click="canEdit && startEdit(player, 'numero')"
                >
                  {{ player.numero || '-' }}
                </span>
                <input
                  v-else
                  :id="`inline-edit-${player.matric}-numero`"
                  v-model.number="editingValue"
                  type="number" min="0" max="99"
                  class="w-16 px-2 py-1 border border-primary-400 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded text-sm focus:ring-2 focus:ring-primary-500"
                  @keydown="handleInlineKeydown"
                  @blur="saveInlineEdit"
                >
              </td>
              <!-- Capitaine (inline edit) -->
              <td class="px-3 py-1 text-sm">
                <span
                  v-if="editingCell?.matric !== player.matric || editingCell?.field !== 'capitaine'"
                  :class="canEdit ? 'editable-cell' : ''"
                  @click="canEdit && startEdit(player, 'capitaine')"
                >
                  {{ statusLabel(player.capitaine) }}
                </span>
                <select
                  v-else
                  :id="`inline-edit-${player.matric}-capitaine`"
                  v-model="editingValue"
                  class="px-2 py-1 border border-primary-400 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded text-sm focus:ring-2 focus:ring-primary-500"
                  @change="saveInlineEdit"
                  @blur="saveInlineEdit"
                >
                  <option value="-" :disabled="isPlayingStatusLocked(player)">{{ t('presence.status_player') }}</option>
                  <option value="C" :disabled="isPlayingStatusLocked(player)">{{ t('presence.status_captain') }}</option>
                  <option value="E">{{ t('presence.status_coach') }}</option>
                  <option value="A">{{ t('presence.status_referee') }}</option>
                  <option value="X">{{ t('presence.status_inactive') }}</option>
                  <option v-if="canManageSuspensions(authStore.profile)" value="S">{{ t('presence.status_suspended') }}</option>
                </select>
              </td>
              <td class="px-3 py-1 text-sm font-medium text-header-900 dark:text-header-50">{{ formatNom(player.nom) }}<AdminEligibilityBadge :errors="player.eligibilityErrors" :enforcement="eligibility?.enforcement" :min-pagaie="minPagaie" :advisory-errors="eligibility?.advisoryErrors" :playing="['-', 'C'].includes(player.capitaine)" /></td>
              <td class="px-3 py-1 text-sm text-header-900 dark:text-header-50">{{ formatPrenom(player.prenom) }}</td>
              <td class="px-3 py-1 text-sm text-header-600 dark:text-header-300 font-mono text-center">
                <AdminPresenceComplianceCell :player="player" :season="presenceStore.team?.codeSaison ?? ''" :enforcement="eligibility?.enforcement" :min-pagaie="minPagaie" :advisory-errors="eligibility?.advisoryErrors" field="licence" />
              </td>
              <td class="px-3 py-1 text-sm text-header-600 dark:text-header-300 text-center">
                <NuxtLink
                  :to="`/clubs?code=${player.numeroClub}`"
                  class="link-value"
                  :title="t('teams_page.columns.club')"
                >
                  {{ player.numeroClub }}
                </NuxtLink>
              </td>
              <td class="px-3 py-1 text-sm text-header-600 dark:text-header-300 text-center"><AdminAgeCategory :code="player.categ" :sexe="player.sexe" :warnings="player.eligibilityWarnings" /></td>
              <td v-if="presenceStore.isNationalCompetition" class="px-3 py-1 text-sm text-center">
                <UIcon
                  v-if="player.surclassementNeeded && !player.surclassementOk"
                  name="i-heroicons-x-circle-solid"
                  class="w-7 h-7 align-middle text-danger-600 dark:text-danger-300"
                  :title="t('presence.surclassement_missing')"
                />
                <UIcon
                  v-else-if="player.surclassementNeeded && player.surclassementOk"
                  name="i-heroicons-check-circle-solid"
                  class="w-7 h-7 align-middle text-success-700 dark:text-success-300"
                  :title="t('presence.surclassement_ok')"
                />
              </td>
              <td class="px-3 py-1 text-sm text-center"><AdminPresenceComplianceCell :player="player" :season="presenceStore.team?.codeSaison ?? ''" :enforcement="eligibility?.enforcement" :min-pagaie="minPagaie" :advisory-errors="eligibility?.advisoryErrors" field="pagaie" /></td>
              <td class="px-3 py-1 text-sm text-center"><AdminPresenceComplianceCell :player="player" :season="presenceStore.team?.codeSaison ?? ''" :enforcement="eligibility?.enforcement" :min-pagaie="minPagaie" :advisory-errors="eligibility?.advisoryErrors" field="certif" /></td>
              <td class="px-3 py-1 text-sm text-header-600 dark:text-header-300 text-center font-mono">
                {{ [player.arbitre, player.niveau].filter(Boolean).join('-') || '' }}
              </td>
              <td v-if="canEdit" class="px-3 py-1 text-right">
                <button class="text-danger-600 dark:text-danger-300 hover:text-danger-800 dark:hover:text-danger-200" @click="deletePlayer(player.matric)">
                  <UIcon name="i-heroicons-trash" class="w-6 h-6" />
                </button>
              </td>
            </tr>
          </template>

          <!-- Inactive players (X) -->
          <template v-if="inactivePlayers.length > 0">
            <tr class="bg-header-800">
              <td :colspan="(canEdit ? 12 : 11) + (presenceStore.isNationalCompetition ? 1 : 0)" class="px-3 py-1 text-sm text-header-50 text-center">
                {{ t('presence.section_inactive') }}
              </td>
            </tr>
            <tr
              v-for="player in inactivePlayers"
              :key="player.matric"
              class="bg-header-100 dark:bg-header-800/60 opacity-80 italic"
            >
              <td v-if="canEdit" class="px-3 py-1">
                <input v-model="selectedPlayerIds" type="checkbox" :value="player.matric" class="rounded border-header-300 dark:border-header-700" >
              </td>
              <!-- Numero (inline edit) -->
              <td class="px-3 py-1 text-sm text-header-900 dark:text-header-50 text-center">
                <span
                  v-if="editingCell?.matric !== player.matric || editingCell?.field !== 'numero'"
                  :class="canEdit ? 'editable-cell' : ''"
                  @click="canEdit && startEdit(player, 'numero')"
                >
                  {{ player.numero || '-' }}
                </span>
                <input
                  v-else
                  :id="`inline-edit-${player.matric}-numero`"
                  v-model.number="editingValue"
                  type="number" min="0" max="99"
                  class="w-16 px-2 py-1 border border-primary-400 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded text-sm focus:ring-2 focus:ring-primary-500"
                  @keydown="handleInlineKeydown"
                  @blur="saveInlineEdit"
                >
              </td>
              <!-- Capitaine (inline edit) -->
              <td class="px-3 py-1 text-sm text-header-900 dark:text-header-50">
                <span
                  v-if="editingCell?.matric !== player.matric || editingCell?.field !== 'capitaine'"
                  :class="canEdit ? 'editable-cell' : ''"
                  @click="canEdit && startEdit(player, 'capitaine')"
                >
                  {{ statusLabel(player.capitaine) }}
                </span>
                <select
                  v-else
                  :id="`inline-edit-${player.matric}-capitaine`"
                  v-model="editingValue"
                  class="px-2 py-1 border border-primary-400 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded text-sm focus:ring-2 focus:ring-primary-500"
                  @change="saveInlineEdit"
                  @blur="saveInlineEdit"
                >
                  <option value="-" :disabled="isPlayingStatusLocked(player)">{{ t('presence.status_player') }}</option>
                  <option value="C" :disabled="isPlayingStatusLocked(player)">{{ t('presence.status_captain') }}</option>
                  <option value="E">{{ t('presence.status_coach') }}</option>
                  <option value="A">{{ t('presence.status_referee') }}</option>
                  <option value="X">{{ t('presence.status_inactive') }}</option>
                  <option v-if="canManageSuspensions(authStore.profile)" value="S">{{ t('presence.status_suspended') }}</option>
                </select>
              </td>
              <td class="px-3 py-1 text-sm font-medium text-header-900 dark:text-header-50">{{ formatNom(player.nom) }}<AdminEligibilityBadge :errors="player.eligibilityErrors" :enforcement="eligibility?.enforcement" :min-pagaie="minPagaie" :advisory-errors="eligibility?.advisoryErrors" :playing="['-', 'C'].includes(player.capitaine)" /></td>
              <td class="px-3 py-1 text-sm text-header-900 dark:text-header-50">{{ formatPrenom(player.prenom) }}</td>
              <td class="px-3 py-1 text-sm text-header-600 dark:text-header-300 font-mono text-center">
                <AdminPresenceComplianceCell :player="player" :season="presenceStore.team?.codeSaison ?? ''" :enforcement="eligibility?.enforcement" :min-pagaie="minPagaie" :advisory-errors="eligibility?.advisoryErrors" field="licence" />
              </td>
              <td class="px-3 py-1 text-sm text-header-600 dark:text-header-300 text-center">
                <NuxtLink
                  :to="`/clubs?code=${player.numeroClub}`"
                  class="link-value"
                  :title="t('teams_page.columns.club')"
                >
                  {{ player.numeroClub }}
                </NuxtLink>
              </td>
              <td class="px-3 py-1 text-sm text-header-600 dark:text-header-300 text-center"><AdminAgeCategory :code="player.categ" :sexe="player.sexe" :warnings="player.eligibilityWarnings" /></td>
              <td v-if="presenceStore.isNationalCompetition" class="px-3 py-1 text-sm text-center">
                <UIcon
                  v-if="player.surclassementNeeded && !player.surclassementOk"
                  name="i-heroicons-x-circle-solid"
                  class="w-7 h-7 align-middle text-danger-600 dark:text-danger-300"
                  :title="t('presence.surclassement_missing')"
                />
                <UIcon
                  v-else-if="player.surclassementNeeded && player.surclassementOk"
                  name="i-heroicons-check-circle-solid"
                  class="w-7 h-7 align-middle text-success-700 dark:text-success-300"
                  :title="t('presence.surclassement_ok')"
                />
              </td>
              <td class="px-3 py-1 text-sm text-center"><AdminPresenceComplianceCell :player="player" :season="presenceStore.team?.codeSaison ?? ''" :enforcement="eligibility?.enforcement" :min-pagaie="minPagaie" :advisory-errors="eligibility?.advisoryErrors" field="pagaie" /></td>
              <td class="px-3 py-1 text-sm text-center"><AdminPresenceComplianceCell :player="player" :season="presenceStore.team?.codeSaison ?? ''" :enforcement="eligibility?.enforcement" :min-pagaie="minPagaie" :advisory-errors="eligibility?.advisoryErrors" field="certif" /></td>
              <td class="px-3 py-1 text-sm text-header-600 dark:text-header-300 text-center font-mono">
                {{ [player.arbitre, player.niveau].filter(Boolean).join('-') || '' }}
              </td>
              <td v-if="canEdit" class="px-3 py-1 text-right">
                <button class="text-danger-600 dark:text-danger-300 hover:text-danger-800 dark:hover:text-danger-200" @click="deletePlayer(player.matric)">
                  <UIcon name="i-heroicons-trash" class="w-6 h-6" />
                </button>
              </td>
            </tr>
          </template>
        </tbody>
      </table>

      <!-- Footer -->
      <div class="px-4 py-1 bg-header-50 dark:bg-header-900 border-t border-header-200 dark:border-header-700 text-sm text-header-900 dark:text-header-50">
        <div class="flex items-center justify-between">
          <div>
            {{ t('presence.total_players', { count: presenceStore.players.length }) }}
          </div>
        </div>
      </div>
    </div>

    <!-- Notice + last update (desktop & mobile) -->
    <div v-if="!presenceStore.loading && filteredPlayers.length >= 0" class="mt-3 space-y-2">
      <div class="px-4 py-3 bg-blue-50 dark:bg-blue-950 border border-blue-200 dark:border-blue-900 rounded-lg text-sm text-blue-800 dark:text-blue-200 text-center space-y-1">
        <p>{{ t('presence.notice_inactive') }}</p>
        <p>{{ t('presence.notice_staff_referee') }}</p>
      </div>
      <AdminTeamLastUpdate v-if="presenceStore.lastUpdate" :last-update="presenceStore.lastUpdate" />
    </div>

    <!-- Mobile Cards (visible only on mobile) -->
    <div v-if="!presenceStore.loading && filteredPlayers.length > 0" class="lg:hidden space-y-3">
      <div
        v-for="player in filteredPlayers"
        :key="player.matric"
        class="bg-white dark:bg-header-900 rounded-lg shadow p-4"
        :class="{ 'bg-warning-50 dark:bg-warning-950': player.capitaine === 'C', 'opacity-60': ['E', 'A', 'X'].includes(player.capitaine) }"
      >
        <div class="flex items-start justify-between mb-3">
          <div class="flex items-center gap-2">
            <input
              v-if="canEdit"
              v-model="selectedPlayerIds"
              type="checkbox"
              :value="player.matric"
              class="rounded border-header-300 dark:border-header-700"
            >
            <div>
              <div class="font-bold text-header-900 dark:text-header-50">{{ formatNom(player.nom) }} {{ formatPrenom(player.prenom) }}<AdminEligibilityBadge :errors="player.eligibilityErrors" :enforcement="eligibility?.enforcement" :min-pagaie="minPagaie" :advisory-errors="eligibility?.advisoryErrors" :playing="['-', 'C'].includes(player.capitaine)" /></div>
              <AdminPresenceComplianceCell :player="player" :season="presenceStore.team?.codeSaison ?? ''" :enforcement="eligibility?.enforcement" :min-pagaie="minPagaie" :advisory-errors="eligibility?.advisoryErrors" field="licence" />
            </div>
          </div>
          <!-- Numero + Capitaine badges -->
          <div class="flex items-center gap-1.5">
            <!-- Numero (inline edit on mobile) -->
            <span
              v-if="!canEdit || editingCell?.matric !== player.matric || editingCell?.field !== 'numero'"
              class="px-2 py-1 text-sm font-medium rounded bg-header-50 dark:bg-header-900 border border-dashed border-header-300 dark:border-header-700"
              :class="canEdit ? 'cursor-pointer hover:border-primary-400 hover:bg-primary-50 dark:hover:bg-primary-950' : ''"
              @click="canEdit && startEdit(player, 'numero')"
            >
              #{{ player.numero || '-' }}
            </span>
            <input
              v-else
              :id="`mobile-edit-${player.matric}-numero`"
              v-model.number="editingValue"
              type="number"
              min="0"
              max="99"
              class="w-14 px-2 py-1 border border-primary-400 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded text-sm focus:ring-2 focus:ring-primary-500"
              @keydown="handleInlineKeydown"
              @blur="saveInlineEdit"
            >
            <!-- Capitaine (inline edit on mobile) -->
            <span
              v-if="!canEdit || editingCell?.matric !== player.matric || editingCell?.field !== 'capitaine'"
              class="px-2 py-1 text-sm font-medium rounded"
              :class="[
                player.capitaine === 'C' ? 'bg-warning-200 dark:bg-warning-800 text-warning-800 dark:text-warning-100' : 'bg-header-200 dark:bg-header-700 text-header-900 dark:text-header-50',
                canEdit ? 'cursor-pointer border border-dashed border-transparent hover:border-primary-400 hover:bg-primary-50 dark:hover:bg-primary-950' : ''
              ]"
              @click="canEdit && startEdit(player, 'capitaine')"
            >
              {{ statusLabel(player.capitaine) }}
            </span>
            <select
              v-else
              :id="`mobile-edit-${player.matric}-capitaine`"
              v-model="editingValue"
              class="px-2 py-1 text-sm border border-primary-400 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded focus:ring-2 focus:ring-primary-500"
              @change="saveInlineEdit"
              @blur="saveInlineEdit"
            >
              <option value="-" :disabled="isPlayingStatusLocked(player)">{{ t('presence.status_player') }}</option>
              <option value="C" :disabled="isPlayingStatusLocked(player)">{{ t('presence.status_captain') }}</option>
              <option value="E">{{ t('presence.status_coach') }}</option>
              <option value="A">{{ t('presence.status_referee') }}</option>
              <option value="X">{{ t('presence.status_inactive') }}</option>
                  <option v-if="canManageSuspensions(authStore.profile)" value="S">{{ t('presence.status_suspended') }}</option>
            </select>
          </div>
        </div>

        <div class="space-y-1 text-sm">
          <div class="flex items-center gap-2">
            <span class="text-header-600 dark:text-header-300">{{ t('common.club') }}:</span>
            <span>{{ player.numeroClub }}</span>
          </div>
          <div class="flex items-center gap-2">
            <span class="text-header-600 dark:text-header-300">{{ t('common.category') }}:</span>
            <span><AdminAgeCategory :code="player.categ" :sexe="player.sexe" :warnings="player.eligibilityWarnings" /></span>
          </div>
          <div v-if="presenceStore.isNationalCompetition && player.surclassementNeeded" class="flex items-center gap-2">
            <span class="text-header-600 dark:text-header-300">{{ t('presence.surclassement') }}:</span>
            <span class="flex items-center gap-1 font-semibold" :class="player.surclassementOk ? 'text-success-700 dark:text-success-300' : 'text-danger-600 dark:text-danger-300'">
              <UIcon :name="player.surclassementOk ? 'i-heroicons-check-circle-solid' : 'i-heroicons-x-circle-solid'" class="w-6 h-6" />
              {{ player.surclassementOk ? t('presence.surclassement_ok') : t('presence.surclassement_missing') }}
            </span>
          </div>
          <div class="flex items-center gap-2">
            <span class="text-header-600 dark:text-header-300">{{ t('common.paddle') }}:</span>
            <AdminPresenceComplianceCell :player="player" :season="presenceStore.team?.codeSaison ?? ''" :enforcement="eligibility?.enforcement" :min-pagaie="minPagaie" :advisory-errors="eligibility?.advisoryErrors" field="pagaie" />
          </div>
          <div class="flex items-center gap-2">
            <span class="text-header-600 dark:text-header-300">{{ t('common.certificate') }}:</span>
            <AdminPresenceComplianceCell :player="player" :season="presenceStore.team?.codeSaison ?? ''" :enforcement="eligibility?.enforcement" :min-pagaie="minPagaie" :advisory-errors="eligibility?.advisoryErrors" field="certif" />
          </div>
        </div>

        <div v-if="canEdit" class="mt-3 pt-3 border-t border-header-200 dark:border-header-700 flex justify-end">
          <button class="text-danger-600 dark:text-danger-300 hover:text-danger-800 dark:hover:text-danger-200 text-sm" @click="deletePlayer(player.matric)">
            <UIcon name="i-heroicons-trash" class="w-6 h-6 inline mr-1" />
            {{ t('common.delete') }}
          </button>
        </div>
      </div>
    </div>

    <!-- Bulk Delete Confirmation Modal -->
    <AdminConfirmModal
      :open="bulkDeleteModalOpen"
      :title="t('common.delete_selected')"
      :message="t('presence.confirm_delete_players', { count: selectedPlayerIds.length })"
      :confirm-text="t('common.delete')"
      :cancel-text="t('common.cancel')"
      :loading="isDeleting"
      danger
      @close="bulkDeleteModalOpen = false"
      @confirm="bulkDelete"
    />

    <!-- Single Delete Confirmation Modal -->
    <AdminConfirmModal
      :open="singleDeleteModalOpen"
      :title="t('common.delete')"
      :message="t('presence.confirm_delete_player')"
      :confirm-text="t('common.delete')"
      :cancel-text="t('common.cancel')"
      :loading="isSingleDeleting"
      danger
      @close="singleDeleteModalOpen = false"
      @confirm="confirmSingleDelete"
    />

    <!-- Add Player Modal -->
    <AdminModal
      :open="addModalOpen"
      :title="t('presence.add_player')"
      max-width="lg"
      @close="addModalOpen = false"
    >
      <form @submit.prevent="addMode === 'existing' ? addExistingPlayer(false) : createNewPlayer(false)">
        <div class="space-y-4">
          <!-- Generic error -->
          <div
            v-if="addFormError"
            class="flex items-start gap-3 p-3 bg-danger-50 dark:bg-danger-950 border border-danger-200 dark:border-danger-900 rounded-lg text-danger-800 dark:text-danger-200 text-sm"
          >
            <UIcon name="i-heroicons-exclamation-triangle" class="w-5 h-5 shrink-0 mt-0.5" />
            <span>{{ addFormError }}</span>
          </div>

          <!-- National validation errors -->
          <div
            v-if="addFormValidationErrors.length > 0"
            class="space-y-3"
          >
            <div class="flex items-start gap-3 p-3 bg-danger-50 dark:bg-danger-950 border border-danger-200 dark:border-danger-900 rounded-lg text-danger-800 dark:text-danger-200 text-sm">
              <UIcon name="i-heroicons-x-circle" class="w-5 h-5 shrink-0 mt-0.5" />
              <div>
                <p class="font-medium mb-1">{{ t('presence.validation_errors_title') }}</p>
                <ul class="list-disc list-inside space-y-0.5">
                  <li v-for="(label, i) in errorLabels(addFormValidationErrors, minPagaie)" :key="addFormValidationErrors[i]">
                    {{ label }}
                  </li>
                </ul>
              </div>
            </div>

            <!-- Override panel for profile <= 2 -->
            <div
              v-if="canOverride"
              class="p-3 bg-amber-50 dark:bg-amber-950 border border-amber-300 dark:border-amber-800 rounded-lg text-sm text-amber-900 dark:text-amber-100 space-y-3"
            >
              <div class="flex items-start gap-2">
                <UIcon name="i-heroicons-shield-exclamation" class="w-5 h-5 shrink-0 mt-0.5 text-amber-700 dark:text-amber-300" />
                <div>
                  <p class="font-semibold">{{ t('presence.override_allowed_title') }}</p>
                  <p class="text-sm mt-0.5 text-amber-800 dark:text-amber-200">{{ t('presence.override_allowed_notice') }}</p>
                </div>
              </div>
              <div class="flex items-center gap-3">
                <label class="text-sm font-medium text-amber-900 dark:text-amber-100">{{ t('presence.override_status_label') }}</label>
                <select
                  v-model="overrideStatus"
                  class="px-3 py-1 border border-amber-400 rounded-lg text-sm bg-white dark:bg-header-900 focus:ring-2 focus:ring-amber-400"
                >
                  <option value="A">{{ t('presence.status_referee') }} (A)</option>
                  <option value="E">{{ t('presence.status_coach') }} (E)</option>
                </select>
              </div>
              <div class="flex justify-end gap-2">
                <button
                  type="button"
                  class="px-3 py-1 text-amber-800 dark:text-amber-200 border border-amber-400 dark:border-amber-700 hover:bg-amber-100 dark:hover:bg-amber-900 rounded-lg transition-colors text-sm"
                  @click="addFormValidationErrors = []"
                >
                  {{ t('presence.override_cancel') }}
                </button>
                <button
                  type="button"
                  class="px-3 py-1 bg-amber-600 text-white rounded-lg hover:bg-amber-700 transition-colors text-sm disabled:opacity-50"
                  :disabled="addFormSaving"
                  @click="addWithOverride"
                >
                  <span v-if="addFormSaving" class="flex items-center gap-1">
                    <UIcon name="i-heroicons-arrow-path" class="w-4 h-4 animate-spin" />
                    {{ t('presence.override_confirm') }}
                  </span>
                  <span v-else>{{ t('presence.override_confirm') }}</span>
                </button>
              </div>
            </div>
          </div>

          <!-- Tabs -->
          <div class="flex border-b border-header-200 dark:border-header-700">
            <button
              type="button"
              class="px-4 py-1 text-sm font-medium border-b-2 transition-colors"
              :class="addMode === 'existing' ? 'border-primary-600 text-primary-600 dark:text-primary-300' : 'border-transparent text-header-600 dark:text-header-300 hover:text-header-900 dark:hover:text-header-50'"
              @click="addMode = 'existing'; addFormData.mode = 'existing'"
            >
              {{ t('presence.add_existing_player') }}
            </button>
            <button
              v-if="!presenceStore.isNationalCompetition"
              type="button"
              class="px-4 py-1 text-sm font-medium border-b-2 transition-colors"
              :class="addMode === 'create' ? 'border-primary-600 text-primary-600 dark:text-primary-300' : 'border-transparent text-header-600 dark:text-header-300 hover:text-header-900 dark:hover:text-header-50'"
              @click="() => {
                const q = playerAutocompleteRef.value?.getSearchQuery()?.trim() || ''
                addMode = 'create'
                addFormData.mode = 'create'
                if (q && !addFormData.nom) addFormData.nom = q.toUpperCase()
              }"
            >
              {{ t('presence.create_new_player') }}
            </button>
          </div>

          <!-- Existing player search -->
          <template v-if="addMode === 'existing'">
            <!-- Filters -->
            <div class="grid grid-cols-3 gap-2">
              <div>
                <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('common.club') }}</label>
                <AdminClubAutocomplete
                  v-model="searchFilterClub"
                />
              </div>
              <div>
                <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('presence.sex') }}</label>
                <select
                  v-model="searchFilterSexe"
                  class="w-full px-2 py-1 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded text-sm focus:ring-1 focus:ring-primary-500 focus:border-primary-500"
                >
                  <option value="">-</option>
                  <option value="M">M</option>
                  <option value="F">F</option>
                </select>
              </div>
              <div>
                <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('presence.referee_qualification') }}</label>
                <select
                  v-model="searchFilterArbitre"
                  class="w-full px-2 py-1 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded text-sm focus:ring-1 focus:ring-primary-500 focus:border-primary-500"
                >
                  <option value="">-</option>
                  <option value="INT">INT</option>
                  <option value="NAT">NAT</option>
                  <option value="REG">REG</option>
                  <option value="OTM">OTM</option>
                  <option value="JO">JO</option>
                </select>
              </div>
            </div>
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('presence.search_placeholder') }}</label>
              <AdminPlayerAutocomplete
                ref="playerAutocompleteRef"
                :model-value="selectedPlayer"
                :placeholder="t('presence.search_placeholder')"
                :filter-club="searchFilterClub"
                :filter-sexe="searchFilterSexe"
                :filter-arbitre="searchFilterArbitre"
                @update:model-value="onPlayerSelected"
                @player-selected="onPlayerSelected"
              />
            </div>
          </template>

          <!-- Create new player form -->
          <template v-if="addMode === 'create'">
            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('common.last_name') }} *</label>
                <input
                  ref="nomInputRef"
                  :value="addFormData.nom"
                  type="text"
                  required
                  class="w-full px-3 py-1 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg text-sm uppercase focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                  @input="addFormData.nom = ($event.target as HTMLInputElement).value.toUpperCase(); ($event.target as HTMLInputElement).value = addFormData.nom!"
                >
              </div>
              <div>
                <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('common.first_name') }} *</label>
                <input
                  :value="addFormData.prenom"
                  type="text"
                  required
                  class="w-full px-3 py-1 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg text-sm uppercase focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                  @input="addFormData.prenom = ($event.target as HTMLInputElement).value.toUpperCase(); ($event.target as HTMLInputElement).value = addFormData.prenom!"
                >
              </div>
              <!-- Duplicate warning -->
              <div v-if="duplicateMatches.length > 0" class="col-span-2">
                <div class="flex items-start gap-2 p-3 bg-amber-50 dark:bg-amber-950 border border-amber-200 dark:border-amber-900 rounded-lg text-sm text-amber-800 dark:text-amber-200">
                  <UIcon name="i-heroicons-exclamation-triangle" class="w-5 h-5 shrink-0 mt-0.5" />
                  <div>
                    <p class="font-medium">{{ t('presence.duplicate_warning') }}</p>
                    <ul class="mt-1 space-y-0.5">
                      <li v-for="dup in duplicateMatches" :key="dup.matric">
                        <button
                          type="button"
                          class="text-sm text-amber-800 dark:text-amber-200 underline hover:text-amber-950 dark:hover:text-amber-100 cursor-pointer"
                          @click="selectDuplicate(dup)"
                        >
                          {{ formatNom(dup.nom) }} {{ formatPrenom(dup.prenom) }} ({{ dup.matric }}) - {{ dup.club }}
                        </button>
                      </li>
                    </ul>
                  </div>
                </div>
              </div>

              <div>
                <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('presence.sex') }} *</label>
                <select
                  v-model="addFormData.sexe"
                  required
                  class="w-full px-3 py-1 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                >
                  <option value="" disabled>-</option>
                  <option value="M">M</option>
                  <option value="F">F</option>
                </select>
              </div>
              <div>
                <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('presence.birth_date') }}</label>
                <input
                  v-model="addFormData.naissance"
                  type="date"
                  class="w-full px-3 py-1 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                >
              </div>
              <div>
                <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('presence.referee_qualification') }}</label>
                <select
                  v-model="addFormData.arbitre"
                  class="w-full px-3 py-1 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                >
                  <option value="">-</option>
                  <option value="INT">INT - {{ t('presence.referee_int') }}</option>
                  <option value="NAT">NAT - {{ t('presence.referee_nat') }}</option>
                  <option value="REG">REG - {{ t('presence.referee_reg') }}</option>
                  <option value="OTM">OTM - {{ t('presence.referee_otm') }}</option>
                  <option value="JO">JO - {{ t('presence.referee_jo') }}</option>
                </select>
              </div>
              <div>
                <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('presence.referee_level') }}</label>
                <select
                  v-model="addFormData.niveau"
                  class="w-full px-3 py-1 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                >
                  <option v-if="addFormData.arbitre" value="">-</option>
                  <option v-if="addFormData.arbitre" value="A">A</option>
                  <option v-if="addFormData.arbitre" value="B">B</option>
                  <option v-if="addFormData.arbitre" value="C">C</option>
                  <option v-if="addFormData.arbitre" value="S">S - {{ t('presence.referee_level_trainee') }}</option>
                </select>
              </div>
              <div>
                <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('presence.icf_number') }}</label>
                <input
                  :value="addFormData.numicf ?? ''"
                  type="text"
                  inputmode="numeric"
                  pattern="[0-9]*"
                  :placeholder="t('presence.icf_number_placeholder')"
                  class="w-full px-3 py-1 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                  @input="(e: Event) => { const el = e.target as HTMLInputElement; const digits = el.value.replace(/\D/g, ''); el.value = digits; addFormData.numicf = digits ? parseInt(digits) : undefined }"
                >
              </div>
            </div>
          </template>

          <!-- Common fields -->
          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">#</label>
              <input
                ref="numeroInputRef"
                v-model.number="addFormData.numero"
                type="number"
                min="0"
                max="99"
                class="w-full px-3 py-1 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
              >
            </div>
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('presence.status') }}</label>
              <select
                v-model="addFormData.capitaine"
                class="w-full px-3 py-1 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
              >
                <option value="-">{{ t('presence.status_player') }} (-)</option>
                <option value="C">{{ t('presence.status_captain') }} (C)</option>
                <option value="E">{{ t('presence.status_coach') }} (E)</option>
                <option value="A">{{ t('presence.status_referee') }} (A)</option>
              </select>
            </div>
          </div>
        </div>

        <!-- Footer -->
        <div class="flex justify-end gap-2 mt-6 pt-4 border-t border-header-200 dark:border-header-700">
          <button
            type="button"
            class="px-4 py-1 text-header-900 dark:text-header-50 border border-header-300 dark:border-header-700 hover:bg-header-200 dark:hover:bg-header-700 rounded-lg transition-colors"
            @click="addModalOpen = false"
          >
            {{ t('common.cancel') }}
          </button>
          <template v-if="addFormValidationErrors.length === 0">
            <button
              type="button"
              class="px-4 py-1 border border-primary-600 text-primary-600 dark:text-primary-300 rounded-lg hover:bg-primary-50 dark:hover:bg-primary-950 transition-colors disabled:opacity-50"
              :disabled="addFormSaving || (addMode === 'existing' && !selectedPlayer)"
              @click="addMode === 'existing' ? addExistingPlayer(true) : createNewPlayer(true)"
            >
              <span v-if="addFormSaving" class="flex items-center gap-2">
                <UIcon name="i-heroicons-arrow-path" class="w-4 h-4 animate-spin" />
                {{ t('presence.save_and_add') }}
              </span>
              <span v-else>{{ t('presence.save_and_add') }}</span>
            </button>
            <button
              type="submit"
              class="px-4 py-1 bg-primary-600 text-white rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
              :disabled="addFormSaving || (addMode === 'existing' && !selectedPlayer)"
            >
              <span v-if="addFormSaving" class="flex items-center gap-2">
                <UIcon name="i-heroicons-arrow-path" class="w-4 h-4 animate-spin" />
                {{ t('presence.save_and_close') }}
              </span>
              <span v-else>{{ t('presence.save_and_close') }}</span>
            </button>
          </template>
        </div>
      </form>
    </AdminModal>

    <!-- Copy Composition Modal -->
    <AdminModal
      :open="copyModalOpen"
      :title="t('presence.copy_from')"
      max-width="md"
      @close="copyModalOpen = false"
    >
      <div class="space-y-4">
        <!-- Warning -->
        <div class="flex items-start gap-2 p-3 bg-amber-50 dark:bg-amber-950 border border-amber-200 dark:border-amber-900 rounded-lg text-sm text-amber-800 dark:text-amber-200">
          <UIcon name="i-heroicons-exclamation-triangle" class="w-5 h-5 shrink-0 mt-0.5" />
          <span>{{ t('presence.copy_warning') }}</span>
        </div>

        <!-- Season -->
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('presence.source_season') }}</label>
          <select
            v-model="copyFormData.sourceSeason"
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
            @change="loadSourceCompetitions"
          >
            <option v-for="s in seasonOptions" :key="s" :value="s">{{ s }}</option>
          </select>
        </div>

        <!-- Available compositions -->
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('presence.source_competition') }}</label>
          <div v-if="loadingCompositions" class="text-sm text-header-600 dark:text-header-300 py-1">
            <UIcon name="i-heroicons-arrow-path" class="w-4 h-4 animate-spin inline mr-1" />
            {{ t('common.loading') }}
          </div>
          <div v-else-if="availableCompositions.length === 0" class="text-sm text-header-600 dark:text-header-300 py-1">
            {{ t('presence.no_compositions') }}
          </div>
          <div v-else class="max-h-48 overflow-y-auto border border-header-200 dark:border-header-700 rounded-lg">
            <button
              v-for="comp in availableCompositions"
              :key="comp.competitionCode"
              type="button"
              class="w-full text-left px-3 py-1 text-sm border-b border-header-100 dark:border-header-800 last:border-b-0 transition-colors"
              :class="copyFormData.sourceCompetition === comp.competitionCode ? 'bg-primary-50 dark:bg-primary-950 text-primary-800 dark:text-primary-200' : 'hover:bg-header-50 dark:hover:bg-header-800'"
              @click="copyFormData.sourceCompetition = comp.competitionCode"
            >
              <div class="flex items-center justify-between">
                <span class="font-medium">{{ comp.competitionCode }} - {{ comp.competitionLibelle }}</span>
                <span class="text-sm text-header-600 dark:text-header-300">{{ comp.playerCount }} {{ t('presence.players_count_short') }}</span>
              </div>
            </button>
          </div>
        </div>
      </div>

      <!-- Footer -->
      <div class="flex justify-end gap-2 mt-6 pt-4 border-t border-header-200 dark:border-header-700">
        <button
          type="button"
          class="px-4 py-1 text-header-900 dark:text-header-50 border border-header-300 dark:border-header-700 hover:bg-header-200 dark:hover:bg-header-700 rounded-lg transition-colors"
          @click="copyModalOpen = false"
        >
          {{ t('common.cancel') }}
        </button>
        <button
          type="button"
          class="px-4 py-1 bg-primary-600 text-white rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
          :disabled="!copyFormData.sourceCompetition"
          @click="copyComposition"
        >
          {{ t('presence.copy_from') }}
        </button>
      </div>
    </AdminModal>

    <!-- Forced status change for a non-compliant player (profile <= forceMaxProfile) -->
    <AdminConfirmModal
      :open="!!forceStatusTarget"
      :title="t('presence.force_status_title')"
      :message="t('presence.force_status_message', { name: forceStatusTarget?.name ?? '', status: statusLabel(forceStatusTarget?.value ?? '-') || t('presence.status_player') })"
      :confirm-text="t('presence.force_status_confirm')"
      :cancel-text="t('common.cancel')"
      :loading="forceStatusSaving"
      variant="warning"
      @close="forceStatusTarget = null"
      @confirm="confirmForceStatus"
    >
      <ul class="mt-3 list-disc list-inside text-sm text-danger-700 dark:text-danger-300 space-y-0.5">
        <li v-for="label in errorLabels(forceStatusTarget?.errors ?? [], minPagaie)" :key="label">{{ label }}</li>
      </ul>
    </AdminConfirmModal>

    <!-- Init Starters Confirmation Modal -->
    <AdminConfirmModal
      :open="initStartersModalOpen"
      :title="t('teams_page.init_starters')"
      :message="t('presence.confirm_init_starters_team')"
      :confirm-text="t('common.confirm')"
      :cancel-text="t('common.cancel')"
      :loading="initStartersLoading"
      @close="initStartersModalOpen = false"
      @confirm="confirmInitStarters"
    />
  </div>
</template>
