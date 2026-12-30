<script setup lang="ts">
import type { UserListItem, UserDetail, Mandate, MandateForm } from '~/types/users'
import { isScrutineerProfile } from '~/utils/scrutineering'

interface Competition {
  code: string
  libelle: string
  section: number
  sectionLabel: string
}

interface EventItem {
  id: number
  libelle: string
  dateDebut: string
}

interface ClubResult {
  code: string
  libelle: string
}

interface AthleteResult {
  matric: number
  nom: string
  prenom: string
  codeClub: string
  club: string
  label: string
}

interface Props {
  open: boolean
  user: UserListItem | null
  seasons: { code: string; active: boolean }[]
}

const props = defineProps<Props>()
const emit = defineEmits<{
  close: []
  saved: []
}>()

const { t } = useI18n()
const api = useApi()
const authStore = useAuthStore()
const toast = useToast()

const isEditing = computed(() => !!props.user)
const adminNiveau = computed(() => authStore.profile)

// Form state
const form = reactive({
  code: '',
  identite: '',
  mail: '',
  tel: '',
  fonction: '',
  niveau: 7,
  forcedPassword: '',
  filtreSaison: '' as string,
  filtreCompetition: '' as string,
  idEvenement: '' as string,
  filtreJournee: '',
  limitClubs: '',
  sendResetEmail: true,
  includeDocLink: true,
  complementaryMessage: '',
})

// Virtual user (no federal licence): admin types name/firstname instead of
// picking an athlete. The backend creates a kp_licence row (Matric >= 2000000).
const noLicence = ref(false)
const newLicence = reactive({ nom: '', prenom: '', sexe: 'M' as 'M' | 'F' })

function toggleNoLicence() {
  noLicence.value = !noLicence.value
  // Clear whatever the other mode populated
  form.code = ''
  form.identite = ''
  licenceQuery.value = ''
  showLicenceDropdown.value = false
  newLicence.nom = ''
  newLicence.prenom = ''
  newLicence.sexe = 'M'
}

const submitting = ref(false)
// Editor capability of the public site (PAGE_CMS.md, ADM-CMS-05): granted by profiles 1–2 only
const editor = ref(false)
const editorBefore = ref(false)
const cms = useCmsApi()
const formError = ref('')

// Autocomplete state
const licenceQuery = ref('')
const licenceResults = ref<AthleteResult[]>([])
const licenceLoading = ref(false)
const showLicenceDropdown = ref(false)
const licenceDropdownRef = ref<HTMLElement>()
const licenceInputRef = ref<HTMLInputElement>()
const emailInputRef = ref<HTMLInputElement>()

const clubQuery = ref('')
const clubResults = ref<ClubResult[]>([])
const clubLoading = ref(false)
const showClubDropdown = ref(false)
const clubDropdownRef = ref<HTMLElement>()

// Selected clubs (tags)
const selectedClubs = ref<ClubResult[]>([])

// Competitions and events for multi-selects
const competitions = ref<Competition[]>([])
const events = ref<EventItem[]>([])

// Parsed selected values for multi-selects
const selectedSeasons = ref<string[]>([])
const allSeasons = ref(false)
const selectedCompetitions = ref<string[]>([])
const allCompetitions = ref(false)
const selectedEvents = ref<number[]>([])

// Mandates
const mandates = ref<Mandate[]>([])
// Saved base profile of the edited user, shown next to its mandates to avoid duplicating an existing scope
const baseProfile = ref<UserDetail | null>(null)
const mandatesLoading = ref(false)

// Standard message template
const standardMessage = "Bonjour,\n\nVous avez reçu un accès à l'espace d'administration KPI (kayak-polo.info).\n\nVos identifiants vous permettent de gérer les feuilles de présence de votre équipe. Merci de vérifier la composition avant chaque journée de compétition.\n\nCordialement"

// Watch for open changes to load data
watch(() => props.open, async (isOpen) => {
  if (!isOpen) return

  formError.value = ''
  selectedClubs.value = []
  mandates.value = []
  baseProfile.value = null

  if (adminNiveau.value <= 2) {
    await loadEvents()
  }

  editor.value = false
  editorBefore.value = false
  if (props.user && authStore.can('users.editorCapability')) {
    const code = props.user.code
    cms.editors().then((editors) => {
      editor.value = editorBefore.value = editors.some(item => item.code === code)
    }).catch(() => { /* editorial section unavailable: the checkbox stays off */ })
  }

  if (props.user) {
    if (mandatesOnly.value) {
      // Mandates-only mode: identity already available from the list, skip the full form loading
      form.code = props.user.code
      form.identite = props.user.identite
      await Promise.all([loadBaseProfile(props.user.code), loadMandates(props.user.code)])
    } else {
      // Edit mode: load user detail (sets selectedSeasons, which triggers competition reload via watch)
      await loadUserDetail(props.user.code)
    }
  } else {
    // Create mode: defaults (resetForm sets selectedSeasons, which triggers competition reload)
    resetForm()
    await nextTick()
    licenceInputRef.value?.focus()
  }
})

