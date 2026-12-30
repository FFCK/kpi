<script setup lang="ts">
import type { ScopeModalTarget } from '~/utils/designations'
import type { GamedayCalendarFields } from '~/types/gamedays'
import type {
  AdminCompetition,
  CompetitionFormData,
  CompetitionGroup,
  CompetitionLevel,
  CompetitionStatus,
  CompetitionSectionForMulti,
  CompetitionImportMode,
  CompetitionSearchResult
} from '~/types/competitions'
definePageMeta({
  layout: 'admin',
  middleware: 'auth'
})

interface CompetitionsBySection {
  section: number
  sectionLabel: string
  competitions: AdminCompetition[]
}

const { t } = useI18n()
const api = useApi()
const competitionsApi = useCompetitionsApi()
const authStore = useAuthStore()
const workContext = useWorkContextStore()
// Désignations de la compétition : RC et officiels désignés en entier (FEATURE_DESIGNATIONS.md § 8.4, ticket 08)
const designationsTarget = ref<ScopeModalTarget | null>(null)
const route = useRoute()

// State
const loading = ref(false)
const competitions = ref<AdminCompetition[]>([])
// ?search=CODE: deep link (e.g. from the club ranking alerts)
const search = ref(typeof route.query.search === 'string' ? route.query.search : '')

// Accordion state: collapsed sections (all expanded by default)
const collapsedSections = ref<Set<number>>(new Set())

// Filters - only groups for multi type (level/type removed - use context)
const groups = ref<CompetitionGroup[]>([])
const competitionsForMulti = ref<CompetitionSectionForMulti[]>([])

// Selection state
const selectedCodes = ref<string[]>([])
const selectAll = ref(false)

// Modal state
const isModalOpen = ref(false)
const isDeleting = ref(false)
const editingCompetition = ref<AdminCompetition | null>(null)
const formData = ref<CompetitionFormData>(getDefaultFormData())
const formError = ref('')

// Optional gameday created together with the competition (creation only)
const createGameday = ref(false)
const gamedayData = ref<GamedayCalendarFields>(getDefaultGamedayData())
const gamedayPhase = ref('')
// The gameday name follows the competition name until it is typed in by hand
const gamedayNomTouched = ref(false)
// A championship has no phase; the other types need one (api2 rule)
const gamedayPhaseRequired = computed(() => formData.value.codeTypeclt !== 'CHPT')

// Import mode state (for creating from previous season)
const importMode = ref<CompetitionImportMode>({
  mode: 'import',
  selectedCompetition: null
})
const isCodeEditable = ref(false) // For profiles 1-2 when importing
const importedFromSeason = ref<string | null>(null)
const autocompleteRef = ref<{ focusInput: () => void } | null>(null)

// Delete confirmation modal
const deleteModalOpen = ref(false)
const competitionToDelete = ref<AdminCompetition | null>(null)
const bulkDeleteModalOpen = ref(false)

// Toast notifications
const toast = useToast()

// Extract filename from a path like "/img/logo/B-N1H-2024-2025.jpg" or a full URL
function extractFilename(link: string | null | undefined): string {
  if (!link) return ''
  // Full URL or path: take the last segment
  const parts = link.split('/')
  return parts[parts.length - 1] || ''
}

// Ranking rules by level: ICF for international, FFCK for national and regional
function getLevelRules(level: string): Pick<CompetitionFormData, 'points' | 'goalaverage'> {
  return level === 'INT'
    ? { points: '3-1-0-0', goalaverage: 'gen' }
    : { points: '4-2-1-0', goalaverage: 'part' }
}

function onLevelChange() {
  Object.assign(formData.value, getLevelRules(formData.value.codeNiveau))
}

function getDefaultGamedayData(): GamedayCalendarFields {
  return { nom: '', dateDebut: '', dateFin: '', lieu: '', departement: '', planEau: '' }
}

// Default form data
function getDefaultFormData(): CompetitionFormData {
  return {
    code: '',
    codeNiveau: 'NAT',
    libelle: '',
    soustitre: '',
    soustitre2: '',
    codeRef: 'AUTRES',
    groupOrder: null,
    codeTypeclt: 'CHPT',
    codeTour: 1,
    qualifies: 3,
    elimines: 0,
    ...getLevelRules('NAT'),
    statut: 'ATT',
    web: '',
    enActif: true,
    titreActif: true,
    bandeauActif: true,
    logoActif: true,
    sponsorActif: true,
    kpiFfckActif: true,
    bandeauLink: '',
    logoLink: '',
    sponsorLink: '',
    pointsGrid: null,
    multiCompetitions: [],
    rankingStructureType: 'team',
    commentairesCompet: ''
  }
}

// Load groups
const loadGroups = async () => {
  try {
    const response = await api.get<CompetitionGroup[]>('/admin/competitions-groups')
    groups.value = response
  } catch (error) {
    console.error('Error loading groups:', error)
  }
}

// Load competitions for MULTI select
const loadCompetitionsForMulti = async () => {
  if (!workContext.season) return
  try {
    const response = await api.get<CompetitionSectionForMulti[]>('/admin/competitions-for-multi', {
      season: workContext.season
    })
    competitionsForMulti.value = response
  } catch (error) {
    console.error('Error loading competitions for multi:', error)
  }
}

// Accordion helpers
const toggleSection = (sectionId: number) => {
  const newSet = new Set(collapsedSections.value)
  if (newSet.has(sectionId)) {
    newSet.delete(sectionId)
  } else {
    newSet.add(sectionId)
  }
  collapsedSections.value = newSet
}

const isSectionCollapsed = (sectionId: number) => collapsedSections.value.has(sectionId)

const expandAll = () => {
  collapsedSections.value = new Set()
}

const collapseAll = () => {
  collapsedSections.value = new Set(competitionsBySection.value.map(s => s.section))
}

// Competitions grouped by section (with search filtering)
const competitionsBySection = computed<CompetitionsBySection[]>(() => {
  const filtered = competitions.value.filter(c => {
    if (search.value) {
      const s = search.value.toLowerCase()
      return c.code.toLowerCase().includes(s) ||
             c.libelle.toLowerCase().includes(s) ||
             (c.soustitre && c.soustitre.toLowerCase().includes(s)) ||
             (c.codeRef && c.codeRef.toLowerCase().includes(s))
    }
    return true
  })

  const bySection = new Map<number, CompetitionsBySection>()
  for (const c of filtered) {
    if (!bySection.has(c.section)) {
      bySection.set(c.section, {
        section: c.section,
        sectionLabel: t(`groups.sections.${c.section}`),
        competitions: []
      })
    }
    bySection.get(c.section)!.competitions.push(c)
  }

  return Array.from(bySection.values()).sort((a, b) => a.section - b.section)
})

const totalCompetitions = computed(() => competitions.value.length)

// Load competitions
const loadCompetitions = async () => {
  // Wait for context to be initialized
  if (!workContext.initialized || !workContext.season) return

  loading.value = true
  try {
    const params: Record<string, string | number> = {
      season: workContext.season,
      limit: 500,
      sortBy: 'section',
      sortOrder: 'ASC'
    }
    // Filter by competitions from context if available
    if (workContext.hasValidContext && workContext.competitionCodes.length > 0) {
      params.codes = workContext.competitionCodes.join(',')
    }

    const response = await api.get<{ items: AdminCompetition[], total: number }>('/admin/competitions', params)
    competitions.value = response.items

    // Clear selection
    selectedCodes.value = []
    selectAll.value = false
  } catch (error: unknown) {
    const message = (error as { message?: string })?.message || t('competitions.error_load')
    toast.add({
      title: t('common.error'),
      description: message,
      color: 'error',
      duration: 3000
    })
  } finally {
    loading.value = false
  }
}

// Watch for context changes
watch(
  () => [workContext.initialized, workContext.season, workContext.competitionCodes],
  () => {
    if (workContext.initialized) {
      loadCompetitions()
      loadCompetitionsForMulti()
    }
  },
  { deep: true }
)

// Debounced search (client-side filtering, no reload needed)
let searchTimeout: ReturnType<typeof setTimeout> | null = null
watch(search, () => {
  if (searchTimeout) clearTimeout(searchTimeout)
  searchTimeout = setTimeout(() => {
    // Clear selection when search changes
    selectedCodes.value = []
    selectAll.value = false
  }, 300)
})

// Load on mount
onMounted(async () => {
  // Initialize work context if not already done
  await workContext.initContext()
  await loadGroups()
  await loadCompetitions()
  await loadCompetitionsForMulti()
})

onActivated(async () => {
  await loadCompetitions()
})


const isSelected = (code: string) => selectedCodes.value.includes(code)

const toggleSelect = (code: string) => {
  const index = selectedCodes.value.indexOf(code)
  if (index > -1) {
    selectedCodes.value.splice(index, 1)
  } else {
    selectedCodes.value.push(code)
  }
  selectAll.value = selectedCodes.value.length === competitions.value.length
}

// Permission checks
const canCreate = computed(() => authStore.can('competitions.create'))
const canEdit = computed(() => authStore.can('competitions.edit'))
const canDelete = computed(() => authStore.can('competitions.delete'))
const canTogglePublish = computed(() => authStore.can('competitions.publish'))
const canToggleLock = computed(() => authStore.can('competitions.lock'))
// Désignations of the competition (RC and officials) are written by profiles <= 2 (FEATURE_DESIGNATIONS.md DES-06)
const canManageRc = computed(() => authStore.can('competitions.designations'))
// Whether the Actions column has anything to show at all for the current profile
const showActionsColumn = computed(() => canManageRc.value || canDelete.value)

// True when the selected season is strictly older than the active season
const isPastSeason = computed(() => {
  const active = workContext.activeSeason?.code
  return !!active && !!workContext.season && workContext.season < active
})

// Per-competition helpers for END state
const canToggleLockCompetition = (c: AdminCompetition) => canToggleLock.value && c.statut !== 'END'
// In a past season (older than the active one), only profiles <= 2 may change a
// competition status — both to end it and to reopen one. Profiles > 2 are fully
// read-only on past seasons (PROMPTS.md). In the active/future season, the usual
// lock-toggle right applies.
const canCycleStatus = (_c: AdminCompetition) =>
  isPastSeason.value
    ? authStore.can('competitions.statusPastSeason')
    : authStore.can('competitions.status')

// Modal handlers
const openAddModal = () => {
  editingCompetition.value = null
  formData.value = getDefaultFormData()
  formError.value = ''
  importMode.value = { mode: 'import', selectedCompetition: null }
  isCodeEditable.value = false
  importedFromSeason.value = null
  createGameday.value = false
  gamedayData.value = getDefaultGamedayData()
  gamedayPhase.value = ''
  gamedayNomTouched.value = false
  isModalOpen.value = true

  // Focus autocomplete input after modal opens
  nextTick(() => {
    autocompleteRef.value?.focusInput()
  })
}

watch(() => formData.value.libelle, (libelle) => {
  if (!gamedayNomTouched.value) gamedayData.value.nom = libelle
})
watch(() => gamedayData.value.nom, (nom) => {
  if (nom !== formData.value.libelle) gamedayNomTouched.value = true
})

// Handle competition selection from autocomplete
const onCompetitionSelected = async (competition: CompetitionSearchResult) => {
  loading.value = true
  try {
    // Fetch complete competition data from previous season
    const fullCompetition = await competitionsApi.getCompetitionFromPreviousSeason(
      competition.code,
      competition.latestSeasonCode
    )

    // Pre-fill all form fields
    formData.value = {
      code: fullCompetition.code,
      codeNiveau: fullCompetition.niveau,
      codeTypeclt: fullCompetition.type,
      libelle: fullCompetition.libelle,
      soustitre: fullCompetition.soustitre || '',
      soustitre2: fullCompetition.soustitre2 || '',
      codeRef: fullCompetition.groupe || 'AUTRES',
      groupOrder: fullCompetition.groupOrder,
      codeTour: fullCompetition.tour,
      statut: 'ATT', // Always set to ATT (pending) for new competitions
      qualifies: fullCompetition.qualifies,
      elimines: fullCompetition.elimines,
      ...getLevelRules(fullCompetition.niveau),
      web: fullCompetition.lienWeb || '',
      enActif: fullCompetition.enActif,
      titreActif: fullCompetition.titreActif,
      bandeauActif: fullCompetition.bandeauActif,
      logoActif: fullCompetition.logoActif,
      sponsorActif: fullCompetition.sponsorActif,
      kpiFfckActif: fullCompetition.kpiFfckActif,
      bandeauLink: '',
      logoLink: '',
      sponsorLink: '',
      pointsGrid: fullCompetition.pointsGrid,
      multiCompetitions: fullCompetition.multiCompetitions || [],
      rankingStructureType: fullCompetition.rankingStructureType || 'team',
      commentairesCompet: fullCompetition.commentaires || ''
    }

    // Store imported season for display
    importedFromSeason.value = fullCompetition.importedFromSeason

    // Code is initially not editable (only for profiles 1-2 with explicit action)
    isCodeEditable.value = false

    toast.add({
      title: t('common.success'),
      description: t('competitions.success_imported', { season: competition.latestSeasonCode }),
      color: 'success',
      duration: 3000
    })
  } catch (error) {
    console.error('Error importing competition:', error)
    formError.value = (error as { message?: string })?.message || t('competitions.error_import')
  } finally {
    loading.value = false
  }
}

// Toggle code editability (for profiles 1-2 only)
const toggleCodeEdit = () => {
  isCodeEditable.value = !isCodeEditable.value
}

// Check if code is editable
const canEditCode = computed(() => {
  // If no imported competition, always editable (manual input)
  if (!importedFromSeason.value) return true

  // If imported and user toggled edit (profile 1-2 only), allow it
  return isCodeEditable.value
})

// Check if user can change code (profile <= 2)
const canChangeImportedCode = computed(() => authStore.can('competitions.importedCode'))

// Form is read-only when editing an ended competition
const isFormReadOnly = computed(() => editingCompetition.value?.statut === 'END')

const openEditModal = (competition: AdminCompetition) => {
  editingCompetition.value = competition
  formData.value = {
    code: competition.code,
    codeNiveau: competition.codeNiveau,
    libelle: competition.libelle,
    soustitre: competition.soustitre || '',
    soustitre2: competition.soustitre2 || '',
    codeRef: competition.codeRef || 'AUTRES',
    groupOrder: competition.groupOrder,
    codeTypeclt: competition.codeTypeclt,
    codeTour: competition.codeTour,
    qualifies: competition.qualifies,
    elimines: competition.elimines,
    points: competition.points,
    goalaverage: competition.goalaverage,
    statut: competition.statut,
    web: competition.web || '',
    enActif: competition.enActif,
    titreActif: competition.titreActif,
    bandeauActif: competition.bandeauActif,
    logoActif: competition.logoActif,
    sponsorActif: competition.sponsorActif,
    kpiFfckActif: competition.kpiFfckActif,
    bandeauLink: extractFilename(competition.bandeauLink),
    logoLink: extractFilename(competition.logoLink),
    sponsorLink: extractFilename(competition.sponsorLink),
    pointsGrid: competition.pointsGrid,
    multiCompetitions: competition.multiCompetitions || [],
    rankingStructureType: competition.rankingStructureType || 'team',
    commentairesCompet: competition.commentairesCompet || ''
  }
  formError.value = ''
  isModalOpen.value = true
}

const closeModal = () => {
  isModalOpen.value = false
  editingCompetition.value = null
  formError.value = ''
}