function resetForm() {
  noLicence.value = false
  newLicence.nom = ''
  newLicence.prenom = ''
  newLicence.sexe = 'M'
  form.code = ''
  form.identite = ''
  form.mail = ''
  form.tel = ''
  form.fonction = ''
  form.niveau = 7
  form.forcedPassword = ''
  form.filtreSaison = ''
  form.filtreCompetition = ''
  form.idEvenement = ''
  form.filtreJournee = ''
  form.limitClubs = ''
  form.sendResetEmail = true
  form.includeDocLink = true
  form.complementaryMessage = ''

  // Default: active season selected
  const activeSeason = props.seasons.find(s => s.active)
  if (activeSeason) {
    selectedSeasons.value = [activeSeason.code]
    allSeasons.value = false
  } else {
    selectedSeasons.value = []
    // Profile >= 3 cannot use "all seasons"
    allSeasons.value = form.niveau < 3
  }
  selectedCompetitions.value = []
  // Profile >= 3 cannot use "all competitions"
  allCompetitions.value = form.niveau < 3
  selectedEvents.value = []
  selectedClubs.value = []
  mandates.value = []
}

async function loadUserDetail(code: string) {
  try {
    const detail = await api.get<UserDetail>(`/admin/users/${code}`)
    baseProfile.value = detail
    form.code = detail.code
    form.identite = detail.identite
    form.mail = detail.mail
    form.tel = detail.tel
    form.fonction = detail.fonction
    form.niveau = detail.niveau
    form.forcedPassword = ''
    form.filtreSaison = detail.filtreSaison
    form.filtreCompetition = detail.filtreCompetition
    form.idEvenement = detail.idEvenement
    form.filtreJournee = detail.filtreJournee
    form.limitClubs = detail.limitClubs
    form.sendResetEmail = false
    form.includeDocLink = false
    form.complementaryMessage = ''

    // Parse seasons
    if (!detail.filtreSaison || detail.filtreSaison.trim() === '') {
      allSeasons.value = true
      selectedSeasons.value = []
    } else {
      allSeasons.value = false
      selectedSeasons.value = detail.filtreSaison.split('|').filter(v => v.trim() !== '')
    }

    // Parse competitions
    if (!detail.filtreCompetition || detail.filtreCompetition.trim() === '') {
      allCompetitions.value = true
      selectedCompetitions.value = []
    } else {
      allCompetitions.value = false
      selectedCompetitions.value = detail.filtreCompetition.split('|').filter(v => v.trim() !== '')
    }

    // Parse events
    if (detail.idEvenement && detail.idEvenement.trim()) {
      selectedEvents.value = detail.idEvenement.split('|').filter(v => v.trim() !== '').map(Number)
    } else {
      selectedEvents.value = []
    }

    // Parse clubs
    if (detail.limitClubs && detail.limitClubs.trim()) {
      const codes = detail.limitClubs.split(',').filter(v => v.trim() !== '')
      selectedClubs.value = codes.map(c => ({ code: c.trim(), libelle: c.trim() }))
      // Try to resolve club names
      for (const club of selectedClubs.value) {
        try {
          const results = await api.get<ClubResult[]>('/admin/clubs/search', { q: club.code, limit: 1 })
          if (results.length > 0 && results[0].code === club.code) {
            club.libelle = results[0].libelle
          }
        } catch { /* ignore */ }
      }
    } else {
      selectedClubs.value = []
    }

    // Load mandates if profile allows
    if (adminNiveau.value <= 4) {
      await loadMandates(code)
    }
  } catch { /* useApi handles toast */ }
}

async function loadCompetitions(seasons?: string[], all?: boolean) {
  try {
    let params: Record<string, string>
    if (all) {
      params = { allSeasons: '1' }
    } else if (seasons && seasons.length > 0) {
      params = { seasons: seasons.join('|') }
    } else {
      params = { allSeasons: '1' }
    }
    const data = await api.get<{ groups: { section: number; sectionLabel: string; competitions: { code: string; libelle: string; season?: string }[] }[] }>('/admin/filters/competitions', params)
    const flat: Competition[] = []
    for (const group of data.groups || []) {
      for (const c of group.competitions) {
        flat.push({ code: c.code, libelle: c.libelle, section: group.section, sectionLabel: group.sectionLabel })
      }
    }
    competitions.value = flat
    // Remove selected competitions that are no longer in the list
    const validCodes = new Set(flat.map(c => c.code))
    selectedCompetitions.value = selectedCompetitions.value.filter(code => validCodes.has(code))
  } catch { /* ignore */ }
}

async function loadEvents() {
  try {
    const data = await api.get<{ events: EventItem[] }>('/admin/filters/events')
    events.value = data.events || []
  } catch { /* ignore */ }
}

async function loadBaseProfile(code: string) {
  try {
    baseProfile.value = await api.get<UserDetail>(`/admin/users/${code}`)
  } catch { /* ignore */ }
}

// "<profil> - <rôle> [saisons] <compétitions>" (no competitions for profiles 1-2, which see them all)
function scopeParts(niveau: number, role: string, filtreSaison: string, filtreCompetition: string) {
  return {
    label: `${niveau} - ${role}`,
    seasons: filtreSaison.split('|').filter(v => v).join(', ') || t('users.table.seasons_all'),
    competitions: niveau > 2
      ? (filtreCompetition.split('|').filter(v => v).join(', ') || t('users.table.competitions_all'))
      : '',
  }
}

async function loadMandates(code: string) {
  mandatesLoading.value = true
  try {
    const data = await api.get<{ mandats: Mandate[] }>(`/admin/users/${code}/mandats`)
    mandates.value = (data.mandats || []).slice().sort((a, b) => a.niveau - b.niveau)
  } catch { /* ignore */ }
  finally { mandatesLoading.value = false }
}

// Licence autocomplete
let licenceTimeout: ReturnType<typeof setTimeout> | null = null
watch(licenceQuery, (q) => {
  if (licenceTimeout) clearTimeout(licenceTimeout)
  if (q.length < 2) {
    licenceResults.value = []
    showLicenceDropdown.value = false
    return
  }
  licenceTimeout = setTimeout(async () => {
    licenceLoading.value = true
    try {
      licenceResults.value = await api.get<AthleteResult[]>('/admin/athletes/search', { q, limit: 10 })
      showLicenceDropdown.value = licenceResults.value.length > 0
    } catch { /* ignore */ }
    finally { licenceLoading.value = false }
  }, 300)
})

function selectLicence(athlete: AthleteResult) {
  form.code = String(athlete.matric)
  form.identite = `${athlete.nom} ${athlete.prenom}`
  licenceQuery.value = ''
  showLicenceDropdown.value = false
  nextTick(() => emailInputRef.value?.focus())

  // Pre-fill club if available
  if (athlete.codeClub) {
    const existing = selectedClubs.value.find(c => c.code === athlete.codeClub)
    if (!existing) {
      selectedClubs.value.push({ code: athlete.codeClub, libelle: athlete.club || athlete.codeClub })
    }
    // For profile 7 (default), auto-fill fonction with the club name
    if (form.niveau === 7 && !form.fonction) {
      form.fonction = athlete.club || athlete.codeClub
    }
  }
}

// Club autocomplete
let clubTimeout: ReturnType<typeof setTimeout> | null = null
watch(clubQuery, (q) => {
  if (clubTimeout) clearTimeout(clubTimeout)
  if (q.length < 2) {
    clubResults.value = []
    showClubDropdown.value = false
    return
  }
  clubTimeout = setTimeout(async () => {
    clubLoading.value = true
    try {
      clubResults.value = await api.get<ClubResult[]>('/admin/clubs/search', { q, limit: 10 })
      showClubDropdown.value = clubResults.value.length > 0
    } catch { /* ignore */ }
    finally { clubLoading.value = false }
  }, 300)
})

function selectClub(club: ClubResult) {
  if (!selectedClubs.value.find(c => c.code === club.code)) {
    selectedClubs.value.push(club)
  }
  clubQuery.value = ''
  showClubDropdown.value = false
}

function removeClub(code: string) {
  selectedClubs.value = selectedClubs.value.filter(c => c.code !== code)
}

// Build filter strings from selected values
function buildFiltreSaison(): string {
  if (allSeasons.value || selectedSeasons.value.length === 0) return ''
  return '|' + selectedSeasons.value.join('|') + '|'
}

function buildFiltreCompetition(): string {
  if (allCompetitions.value || selectedCompetitions.value.length === 0) return ''
  return '|' + selectedCompetitions.value.join('|') + '|'
}

function buildIdEvenement(): string {
  if (selectedEvents.value.length === 0) return ''
  return '|' + selectedEvents.value.join('|') + '|'
}

function buildLimitClubs(): string {
  return selectedClubs.value.map(c => c.code).join(',')
}

// Season toggle
function toggleSeason(code: string) {
  const idx = selectedSeasons.value.indexOf(code)
  if (idx >= 0) {
    selectedSeasons.value.splice(idx, 1)
  } else {
    selectedSeasons.value.push(code)
  }
  allSeasons.value = false
}

function toggleAllSeasons() {
  allSeasons.value = !allSeasons.value
  if (allSeasons.value) {
    selectedSeasons.value = []
  }
}

// Competition selection (checklist)
function onCompetitionsChange(codes: string[]) {
  selectedCompetitions.value = codes
  allCompetitions.value = false
}

function toggleAllCompetitions() {
  allCompetitions.value = !allCompetitions.value
  if (allCompetitions.value) {
    selectedCompetitions.value = []
  }
}

// Reload competitions when season selection changes
watch([selectedSeasons, allSeasons], ([seasons, all]) => {
  loadCompetitions(seasons as string[], all as boolean)
}, { deep: true })

// When profile switches to >= 3, enforce that "all" cannot be selected
watch(() => form.niveau, (niveau) => {
  if (niveau >= 3) {
    if (allSeasons.value) {
      allSeasons.value = false
    }
    if (allCompetitions.value) {
      allCompetitions.value = false
      selectedCompetitions.value = []
    }
  }
})

// Event toggle
function toggleEvent(id: number) {
  const idx = selectedEvents.value.indexOf(id)
  if (idx >= 0) {
    selectedEvents.value.splice(idx, 1)
  } else {
    selectedEvents.value.push(id)
  }
}

// Forced password complexity (only checked when filled in)
const forcedPasswordTrimmed = computed(() => form.forcedPassword.trim())
const { rules: forcedPasswordRules, allRulesValid: forcedPasswordValid } = usePasswordRules(forcedPasswordTrimmed)

// Profile options
// Edit mode, read-only base profile, mandates only:
// - profiles 3-4 (never edit base profiles)
// - profile 2 on a user with an equal or higher privilege (niveau <= own)
const mandatesOnly = computed(() => {
  if (!isEditing.value || adminNiveau.value === 1) return false
  if (adminNiveau.value >= 3) return true
  return (props.user?.niveau ?? 0) <= adminNiveau.value
})

const profileOptions = computed(() => {
  const options = []
  for (let i = 1; i <= 10; i++) {
    // Profile 10 "Contrôle équipement" is assigned by profiles 1–2 only (PAGE_SCRUTINEERING.md § 2.2)
    if (isScrutineerProfile(i) && adminNiveau.value > 2) continue
    if (adminNiveau.value <= 1) {
      options.push({ value: i, label: t(`users.profiles.${i}`) })
    } else if (adminNiveau.value <= 2 && i >= 3) {
      options.push({ value: i, label: t(`users.profiles.${i}`) })
    } else if (adminNiveau.value === 3 && i >= 4) {
      options.push({ value: i, label: t(`users.profiles.${i}`) })
    } else if (adminNiveau.value === 4 && i >= 5) {
      options.push({ value: i, label: t(`users.profiles.${i}`) })
    }
  }
  return options
})