// Save competition (create or update)
const saveCompetition = async () => {
  formError.value = ''

  // Validate
  if (!formData.value.code.trim()) {
    formError.value = 'Le code est obligatoire'
    return
  }

  if (formData.value.code.length > 12) {
    formError.value = 'Le code doit faire 12 caractères maximum'
    return
  }

  if (!formData.value.libelle.trim()) {
    formError.value = 'Le libellé est obligatoire'
    return
  }

  if (formData.value.libelle.length > 80) {
    formError.value = 'Le libellé doit faire 80 caractères maximum'
    return
  }

  if (!editingCompetition.value && createGameday.value && gamedayPhaseRequired.value && !gamedayPhase.value.trim()) {
    formError.value = t('competitions.form.gameday_phase_required')
    return
  }

  loading.value = true
  try {
    if (editingCompetition.value) {
      // Update
      await api.put(`/admin/competitions/${editingCompetition.value.code}?season=${workContext.season}`, formData.value)
      toast.add({
        title: t('common.success'),
        description: t('competitions.success_updated'),
        color: 'success',
        duration: 3000
      })
    } else {
      // Create
      const createdCode = formData.value.code
      await api.post('/admin/competitions', { ...formData.value, season: workContext.season })
      const gamedayError = createGameday.value ? await createCompetitionGameday(createdCode) : null

      // Reload work context and integrate the new competition into it
      await workContext.integrateNewCompetitions([createdCode], workContext.season, api)

      toast.add({
        title: t('common.success'),
        description: t('competitions.success_created'),
        color: 'success',
        duration: 3000
      })
      if (gamedayError) {
        toast.add({
          title: t('common.error'),
          description: t('competitions.form.gameday_error', { error: gamedayError }),
          color: 'warning',
          duration: 8000
        })
      }
    }
    closeModal()
    loadCompetitions()
  } catch (error: unknown) {
    formError.value = (error as { message?: string })?.message || t('competitions.error_save')
  } finally {
    loading.value = false
  }
}

// Create the gameday asked in the creation form; returns the error message, or null on success
const createCompetitionGameday = async (competitionCode: string): Promise<string | null> => {
  try {
    await api.post('/admin/gamedays', {
      ...gamedayData.value,
      codeCompetition: competitionCode,
      codeSaison: workContext.season,
      phase: gamedayPhaseRequired.value ? gamedayPhase.value : ''
    })
    return null
  } catch (error: unknown) {
    return (error as { message?: string })?.message || t('common.error')
  }
}

// Toggle publication
const togglePublication = async (competition: AdminCompetition) => {
  try {
    const response = await api.patch<{ publication: boolean }>(`/admin/competitions/${competition.code}/publish?season=${workContext.season}`)
    competition.publication = response.publication
    toast.add({
      title: t('common.success'),
      description: t('competitions.success_published'),
      color: 'success',
      duration: 2000
    })
  } catch (error: unknown) {
    toast.add({
      title: t('common.error'),
      description: (error as { message?: string })?.message || 'Erreur',
      color: 'error',
      duration: 3000
    })
  }
}

// Toggle lock
const toggleLock = async (competition: AdminCompetition) => {
  try {
    const response = await api.patch<{ verrou: boolean }>(`/admin/competitions/${competition.code}/lock?season=${workContext.season}`)
    competition.verrou = response.verrou
    toast.add({
      title: t('common.success'),
      description: t('competitions.success_locked'),
      color: 'success',
      duration: 2000
    })
  } catch (error: unknown) {
    toast.add({
      title: t('common.error'),
      description: (error as { message?: string })?.message || 'Erreur',
      color: 'error',
      duration: 3000
    })
  }
}

// Cycle status: ATT -> ON -> END -> ATT
const cycleStatus = async (competition: AdminCompetition) => {
  if (!canToggleLock.value) return

  const statusMap: Record<CompetitionStatus, CompetitionStatus> = {
    'ATT': 'ON',
    'ON': 'END',
    'END': 'ATT'
  }
  const nextStatus = statusMap[competition.statut]

  try {
    const response = await api.patch<{ statut: CompetitionStatus; verrou: boolean | null }>(`/admin/competitions/${competition.code}/status?season=${workContext.season}`, { statut: nextStatus })
    competition.statut = nextStatus
    // Moving to END also locks the competition (présents no longer editable).
    if (response.verrou !== null) competition.verrou = response.verrou
    toast.add({
      title: t('common.success'),
      description: t('competitions.success_status'),
      color: 'success',
      duration: 2000
    })
  } catch (error: unknown) {
    toast.add({
      title: t('common.error'),
      description: (error as { message?: string })?.message || 'Erreur',
      color: 'error',
      duration: 3000
    })
  }
}

// Delete handlers
const openDeleteModal = (competition: AdminCompetition) => {
  competitionToDelete.value = competition
  deleteModalOpen.value = true
}

const confirmDelete = async () => {
  if (!competitionToDelete.value) return

  isDeleting.value = true
  try {
    await api.del(`/admin/competitions/${competitionToDelete.value.code}?season=${workContext.season}`)
    toast.add({
      title: t('common.success'),
      description: t('competitions.success_deleted'),
      color: 'success',
      duration: 3000
    })
    deleteModalOpen.value = false
    competitionToDelete.value = null
    loadCompetitions()
  } catch (error: unknown) {
    const message = (error as { message?: string })?.message || t('competitions.error_delete')
    toast.add({
      title: t('common.error'),
      description: message,
      color: 'error',
      duration: 3000
    })
  } finally {
    isDeleting.value = false
  }
}

// Bulk delete
const openBulkDeleteModal = () => {
  if (selectedCodes.value.length === 0) return
  bulkDeleteModalOpen.value = true
}

const confirmBulkDelete = async () => {
  if (selectedCodes.value.length === 0) return

  isDeleting.value = true
  try {
    await api.post('/admin/competitions/bulk-delete', { codes: selectedCodes.value, season: workContext.season })
    toast.add({
      title: t('common.success'),
      description: `${selectedCodes.value.length} compétition(s) supprimée(s)`,
      color: 'success',
      duration: 3000
    })
    bulkDeleteModalOpen.value = false
    selectedCodes.value = []
    selectAll.value = false
    loadCompetitions()
  } catch (error: unknown) {
    toast.add({
      title: t('common.error'),
      description: (error as { message?: string })?.message || t('competitions.error_delete'),
      color: 'error',
      duration: 3000
    })
  } finally {
    isDeleting.value = false
  }
}

// Status badge color
const getStatusColor = (status: CompetitionStatus) => {
  // Colors matching legacy GestionStyle.css (.statutCompetATT, .statutCompetON, .statutCompetEND)
  switch (status) {
    case 'ATT': return 'bg-header-600 text-header-50 italic'
    case 'ON': return 'bg-success-500 text-success-50 italic'
    case 'END': return 'bg-primary-900 text-primary-50 italic'
    default: return 'bg-header-600 text-header-50'
  }
}

// Level badge color
const getLevelColor = (level: CompetitionLevel) => {
  switch (level) {
    case 'INT': return 'bg-secondary-900 text-secondary-50'
    case 'NAT': return 'bg-secondary-700 text-secondary-50'
    case 'REG': return 'bg-secondary-500 text-secondary-50'
    default: return 'bg-secondary-500 text-secondary-50'
  }
}

// Generic navigation function
const navigateToPage = (target: string, eventGroup: string = '', competition: string = '') => {
  // Reset event/group filter if competition is not in current filter
  const filteredCodes = workContext.pageFilteredCompetitionCodes
  if (competition && filteredCodes && !filteredCodes.includes(competition)) {
    workContext.setPageEventGroupSelection('')
  }
  
  if (competition) {
    workContext.setPageCompetition(competition)
  }
  if (eventGroup) {
    workContext.setPageEventGroupSelection(eventGroup)
  }
  
  navigateTo(`/${target}`)
}

// Tour options
const tourOptions = [
  { value: 1, label: t('competitions.tour_options.1') },
  { value: 2, label: t('competitions.tour_options.2') },
  { value: 3, label: t('competitions.tour_options.3') },
  { value: 4, label: t('competitions.tour_options.4') },
  { value: 5, label: t('competitions.tour_options.5') },
  { value: 6, label: t('competitions.tour_options.6') },
  { value: 10, label: t('competitions.tour_options.10') }
]

// Is MULTI type
const isMultiType = computed(() => formData.value.codeTypeclt === 'MULTI')
</script>