// Profile >= 3 cannot use "all seasons" or "all competitions"
const profileRestrictsAll = computed(() => form.niveau >= 3)

// Submit
async function handleSubmit() {
  formError.value = ''

  // Validation
  const creatingLicence = !isEditing.value && noLicence.value
  if (creatingLicence) {
    if (!newLicence.nom.trim() || !newLicence.prenom.trim()) {
      formError.value = t('users.modal.virtual_name_required')
      return
    }
  } else if (!form.code.trim()) {
    formError.value = t('users.modal.licence') + ' is required'
    return
  }
  if (!form.mail.trim()) {
    formError.value = t('users.modal.email') + ' is required'
    return
  }

  // Profile >= 3: at least one season required
  if (form.niveau >= 3 && (allSeasons.value || selectedSeasons.value.length === 0)) {
    formError.value = t('users.validation_season_required_profile')
    return
  }

  // Profile >= 3: at least one competition required
  if (form.niveau >= 3 && (allCompetitions.value || selectedCompetitions.value.length === 0)) {
    formError.value = t('users.validation_competition_required')
    return
  }

  // Profile 5 or 6: at least one gameday required
  if ((form.niveau === 5 || form.niveau === 6) && !form.filtreJournee.trim()) {
    formError.value = t('users.validation_gameday_required')
    return
  }

  // Profile 7: at least one club required
  if (form.niveau === 7 && selectedClubs.value.length === 0) {
    formError.value = t('users.validation_club_required')
    return
  }

  // Forced password: same minimum complexity as a user reset
  if (authStore.can('users.forcedPassword') && forcedPasswordTrimmed.value && !forcedPasswordValid.value) {
    formError.value = t('users.validation_forced_password_weak')
    return
  }

  submitting.value = true

  const payload = {
    code: form.code.trim(),
    identite: form.identite.trim(),
    ...(creatingLicence
      ? {
          createLicence: true,
          nom: newLicence.nom.trim(),
          prenom: newLicence.prenom.trim(),
          sexe: newLicence.sexe,
        }
      : {}),
    mail: form.mail.trim(),
    tel: form.tel.trim(),
    fonction: form.fonction.trim(),
    niveau: form.niveau,
    ...(authStore.can('users.forcedPassword') && form.forcedPassword.trim()
      ? { forcedPassword: form.forcedPassword }
      : {}),
    filtreSaison: buildFiltreSaison(),
    filtreCompetition: buildFiltreCompetition(),
    idEvenement: buildIdEvenement(),
    filtreJournee: form.filtreJournee.trim(),
    limitClubs: buildLimitClubs(),
    sendResetEmail: form.sendResetEmail,
    includeDocLink: form.includeDocLink,
    complementaryMessage: form.complementaryMessage,
  }

  try {
    if (isEditing.value) {
      await api.put(`/admin/users/${form.code}`, payload)
      toast.add({ title: t('users.success_updated'), color: 'success', duration: 3000 })
    } else {
      await api.post('/admin/users', payload)
      toast.add({ title: t('users.success_created'), color: 'success', duration: 3000 })
    }
    if (authStore.can('users.editorCapability') && editor.value !== editorBefore.value) {
      await cms.setEditor(form.code.trim(), editor.value)
    }
    emit('saved')
    emit('close')
  } catch (error: unknown) {
    const err = error as { status?: number; data?: { code?: string; message?: string } }
    if (err?.data?.code === 'CODE_EXISTS') {
      formError.value = t('users.error_code_exists')
    } else if (err?.data?.code === 'PROFILE_RESTRICTED') {
      formError.value = t('users.error_profile_restricted')
    } else if (err?.data?.message) {
      formError.value = err.data.message
    }
  } finally {
    submitting.value = false
  }
}

function canDeleteMandate(mandateNiveau: number): boolean {
  if (adminNiveau.value === 1) return true
  return mandateNiveau > adminNiveau.value
}

// Mandate CRUD
async function onMandateSaved(mandateData: MandateForm, mandateId?: number) {
  if (!props.user) return
  try {
    if (mandateId) {
      await api.put(`/admin/users/${props.user.code}/mandats/${mandateId}`, mandateData)
      toast.add({ title: t('users.mandates.success_updated'), color: 'success', duration: 3000 })
    } else {
      await api.post(`/admin/users/${props.user.code}/mandats`, mandateData)
      toast.add({ title: t('users.mandates.success_created'), color: 'success', duration: 3000 })
    }
    await loadMandates(props.user.code)
  } catch { /* useApi handles toast */ }
}

// Move a mandate restricted to past seasons onto the current (active) season
const currentSeason = computed(() => props.seasons.find(s => s.active)?.code ?? '')

function mandateSeasonCodes(mandate: Mandate): string[] {
  return mandate.filtreSaison.split('|').filter(v => v)
}

function canMoveMandateToCurrentSeason(mandate: Mandate): boolean {
  if (!currentSeason.value || !canDeleteMandate(mandate.niveau)) return false
  const codes = mandateSeasonCodes(mandate)
  return codes.length > 0 && codes.every(c => c < currentSeason.value)
}

async function moveMandateToCurrentSeason(mandate: Mandate) {
  if (!props.user || !currentSeason.value) return
  const message = t('users.modal.mandate_confirm_move_season', {
    from: mandateSeasonCodes(mandate).join(', '),
    season: currentSeason.value,
  })
  if (!confirm(message)) return
  try {
    await api.put(`/admin/users/${props.user.code}/mandats/${mandate.id}`, {
      libelle: mandate.libelle,
      niveau: mandate.niveau,
      filtreSaison: `|${currentSeason.value}|`,
      filtreCompetition: mandate.filtreCompetition,
      limitClubs: mandate.limitClubs,
      filtreJournee: mandate.filtreJournee,
      idEvenement: mandate.idEvenement,
    } satisfies MandateForm)
    toast.add({ title: t('users.mandates.success_updated'), color: 'success', duration: 3000 })
    await loadMandates(props.user.code)
  } catch { /* useApi handles toast */ }
}

async function deleteMandate(mandateId: number) {
  if (!props.user) return
  if (!confirm(t('users.modal.mandate_confirm_delete'))) return
  try {
    await api.del(`/admin/users/${props.user.code}/mandats/${mandateId}`)
    toast.add({ title: t('users.mandates.success_deleted'), color: 'success', duration: 3000 })
    await loadMandates(props.user.code)
  } catch { /* useApi handles toast */ }
}

// Close autocomplete dropdowns on outside click
function handleGlobalClick(e: MouseEvent) {
  if (licenceDropdownRef.value && !licenceDropdownRef.value.contains(e.target as Node)) {
    showLicenceDropdown.value = false
  }
  if (clubDropdownRef.value && !clubDropdownRef.value.contains(e.target as Node)) {
    showClubDropdown.value = false
  }
}

onMounted(() => {
  document.addEventListener('click', handleGlobalClick)
})
onBeforeUnmount(() => {
  document.removeEventListener('click', handleGlobalClick)
})
</script>