<template>
  <div>
    <!-- Page header -->
    <AdminPageHeader :title="t('competitions.title')" :show-filters="false" />

    <!-- Toolbar -->
    <AdminToolbar
      v-model:search="search"
      :search-placeholder="t('common.search')"
      :add-label="t('competitions.add')"
      add-perm="competitions.create"
      bulk-delete-perm="competitions.delete"
      :show-add="canCreate"
      :show-bulk-delete="canDelete"
      :bulk-delete-label="t('competitions.delete_selected')"
      :selected-count="selectedCodes.length"
      @add="openAddModal"
      @bulk-delete="openBulkDeleteModal"
    >
      <template v-if="competitionsBySection.length > 1" #left>
        <button
          class="flex items-center gap-1 px-3 py-1.5 text-sm font-medium text-header-900 dark:text-header-50 hover:text-header-900 dark:hover:text-header-50 bg-white dark:bg-header-900 border border-header-300 dark:border-header-700 rounded-md hover:bg-header-50 dark:hover:bg-header-800 transition-colors disabled:opacity-40 disabled:cursor-default"
          :disabled="collapsedSections.size === competitionsBySection.length"
          @click="collapseAll"
        >
          <UIcon name="heroicons:chevron-double-up" class="w-3.5 h-3.5" />
          {{ t('common.collapse_all') }}
        </button>
        <button
          class="flex items-center gap-1 px-3 py-1.5 text-sm font-medium text-header-900 dark:text-header-50 hover:text-header-900 dark:hover:text-header-50 bg-white dark:bg-header-900 border border-header-300 dark:border-header-700 rounded-md hover:bg-header-50 dark:hover:bg-header-800 transition-colors disabled:opacity-40 disabled:cursor-default"
          :disabled="collapsedSections.size === 0"
          @click="expandAll"
        >
          <UIcon name="heroicons:chevron-double-down" class="w-3.5 h-3.5" />
          {{ t('common.expand_all') }}
        </button>
      </template>
      <template v-if="canCreate" #right>
        <NuxtLink
          to="/competitions/copy"
          class="flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium text-header-900 dark:text-header-50 hover:text-header-900 dark:hover:text-header-50 bg-white dark:bg-header-900 border border-header-300 dark:border-header-700 rounded-md hover:bg-header-50 dark:hover:bg-header-800 transition-colors"
        >
          <UIcon name="heroicons:document-duplicate" class="w-3.5 h-3.5" />
          {{ t('competitions.copy') }}
        </NuxtLink>
      </template>
    </AdminToolbar>

    <!-- Desktop Table -->
    <div class="hidden lg:block bg-white dark:bg-header-900 rounded-lg shadow">
      <!-- Loading state -->
      <div v-if="loading && competitions.length === 0" class="px-4 py-8 text-center text-header-900 dark:text-header-50">
        <UIcon name="heroicons:arrow-path" class="w-6 h-6 animate-spin mx-auto mb-2" />
        {{ t('common.loading') }}
      </div>

      <!-- Empty state -->
      <div v-else-if="competitionsBySection.length === 0" class="px-4 py-8 text-center text-header-900 dark:text-header-50">
        {{ t('competitions.empty') }}
      </div>

      <!-- Competitions by section -->
      <div v-else>
        <div v-for="section in competitionsBySection" :key="section.section" class="border-b border-header-200 dark:border-header-700 last:border-b-0">
          <!-- Section header (accordion toggle) -->
          <button
            class="w-full bg-header-200 dark:bg-header-700 hover:bg-header-200 dark:hover:bg-header-600 px-4 py-2 flex items-center gap-2 transition-colors cursor-pointer"
            @click="toggleSection(section.section)"
          >
            <UIcon
              name="heroicons:chevron-right"
              class="w-4 h-4 text-header-900 dark:text-header-50 transition-transform"
              :class="{ 'rotate-90': !isSectionCollapsed(section.section) }"
            />
            <span class="text-sm font-semibold text-header-900 dark:text-header-50">{{ section.sectionLabel }}</span>
            <span class="text-sm text-header-900 dark:text-header-50">({{ section.competitions.length }})</span>
          </button>

          <!-- Table for this section -->
          <div v-show="!isSectionCollapsed(section.section)" class="sticky-thead">
            <table class="min-w-full divide-y divide-header-200 dark:divide-header-700">
              <thead class="bg-header-50 dark:bg-header-900">
                <tr data-tour="clickable-cells">
                  <!-- Checkbox column -->
                  <!-- <th v-if="canDelete" class="px-3 py-2 w-10">
                    <input
                      type="checkbox"
                      class="w-6 h-6 rounded border-header-300 dark:border-header-700 text-primary-600 focus:ring-2 focus:ring-primary-500 cursor-pointer"
                      :checked="section.competitions.every(c => isSelected(c.code))"
                      @change="section.competitions.forEach(c => { if (($event.target as HTMLInputElement).checked !== isSelected(c.code)) toggleSelect(c.code) })"
                    >
                  </th> -->
                  <th class="px-3 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase tracking-wider">
                    {{ t('competitions.columns.publication') }}
                    <RightsBadge perm="competitions.publish" />
                  </th>
                  <th class="px-3 py-2 text-left text-sm font-medium text-header-900 dark:text-header-50 uppercase tracking-wider">
                    {{ t('competitions.columns.code') }}
                  </th>
                  <th class="px-3 py-2 text-left text-sm font-medium text-header-900 dark:text-header-50 uppercase tracking-wider">
                    {{ t('competitions.columns.edit') }}
                    <RightsBadge perm="competitions.edit" />
                  </th>
                  <th class="px-3 py-2 text-left text-sm font-medium text-header-900 dark:text-header-50 uppercase tracking-wider">
                    {{ t('competitions.columns.libelle') }}
                  </th>
                  <th class="px-3 py-2 text-left text-sm font-medium text-header-900 dark:text-header-50 uppercase tracking-wider">
                    {{ t('competitions.columns.niveau') }}
                  </th>
                  <th class="px-3 py-2 text-left text-sm font-medium text-header-900 dark:text-header-50 uppercase tracking-wider">
                    {{ t('competitions.columns.groupe') }}
                  </th>
                  <th class="px-3 py-2 text-left text-sm font-medium text-header-900 dark:text-header-50 uppercase tracking-wider">
                    {{ t('competitions.columns.categorie') }}
                  </th>
                  <th class="px-3 py-2 text-left text-sm font-medium text-header-900 dark:text-header-50 uppercase tracking-wider">
                    {{ t('competitions.columns.stage') }}
                  </th>
                  <th class="px-3 py-2 text-left text-sm font-medium text-header-900 dark:text-header-50 uppercase tracking-wider">
                    {{ t('competitions.columns.type') }}
                  </th>
                  <th class="px-3 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase tracking-wider">
                    {{ t('competitions.columns.statut') }}
                    <RightsBadge perm="competitions.status" />
                  </th>
                  <th class="px-3 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase tracking-wider">
                    {{ t('competitions.columns.equipes') }}
                  </th>
                  <th class="px-3 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase tracking-wider">
                    {{ t('competitions.columns.verrou') }}
                    <RightsBadge perm="competitions.lock" />
                  </th>
                  <th class="px-3 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase tracking-wider">
                    {{ t('competitions.columns.journees') }}
                  </th>
                  <th class="px-3 py-2 text-center text-sm font-medium text-header-900 dark:text-header-50 uppercase tracking-wider">
                    {{ t('competitions.columns.matchs') }}
                  </th>
                  <th v-if="showActionsColumn" class="px-3 py-2 text-right text-sm font-medium text-header-900 dark:text-header-50 uppercase tracking-wider">
                    {{ t('competitions.columns.actions') }}
                    <RightsBadge perm="competitions.designations" /><RightsBadge perm="competitions.delete" />
                  </th>
                </tr>
              </thead>
              <tbody class="bg-white dark:bg-header-900 divide-y divide-header-200 dark:divide-header-700">
                <tr
                  v-for="competition in section.competitions"
                  :key="competition.code"
                  class="hover:bg-header-50 dark:hover:bg-header-800"
                  :class="{ 'bg-primary-50 dark:bg-primary-950': isSelected(competition.code) }"
                >
                  <!-- Checkbox -->
                  <!-- <td v-if="canDelete" class="px-3 py-1">
                    <input
                      :checked="isSelected(competition.code)"
                      type="checkbox"
                      class="w-6 h-6 rounded border-header-300 dark:border-header-700 text-primary-600 focus:ring-2 focus:ring-primary-500 cursor-pointer"
                      @change="toggleSelect(competition.code)"
                    >
                  </td> -->

                  <!-- Publication toggle -->
                  <td class="px-3 py-1 text-center">
                    <AdminToggleButton
                      v-if="canTogglePublish"
                      :active="competition.publication"
                      active-icon="heroicons:eye-solid"
                      inactive-icon="heroicons:eye-slash-solid"
                      active-color="success"
                      :active-title="t('competitions.published')"
                      :inactive-title="t('competitions.unpublished')"
                      size="lg"
                      @toggle="togglePublication(competition)"
                    />
                    <UIcon
                      v-else
                      :name="competition.publication ? 'heroicons:eye-solid' : 'heroicons:eye-slash-solid'"
                      class="w-5 h-5"
                      :class="competition.publication ? 'text-success-700' : 'text-header-900 dark:text-header-50'"
                    />
                  </td>

                  <!-- Code with link to documents -->
                  <td class="px-3 py-1 text-sm">
                    <button
                      class="link-value"
                      :title="t('competitions.documents')"
                      @click="navigateToPage('documents', '', competition.code)"
                    >
                      <UIcon name="heroicons:document-magnifying-glass" class="w-6 h-6" />
                      {{ competition.code }}
                    </button>
                  </td>

                  <!-- Edit -->
                  <td class="px-3 py-1 text-sm">
                    <button
                      v-if="canEdit"
                      class="p-1.5 text-primary-600 dark:text-primary-300"
                      :title="competition.statut === 'END' ? t('common.view') : t('common.edit')"
                      @click="openEditModal(competition)"
                    >
                      <UIcon :name="competition.statut === 'END' ? 'heroicons:eye-solid' : 'heroicons:pencil-solid'" class="w-6 h-6" />
                    </button>
                  </td>

                  <!-- Libelle -->
                  <td class="px-3 py-1 text-sm text-header-900 dark:text-header-50">
                    <div class="font-medium">{{ competition.libelle }}</div>
                    <div v-if="competition.soustitre" class="text-sm text-header-900 dark:text-header-50">{{ competition.soustitre }}</div>
                    <AdminCompetitionRulesBadges :competition="competition" class="mt-0.5" />
                  </td>

                  <!-- Level badge -->
                  <td class="px-3 py-1 text-sm">
                    <span
                      class="px-2 py-1 text-sm font-medium rounded"
                      :class="getLevelColor(competition.codeNiveau)"
                    >
                      {{ competition.codeNiveau }}
                    </span>
                  </td>

                  <!-- Group -->
                  <td class="px-3 py-1 text-sm text-header-600 dark:text-header-300">
                    <button
                      class="link-value"
                      :title="t('competitions.columns.groupe')"
                      @click="navigateToPage('gamedays', `group:${competition.codeRef}`, competition.code)"
                    >
                      {{ competition.codeRef || '-' }}
                    </button>
                  </td>

                  <!-- Categorie (Soustitre2) -->
                  <td class="px-3 py-1 text-sm text-header-900 dark:text-header-50">
                    {{ competition.soustitre2 || '-' }}
                  </td>

                  <!-- Tour -->
                  <td class="px-3 py-1 text-sm text-header-900 dark:text-header-50">
                    {{ competition.codeTour === 10 ? 'F' : competition.codeTour || '-' }}
                  </td>

                  <!-- Type -->
                  <td class="px-3 py-1 text-sm text-header-900 dark:text-header-50">
                    {{ competition.codeTypeclt }}
                  </td>

                  <!-- Status -->
                  <td class="px-3 py-1 text-center">
                    <span
                      class="px-2 py-1 text-sm font-medium rounded uppercase"
                      :class="[
                        getStatusColor(competition.statut),
                        canCycleStatus(competition) ? 'cursor-pointer' : ''
                      ]"
                      :title="canCycleStatus(competition) ? t('competitions.click_to_change_status') : ''"
                      @click="canCycleStatus(competition) && cycleStatus(competition)"
                    >
                      {{ t(`competitions.status.${competition.statut}`) }}
                    </span>
                  </td>

                  <!-- Teams count -->
                  <td class="px-3 py-1 text-sm text-center text-header-600 dark:text-header-300">
                    <NuxtLink
                        :to="`/teams?competition=${competition.code}`"
                        class="link-value"
                        :title="t('competitions.columns.equipes')"
                      >
                        {{ competition.nbEquipes }}
                      </NuxtLink>
                    
                  </td>

                  <!-- Lock toggle -->
                  <td class="px-3 py-1 text-center">
                    <AdminToggleButton
                      v-if="canToggleLock"
                      :active="competition.verrou"
                      active-icon="heroicons:lock-closed-solid"
                      inactive-icon="heroicons:lock-open-solid"
                      active-color="danger"
                      :active-title="t('competitions.locked')"
                      :inactive-title="t('competitions.unlocked')"
                      :disabled="!canToggleLockCompetition(competition)"
                      size="lg"
                      @toggle="canToggleLockCompetition(competition) && toggleLock(competition)"
                    />
                    <UIcon
                      v-else
                      :name="competition.verrou ? 'heroicons:lock-closed-solid' : 'heroicons:lock-open-solid'"
                      class="w-5 h-5"
                      :class="competition.verrou ? 'text-danger-600' : 'text-header-600 dark:text-header-300'"
                    />
                  </td>

                  <!-- Journées/Phases count -->
                  <td class="px-3 py-1 text-sm text-center text-header-600 dark:text-header-300">
                    <button
                      class="link-value"
                      :title="t('competitions.columns.journees')"
                      @click="navigateToPage('gamedays', '', competition.code)"
                    >
                      {{ competition.nbJournees }}
                    </button>
                  </td>

                  <!-- Matches count -->
                  <td class="px-3 py-1 text-sm text-center text-header-600 dark:text-header-300">
                    <button
                      class="link-value"
                      :title="t('competitions.columns.matchs')"
                      @click="navigateToPage('games', '', competition.code)"
                    >
                      {{ competition.nbMatchs }}
                    </button>
                  </td>

                  <!-- Actions -->
                  <td v-if="showActionsColumn" class="px-3 py-1">
                    <div class="flex items-center justify-end gap-1">
                      <button
                        v-if="canManageRc"
                        type="button"
                        class="p-1.5 text-primary-600 dark:text-primary-300 hover:text-primary-800 dark:hover:text-primary-200"
                        :title="t('designations.block.button')"
                        :aria-label="t('designations.block.title', { line: competition.code })"
                        @click="designationsTarget = { season: workContext.season, scopeType: 'COMPETITION', scopeId: competition.code, label: `${competition.code} - ${competition.libelle}` }"
                      >
                        <UIcon name="heroicons:users-solid" class="w-6 h-6" />
                      </button>
                      <button
                        v-if="canDelete && competition.nbEquipes === 0 && competition.nbJournees === 0 && competition.nbMatchs === 0"
                        class="p-1.5 text-danger-600 dark:text-danger-300"
                        :title="t('common.delete')"
                        @click="openDeleteModal(competition)"
                      >
                        <UIcon name="heroicons:trash-solid" class="w-6 h-6" />
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Total -->
        <div class="px-4 py-1 bg-header-50 dark:bg-header-900 text-sm text-header-900 dark:text-header-50">
          {{ t('competitions.total_competitions', { count: totalCompetitions }) }}
        </div>
      </div>
    </div>

    <!-- Mobile Cards -->
    <AdminCardList
      :loading="loading && competitions.length === 0"
      :empty="competitionsBySection.length === 0"
      :loading-text="t('common.loading')"
      :empty-text="t('competitions.empty')"
    >
      <template v-for="section in competitionsBySection" :key="section.section">
        <!-- Section header mobile (accordion toggle) -->
        <button
          class="w-full flex items-center gap-2 px-1 py-2 mt-2 first:mt-0 cursor-pointer"
          @click="toggleSection(section.section)"
        >
          <UIcon
            name="heroicons:chevron-right"
            class="w-4 h-4 text-header-600 dark:text-header-300 transition-transform"
            :class="{ 'rotate-90': !isSectionCollapsed(section.section) }"
          />
          <span class="text-sm font-semibold text-header-900 dark:text-header-50">{{ section.sectionLabel }}</span>
          <span class="text-sm text-header-600 dark:text-header-300">({{ section.competitions.length }})</span>
        </button>

        <template v-if="!isSectionCollapsed(section.section)">
          <AdminCard
            v-for="competition in section.competitions"
            :key="competition.code"
            :selected="isSelected(competition.code)"
            :show-checkbox="canDelete"
            :checked="isSelected(competition.code)"
            @toggle-select="toggleSelect(competition.code)"
          >
            <!-- Header -->
            <template #header>
              <div class="flex items-center gap-2">
                <span
                  class="px-2 py-0.5 text-sm font-medium rounded"
                  :class="getLevelColor(competition.codeNiveau)"
                >
                  {{ competition.codeNiveau }}
                </span>
                <button
                  class="font-semibold text-primary-600 dark:text-primary-300 hover:underline"
                  @click="navigateToPage('documents', '', competition.code)"
                >
                  {{ competition.code }}
                </button>
              </div>
            </template>
            <template #header-right>
              <span
                class="px-2 py-0.5 text-sm font-medium rounded uppercase"
                :class="[
                  getStatusColor(competition.statut),
                  canCycleStatus(competition) ? 'cursor-pointer' : ''
                ]"
                :title="canCycleStatus(competition) ? t('competitions.click_to_change_status') : ''"
                @click="canCycleStatus(competition) && cycleStatus(competition)"
              >
                {{ t(`competitions.status.${competition.statut}`) }}
              </span>
            </template>

            <!-- Content -->
            <div class="space-y-2">
              <div class="font-medium text-header-900 dark:text-header-50">{{ competition.libelle }}</div>
              <div v-if="competition.soustitre" class="text-sm text-header-600 dark:text-header-300">{{ competition.soustitre }}</div>
              <AdminCompetitionRulesBadges :competition="competition" />
              <div class="flex flex-wrap gap-2 text-sm text-header-600 dark:text-header-300">
                <span>{{ competition.codeTypeclt }}</span>
                <span v-if="competition.codeRef">| {{ competition.codeRef }}</span>
                <span v-if="competition.soustitre2">| {{ competition.soustitre2 }}</span>
                <span>| {{ competition.nbEquipes }} {{ t('competitions.columns.equipes') }}</span>
                <span>| {{ competition.nbJournees }} {{ competition.codeTypeclt === 'CP' ? t('competitions.columns.phases') : t('competitions.columns.journees') }}</span>
                <span>| {{ competition.nbMatchs }} {{ t('competitions.columns.matchs') }}</span>
              </div>
            </div>

            <!-- Footer left: toggles -->
            <template #footer-left>
              <AdminToggleButton
                v-if="canTogglePublish"
                :active="competition.publication"
                active-icon="heroicons:eye-solid"
                inactive-icon="heroicons:eye-slash-solid"
                active-color="success"
                :active-title="t('competitions.published')"
                :inactive-title="t('competitions.unpublished')"
                @toggle="togglePublication(competition)"
              />
              <AdminToggleButton
                v-if="canToggleLock"
                :active="competition.verrou"
                active-icon="heroicons:lock-closed-solid"
                inactive-icon="heroicons:lock-open-solid"
                active-color="danger"
                :active-title="t('competitions.locked')"
                :inactive-title="t('competitions.unlocked')"
                :disabled="!canToggleLockCompetition(competition)"
                @toggle="canToggleLockCompetition(competition) && toggleLock(competition)"
              />
            </template>

            <!-- Footer right: actions -->
            <template #footer-right>
              <AdminActionButton
                v-if="canEdit"
                :icon="competition.statut === 'END' ? 'heroicons:eye-solid' : 'heroicons:pencil-solid'"
                variant="primary"
                @click="openEditModal(competition)"
              >
                {{ t('common.edit') }}
              </AdminActionButton>
              <AdminActionButton
                v-if="canDelete && competition.nbEquipes === 0 && competition.nbJournees === 0 && competition.nbMatchs === 0"
                variant="danger"
                icon="heroicons:trash-solid"
                @click="openDeleteModal(competition)"
              >
                {{ t('common.delete') }}
              </AdminActionButton>
            </template>
          </AdminCard>
        </template>
      </template>

      <!-- Total mobile -->
      <div v-if="competitionsBySection.length > 0" class="px-1 py-2 text-sm text-header-900 dark:text-header-50">
        {{ t('competitions.total_competitions', { count: totalCompetitions }) }}
      </div>
    </AdminCardList>

    <!-- Add/Edit Modal -->
    <AdminModal
      :open="isModalOpen"
      max-width="xl"
      @close="closeModal"
    >
      <template #header>
        <div class="flex-1 pr-8">
          <h3 class="flex flex-wrap items-center gap-x-3 gap-y-1 text-lg font-semibold text-header-900 dark:text-header-50">
            {{ editingCompetition ? (isFormReadOnly ? t('competitions.form.view_title') : t('competitions.form.edit_title')) : t('competitions.form.add_title') }}
            <!-- Season of the work context, unmistakable: a competition is created for this season only -->
            <span class="inline-flex items-center gap-1 px-3 py-0.5 rounded-full bg-primary-600 text-white text-base" data-testid="competition-form-season">
              <UIcon name="heroicons:calendar-days" class="w-4 h-4" />
              {{ t('competitions.form.season_badge', { season: workContext.season }) }}
            </span>
          </h3>
          <!-- Read-only banner for ended competitions -->
          <div
            v-if="isFormReadOnly"
            class="flex items-center gap-2 mt-3 p-3 bg-warning-50 dark:bg-warning-950 border border-warning-200 dark:border-warning-800 rounded-lg text-warning-800 dark:text-warning-200"
          >
            <UIcon name="i-heroicons-lock-closed" class="w-5 h-5 shrink-0" />
            <span class="text-sm">{{ t('competition.ended_title') }}</span>
          </div>
          <!-- Error message in header -->
          <div
            v-if="formError"
            class="flex items-start gap-2 mt-3 p-3 bg-danger-50 dark:bg-danger-950 border border-danger-200 dark:border-danger-800 rounded-lg text-danger-800 dark:text-danger-200"
          >
            <UIcon name="heroicons:exclamation-triangle" class="w-5 h-5 shrink-0 mt-0.5" />
            <span class="text-sm">{{ formError }}</span>
          </div>
        </div>
      </template>

      <form @submit.prevent="saveCompetition">
        <div class="space-y-4 max-h-[70vh] overflow-y-auto px-1">
          <!-- Autocomplete (only when creating) -->
          <div v-if="!editingCompetition" class="border-b border-header-200 dark:border-header-700 pb-4">
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-2">
              {{ t('competitions.form.search_competition') }}
            </label>
            <AdminCompetitionAutocomplete
              v-if="workContext.season"
              ref="autocompleteRef"
              v-model="importMode.selectedCompetition"
              :current-season-code="workContext.season"
              @selected="onCompetitionSelected"
            />
            <div v-else class="text-sm text-header-600 dark:text-header-300 italic">
              Chargement...
            </div>
          </div>

          <!-- Code (only for create) -->
          <div v-if="!editingCompetition">
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
              {{ t('competitions.form.code') }} <span class="text-danger-600">*</span>
            </label>

            <!-- Imported code indicator and edit button -->
            <div v-if="importedFromSeason" class="flex items-center gap-2 mb-2">
              <span class="inline-flex items-center px-2 py-1 rounded-md bg-primary-50 dark:bg-primary-950 text-primary-700 dark:text-primary-200 text-sm font-medium">
                {{ t('competitions.form.imported_from') }} {{ importedFromSeason }}
              </span>
              <button
                v-if="canChangeImportedCode"
                type="button"
                class="text-sm text-primary-600 dark:text-primary-300 hover:text-primary-800 dark:hover:text-primary-200 font-medium"
                @click="toggleCodeEdit"
              >
                {{ isCodeEditable ? '🔓 ' : '🔒 ' }}{{ t('competitions.form.edit_code') }}
              </button>
            </div>

            <input
              v-model="formData.code"
              type="text"
              :placeholder="t('competitions.form.code_placeholder')"
              :disabled="!canEditCode"
              maxlength="12"
              required
              class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 uppercase disabled:bg-header-200 dark:disabled:bg-header-700 disabled:cursor-not-allowed"
            >
            <p class="mt-1 text-sm text-header-600 dark:text-header-300">{{ t('competitions.form.code_hint') }}</p>
          </div>

          <!-- Code display (for edit) -->
          <div v-else>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('competitions.form.code') }}</label>
            <div class="px-3 py-2 bg-header-200 dark:bg-header-700 rounded-lg font-mono">{{ formData.code }}</div>
          </div>

          <!-- Row: Niveau + Type -->
          <div class="grid grid-cols-2 gap-4">
            <!-- Niveau -->
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('competitions.form.niveau') }}</label>
              <select
                v-model="formData.codeNiveau"
                :disabled="isFormReadOnly"
                class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 disabled:bg-header-200 dark:disabled:bg-header-700 disabled:cursor-not-allowed"
                @change="onLevelChange"
              >
                <option value="INT">{{ t('competitions.levels.INT') }}</option>
                <option value="NAT">{{ t('competitions.levels.NAT') }}</option>
                <option value="REG">{{ t('competitions.levels.REG') }}</option>
              </select>
            </div>

            <!-- Type -->
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('competitions.form.type') }}</label>
              <select
                v-model="formData.codeTypeclt"
                :disabled="isFormReadOnly"
                class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 disabled:bg-header-200 dark:disabled:bg-header-700 disabled:cursor-not-allowed"
              >
                <option value="CHPT">{{ t('competitions.types_long.CHPT') }}</option>
                <option value="CP">{{ t('competitions.types_long.CP') }}</option>
                <option value="MULTI">{{ t('competitions.types_long.MULTI') }}</option>
              </select>
            </div>
          </div>

          <!-- Libelle -->
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
              {{ t('competitions.form.libelle') }} <span v-if="!isFormReadOnly" class="text-danger-600">*</span>
            </label>
            <input
              v-model="formData.libelle"
              type="text"
              :placeholder="t('competitions.form.libelle_placeholder')"
              maxlength="80"
              :required="!isFormReadOnly"
              :readonly="isFormReadOnly"
              class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 read-only:bg-header-200 dark:read-only:bg-header-700 read-only:cursor-default"
            >
          </div>

          <!-- Soustitre -->
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('competitions.form.soustitre') }}</label>
            <input
              v-model="formData.soustitre"
              type="text"
              :placeholder="t('competitions.form.soustitre_placeholder')"
              maxlength="80"
              :readonly="isFormReadOnly"
              class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 read-only:bg-header-200 dark:read-only:bg-header-700 read-only:cursor-default"
            >
          </div>

          <!-- Soustitre 2 -->
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('competitions.form.soustitre2') }}</label>
            <input
              v-model="formData.soustitre2"
              type="text"
              :placeholder="t('competitions.form.soustitre2_placeholder')"
              maxlength="80"
              :readonly="isFormReadOnly"
              class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 read-only:bg-header-200 dark:read-only:bg-header-700 read-only:cursor-default"
            >
          </div>

          <!-- Row: Groupe + Order -->
          <div class="grid grid-cols-2 gap-4">
            <!-- Groupe -->
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('competitions.form.groupe') }}</label>
              <select
                v-model="formData.codeRef"
                :disabled="isFormReadOnly"
                class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 disabled:bg-header-200 dark:disabled:bg-header-700 disabled:cursor-not-allowed"
              >
                <option value="">{{ t('competitions.form.groupe_placeholder') }}</option>
                <option v-for="group in groups" :key="group.id" :value="group.groupe">
                  {{ group.groupe }} - {{ group.libelle }}
                </option>
              </select>
            </div>

            <!-- Group Order -->
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('competitions.form.group_order') }}</label>
              <input
                v-model.number="formData.groupOrder"
                type="number"
                min="0"
                max="99"
                :readonly="isFormReadOnly"
                class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 read-only:bg-header-200 dark:read-only:bg-header-700 read-only:cursor-default"
              >
            </div>
          </div>

          <!-- Row: Tour + Statut -->
          <div class="grid grid-cols-2 gap-4">
            <!-- Tour -->
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('competitions.form.tour') }}</label>
              <select
                v-model="formData.codeTour"
                :disabled="isFormReadOnly"
                class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 disabled:bg-header-200 dark:disabled:bg-header-700 disabled:cursor-not-allowed"
              >
                <option v-for="opt in tourOptions" :key="opt.value" :value="opt.value">
                  {{ opt.label }}
                </option>
              </select>
            </div>

            <!-- Statut -->
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('competitions.form.statut') }}</label>
              <select
                v-model="formData.statut"
                :disabled="isFormReadOnly"
                class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 disabled:bg-header-200 dark:disabled:bg-header-700 disabled:cursor-not-allowed"
              >
                <option value="ATT">{{ t('competitions.status.ATT') }}</option>
                <option value="ON">{{ t('competitions.status.ON') }}</option>
                <option value="END">{{ t('competitions.status.END') }}</option>
              </select>
            </div>
          </div>

          <!-- Row: Qualifies + Elimines -->
          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('competitions.form.qualifies') }}</label>
              <input
                v-model.number="formData.qualifies"
                type="number"
                min="0"
                :disabled="isFormReadOnly"
                class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 disabled:bg-header-200 dark:disabled:bg-header-700 disabled:cursor-not-allowed"
              >
            </div>
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('competitions.form.elimines') }}</label>
              <input
                v-model.number="formData.elimines"
                type="number"
                min="0"
                :disabled="isFormReadOnly"
                class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 disabled:bg-header-200 dark:disabled:bg-header-700 disabled:cursor-not-allowed"
              >
            </div>
          </div>

          <!-- Row: Points + Goal average (only for non-MULTI) -->
          <div v-if="!isMultiType" class="grid grid-cols-2 gap-4">
            <!-- Points -->
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('competitions.form.points') }}</label>
              <select
                v-model="formData.points"
                :disabled="isFormReadOnly"
                class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 disabled:bg-header-200 dark:disabled:bg-header-700 disabled:cursor-not-allowed"
              >
                <option value="4-2-1-0">{{ t('competitions.points_options.4-2-1-0') }}</option>
                <option value="3-1-0-0">{{ t('competitions.points_options.3-1-0-0') }}</option>
              </select>
              <p class="mt-1 text-sm text-header-600 dark:text-header-300">
                {{ t(`competitions.points_options.${formData.points === '3-1-0-0' ? 'icf_hint' : 'ffck_hint'}`) }}
              </p>
            </div>

            <!-- Goal average -->
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('competitions.form.goalaverage') }}</label>
              <select
                v-model="formData.goalaverage"
                :disabled="isFormReadOnly"
                class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 disabled:bg-header-200 dark:disabled:bg-header-700 disabled:cursor-not-allowed"
              >
                <option value="part">{{ t('competitions.goalaverage_options.part') }}</option>
                <option value="gen">{{ t('competitions.goalaverage_options.gen') }}</option>
              </select>
              <p class="mt-1 text-sm text-header-600 dark:text-header-300">
                {{ t(`competitions.goalaverage_options.${formData.goalaverage === 'part' ? 'part_hint' : 'gen_hint'}`) }}
              </p>
            </div>
          </div>

          <!-- MULTI type specific fields -->
          <div v-if="isMultiType" class="border border-primary-200 dark:border-primary-800 rounded-lg p-4 bg-primary-50 dark:bg-primary-950">
            <h3 class="font-medium text-primary-800 dark:text-primary-200 mb-3">{{ t('competitions.multi.title') }}</h3>

            <!-- Ranking type -->
            <div class="mb-4">
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('competitions.multi.ranking_type') }}</label>
              <select
                v-model="formData.rankingStructureType"
                :disabled="isFormReadOnly"
                class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 bg-white dark:bg-header-900 disabled:bg-header-200 dark:disabled:bg-header-700 disabled:cursor-not-allowed"
              >
                <option value="team">{{ t('competitions.multi.ranking_types.team') }}</option>
                <option value="club">{{ t('competitions.multi.ranking_types.club') }}</option>
                <option value="cd">{{ t('competitions.multi.ranking_types.cd') }}</option>
                <option value="cr">{{ t('competitions.multi.ranking_types.cr') }}</option>
                <option value="nation">{{ t('competitions.multi.ranking_types.nation') }}</option>
              </select>
            </div>

            <!-- Points grid -->
            <div class="mb-4">
              <AdminPointsGridEditor v-model="formData.pointsGrid" :readonly="isFormReadOnly" />
            </div>

            <!-- Source competitions -->
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
                {{ t('competitions.multi.source_competitions') }}
              </label>
              <p class="text-sm text-header-600 dark:text-header-300 mb-2">{{ t('competitions.multi.source_competitions_hint') }}</p>
              <div class="max-h-48 overflow-y-auto border border-header-300 dark:border-header-700 rounded-lg bg-white dark:bg-header-900 p-2" :class="isFormReadOnly ? 'bg-header-200 dark:bg-header-700' : ''">
                <div v-for="section in competitionsForMulti" :key="section.section" class="mb-2">
                  <div class="text-sm font-medium text-header-600 dark:text-header-300 uppercase mb-1">{{ section.sectionLabel }}</div>
                  <div v-for="comp in section.competitions" :key="comp.code" class="flex items-center gap-2 py-1">
                    <input
                      :id="`multi-${comp.code}`"
                      v-model="formData.multiCompetitions"
                      type="checkbox"
                      :value="comp.code"
                      :disabled="isFormReadOnly"
                      class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600 focus:ring-primary-500 disabled:cursor-not-allowed"
                    >
                    <label :for="`multi-${comp.code}`" class="text-sm text-header-900 dark:text-header-50" :class="isFormReadOnly ? '' : 'cursor-pointer'">
                      {{ comp.code }} - {{ comp.libelle }}
                    </label>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Web link -->
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('competitions.form.web') }}</label>
            <input
              v-model="formData.web"
              type="url"
              :placeholder="t('competitions.form.web_placeholder')"
              :readonly="isFormReadOnly"
              class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 read-only:bg-header-200 dark:read-only:bg-header-700 read-only:cursor-default"
            >
          </div>

          <!-- Display options -->
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-2">{{ t('competitions.form.options') }}</label>
            <div class="grid grid-cols-2 gap-2">
              <label class="flex items-center gap-2" :class="isFormReadOnly ? '' : 'cursor-pointer'">
                <input v-model="formData.titreActif" type="checkbox" :disabled="isFormReadOnly" class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600 disabled:cursor-not-allowed" >
                <span class="text-sm">{{ t('competitions.form.titre_actif') }}</span>
              </label>
              <label class="flex items-center gap-2" :class="isFormReadOnly ? '' : 'cursor-pointer'">
                <input v-model="formData.bandeauActif" type="checkbox" :disabled="isFormReadOnly" class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600 disabled:cursor-not-allowed" >
                <span class="text-sm">{{ t('competitions.form.bandeau_actif') }}</span>
              </label>
              <label class="flex items-center gap-2" :class="isFormReadOnly ? '' : 'cursor-pointer'">
                <input v-model="formData.enActif" type="checkbox" :disabled="isFormReadOnly" class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600 disabled:cursor-not-allowed" >
                <span class="text-sm">{{ t('competitions.form.en_actif') }}</span>
              </label>
              <label class="flex items-center gap-2" :class="isFormReadOnly ? '' : 'cursor-pointer'">
                <input v-model="formData.logoActif" type="checkbox" :disabled="isFormReadOnly" class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600 disabled:cursor-not-allowed" >
                <span class="text-sm">{{ t('competitions.form.logo_actif') }}</span>
              </label>
              <label class="flex items-center gap-2" :class="isFormReadOnly ? '' : 'cursor-pointer'">
                <input v-model="formData.kpiFfckActif" type="checkbox" :disabled="isFormReadOnly" class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600 disabled:cursor-not-allowed" >
                <span class="text-sm">{{ t('competitions.form.kpi_ffck_actif') }}</span>
              </label>
              <label class="flex items-center gap-2" :class="isFormReadOnly ? '' : 'cursor-pointer'">
                <input v-model="formData.sponsorActif" type="checkbox" :disabled="isFormReadOnly" class="w-4 h-4 rounded border-header-300 dark:border-header-700 text-primary-600 disabled:cursor-not-allowed" >
                <span class="text-sm">{{ t('competitions.form.sponsor_actif') }}</span>
              </label>
            </div>
          </div>

          <!-- Comments -->
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('competitions.form.commentaires') }}</label>
            <textarea
              v-model="formData.commentairesCompet"
              rows="3"
              :placeholder="t('competitions.form.commentaires_placeholder')"
              :readonly="isFormReadOnly"
              class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 read-only:bg-header-200 dark:read-only:bg-header-700 read-only:cursor-default"
            />
          </div>

          <!-- Images (profile <= 3 only) -->
          <div v-if="canEdit" class="border-t border-header-200 dark:border-header-700 pt-4">
            <RightsBadge perm="competitions.images" />
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-3">
              {{ t('competitions.form.images_section') }}
            </label>
            <div class="space-y-4">
              <!-- Bandeau -->
              <div>
                <p class="text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('competitions.images.bandeau') }}</p>
                <AdminCompetitionImagePicker
                  v-model="formData.bandeauLink"
                  image-kind="bandeau_competition"
                  :competition-code="formData.code"
                  :saison="workContext.season || ''"
                />
              </div>
              <!-- Logo -->
              <div>
                <p class="text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('competitions.images.logo') }}</p>
                <AdminCompetitionImagePicker
                  v-model="formData.logoLink"
                  image-kind="logo_competition"
                  :competition-code="formData.code"
                  :saison="workContext.season || ''"
                />
              </div>
              <!-- Sponsor -->
              <div>
                <p class="text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('competitions.images.sponsor') }}</p>
                <AdminCompetitionImagePicker
                  v-model="formData.sponsorLink"
                  image-kind="sponsor_competition"
                  :competition-code="formData.code"
                  :saison="workContext.season || ''"
                />
              </div>
            </div>
          </div>
        </div>

        <!-- Gameday created along with the competition (creation only) -->
        <div v-if="!editingCompetition" class="mt-4 space-y-4">
          <label class="flex items-center gap-2 text-sm font-medium text-header-900 dark:text-header-50">
            <input v-model="createGameday" type="checkbox" class="rounded border-header-300 dark:border-header-700 text-primary-600 dark:text-primary-300">
            {{ t('competitions.form.create_gameday') }}
          </label>
          <template v-if="createGameday">
            <div v-if="gamedayPhaseRequired">
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('gamedays.field.phase') }} *</label>
              <input
                v-model="gamedayPhase"
                type="text"
                maxlength="30"
                required
                class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg bg-white dark:bg-header-900 text-header-900 dark:text-header-50"
              >
            </div>
            <AdminGamedayCalendarFields v-model="gamedayData" />
          </template>
        </div>

        <!-- Footer -->
        <div class="flex justify-end gap-2 mt-6 pt-4 border-t border-header-200 dark:border-header-700">
          <button
            type="button"
            class="px-4 py-2 text-header-900 dark:text-header-50 border border-header-300 dark:border-header-700 hover:bg-header-200 dark:hover:bg-header-700 rounded-lg transition-colors"
            @click="closeModal"
          >
            {{ isFormReadOnly ? t('common.close') : t('competitions.form.cancel') }}
          </button>
          <button
            v-if="!isFormReadOnly"
            type="submit"
            class="px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 transition-colors disabled:opacity-50"
            :disabled="loading"
          >
            <span v-if="loading" class="flex items-center gap-2">
              <UIcon name="heroicons:arrow-path" class="w-4 h-4 animate-spin" />
              {{ t('competitions.form.save') }}
            </span>
            <span v-else>{{ t('competitions.form.save') }}</span>
          </button>
        </div>
      </form>
    </AdminModal>

    <!-- Delete confirmation modal -->
    <AdminConfirmModal
      :open="deleteModalOpen"
      :title="t('competitions.delete')"
      :message="t('competitions.confirm_delete')"
      :item-name="competitionToDelete?.libelle"
      :confirm-text="t('common.delete')"
      :cancel-text="t('common.cancel')"
      :loading="isDeleting"
      @close="deleteModalOpen = false"
      @confirm="confirmDelete"
    />

    <!-- Bulk delete confirmation modal -->
    <AdminConfirmModal
      :open="bulkDeleteModalOpen"
      :title="t('competitions.delete_selected')"
      :message="t('competitions.confirm_delete_multiple', { count: selectedCodes.length })"
      :confirm-text="t('common.delete')"
      :cancel-text="t('common.cancel')"
      :loading="isDeleting"
      @close="bulkDeleteModalOpen = false"
      @confirm="confirmBulkDelete"
    />

    <!-- Scroll to top button -->
    <AdminScrollToTop :title="t('common.scroll_to_top')" />
    <DesignationsScopeModal :target="designationsTarget" @close="designationsTarget = null" @changed="loadCompetitions" />
  </div>
</template>