<template>
  <AdminModal
    :open="open"
    :title="isEditing ? t('users.modal.title_edit') : t('users.modal.title_create')"
    max-width="3xl"
    @close="emit('close')"
  >
    <div class="space-y-5">
      <!-- Mandates-only notice for profiles 3-4 in edit mode -->
      <div v-if="mandatesOnly" class="flex items-start gap-2 p-3 bg-amber-50 dark:bg-amber-950 border border-amber-200 dark:border-amber-900 rounded-lg text-sm text-amber-800 dark:text-amber-200">
        <UIcon name="i-heroicons-information-circle" class="w-4 h-4 shrink-0 mt-0.5" />
        {{ t('users.modal.mandates_only_notice') }}
      </div>

      <!-- No-licence toggle (create mode only) -->
      <div v-if="!isEditing" class="flex items-center justify-end">
        <label class="flex items-center gap-2 text-sm cursor-pointer text-header-900 dark:text-header-50">
          <input type="checkbox" :checked="noLicence" @change="toggleNoLicence">
          {{ t('users.modal.no_licence') }}
        </label>
      </div>

      <!-- Licence autocomplete (create mode, licence search) -->
      <div v-if="!isEditing && !noLicence" ref="licenceDropdownRef" class="relative">
        <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('users.modal.search_licence') }}</label>
        <div class="relative">
          <input
            ref="licenceInputRef"
            v-model="licenceQuery"
            type="text"
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
            :placeholder="t('users.modal.search_licence')"
          >
          <UIcon v-if="licenceLoading" name="i-heroicons-arrow-path" class="absolute right-3 top-2.5 w-4 h-4 animate-spin text-header-600 dark:text-header-300" />
        </div>
        <div v-if="showLicenceDropdown" class="absolute z-30 mt-1 w-full bg-white dark:bg-header-900 border border-header-200 dark:border-header-700 rounded-lg shadow-lg max-h-48 overflow-y-auto">
          <button
            v-for="athlete in licenceResults"
            :key="athlete.matric"
            class="w-full px-3 py-2 text-left text-sm text-header-900 dark:text-header-50 hover:bg-primary-50 dark:hover:bg-primary-950"
            @click="selectLicence(athlete)"
          >
            {{ athlete.label }}
          </button>
        </div>
      </div>

      <!-- Virtual user: name / firstname / sexe (create mode, no licence) -->
      <div v-if="!isEditing && noLicence" class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
            {{ t('users.modal.virtual_lastname') }} <span class="text-danger-600 dark:text-danger-300">*</span>
          </label>
          <input
            v-model="newLicence.nom"
            type="text"
            maxlength="30"
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
          >
        </div>
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
            {{ t('users.modal.virtual_firstname') }} <span class="text-danger-600 dark:text-danger-300">*</span>
          </label>
          <input
            v-model="newLicence.prenom"
            type="text"
            maxlength="30"
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
          >
        </div>
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('users.modal.virtual_sexe') }}</label>
          <select
            v-model="newLicence.sexe"
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg text-sm bg-white dark:bg-header-900 text-header-900 dark:text-header-50 focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
          >
            <option value="M">M</option>
            <option value="F">F</option>
          </select>
        </div>
      </div>

      <!-- Licence + Identity row (hidden when creating a virtual user) -->
      <div v-if="!(!isEditing && noLicence)" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
            {{ t('users.modal.licence') }} <span v-if="!mandatesOnly" class="text-danger-600 dark:text-danger-300">*</span>
          </label>
          <input
            v-model="form.code"
            type="text"
            maxlength="8"
            readonly
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg text-sm bg-header-200 dark:bg-header-700"
          >
        </div>
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
            {{ t('users.modal.identity') }}
          </label>
          <input
            v-model="form.identite"
            type="text"
            maxlength="80"
            readonly
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg text-sm bg-header-200 dark:bg-header-700"
          >
        </div>
      </div>

      <!-- Fields hidden in mandates-only mode -->
      <template v-if="!mandatesOnly">
        <!-- Email -->
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
            {{ t('users.modal.email') }} <span class="text-danger-600 dark:text-danger-300">*</span>
          </label>
          <input
            ref="emailInputRef"
            v-model="form.mail"
            type="email"
            maxlength="100"
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
          >
        </div>

        <!-- Phone + Function -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('users.modal.phone') }}</label>
            <input
              v-model="form.tel"
              type="text"
              maxlength="15"
              class="w-full px-3 py-2 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
            >
          </div>
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('users.modal.function') }}</label>
            <input
              v-model="form.fonction"
              type="text"
              maxlength="100"
              class="w-full px-3 py-2 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
            >
          </div>
        </div>

        <!-- Profile + editor capability (left), forced password for super admin (right) -->
        <div :class="authStore.can('users.forcedPassword') ? 'grid grid-cols-1 sm:grid-cols-2 gap-4' : ''">
          <div class="space-y-3">
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
                {{ t('users.modal.profile') }} <span class="text-danger-600 dark:text-danger-300">*</span>
              </label>
              <select
                v-model="form.niveau"
                class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg text-sm bg-white dark:bg-header-900 text-header-900 dark:text-header-50 focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
              >
                <option v-for="opt in profileOptions" :key="opt.value" :value="opt.value">
                  {{ opt.label }}
                </option>
              </select>
            </div>

            <!-- Editor capability of the public site (profiles 1–2 only, ADM-CMS-05) -->
            <div v-if="authStore.can('users.editorCapability')">
              <UCheckbox v-model="editor" :label="t('users.modal.editor')" :description="t('users.modal.editor_help')" data-testid="editor-capability" />
            </div>
          </div>

          <!-- Forced password (profile 1 only) -->
          <div v-if="authStore.can('users.forcedPassword')">
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('users.modal.forced_password') }}</label>
            <input
              v-model="form.forcedPassword"
              type="text"
              autocomplete="new-password"
              maxlength="100"
              :placeholder="t('users.modal.forced_password_placeholder')"
              class="w-full px-3 py-2 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
            >
            <div v-if="forcedPasswordTrimmed" class="mt-1.5 grid grid-cols-2 gap-x-3 gap-y-0.5 text-sm">
              <div v-for="rule in forcedPasswordRules" :key="rule.key" class="flex items-center gap-1.5">
                <UIcon
                  :name="rule.valid ? 'i-heroicons-check-circle' : 'i-heroicons-x-circle'"
                  :class="rule.valid ? 'text-success-700 dark:text-success-300' : 'text-header-600 dark:text-header-300'"
                  class="w-4 h-4 shrink-0"
                />
                <span :class="rule.valid ? 'text-success-700 dark:text-success-300' : 'text-header-600 dark:text-header-300'">{{ rule.label }}</span>
              </div>
            </div>
          </div>
        </div>

        <!-- Access Filters section -->
        <div class="border-t pt-4">
          <h3 class="text-sm font-semibold text-header-900 dark:text-header-50 mb-3">{{ t('users.modal.filters_title') }}</h3>

          <!-- Gauche : saisons, clubs, journées ; droite : compétitions (liste agrandie) -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
            <div class="space-y-4">
            <!-- Seasons -->
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('users.modal.filter_seasons') }}</label>
              <div class="border border-header-300 dark:border-header-700 rounded-lg max-h-36 overflow-y-auto p-2 bg-white dark:bg-header-900">
                <label
                  class="flex items-center gap-2 text-sm mb-1 text-header-900 dark:text-header-50"
                  :class="profileRestrictsAll ? 'opacity-40 cursor-not-allowed' : 'cursor-pointer'"
                >
                  <input
                    type="checkbox"
                    :checked="allSeasons"
                    :disabled="profileRestrictsAll"
                    @change="toggleAllSeasons"
                  >
                  <span class="font-medium">{{ t('users.modal.filter_seasons_all') }}</span>
                </label>
                <label
                  v-for="s in seasons"
                  :key="s.code"
                  class="flex items-center gap-2 text-sm mb-1 cursor-pointer text-header-900 dark:text-header-50"
                >
                  <input
                    type="checkbox"
                    :checked="selectedSeasons.includes(s.code)"
                    :disabled="allSeasons"
                    @change="toggleSeason(s.code)"
                  >
                  {{ s.code }}{{ s.active ? ' ★' : '' }}
                </label>
              </div>
            </div>

            <!-- Clubs autocomplete -->
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('users.modal.filter_clubs') }}</label>
              <div ref="clubDropdownRef" class="relative">
                <input
                  v-model="clubQuery"
                  type="text"
                  class="w-full px-3 py-2 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                  :placeholder="t('users.modal.filter_clubs_placeholder')"
                >
                <UIcon v-if="clubLoading" name="i-heroicons-arrow-path" class="absolute right-3 top-2.5 w-4 h-4 animate-spin text-header-600 dark:text-header-300" />
                <div v-if="showClubDropdown" class="absolute z-30 mt-1 w-full bg-white dark:bg-header-900 border border-header-200 dark:border-header-700 rounded-lg shadow-lg max-h-36 overflow-y-auto">
                  <button
                    v-for="club in clubResults"
                    :key="club.code"
                    class="w-full px-3 py-2 text-left text-sm text-header-900 dark:text-header-50 hover:bg-primary-50 dark:hover:bg-primary-950"
                    @click="selectClub(club)"
                  >
                    {{ club.code }} - {{ club.libelle }}
                  </button>
                </div>
              </div>
              <!-- Selected club tags -->
              <div v-if="selectedClubs.length > 0" class="flex flex-wrap gap-1.5 mt-2">
                <span
                  v-for="club in selectedClubs"
                  :key="club.code"
                  class="inline-flex items-center gap-1 px-2 py-0.5 bg-primary-100 dark:bg-primary-900 text-primary-800 dark:text-primary-200 text-sm rounded-full"
                >
                  {{ club.code }} - {{ club.libelle }}
                  <button class="text-primary-600 dark:text-primary-300 hover:text-primary-800" @click="removeClub(club.code)">×</button>
                </span>
              </div>
            </div>

            <!-- Journées -->
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('users.modal.filter_gamedays') }}</label>
              <input
                v-model="form.filtreJournee"
                type="text"
                class="w-full px-3 py-2 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                :placeholder="t('users.modal.filter_gamedays_placeholder')"
              >
            </div>
            </div>

            <!-- Competitions -->
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('users.modal.filter_competitions') }}</label>
              <div class="border border-header-300 dark:border-header-700 rounded-lg p-2 bg-white dark:bg-header-900">
                <label
                  class="flex items-center gap-2 text-sm mb-2 text-header-900 dark:text-header-50"
                  :class="profileRestrictsAll ? 'opacity-40 cursor-not-allowed' : 'cursor-pointer'"
                >
                  <input
                    type="checkbox"
                    :checked="allCompetitions"
                    :disabled="profileRestrictsAll"
                    @change="toggleAllCompetitions"
                  >
                  <span class="font-medium">{{ t('users.modal.filter_competitions_all') }}</span>
                </label>
                <AdminCompetitionChecklist
                  :model-value="selectedCompetitions"
                  :competitions="competitions"
                  :disabled="allCompetitions"
                  show-selected-filter
                  list-class="max-h-96"
                  @update:model-value="onCompetitionsChange"
                />
              </div>
            </div>
          </div>

          <!-- Events (profile <= 2 only) -->
          <div v-if="authStore.can('users.events') && events.length > 0" class="mb-4">
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('users.modal.filter_events') }}</label>
            <div class="border border-header-300 dark:border-header-700 rounded-lg max-h-36 overflow-y-auto p-2 bg-white dark:bg-header-900">
              <label
                v-for="evt in events"
                :key="evt.id"
                class="flex items-center gap-2 text-sm mb-0.5 cursor-pointer text-header-900 dark:text-header-50"
              >
                <input
                  type="checkbox"
                  :checked="selectedEvents.includes(evt.id)"
                  @change="toggleEvent(evt.id)"
                >
                {{ evt.id }} - {{ evt.libelle }}
              </label>
            </div>
          </div>
        </div>
      </template>

      <!-- Mandates section (profile <= 4 and edit mode only) -->
      <div v-if="authStore.can('users.mandates') && isEditing" class="border-t pt-4">
        <h3 class="text-sm font-semibold text-header-900 dark:text-header-50 mb-3">{{ t('users.modal.mandates_title') }}</h3>

        <div v-if="mandatesLoading" class="flex justify-center py-4">
          <UIcon name="i-heroicons-arrow-path" class="w-5 h-5 animate-spin text-header-600 dark:text-header-300" />
        </div>

        <template v-else>
          <!-- Base profile (read-only reminder) -->
          <div
            v-if="baseProfile"
            class="flex items-center gap-2 p-2 mb-2 border border-header-200 dark:border-header-700 rounded-lg text-sm"
          >
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-header-200 dark:bg-header-700 text-header-900 dark:text-header-50 text-sm font-medium shrink-0">
              <UIcon name="i-heroicons-user" class="w-3 h-3" />
              {{ t('users.modal.base_profile') }}
            </span>
            <template v-for="sc in [scopeParts(baseProfile.niveau, baseProfile.fonction || t(`users.profiles.${baseProfile.niveau}`), baseProfile.filtreSaison, baseProfile.filtreCompetition)]" :key="sc.label">
              <span class="text-header-900 dark:text-header-50">{{ sc.label }}</span>
              <span class="inline-block ml-1.5 px-1.5 py-0.5 rounded bg-primary-100 dark:bg-primary-900 text-primary-700 dark:text-primary-200 text-sm font-medium">{{ sc.seasons }}</span>
              <span v-if="sc.competitions" class="ml-1.5 text-header-600 dark:text-header-300 text-sm">{{ sc.competitions }}</span>
            </template>
            <span v-if="baseProfile.limitClubs" class="text-orange-700 dark:text-orange-300 text-sm" :title="t('users.modal.filter_clubs')">
              {{ t('users.modal.filter_clubs') }}: {{ baseProfile.limitClubs }}
            </span>
            <span v-if="baseProfile.filtreJournee" class="text-orange-700 dark:text-orange-300 text-sm" :title="t('users.modal.filter_gamedays')">
              {{ t('users.modal.filter_gamedays') }}: {{ baseProfile.filtreJournee }}
            </span>
          </div>

          <div v-if="mandates.length === 0" class="text-sm text-header-600 dark:text-header-300 mb-3">
            {{ t('users.modal.mandates_empty') }}
          </div>

          <!-- Existing mandates list -->
          <div v-else class="space-y-2 mb-3">
            <div
              v-for="mandate in mandates"
              :key="mandate.id"
              class="flex items-center justify-between p-2 bg-header-50 dark:bg-header-900 rounded-lg text-sm"
            >
              <div>
                <template v-for="sc in [scopeParts(mandate.niveau, mandate.libelle, mandate.filtreSaison, mandate.filtreCompetition)]" :key="sc.label">
                  <span class="text-header-900 dark:text-header-50">{{ sc.label }}</span>
                  <span class="inline-block ml-1.5 px-1.5 py-0.5 rounded bg-primary-100 dark:bg-primary-900 text-primary-700 dark:text-primary-200 text-sm font-medium">{{ sc.seasons }}</span>
                  <span v-if="sc.competitions" class="ml-1.5 text-header-600 dark:text-header-300 text-sm">{{ sc.competitions }}</span>
                </template>
                <span v-if="mandate.limitClubs" class="text-orange-700 dark:text-orange-300 ml-2 text-sm" :title="t('users.modal.filter_clubs')">
                  {{ t('users.modal.filter_clubs') }}: {{ mandate.limitClubs }}
                </span>
                <span v-if="mandate.filtreJournee" class="text-orange-700 dark:text-orange-300 ml-2 text-sm" :title="t('users.modal.filter_gamedays')">
                  {{ t('users.modal.filter_gamedays') }}: {{ mandate.filtreJournee }}
                </span>
                <span v-if="mandate.idEvenement" class="text-orange-700 dark:text-orange-300 ml-2 text-sm" :title="t('users.modal.filter_events')">
                  {{ t('users.modal.filter_events') }}: {{ mandate.idEvenement.split('|').filter(v => v).join(', ') }}
                </span>
              </div>
              <div class="flex items-center gap-1 shrink-0">
                <button
                  v-if="canMoveMandateToCurrentSeason(mandate)"
                  class="inline-flex items-center gap-1 px-2 py-1 text-sm font-semibold text-white bg-primary-600 dark:bg-primary-500 rounded-md shadow-sm cursor-pointer hover:bg-primary-700 dark:hover:bg-primary-400 transition-colors"
                  :title="t('users.modal.mandate_move_to_season', { season: currentSeason })"
                  @click="moveMandateToCurrentSeason(mandate)"
                >
                  <UIcon name="i-heroicons-arrow-right-circle" class="w-4 h-4" />
                  {{ currentSeason }}
                </button>
                <button
                  v-if="canDeleteMandate(mandate.niveau)"
                  class="p-2 text-danger-600 dark:text-danger-300 hover:text-danger-700 dark:hover:text-danger-300"
                  @click="deleteMandate(mandate.id)"
                >
                  <UIcon name="i-heroicons-trash" class="w-5 h-5" />
                </button>
              </div>
            </div>
          </div>
        </template>

        <!-- Add mandate form -->
        <AdminUserMandateForm
          :seasons="seasons"
          :events="events"
          :profile-options="profileOptions"
          :admin-niveau="adminNiveau"
          @save="onMandateSaved"
        />
      </div>

      <!-- Email section -->
      <div class="border-t pt-4">
        <h3 class="text-sm font-semibold text-header-900 dark:text-header-50 mb-3">{{ t('users.modal.email_section') }}</h3>
        <div class="space-y-2">
          <label class="flex items-center gap-2 text-sm cursor-pointer text-header-900 dark:text-header-50">
            <input v-model="form.sendResetEmail" type="checkbox">
            {{ t('users.modal.send_reset_email') }}
          </label>
          <label class="flex items-center gap-2 text-sm cursor-pointer text-header-900 dark:text-header-50">
            <input v-model="form.includeDocLink" type="checkbox">
            {{ t('users.modal.include_doc_link') }}
          </label>
          <div>
            <div class="flex items-center justify-between mb-1">
              <label class="text-sm font-medium text-header-900 dark:text-header-50">{{ t('users.modal.complementary_message') }}</label>
              <button
                class="text-sm text-primary-600 dark:text-primary-300 hover:text-primary-800"
                @click="form.complementaryMessage = standardMessage"
              >
                {{ t('users.modal.standard_message') }}
              </button>
            </div>
            <textarea
              v-model="form.complementaryMessage"
              rows="3"
              maxlength="2000"
              class="w-full px-3 py-2 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
            />
          </div>
        </div>
      </div>

      <!-- Error banner (just above the Save button) -->
      <div v-if="formError" class="p-3 bg-danger-50 dark:bg-danger-950 border border-danger-200 dark:border-danger-800 rounded-lg text-sm text-danger-700 dark:text-danger-300">
        {{ formError }}
      </div>
    </div>

    <template #footer>
      <button
        class="px-4 py-2 text-sm text-header-900 dark:text-header-50 bg-header-200 dark:bg-header-700 rounded-lg hover:bg-header-200 dark:hover:bg-header-700"
        @click="emit('close')"
      >
        {{ mandatesOnly ? t('common.close') : t('users.modal.cancel') }}
      </button>
      <button
        v-if="!mandatesOnly"
        class="px-4 py-2 text-sm text-white bg-primary-600 rounded-lg hover:bg-primary-700 disabled:opacity-50 flex items-center gap-2"
        :disabled="submitting"
        @click="handleSubmit"
      >
        <UIcon v-if="submitting" name="i-heroicons-arrow-path" class="w-4 h-4 animate-spin" />
        {{ t('users.modal.save') }}
      </button>
    </template>
  </AdminModal>
</template>
