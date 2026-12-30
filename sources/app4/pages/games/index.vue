<script setup lang="ts">
import { continuationOf, DEFAULT_GAME_INTERVAL_MINUTES } from '~/utils/gameFormDefaults'
import { gameDisplayStatus, periodLabel, type GameDisplayStatus } from '~/utils/gameStatus'
import { DEFAULT_PITCH_MIN_INTERVAL, pitchConflictIds } from '~/utils/pitchGrid'
import type { Game, GamesListResponse, GameFormData, GameJournee, GameTeam } from '~/types/games'

definePageMeta({
  layout: 'admin',
  middleware: 'auth',
})

const { t, locale } = useI18n()
const pdf = usePdf()
const route = useRoute()
const api = useApi()
const toast = useToast()
const workContext = useWorkContextStore()
const authStore = useAuthStore()
const { bracketLabels, bracketRawCodes } = useBracketDisplay()
// normalizeBracketCoding is auto-imported from useBracketDisplay.ts (Nuxt composables)

// ─── LocalStorage filter persistence ───
const FILTERS_STORAGE_KEY = 'app4_games_filters'

interface SavedFilters {
  contextKey: string
  selectedTour: string
  selectedJournee: string
  selectedDate: string
  selectedTerrain: string
  selectedSort: string
  unlockedOnly: boolean
  showShotclock: boolean
  showReferees: boolean
  pitchView: boolean
}

function loadSavedFilters(): Partial<SavedFilters> {
  try {
    const raw = localStorage.getItem(FILTERS_STORAGE_KEY)
    if (raw) return JSON.parse(raw)
  } catch { /* ignore */ }
  return {}
}

function saveFilters() {
  try {
    const data: SavedFilters = {
      contextKey: workContext.pageCompetitionCodeAll + '|' + workContext.pageEventGroupSelection,
      selectedTour: selectedTour.value,
      selectedJournee: selectedJournee.value,
      selectedDate: selectedDate.value,
      selectedTerrain: selectedTerrain.value,
      selectedSort: selectedSort.value,
      unlockedOnly: unlockedOnly.value,
      showShotclock: showShotclock.value,
      showReferees: showReferees.value,
      pitchView: pitchView.value,
    }
    localStorage.setItem(FILTERS_STORAGE_KEY, JSON.stringify(data))
  } catch { /* ignore */ }
}

// ─── State ───
const loading = ref(false)
const games = ref<Game[]>([])
const total = ref(0)
const page = ref(1)
const totalPages = ref(0)

const hasContextFilter = computed(() => !!(workContext.pageCompetitionCodeAll || workContext.pageEventGroupSelection))
const limit = ref(hasContextFilter.value ? 0 : 50)
const phaseLibelle = ref(false)
const availableDates = ref<string[]>([])

// Filters (restored from localStorage)
const saved = loadSavedFilters()
const searchQuery = ref('')
const selectedTour = ref(saved.selectedTour ?? '')
const selectedJournee = ref(saved.selectedJournee ?? '*')
const selectedDate = ref(saved.selectedDate ?? '')
const selectedTerrain = ref(saved.selectedTerrain ?? '')
const selectedSort = ref(saved.selectedSort ?? 'date_time_terrain')
const unlockedOnly = ref(saved.unlockedOnly ?? false)
const showShotclock = ref(saved.showShotclock ?? false)
const showReferees = ref(saved.showReferees ?? true)
// « Pitches » view (§ 2.7): time × pitch grid instead of the table, same filters.
const pitchView = ref(saved.pitchView ?? false)

// Filter data
const journees = ref<GameJournee[]>([])

// Selection
const selectedIds = ref<number[]>([])

// Modals
const formModalOpen = ref(false)
const deleteConfirmOpen = ref(false)
const bulkDeleteConfirmOpen = ref(false)
const bulkPublishConfirmOpen = ref(false)
const bulkLockConfirmOpen = ref(false)
const bulkLockPublishConfirmOpen = ref(false)
const statusConfirmOpen = ref(false)
const bulkChangeJourneeOpen = ref(false)
const bulkRenumberOpen = ref(false)
const bulkChangeDateOpen = ref(false)
const bulkIncrementTimeOpen = ref(false)
const bulkChangeGroupOpen = ref(false)
const bulkAutoAssignConfirmOpen = ref(false)
const bulkCancelAssignConfirmOpen = ref(false)
const bulkDuplicateConfirmOpen = ref(false)

// Bulk action form data
const bulkJourneeId = ref<number | null>(null)
const bulkJourneeOptions = ref<GameJournee[]>([])
const bulkRenumberFrom = ref(1)
const bulkNewDate = ref('')
const bulkStartTime = ref('10:00')
const bulkInterval = ref(40)
const bulkOldGroup = ref('')
const bulkNewGroup = ref('')

// Form
const editingGame = ref<Game | null>(null)
const formData = ref<GameFormData>(getDefaultFormData())
const formError = ref('')
const formSaving = ref(false)
const formTeams = ref<GameTeam[]>([])
// Shotclock operator is nominative-only (a name, never a team). The autocomplete needs a
// matric binding, but Timeshoot carries none — this throwaway ref satisfies the contract.
const formShotclockMatric = ref(0)

// Inline editing
const editingCell = ref<{ id: number; field: string } | null>(null)
const editingValue = ref('')
const editingOriginalValue = ref('')

// For team inline: teams loaded per journee
const inlineTeams = ref<GameTeam[]>([])

// Status toggle pending
const statusGame = ref<Game | null>(null)

// Bulk actions dropdown
const bulkActionsOpen = ref(false)
const bulkActionsRef = ref<HTMLDivElement | null>(null)

// Documents dropdown
const documentsOpen = ref(false)
const documentsRef = ref<HTMLDivElement | null>(null)

// Display dropdown ("Affichage"): groups the row filter (unlocked only) and the optional
// volunteer-post columns (referees, shotclock, …). New posts (secretary, timer, line 1/2…)
// are added by declaring a ref above + an entry in `postColumns` + the column markup —
// the dropdown, the active counter and the table colspan all derive from `postColumns`.
const displayOpen = ref(false)
const displayRef = ref<HTMLDivElement | null>(null)

// Conflict detection toolbar
const conflictBarOpen = ref(false)
const teamSearchOpen = ref(false)
const teamSearchRef = ref<HTMLDivElement | null>(null)
const selectedTeam = ref('')
const teamSearchInput = ref('')
const restMinutes = ref(60)
// Minimum gap (minutes) between two consecutive games on the SAME pitch. Below this, the pitch
// is considered double-booked (a same-timeslot clash is just the gap = 0 case).
const terrainMinInterval = ref(DEFAULT_PITCH_MIN_INTERVAL)

// ─── Legacy base URL ───
const legacyBase = computed(() => useRuntimeConfig().public.legacyBaseUrl || 'https://kpi.localhost')

// ─── Permissions ───
const canEdit = computed(() => authStore.can('games.edit'))
const canEditScores = computed(() => authStore.can('games.score'))
const canEditStatut = computed(() => authStore.can('games.score'))
// Scoring console (new in-app match console): profiles 1 to 6 and 9 (Table de marque).
// See DOC/specs/PAGE_SCORING.md §6.3.
const canScoring = computed(() => canEditScores.value)
const canLock = computed(() => authStore.can('games.lock'))
const canSelect = computed(() => authStore.can('games.select'))
const showPublicationColumn = computed(() => authStore.can('games.publicationColumns'))
const showPrintedColumn = computed(() => authStore.can('games.publicationColumns'))
// ─── Default form data ───
function getDefaultFormData(): GameFormData {
  return {
    idJournee: null,
    dateMatch: '',
    heureMatch: '',
    numeroOrdre: null,
    terrain: '',
    type: 'C',
    intervalle: DEFAULT_GAME_INTERVAL_MINUTES,
    libelle: '',
    idEquipeA: null,
    idEquipeB: null,
    coeffA: 1,
    coeffB: 1,
    arbitrePrincipal: '',
    matricArbitrePrincipal: 0,
    arbitreSecondaire: '',
    matricArbitreSecondaire: 0,
    timeshoot: '',
  }
}

// ─── Team search: extract team name from referee string ───
// Nominative format: "NOM Prenom (ClubCode) ARB-N1" → extracts "ClubCode"
// Team-only format: "RKV I" (no parentheses, matric=0) → returns the whole string trimmed
const extractRefereeTeam = (text: string | null, matric?: number | null): string => {
  if (!text) return ''
  const m = text.match(/\(([^)]+)\)/)
  if (m) return m[1]
  // Free text with no parentheses: only treat as team code when non-nominative (matric absent or 0)
  if (matric === undefined || matric === null || matric === 0) return text.trim()
  return ''
}

// ─── Referee entity identity ───
// A referee is a scheduling entity in its own right (distinct from the teams it may belong to).
// Two designation formats coexist:
//   • Nominative (matric ≠ 0): "NOM Prénom (Club) Niveau" → entity keyed by matricule, the person.
//   • Team-only (matric = 0): "RKV I" → entity keyed by the normalised team name.
// Returns null when the slot carries no usable referee designation.
interface RefereeRef {
  code: string   // "REF:<matric>" for nominative, "REFTEAM:<normalised name>" for team-only
  label: string  // display label: name only for nominative referees, full string for team-only
}

const normRefereeName = (text: string): string => text.trim().toLowerCase().replace(/\s+/g, ' ')

// For nominative referees, the display label is the person's name only.
// The designation string is "NOM Prénom (Club) Niveau"; the club in parentheses identifies the
// team in charge of the scoring table / line judges, NOT the referee — a single person may
// referee with several different teams (pool referees). Everything from the first "(" onward
// (club + trailing level) is dropped.
const refereePersonLabel = (text: string): string => {
  const i = text.indexOf('(')
  return (i >= 0 ? text.slice(0, i) : text).trim() || text.trim()
}

const refereeRef = (text: string | null, matric: number | null | undefined): RefereeRef | null => {
  const raw = (text ?? '').trim()
  if (matric && matric !== 0) return { code: `REF:${matric}`, label: refereePersonLabel(raw) || `#${matric}` }
  if (raw) return { code: `REFTEAM:${normRefereeName(raw)}`, label: raw }
  return null
}

// ─── Team/placeholder/referee entity list from loaded games ───
// Real teams: identified by equipe name. Placeholders: identified by raw bracket code (e.g. "1A", "V2").
// Referees: identified by matricule (nominative) or normalised name (team-only).
// selectedTeam holds the entity `code` of whichever kind is selected.

type EntityKind = 'team' | 'placeholder' | 'referee'

interface TeamEntity {
  code: string            // unique key (see kinds above)
  label: string           // display label (translated for placeholders)
  kind: EntityKind
  isPlaceholder: boolean  // kept for template back-compat; true ⇔ kind === 'placeholder'
  isReferee?: boolean     // true ⇔ kind === 'referee'
  refereeNominative?: boolean // true ⇔ nominative referee (REF:<matric>), false ⇔ team-only (REFTEAM:)
  refereeCount?: number   // number of scheduled refereeing slots (referee entities only)
}

const availableTeams = computed((): TeamEntity[] => {
  const realTeams = new Map<string, TeamEntity>()
  const placeholders = new Map<string, TeamEntity>()
  const referees = new Map<string, TeamEntity>()

  const addReferee = (ref: RefereeRef | null) => {
    if (!ref) return
    const existing = referees.get(ref.code)
    if (existing) {
      existing.refereeCount = (existing.refereeCount ?? 0) + 1
    } else {
      referees.set(ref.code, { code: ref.code, label: ref.label, kind: 'referee', isPlaceholder: false, isReferee: true, refereeNominative: ref.code.startsWith('REF:'), refereeCount: 1 })
    }
  }

  for (const g of games.value) {
    // Real teams
    if (g.equipeA) realTeams.set(g.equipeA, { code: g.equipeA, label: g.equipeA, kind: 'team', isPlaceholder: false })
    if (g.equipeB) realTeams.set(g.equipeB, { code: g.equipeB, label: g.equipeB, kind: 'team', isPlaceholder: false })

    // Referee-derived entities are only factored into the scheduling check when the
    // referee columns are shown (showReferees). When hidden, referees are ignored entirely:
    // no referee clubs, no referee entities, no referee placeholders.
    if (showReferees.value) {
      // Referee clubs from identified referees (e.g. "Nom (ClubCode)" or free-text team name)
      // Kept so "this club plays AND referees at the same slot" conflicts still surface.
      const arbPrincipalTeam = extractRefereeTeam(g.arbitrePrincipal, g.matricArbitrePrincipal)
      if (arbPrincipalTeam) realTeams.set(arbPrincipalTeam, { code: arbPrincipalTeam, label: arbPrincipalTeam, kind: 'team', isPlaceholder: false })
      const arbSecondaireTeam = extractRefereeTeam(g.arbitreSecondaire, g.matricArbitreSecondaire)
      if (arbSecondaireTeam) realTeams.set(arbSecondaireTeam, { code: arbSecondaireTeam, label: arbSecondaireTeam, kind: 'team', isPlaceholder: false })

      // Referee entities (person or designated team) + per-referee assignment count
      addReferee(refereeRef(g.arbitrePrincipal, g.matricArbitrePrincipal))
      addReferee(refereeRef(g.arbitreSecondaire, g.matricArbitreSecondaire))
    }

    // Placeholders from bracket notation (only for unassigned slots)
    const raw = bracketRawCodes(g.libelle)
    const labels = bracketLabels(g.libelle)
    if (!g.equipeA && raw.teamA && labels.teamA)
      placeholders.set(raw.teamA, { code: raw.teamA, label: labels.teamA, kind: 'placeholder', isPlaceholder: true })
    if (!g.equipeB && raw.teamB && labels.teamB)
      placeholders.set(raw.teamB, { code: raw.teamB, label: labels.teamB, kind: 'placeholder', isPlaceholder: true })
    if (showReferees.value && !g.arbitrePrincipal && raw.refereePrincipal && labels.refereePrincipal)
      placeholders.set(raw.refereePrincipal, { code: raw.refereePrincipal, label: labels.refereePrincipal, kind: 'placeholder', isPlaceholder: true })
    if (showReferees.value && !g.arbitreSecondaire && raw.refereeSecondaire && labels.refereeSecondaire)
      placeholders.set(raw.refereeSecondaire, { code: raw.refereeSecondaire, label: labels.refereeSecondaire, kind: 'placeholder', isPlaceholder: true })
  }

  // Shotclock assignments count towards the referee's total when the column is active.
  // The shotclock operator (g.timeshoot) carries no matricule, so it can only be linked to a
  // nominative referee (REF:<matric>) by person-name. Done as a second pass so every nominative
  // referee is already registered before its shotclock slots are matched.
  if (showShotclock.value) {
    const refByName = new Map<string, TeamEntity>()
    for (const e of referees.values())
      if (e.refereeNominative) refByName.set(normRefereeName(e.label), e)
    for (const g of games.value) {
      if (!g.timeshoot) continue
      const entity = refByName.get(normRefereeName(refereePersonLabel(g.timeshoot)))
      if (entity) entity.refereeCount = (entity.refereeCount ?? 0) + 1
    }
  }

  const sortedReal = [...realTeams.values()].sort((a, b) => a.label.localeCompare(b.label))
  const sortedReferees = [...referees.values()].sort((a, b) => a.label.localeCompare(b.label))
  const sortedPlaceholders = [...placeholders.values()].sort((a, b) => a.label.localeCompare(b.label))
  return [...sortedReal, ...sortedReferees, ...sortedPlaceholders]
})

const filteredTeamOptions = computed(() => {
  const q = teamSearchInput.value.trim().toLowerCase()
  if (!q) return availableTeams.value
  return availableTeams.value.filter(e => e.label.toLowerCase().includes(q) || e.code.toLowerCase().includes(q))
})

// ─── Prev/next team navigation (cycles through all entities) ───
const selectedTeamIndex = computed(() => availableTeams.value.findIndex(e => e.code === selectedTeam.value))

const selectPrevTeam = () => {
  const teams = availableTeams.value
  if (!teams.length) return
  const idx = selectedTeamIndex.value
  selectedTeam.value = (idx <= 0 ? teams[teams.length - 1] : teams[idx - 1]).code
  teamSearchInput.value = ''
}

const selectNextTeam = () => {
  const teams = availableTeams.value
  if (!teams.length) return
  const idx = selectedTeamIndex.value
  selectedTeam.value = (idx < 0 || idx === teams.length - 1 ? teams[0] : teams[idx + 1]).code
  teamSearchInput.value = ''
}

// ─── Current selected entity (for label display) ───
const selectedTeamEntity = computed(() => availableTeams.value.find(e => e.code === selectedTeam.value) ?? null)

// ─── Normalised person-name for each nominative referee matricule ───
// The shotclock operator (g.timeshoot) is a nominative name with no matricule, so the only
// way to link it to a nominative referee is by name. We resolve each REF:<matric> to its
// normalised person-name (taken from the referee designation: name before the first "(").
const refereeNameByMatric = computed((): Map<number, string> => {
  const byMatric = new Map<number, string>()
  for (const g of games.value) {
    if (g.matricArbitrePrincipal && g.arbitrePrincipal)
      byMatric.set(g.matricArbitrePrincipal, normRefereeName(refereePersonLabel(g.arbitrePrincipal)))
    if (g.matricArbitreSecondaire && g.arbitreSecondaire)
      byMatric.set(g.matricArbitreSecondaire, normRefereeName(refereePersonLabel(g.arbitreSecondaire)))
  }
  return byMatric
})

// ─── Check if a game involves the selected entity (real team, placeholder or referee) ───
const gameInvolvesTeam = (g: Game, code: string): boolean => {
  if (!code) return true
  // Referee entity: match by matricule (nominative) or normalised name (team-only)
  if (code.startsWith('REF:')) {
    const m = Number(code.slice(4))
    if (g.matricArbitrePrincipal === m || g.matricArbitreSecondaire === m) return true
    // A nominative referee running the shotclock at the same slot is a real conflict:
    // match the shotclock operator's name against the referee's person-name.
    const name = refereeNameByMatric.value.get(m)
    return !!name && !!g.timeshoot && normRefereeName(refereePersonLabel(g.timeshoot)) === name
  }
  if (code.startsWith('REFTEAM:')) {
    const n = code.slice(8)
    return (g.matricArbitrePrincipal === 0 && normRefereeName(g.arbitrePrincipal ?? '') === n)
      || (g.matricArbitreSecondaire === 0 && normRefereeName(g.arbitreSecondaire ?? '') === n)
  }
  // Real team match
  if (g.equipeA === code || g.equipeB === code) return true
  // Referee-based involvement only counts when referee columns are shown.
  if (showReferees.value) {
    if (extractRefereeTeam(g.arbitrePrincipal, g.matricArbitrePrincipal) === code) return true
    if (extractRefereeTeam(g.arbitreSecondaire, g.matricArbitreSecondaire) === code) return true
  }
  // Placeholder match: compare raw bracket codes
  const raw = bracketRawCodes(g.libelle)
  if (!g.equipeA && raw.teamA === code) return true
  if (!g.equipeB && raw.teamB === code) return true
  if (showReferees.value && !g.arbitrePrincipal && raw.refereePrincipal === code) return true
  if (showReferees.value && !g.arbitreSecondaire && raw.refereeSecondaire === code) return true
  return false
}

// ─── For a selected team: build a set of "date+time" slots where team appears ───
// A conflict = same date+time in two different games
const teamConflictGameIds = computed((): Set<number> => {
  if (!selectedTeam.value) return new Set()
  const slotMap = new Map<string, number[]>() // "date|time" → game ids
  for (const g of games.value) {
    if (!gameInvolvesTeam(g, selectedTeam.value)) continue
    const key = `${g.dateMatch ?? ''}|${g.heureMatch ?? ''}`
    if (!slotMap.has(key)) slotMap.set(key, [])
    slotMap.get(key)!.push(g.id)
  }
  const conflicted = new Set<number>()
  for (const ids of slotMap.values()) {
    if (ids.length > 1) ids.forEach(id => conflicted.add(id))
  }
  return conflicted
})

// ─── Terrain double-booking: consecutive games on the same pitch too close together ───
// Independent of any team selection — scans ALL loaded games (the whole event/competition
// currently in view). Games are grouped by date+terrain, sorted by start time; any pair of
// consecutive games whose start-time gap is STRICTLY below terrainMinInterval is flagged
// (a same-timeslot clash is just the gap = 0 case). A game only counts when it has a terrain
// AND a date+time; unassigned slots are ignored. Only computed while the planning bar is open
// (mirrors the team-conflict gating), so the highlight is opt-in and costs nothing otherwise.
const terrainConflictGameIds = computed((): Set<number> =>
  conflictBarOpen.value ? pitchConflictIds(games.value, terrainMinInterval.value) : new Set(),
)

// Pitches view: always checked, on the games shown (the active filters apply).
const pitchViewConflictIds = computed((): Set<number> =>
  pitchView.value ? pitchConflictIds(filteredGames.value, terrainMinInterval.value) : new Set(),
)

// ─── Insufficient rest: games for selected team with < restMinutes between consecutive games ───
// We use heureMatch as start time. Rest is the gap between consecutive game start times.
const teamRestWarningGameIds = computed((): Set<number> => {
  if (!selectedTeam.value) return new Set()
  const REST_MINUTES = restMinutes.value
  const teamGames = games.value
    .filter(g => gameInvolvesTeam(g, selectedTeam.value) && g.dateMatch && g.heureMatch)
    .map(g => ({ id: g.id, dateMatch: g.dateMatch!, heureMatch: g.heureMatch! }))
    .sort((a, b) => {
      const da = `${a.dateMatch}T${a.heureMatch}`
      const db = `${b.dateMatch}T${b.heureMatch}`
      return da < db ? -1 : da > db ? 1 : 0
    })
  const warned = new Set<number>()
  for (let i = 1; i < teamGames.length; i++) {
    const prev = teamGames[i - 1]
    const curr = teamGames[i]
    if (prev.dateMatch !== curr.dateMatch) continue
    const [ph, pm] = prev.heureMatch.split(':').map(Number)
    const [ch, cm] = curr.heureMatch.split(':').map(Number)
    const gap = (ch * 60 + cm) - (ph * 60 + pm)
    if (gap < REST_MINUTES) {
      warned.add(prev.id)
      warned.add(curr.id)
    }
  }
  return warned
})

// ─── Optional volunteer-post columns ───
// Single source of truth for the "Affichage" dropdown's "Postes" group, the active counter
// and the table colspan. To add a new post (secretary, timer, line 1/2…): declare a ref
// above, add an entry here (labelKey + model + how many table columns it adds), and render
// the matching <th>/<td> with `v-if="<ref>"` in the table.
interface PostColumn {
  key: string
  labelKey: string
  model: Ref<boolean>
  span: number // number of table columns this post adds when shown
}

const postColumns: PostColumn[] = [
  { key: 'referees', labelKey: 'games.show_referees', model: showReferees, span: 1 },
  { key: 'shotclock', labelKey: 'games.show_shotclock', model: showShotclock, span: 1 },
]

// Count of active display options shown on the dropdown button (filter + posts).
const activeDisplayCount = computed(() =>
  (unlockedOnly.value ? 1 : 0) + postColumns.filter(c => c.model.value).length
)

// ─── Table colspan (varies with optional post columns) ───
// Base layout has 20 fixed columns; each active post adds its declared span.
const tableColspan = computed(() =>
  20 + postColumns.reduce((sum, c) => sum + (c.model.value ? c.span : 0), 0)
)

// ─── Computed: Filtered games (client-side unlocked filter + team filter) ───
const filteredGames = computed(() => {
  let result = games.value
  if (unlockedOnly.value) result = result.filter(g => g.validation !== 'O')
  if (selectedTeam.value) result = result.filter(g => gameInvolvesTeam(g, selectedTeam.value))
  return result
})

// ─── Load data ───
const loadGames = async (keepSelection = false) => {
  if (!workContext.season || !hasContextFilter.value) {
    games.value = []
    total.value = 0
    totalPages.value = 0
    return
  }

  loading.value = true
  try {
    const params: Record<string, string | number> = {
      season: workContext.season,
      page: page.value,
      limit: limit.value,
      sort: selectedSort.value,
    }

    // Competition filter
    if (workContext.pageCompetitionCodeAll) {
      params.competitions = workContext.pageCompetitionCodeAll
    } else if (workContext.pageEventGroupType === 'group') {
      const group = workContext.uniqueGroups.find(g => g.code === workContext.pageEventGroupValue)
      if (group) {
        const contextCodes = new Set(workContext.competitionCodes)
        const groupCodes = group.competitions.filter(c => contextCodes.has(c))
        if (groupCodes.length > 0) params.competitions = groupCodes.join(',')
      }
    } else if (workContext.pageEventGroupType === 'event') {
      params.event = workContext.pageEventGroupValue
    } else if (workContext.hasValidContext && workContext.competitionCodes.length > 0) {
      params.competitions = workContext.competitionCodes.join(',')
    }
    if (selectedTour.value) {
      params.tour = selectedTour.value
    }
    if (selectedJournee.value && selectedJournee.value !== '*') {
      params.journee = selectedJournee.value
    }
    if (selectedDate.value) {
      params.date = selectedDate.value
    }
    if (selectedTerrain.value) {
      params.terrain = selectedTerrain.value
    }
    if (searchQuery.value.trim()) {
      params.search = searchQuery.value.trim()
      // Restrict the searchable optional columns to those currently shown, so a hidden
      // column (e.g. referees) can't surface results the user can't see.
      // useApi.get drops empty-string params, so when no optional column is shown we send the
      // explicit "none" sentinel — otherwise the backend would treat the param as absent and
      // fall back to searching all optional columns.
      const visibleScopes = postColumns.filter(c => c.model.value).map(c => c.key)
      params.searchFields = visibleScopes.length ? visibleScopes.join(',') : 'none'
    }

    const response = await api.get<GamesListResponse>('/admin/games', params)
    games.value = response.games
    total.value = response.total
    totalPages.value = response.totalPages
    phaseLibelle.value = response.phaseLibelle
    // The backend returns the full date list for the current competition scope regardless of the
    // selected date, so always refresh it — otherwise a persisted date restored on reload would
    // have no matching <option> (empty dropdown showing only "all").
    availableDates.value = response.dates || []

    if (keepSelection) {
      // After bulk action: keep only IDs that still exist in the reloaded data
      const loadedIds = new Set(response.games.map((g: Game) => g.id))
      selectedIds.value = selectedIds.value.filter(id => loadedIds.has(id))
    } else {
      // Clear selection on data change (filter/pagination/sort change)
      selectedIds.value = []
    }
  } catch (error) {
    console.error('Error loading games:', error)
  } finally {
    loading.value = false
  }
}


const loadJournees = async () => {
  if (!workContext.season || !hasContextFilter.value) return
  try {
    const params: Record<string, string> = { season: workContext.season }
    // Competition filter (same logic as loadGames)
    if (workContext.pageCompetitionCodeAll) {
      params.competitions = workContext.pageCompetitionCodeAll
    } else if (workContext.pageEventGroupType === 'group') {
      const group = workContext.uniqueGroups.find(g => g.code === workContext.pageEventGroupValue)
      if (group) {
        const contextCodes = new Set(workContext.competitionCodes)
        const groupCodes = group.competitions.filter(c => contextCodes.has(c))
        if (groupCodes.length > 0) params.competitions = groupCodes.join(',')
      }
    } else if (workContext.pageEventGroupType === 'event') {
      params.event = workContext.pageEventGroupValue
    } else if (workContext.hasValidContext && workContext.competitionCodes.length > 0) {
      params.competitions = workContext.competitionCodes.join(',')
    }
    if (selectedTour.value) params.tour = selectedTour.value

    const data = await api.get<{ journees: GameJournee[] }>('/admin/games/journees', params)
    journees.value = data.journees || []
  } catch {
    // Silently fail
  }
}

const loadTeamsForJournee = async (journeeId: number) => {
  try {
    const data = await api.get<{ teams: GameTeam[] }>('/admin/games/teams', { journeeId })
    return data.teams || []
  } catch {
    return []
  }
}

// ─── Init from route query ───
const router = useRouter()
// Track whether initial load is complete (to distinguish mount-time vs user-driven changes)
let initialLoadDone = false

onMounted(async () => {
  await workContext.initContext()

  const phaseFromQuery = route.query.phase as string
  if (phaseFromQuery) {
    selectedJournee.value = phaseFromQuery
    router.replace({ query: { ...route.query, phase: undefined } })
  } else {
    // Reset competition-specific filters only if the context has changed since last visit
    const savedContextKey = loadSavedFilters().contextKey ?? ''
    const currentContextKey = workContext.pageCompetitionCodeAll + '|' + workContext.pageEventGroupSelection
    if (savedContextKey !== currentContextKey) {
      selectedTour.value = ''
      selectedJournee.value = '*'
      selectedDate.value = ''
      selectedTerrain.value = ''
    }
  }

  initialLoadDone = true
})

// ─── Watchers ───
watch(() => [workContext.initialized, workContext.season], () => {
  if (workContext.initialized && workContext.season) {
    loadGames()
    loadJournees()
  }
}, { immediate: true })

watch([page, limit, selectedSort], () => {
  loadGames()
})

watch([() => workContext.pageCompetitionCodeAll, () => workContext.pageEventGroupSelection, selectedTour, selectedJournee, selectedDate, selectedTerrain], () => {
  page.value = 1
  limit.value = (workContext.pageCompetitionCodeAll || workContext.pageEventGroupSelection) ? 0 : 50
  loadGames()
})

// Reset journee when competition/event/tour changes (user-driven, not initial load)
watch([() => workContext.pageCompetitionCodeAll, () => workContext.pageEventGroupSelection, selectedTour], () => {
  if (!initialLoadDone) return
  selectedJournee.value = '*'
  selectedDate.value = ''
  selectedTerrain.value = ''
  loadJournees()
})

// Persist filters to localStorage
watch([selectedTour, selectedJournee, selectedDate, selectedTerrain, selectedSort, unlockedOnly, showShotclock, showReferees, pitchView], () => {
  saveFilters()
})

// Debounced search
let searchTimeout: ReturnType<typeof setTimeout> | null = null
watch(searchQuery, () => {
  if (searchTimeout) clearTimeout(searchTimeout)
  searchTimeout = setTimeout(() => {
    page.value = 1
    loadGames()
  }, 300)
})

// Showing/hiding an optional column changes its search scope: re-run the server search
// so hidden columns stop matching (only relevant while a query is active).
watch(() => postColumns.map(c => c.model.value), () => {
  if (!searchQuery.value.trim()) return
  page.value = 1
  loadGames()
})

// Close dropdowns on outside click
const onClickOutside = (e: MouseEvent) => {
  if (bulkActionsRef.value && !bulkActionsRef.value.contains(e.target as Node)) {
    bulkActionsOpen.value = false
  }
  if (documentsRef.value && !documentsRef.value.contains(e.target as Node)) {
    documentsOpen.value = false
  }
  if (displayRef.value && !displayRef.value.contains(e.target as Node)) {
    displayOpen.value = false
  }
  if (teamSearchRef.value && !teamSearchRef.value.contains(e.target as Node)) {
    teamSearchOpen.value = false
  }
}
onMounted(() => document.addEventListener('click', onClickOutside))
onUnmounted(() => document.removeEventListener('click', onClickOutside))

// ─── Format helpers ───
const formatDate = (date: string | null) => {
  if (!date) return '-'
  const d = new Date(date + 'T00:00:00')
  if (locale.value === 'fr') {
    return d.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' })
  }
  return date
}

const formatDateShort = (date: string | null) => {
  if (!date) return ''
  const d = new Date(date + 'T00:00:00')
  if (locale.value === 'fr') {
    return d.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit' })
  }
  const parts = date.split('-')
  return `${parts[1]}-${parts[2]}`
}

// ─── Row state helpers ───
const isLocked = (game: Game) => game.validation === 'O'
// Score chip: winner in white, loser dimmed once the game is over (not while it is on, nor on a draw)
const scoreChipClass = (game: Game, side: 'A' | 'B'): string[] => {
  const mine = side === 'A' ? game.scoreA : game.scoreB
  if (mine === '' || mine === null || mine === undefined) return []
  const a = Number(game.scoreA)
  const b = Number(game.scoreB)
  const over = game.statut === 'END' || game.validation === 'O'
  const loser = over && a !== b && (side === 'A' ? a < b : b < a)
  return loser ? ['score-chip', 'score-chip--loser'] : ['score-chip']
}
const hasScore = (game: Game) => !!(game.scoreA || game.scoreB)
const isCompetitionEnded = (game: Game) => game.competitionStatut === 'END'
const isGameEditable = (game: Game) => canEdit.value && !isLocked(game) && !isCompetitionEnded(game) && game.authorized
const isScoreEditable = (game: Game) => canEditScores.value && !isLocked(game) && !isCompetitionEnded(game) && game.authorized
const isStatutEditable = (game: Game) => canEditStatut.value && !isLocked(game) && !isCompetitionEnded(game) && game.authorized
const isDeletable = (game: Game) => isGameEditable(game) && !hasScore(game)

// True when ALL loaded games belong to ended competitions (single-competition filter case)
const isAllCompetitionsEnded = computed(() =>
  games.value.length > 0 && games.value.every(g => g.competitionStatut === 'END')
)

// IDs sélectionnés mais non verrouillés — utilisés par les bulk actions de modification
const unlockedSelectedIds = computed(() =>
  selectedIds.value.filter(id => {
    const game = games.value.find(g => g.id === id)
    return game && !isLocked(game)
  })
)

// ─── Selection ───
const toggleSelectAll = () => {
  if (selectedIds.value.length === filteredGames.value.length) {
    selectedIds.value = []
  } else {
    selectedIds.value = filteredGames.value.map(g => g.id)
  }
}

const toggleSelect = (id: number) => {
  const idx = selectedIds.value.indexOf(id)
  if (idx > -1) {
    selectedIds.value.splice(idx, 1)
  } else {
    selectedIds.value.push(id)
  }
}

// ─── Toggle Publication ───
const togglePublication = async (game: Game) => {
  const oldValue = game.publication
  game.publication = game.publication === 'O' ? 'N' : 'O' // optimistic
  try {
    const response = await api.patch<{ publication: string }>(`/admin/games/${game.id}/publication`)
    game.publication = response.publication
    toast.add({ title: t('common.saved'), color: 'success' })
  } catch {
    game.publication = oldValue
  }
}

// ─── Toggle Validation/Lock ───
const toggleValidation = async (game: Game) => {
  const oldValue = game.validation
  game.validation = game.validation === 'O' ? 'N' : 'O' // optimistic
  try {
    const response = await api.patch<{ validation: string }>(`/admin/games/${game.id}/validation`)
    game.validation = response.validation
    toast.add({ title: t('common.saved'), color: 'success' })
  } catch {
    game.validation = oldValue
  }
}

// ─── Toggle Type C/E ───
const toggleType = async (game: Game) => {
  const oldValue = game.type
  game.type = game.type === 'C' ? 'E' : 'C' // optimistic
  try {
    const response = await api.patch<{ type: string }>(`/admin/games/${game.id}/type`)
    game.type = response.type
    toast.add({ title: t('common.saved'), color: 'success' })
  } catch {
    game.type = oldValue
  }
}

// ─── Toggle Statut ───
const openStatusConfirm = (game: Game) => {
  statusGame.value = game
  statusConfirmOpen.value = true
}

const confirmToggleStatut = async () => {
  if (!statusGame.value) return
  const game = statusGame.value
  statusConfirmOpen.value = false
  try {
    const response = await api.patch<{ statut: string; periode: string | null }>(`/admin/games/${game.id}/statut`)
    game.statut = response.statut
    game.periode = response.periode
    toast.add({ title: t('common.saved'), color: 'success' })
  } catch {
    // Error already shown
  }
}

// ─── Toggle Printed ───
const togglePrinted = async (game: Game) => {
  const oldValue = game.imprime
  game.imprime = game.imprime === 'O' ? 'N' : 'O' // optimistic
  try {
    const response = await api.patch<{ imprime: string }>(`/admin/games/${game.id}/printed`)
    game.imprime = response.imprime
    toast.add({ title: t('common.saved'), color: 'success' })
  } catch {
    game.imprime = oldValue
  }
}

// ─── Inline Editing ───

// Custom directive: auto-focus, select content, and open pickers when mounted.
// On mobile, nextTick + getElementById loses the user-gesture context so focus() is ignored.
// A directive's mounted hook fires on DOM insertion, which is reliable on all devices.
const vInlineFocus = {
  mounted(el: HTMLElement) {
    el.focus()
    if (el instanceof HTMLInputElement && el.type !== 'date' && el.type !== 'time') {
      el.select()
    }
    if (el instanceof HTMLInputElement && (el.type === 'date' || el.type === 'time')) {
      try { el.showPicker() } catch { /* ignore */ }
    }
    if (el instanceof HTMLSelectElement) {
      try { el.showPicker() } catch { /* ignore */ }
    }
  },
}

const inlineFieldMap: Record<string, keyof Game> = {
  Numero_ordre: 'numeroOrdre',
  Date_match: 'dateMatch',
  Heure_match: 'heureMatch',
  Libelle: 'libelle',
  Terrain: 'terrain',
  ScoreA: 'scoreA',
  ScoreB: 'scoreB',
}

const startInlineEdit = (game: Game, field: string) => {
  // Check permissions
  if (field === 'ScoreA' || field === 'ScoreB') {
    if (!isScoreEditable(game)) return
  } else {
    if (!isGameEditable(game)) return
  }

  editingCell.value = { id: game.id, field }
  const prop = inlineFieldMap[field]
  let val = prop ? String(game[prop] ?? '') : ''
  if (field === 'Date_match' && val.length > 10) {
    val = val.substring(0, 10)
  }
  editingValue.value = val
  editingOriginalValue.value = val
}

const saveInlineEdit = async () => {
  if (!editingCell.value) return
  const { id, field } = editingCell.value
  // Auto-repair coding: add missing brackets when the label is a bare encoding.
  const value = field === 'Libelle' ? normalizeBracketCoding(editingValue.value) : editingValue.value

  editingCell.value = null

  if (value === editingOriginalValue.value) return

  try {
    await api.patch(`/admin/games/${id}/inline`, { field, value })
    const game = games.value.find(g => g.id === id)
    if (game) {
      const prop = inlineFieldMap[field]
      if (prop) {
        const numericFields = ['numeroOrdre']
        if (numericFields.includes(prop)) {
          ;(game as Record<string, unknown>)[prop] = value ? parseInt(value) : null
        } else {
          ;(game as Record<string, unknown>)[prop] = value || null
        }
      }
    }
    toast.add({ title: t('common.saved'), color: 'success' })
  } catch {
    // Error already shown by useApi
  }
}

const cancelInlineEdit = () => {
  editingCell.value = null
}

const inlineTabOrder = ['Heure_match', 'Terrain', 'Libelle']

const handleInlineKeydown = (e: KeyboardEvent) => {
  if (e.key === 'Enter') {
    saveInlineEdit()
  } else if (e.key === 'Escape') {
    cancelInlineEdit()
  } else if (e.key === 'Tab') {
    e.preventDefault()
    if (!editingCell.value) return
    const { id, field } = editingCell.value
    const currentIdx = inlineTabOrder.indexOf(field)
    if (currentIdx === -1) {
      saveInlineEdit()
      return
    }
    // Auto-repair coding: add missing brackets when the label is a bare encoding.
    const value = field === 'Libelle' ? normalizeBracketCoding(editingValue.value) : editingValue.value
    const originalValue = editingOriginalValue.value
    editingCell.value = null

    const nextIdx = e.shiftKey
      ? (currentIdx - 1 + inlineTabOrder.length) % inlineTabOrder.length
      : (currentIdx + 1) % inlineTabOrder.length

    // Determine which game to move to (next/prev row on wrap)
    let targetGame = filteredGames.value.find(g => g.id === id) ?? null
    if (!e.shiftKey && nextIdx === 0) {
      const rowIdx = filteredGames.value.findIndex(g => g.id === id)
      targetGame = filteredGames.value[rowIdx + 1] ?? null
    } else if (e.shiftKey && nextIdx === inlineTabOrder.length - 1) {
      const rowIdx = filteredGames.value.findIndex(g => g.id === id)
      targetGame = filteredGames.value[rowIdx - 1] ?? null
    }

    // Save current value if changed
    if (value !== originalValue) {
      api.patch(`/admin/games/${id}/inline`, { field, value }).then(() => {
        const game = games.value.find(g => g.id === id)
        if (game) {
          const prop = inlineFieldMap[field]
          if (prop) {
            const numericFields = ['numeroOrdre']
            if (numericFields.includes(prop)) {
              ;(game as Record<string, unknown>)[prop] = value ? parseInt(value) : null
            } else {
              ;(game as Record<string, unknown>)[prop] = value || null
            }
          }
        }
        toast.add({ title: t('common.saved'), color: 'success' })
      }).catch(() => {})
    }

    if (targetGame && isGameEditable(targetGame)) {
      startInlineEdit(targetGame, inlineTabOrder[nextIdx])
    }
  }
}

const onScoreInput = () => {
  editingValue.value = editingValue.value.toUpperCase().replace(/[^0-9F]/g, '')
}

// ─── Inline Team editing ───
const startTeamEdit = async (game: Game, team: 'A' | 'B') => {
  if (!isGameEditable(game)) return
  editingCell.value = { id: game.id, field: `Team_${team}` }
  const currentId = team === 'A' ? game.idEquipeA : game.idEquipeB
  editingValue.value = currentId ? String(currentId) : ''
  editingOriginalValue.value = editingValue.value

  // Load teams for the journee
  inlineTeams.value = await loadTeamsForJournee(game.idJournee)
}

const saveTeamEdit = async () => {
  if (!editingCell.value) return
  const { id, field } = editingCell.value
  const value = editingValue.value
  editingCell.value = null

  if (value === editingOriginalValue.value) return

  const team = field.replace('Team_', '') as 'A' | 'B'
  const idEquipe = value ? parseInt(value) : 0

  try {
    const response = await api.patch<{ idEquipe: number | null; equipe: string | null }>(`/admin/games/${id}/team`, {
      team,
      idEquipe,
    })
    const game = games.value.find(g => g.id === id)
    if (game) {
      if (team === 'A') {
        game.idEquipeA = response.idEquipe
        game.equipeA = response.equipe
      } else {
        game.idEquipeB = response.idEquipe
        game.equipeB = response.equipe
      }
    }
    toast.add({ title: t('common.saved'), color: 'success' })
  } catch {
    // Error already shown
  }
}

const handleTeamKeydown = (e: KeyboardEvent) => {
  if (e.key === 'Escape') cancelInlineEdit()
}

// ─── Referee helpers ───
const extractTeamFromReferee = (text: string): string => {
  const match = text.match(/\(([^)]+)\)/)
  return match?.[1] ?? ''
}

const updateRefereeTeam = (position: 'principal' | 'secondaire', newTeam: string) => {
  const field = position === 'principal' ? 'arbitrePrincipal' : 'arbitreSecondaire'
  const current = formData.value[field]
  if (current.includes('(')) {
    formData.value[field] = current.replace(/\([^)]*\)/, `(${newTeam})`)
  }
  else {
    formData.value[field] = `${current} (${newTeam})`
  }
}

// ─── Inline Referee editing (modal) ───
const editingRefereeMatric = ref(0)
const refereeModalOpen = ref(false)
const refereeModalField = ref<{ id: number; field: string } | null>(null)
const refereeModalTeams = ref<GameTeam[]>([])
const refereeModalTeamValue = ref('')

const startRefereeEdit = async (game: Game, position: 'principal' | 'secondaire') => {
  if (!isGameEditable(game)) return
  const field = position === 'principal' ? 'Referee_1' : 'Referee_2'
  const currentValue = position === 'principal' ? (game.arbitrePrincipal || '') : (game.arbitreSecondaire || '')
  const currentMatric = position === 'principal' ? (game.matricArbitrePrincipal || 0) : (game.matricArbitreSecondaire || 0)

  refereeModalField.value = { id: game.id, field }
  editingValue.value = currentValue
  editingOriginalValue.value = currentValue
  editingRefereeMatric.value = currentMatric
  refereeModalTeamValue.value = ''
  refereeModalTeams.value = await loadTeamsForJournee(game.idJournee)
  refereeModalOpen.value = true
}

const saveRefereeEdit = async (value: string, matric: number) => {
  if (!refereeModalField.value) return
  const { id, field } = refereeModalField.value
  refereeModalField.value = null

  const dbField = field === 'Referee_1' ? 'Arbitre_principal' : 'Arbitre_secondaire'

  try {
    await api.patch(`/admin/games/${id}/inline`, { field: dbField, value, matric })
    const game = games.value.find(g => g.id === id)
    if (game) {
      if (field === 'Referee_1') {
        game.arbitrePrincipal = value || null
        game.matricArbitrePrincipal = matric
      }
      else {
        game.arbitreSecondaire = value || null
        game.matricArbitreSecondaire = matric
      }
    }
    toast.add({ title: t('common.saved'), color: 'success' })
  }
  catch {
    // Error already shown by useApi
  }
}

const onRefereeModalTeamChange = (newTeam: string) => {
  refereeModalTeamValue.value = newTeam
  if (!editingValue.value) return
  if (editingValue.value.includes('(')) {
    editingValue.value = editingValue.value.replace(/\([^)]*\)/, `(${newTeam})`)
  }
  else {
    editingValue.value = `${editingValue.value} (${newTeam})`
  }
}

const confirmRefereeModal = () => {
  refereeModalOpen.value = false
  saveRefereeEdit(editingValue.value, editingRefereeMatric.value)
}

const cancelRefereeModal = () => {
  refereeModalOpen.value = false
  refereeModalField.value = null
}

// ─── Shotclock editing (modal) ───
// The shotclock operator (kp_match.Timeshoot) is a nominative designation only: just the
// person's name, never a team. The modal mirrors the referee modal but drops the
// "Associated team" select; on save we keep only the name part (everything before the
// first "(" — club + level are dropped).
const shotclockMatric = ref(0) // unused by the API, satisfies the autocomplete contract
const shotclockModalOpen = ref(false)
const shotclockModalField = ref<{ id: number } | null>(null)

const startShotclockEdit = (game: Game) => {
  if (!isGameEditable(game)) return
  shotclockModalField.value = { id: game.id }
  editingValue.value = game.timeshoot || ''
  editingOriginalValue.value = editingValue.value
  shotclockMatric.value = 0
  shotclockModalOpen.value = true
}

const saveShotclockEdit = async () => {
  if (!shotclockModalField.value) return
  const { id } = shotclockModalField.value
  shotclockModalField.value = null
  // Keep the name only (strip "(Club)" and trailing level), per nominative-only requirement.
  const value = refereePersonLabel(editingValue.value.trim())

  if (value === editingOriginalValue.value) return

  try {
    await api.patch(`/admin/games/${id}/inline`, { field: 'Timeshoot', value })
    const game = games.value.find(g => g.id === id)
    if (game) game.timeshoot = value || null
    toast.add({ title: t('common.saved'), color: 'success' })
  } catch {
    // Error already shown by useApi
  }
}

const confirmShotclockModal = () => {
  shotclockModalOpen.value = false
  saveShotclockEdit()
}

const cancelShotclockModal = () => {
  shotclockModalOpen.value = false
  shotclockModalField.value = null
}

// ─── Inline Phase/Journee editing ───
const startPhaseEdit = (game: Game) => {
  if (!isGameEditable(game)) return
  editingCell.value = { id: game.id, field: 'Phase' }
  editingValue.value = String(game.idJournee)
  editingOriginalValue.value = editingValue.value
}

const savePhaseEdit = async () => {
  if (!editingCell.value) return
  const { id } = editingCell.value
  const value = editingValue.value
  editingCell.value = null

  if (value === editingOriginalValue.value) return

  const newJourneeId = parseInt(value)
  if (!newJourneeId || newJourneeId <= 0) return

  try {
    await api.patch(`/admin/games/${id}/journee`, { idJournee: newJourneeId })
    // Reload to get updated data
    await loadGames()
    toast.add({ title: t('common.saved'), color: 'success' })
  } catch {
    // Error already shown
  }
}

// ─── Modal: Add/Edit ───
const openAddModal = async () => {
  editingGame.value = null
  formData.value = getDefaultFormData()
  formError.value = ''

  // Continue the last game of the listing (same day, pitch, next number and slot);
  // otherwise fall back on the journee selected in the filter.
  const lastGame = filteredGames.value.at(-1)
  if (lastGame) {
    Object.assign(formData.value, continuationOf(lastGame))
    formTeams.value = await loadTeamsForJournee(lastGame.idJournee)
  } else if (selectedJournee.value && selectedJournee.value !== '*') {
    formData.value.idJournee = parseInt(selectedJournee.value)
    formTeams.value = await loadTeamsForJournee(formData.value.idJournee)
    const j = journees.value.find(jn => jn.id === formData.value.idJournee)
    if (j) formData.value.type = j.type || 'C'
  }

  formModalOpen.value = true
}

// Pitches view: a click on a game opens its edit form when the table would offer it.
const openPitchGame = (game: Game) => {
  if (canEdit.value && !isLocked(game) && game.authorized) openEditModal(game)
}

const openEditModal = async (game: Game) => {
  editingGame.value = game
  formData.value = {
    idJournee: game.idJournee,
    dateMatch: game.dateMatch || '',
    heureMatch: game.heureMatch || '',
    numeroOrdre: game.numeroOrdre,
    terrain: game.terrain || '',
    type: game.type || 'C',
    intervalle: 40,
    libelle: game.libelle || '',
    idEquipeA: game.idEquipeA,
    idEquipeB: game.idEquipeB,
    coeffA: game.coeffA || 1,
    coeffB: game.coeffB || 1,
    arbitrePrincipal: game.arbitrePrincipal || '',
    matricArbitrePrincipal: game.matricArbitrePrincipal || 0,
    arbitreSecondaire: game.arbitreSecondaire || '',
    matricArbitreSecondaire: game.matricArbitreSecondaire || 0,
    timeshoot: game.timeshoot || '',
  }
  formError.value = ''
  formTeams.value = await loadTeamsForJournee(game.idJournee)
  formModalOpen.value = true
}

const onFormJourneeChange = async () => {
  if (formData.value.idJournee && formData.value.idJournee > 0) {
    formTeams.value = await loadTeamsForJournee(formData.value.idJournee)
    // Inherit type from journee
    const j = journees.value.find(jn => jn.id === formData.value.idJournee)
    if (j) formData.value.type = j.type || 'C'
  } else {
    formTeams.value = []
  }
}

const validateForm = (): boolean => {
  formError.value = ''
  if (!formData.value.idJournee || formData.value.idJournee <= 0) {
    formError.value = t('games.select_journee')
    return false
  }
  if (!formData.value.dateMatch) {
    formError.value = t('games.date_empty')
    return false
  }
  return true
}

const saveGame = async (): Promise<boolean> => {
  formSaving.value = true
  // Auto-repair coding: add missing brackets when the label is a bare encoding.
  formData.value.libelle = normalizeBracketCoding(formData.value.libelle)
  // Shotclock keeps the name only (strip "(Club)" and trailing level), per nominative-only requirement.
  formData.value.timeshoot = formData.value.timeshoot ? refereePersonLabel(formData.value.timeshoot.trim()) : ''
  try {
    if (editingGame.value) {
      await api.put(`/admin/games/${editingGame.value.id}`, formData.value)
      toast.add({ title: t('common.success'), description: t('games.updated'), color: 'success' })
    } else {
      await api.post('/admin/games', formData.value)
      toast.add({ title: t('common.success'), description: t('games.added'), color: 'success' })
    }
    return true
  } catch (error: unknown) {
    formError.value = (error as { message?: string })?.message || t('common.error')
    return false
  } finally {
    formSaving.value = false
  }
}

const submitForm = async () => {
  if (!validateForm()) return
  const ok = await saveGame()
  if (ok) {
    formModalOpen.value = false
    await loadGames()
  }
}

// Save the currently-edited game as a brand-new match (create from the form data,
// leaving the original untouched). Only offered when editing an existing game.
const saveAsNewGame = async () => {
  if (!validateForm()) return
  formSaving.value = true
  // Auto-repair coding: add missing brackets when the label is a bare encoding.
  formData.value.libelle = normalizeBracketCoding(formData.value.libelle)
  // Shotclock keeps the name only (strip "(Club)" and trailing level), per nominative-only requirement.
  formData.value.timeshoot = formData.value.timeshoot ? refereePersonLabel(formData.value.timeshoot.trim()) : ''
  try {
    await api.post('/admin/games', formData.value)
    toast.add({ title: t('common.success'), description: t('games.added'), color: 'success' })
    formModalOpen.value = false
    await loadGames()
  } catch (error: unknown) {
    formError.value = (error as { message?: string })?.message || t('common.error')
  } finally {
    formSaving.value = false
  }
}

const submitFormAndAdd = async () => {
  if (!validateForm()) return
  const snapshot = { ...formData.value }
  const ok = await saveGame()
  if (!ok) return
  await loadGames()

  formData.value = { ...getDefaultFormData(), ...continuationOf(snapshot, snapshot.intervalle) }
  // Reload teams for the kept journee
  if (formData.value.idJournee) {
    formTeams.value = await loadTeamsForJournee(formData.value.idJournee)
  }
  formError.value = ''
}

// ─── Init titulaires (copy the team compositions into the score sheets of a scope) ───
type StartersScope = 'team' | 'journee' | 'competition'
const startersModalOpen = ref(false)
const startersScope = ref<StartersScope>('team')
const startersValue = ref('')
const startersLoading = ref(false)

// Scope choices come from the games displayed in the table.
const startersOptions = computed<Record<StartersScope, { value: string, label: string }[]>>(() => {
  const teams = new Map<string, string>()
  const journeesById = new Map<string, string>()
  const competitions = new Map<string, string>()
  for (const g of games.value) {
    if (g.idEquipeA && g.equipeA) teams.set(String(g.idEquipeA), g.equipeA)
    if (g.idEquipeB && g.equipeB) teams.set(String(g.idEquipeB), g.equipeB)
    const journee = journees.value.find(j => j.id === g.idJournee)
    journeesById.set(String(g.idJournee), journee ? journeeLabel(journee) : [g.codeCompetition, g.libelleJournee].filter(Boolean).join(' – '))
    competitions.set(g.codeCompetition, g.codeCompetition)
  }
  const toOptions = (m: Map<string, string>) => [...m].map(([value, label]) => ({ value, label })).sort((a, b) => a.label.localeCompare(b.label))
  return { team: toOptions(teams), journee: toOptions(journeesById), competition: toOptions(competitions) }
})
const startersChoices = computed(() => startersOptions.value[startersScope.value])

watch(startersScope, () => { startersValue.value = startersChoices.value[0]?.value ?? '' })

const openStartersModal = () => {
  startersScope.value = 'team'
  startersValue.value = startersOptions.value.team[0]?.value ?? ''
  startersModalOpen.value = true
}

const confirmInitStarters = async () => {
  if (!startersValue.value) return
  startersLoading.value = true
  try {
    const result = await api.post<{ matchCount: number }>('/admin/games/bulk/init-starters', {
      season: workContext.season,
      scope: startersScope.value,
      value: startersValue.value,
    })
    toast.add({ title: t('common.success'), description: t('games.init_starters.success', { count: result.matchCount }), color: 'success' })
    startersModalOpen.value = false
    await loadGames(true)
  } catch {
    // Error already shown
  } finally {
    startersLoading.value = false
  }
}

// ─── Delete ───
const gameToDelete = ref<Game | null>(null)

const openDeleteConfirm = (game: Game) => {
  gameToDelete.value = game
  deleteConfirmOpen.value = true
}

const confirmDelete = async () => {
  if (!gameToDelete.value) return
  formSaving.value = true
  try {
    await api.del(`/admin/games/${gameToDelete.value.id}`)
    toast.add({ title: t('common.success'), description: t('games.deleted'), color: 'success' })
    deleteConfirmOpen.value = false
    await loadGames()
  } catch (error: unknown) {
    const code = (error as { code?: string })?.code
    if (code === 'HAS_EVENTS') {
      toast.add({ title: t('common.error'), description: t('games.delete_error_events'), color: 'error' })
    } else if (code === 'LOCKED') {
      toast.add({ title: t('common.error'), description: t('games.delete_error_locked'), color: 'error' })
    } else if (code === 'HAS_SCORE') {
      toast.add({ title: t('common.error'), description: t('games.delete_error_score'), color: 'error' })
    }
    deleteConfirmOpen.value = false
  } finally {
    formSaving.value = false
  }
}

// ─── Bulk Actions ───
const confirmBulkDelete = async () => {
  formSaving.value = true
  try {
    const response = await api.del<{ deleted: number; skipped: unknown[] }>('/admin/games/bulk', { ids: selectedIds.value })
    const msg = response.skipped?.length > 0
      ? t('games.bulk_deleted_partial', { deleted: response.deleted, skipped: response.skipped.length })
      : t('games.bulk_deleted', { deleted: response.deleted })
    toast.add({ title: t('common.success'), description: msg, color: 'success' })
    bulkDeleteConfirmOpen.value = false
    await loadGames(true)
  } catch {
    // Error already shown
  } finally {
    formSaving.value = false
  }
}

const confirmBulkPublish = async () => {
  formSaving.value = true
  try {
    const response = await api.patch<{ updated: number }>('/admin/games/bulk/publication', { ids: selectedIds.value })
    toast.add({ title: t('common.success'), description: t('games.bulk_published', { count: response.updated }), color: 'success' })
    bulkPublishConfirmOpen.value = false
    await loadGames(true)
  } catch {
    // Error already shown
  } finally {
    formSaving.value = false
  }
}

const confirmBulkLock = async () => {
  formSaving.value = true
  try {
    const response = await api.patch<{ updated: number }>('/admin/games/bulk/validation', { ids: selectedIds.value })
    toast.add({ title: t('common.success'), description: t('games.bulk_locked', { count: response.updated }), color: 'success' })
    bulkLockConfirmOpen.value = false
    await loadGames(true)
  } catch {
    // Error already shown
  } finally {
    formSaving.value = false
  }
}

const confirmBulkLockPublish = async () => {
  formSaving.value = true
  try {
    const response = await api.patch<{ updated: number }>('/admin/games/bulk/lock-publish', { ids: selectedIds.value })
    toast.add({ title: t('common.success'), description: t('games.bulk_lock_published', { count: response.updated }), color: 'success' })
    bulkLockPublishConfirmOpen.value = false
    await loadGames(true)
  } catch {
    // Error already shown
  } finally {
    formSaving.value = false
  }
}

// ─── Bulk Toggle Printed ───
const bulkTogglePrinted = async () => {
  for (const id of selectedIds.value) {
    const game = games.value.find(g => g.id === id)
    if (game) await togglePrinted(game)
  }
}

// ─── Bulk Change Journée ───
const openBulkChangeJournee = async () => {
  bulkActionsOpen.value = false
  bulkJourneeId.value = null
  // Load journées from same competition context
  bulkJourneeOptions.value = journees.value
  bulkChangeJourneeOpen.value = true
}

const confirmBulkChangeJournee = async () => {
  if (!bulkJourneeId.value) return
  formSaving.value = true
  try {
    const response = await api.patch<{ updated: number }>('/admin/games/bulk/journee', {
      ids: unlockedSelectedIds.value,
      journeeId: bulkJourneeId.value,
    })
    toast.add({ title: t('common.success'), description: t('games.bulk_journee_changed', { count: response.updated }), color: 'success' })
    bulkChangeJourneeOpen.value = false
    await loadGames(true)
  } catch {
    // Error already shown
  } finally {
    formSaving.value = false
  }
}

// ─── Bulk Renumber ───
const openBulkRenumber = () => {
  bulkActionsOpen.value = false
  bulkRenumberFrom.value = 1
  bulkRenumberOpen.value = true
}

const confirmBulkRenumber = async () => {
  formSaving.value = true
  try {
    const response = await api.patch<{ updated: number }>('/admin/games/bulk/renumber', {
      ids: unlockedSelectedIds.value,
      startNumber: bulkRenumberFrom.value,
    })
    toast.add({ title: t('common.success'), description: t('games.bulk_renumbered', { count: response.updated }), color: 'success' })
    bulkRenumberOpen.value = false
    await loadGames(true)
  } catch {
    // Error already shown
  } finally {
    formSaving.value = false
  }
}

// ─── Bulk Change Date ───
const openBulkChangeDate = () => {
  bulkActionsOpen.value = false
  // Default to first selected game's date
  const firstGame = games.value.find(g => selectedIds.value.includes(g.id))
  bulkNewDate.value = firstGame?.dateMatch?.substring(0, 10) || ''
  bulkChangeDateOpen.value = true
}

const confirmBulkChangeDate = async () => {
  if (!bulkNewDate.value) return
  formSaving.value = true
  try {
    const response = await api.patch<{ updated: number }>('/admin/games/bulk/date', {
      ids: unlockedSelectedIds.value,
      date: bulkNewDate.value,
    })
    toast.add({ title: t('common.success'), description: t('games.bulk_date_changed', { count: response.updated }), color: 'success' })
    bulkChangeDateOpen.value = false
    await loadGames(true)
  } catch {
    // Error already shown
  } finally {
    formSaving.value = false
  }
}

// ─── Bulk Increment Time ───
const openBulkIncrementTime = () => {
  bulkActionsOpen.value = false
  bulkStartTime.value = '10:00'
  bulkInterval.value = 40
  bulkIncrementTimeOpen.value = true
}

const confirmBulkIncrementTime = async () => {
  formSaving.value = true
  try {
    const response = await api.patch<{ updated: number }>('/admin/games/bulk/time', {
      ids: unlockedSelectedIds.value,
      startTime: bulkStartTime.value,
      interval: bulkInterval.value,
    })
    toast.add({ title: t('common.success'), description: t('games.bulk_time_changed', { count: response.updated }), color: 'success' })
    bulkIncrementTimeOpen.value = false
    await loadGames(true)
  } catch {
    // Error already shown
  } finally {
    formSaving.value = false
  }
}

// ─── Bulk Change Group ───
const openBulkChangeGroup = () => {
  bulkActionsOpen.value = false
  bulkOldGroup.value = ''
  bulkNewGroup.value = ''
  bulkChangeGroupOpen.value = true
}

const forceUppercaseLetters = (event: Event) => {
  const input = event.target as HTMLInputElement
  input.value = input.value.replace(/[^A-Za-z]/g, '').toUpperCase()
  // Update the corresponding ref based on input name
  if (input.name === 'oldGroup') bulkOldGroup.value = input.value
  else if (input.name === 'newGroup') bulkNewGroup.value = input.value
}

const confirmBulkChangeGroup = async () => {
  if (!bulkOldGroup.value || !bulkNewGroup.value) return
  formSaving.value = true
  try {
    const response = await api.patch<{ updated: number }>('/admin/games/bulk/group', {
      ids: unlockedSelectedIds.value,
      oldGroup: bulkOldGroup.value,
      newGroup: bulkNewGroup.value,
    })
    toast.add({ title: t('common.success'), description: t('games.bulk_group_changed', { count: response.updated }), color: 'success' })
    bulkChangeGroupOpen.value = false
    await loadGames(true)
  } catch {
    // Error already shown
  } finally {
    formSaving.value = false
  }
}

// ─── Bulk Auto-Assign (bracket parsing) ───
const confirmBulkAutoAssign = async () => {
  formSaving.value = true
  try {
    const response = await api.post<{ updated: number, errors?: { id: number, reason: string }[] }>(
      '/admin/games/bulk/auto-assign',
      { ids: selectedIds.value }
    )
    const errors = response.errors ?? []

    // Only show the success toast when something was actually assigned, to avoid
    // the contradictory "Success — 0 game assigned" message.
    if (response.updated > 0) {
      toast.add({ title: t('common.success'), description: t('games.bulk_auto_assigned', { count: response.updated }), color: 'success' })
    } else if (errors.length === 0) {
      toast.add({ title: t('common.warning'), description: t('games.bulk_auto_assign_none'), color: 'warning' })
    }

    // Surface unresolved slots. The most actionable case is a pool whose ranking
    // is not yet consolidated: an auto-assignment from a "1st/2nd of pool" code
    // (e.g. 1A) only uses a *consolidated* pool, to avoid assigning from a
    // still-running pool's provisional ranking.
    if (errors.length > 0) {
      const notConsolidated = errors.filter(e => e.reason.startsWith('pool_not_consolidated'))
      if (notConsolidated.length > 0) {
        toast.add({
          title: t('common.warning'),
          description: t('games.bulk_auto_assign_pool_not_consolidated', { count: notConsolidated.length }),
          color: 'warning',
          duration: 8000
        })
      } else {
        toast.add({
          title: t('common.warning'),
          description: t('games.bulk_auto_assign_unresolved', { count: errors.length }),
          color: 'warning',
          duration: 6000
        })
      }
    }

    bulkAutoAssignConfirmOpen.value = false
    await loadGames(true)
  } catch {
    // Error already shown
  } finally {
    formSaving.value = false
  }
}

// ─── Bulk Cancel-Assign ───
const confirmBulkCancelAssign = async () => {
  formSaving.value = true
  try {
    const response = await api.post<{ updated: number }>('/admin/games/bulk/cancel-assign', { ids: selectedIds.value })
    toast.add({ title: t('common.success'), description: t('games.bulk_assign_cancelled', { count: response.updated }), color: 'success' })
    bulkCancelAssignConfirmOpen.value = false
    await loadGames(true)
  } catch {
    // Error already shown
  } finally {
    formSaving.value = false
  }
}

// ─── Bulk Duplicate ───
// Order matters: the duplicates are created in the on-screen order (filteredGames),
// so the backend can keep Numero_ordre sequencing consistent.
const confirmBulkDuplicate = async () => {
  formSaving.value = true
  try {
    const orderedIds = filteredGames.value.filter(g => selectedIds.value.includes(g.id)).map(g => g.id)
    const response = await api.post<{ created: number }>('/admin/games/bulk/duplicate', { ids: orderedIds })
    toast.add({ title: t('common.success'), description: t('games.bulk_duplicated', { count: response.created }), color: 'success' })
    bulkDuplicateConfirmOpen.value = false
    await loadGames(true)
  } catch {
    // Error already shown
  } finally {
    formSaving.value = false
  }
}

// ─── Bulk Match Sheets (PDF) ───
const openBulkMatchSheets = () => {
  bulkActionsOpen.value = false
  openScoresheets(selectedIds.value)
}

// ─── Game documents of api2 (PDF_GOTENBERG.md § 7.3): the games of the page, with its filters ───
const GAMES_PDF_SORT: Record<string, string> = {
  date_time_terrain: 'date',
  competition_date: 'competition',
  competition_phase: 'phase',
  terrain_date: 'pitch',
  number: 'number',
}
const gamesPdfQuery = computed(() => {
  const query: Record<string, string> = {
    season: workContext.season || '',
    tz: Intl.DateTimeFormat().resolvedOptions().timeZone,
  }
  if (workContext.pageCompetitionCodeAll) {
    query.competition = workContext.pageCompetitionCodeAll
  }
  else if (workContext.pageEventGroupType === 'event') {
    query.event = String(workContext.pageEventGroupValue)
  }
  else if (workContext.pageEventGroupType === 'group') {
    const group = workContext.uniqueGroups.find(g => g.code === workContext.pageEventGroupValue)
    const contextCodes = new Set(workContext.competitionCodes)
    const codes = (group?.competitions ?? []).filter(c => contextCodes.has(c))
    if (codes.length > 0) query.competition = codes.join(',')
  }
  else if (workContext.selectionType === 'event' && workContext.eventId) {
    query.event = String(workContext.eventId)
  }
  if (selectedTour.value) query.round = String(selectedTour.value)
  if (selectedJournee.value && selectedJournee.value !== '*') query.gameday = String(selectedJournee.value)
  if (selectedDate.value) query.date = selectedDate.value
  if (selectedTerrain.value) query.pitch = String(selectedTerrain.value)
  if (unlockedOnly.value) query.unlocked = '1'
  const sort = GAMES_PDF_SORT[selectedSort.value]
  if (sort && sort !== 'date') query.sort = sort
  return query
})
// One link per document, in the language of the user (PDF_GOTENBERG.md § 14, 2026-10-29)
const openGamesDocument = (document: 'games-list' | 'scoresheet') => {
  documentsOpen.value = false
  void pdf.openDocument(document, gamesPdfQuery.value)
}
// Public documents of api2: plain links. The pitch grid is always by day, it takes no `sort`.
const publicGamesUrl = (document: 'games-list' | 'games-grid', extra: Record<string, string>) => {
  const { sort, ...query } = gamesPdfQuery.value
  const order = document === 'games-list' && sort ? { sort } : {}
  return pdf.publicUrl(document, { ...query, ...order, ...extra })
}
const openScoresheets = (ids: number[]) => {
  void pdf.openDocument('scoresheet', {
    season: workContext.season || '',
    games: ids.join(','),
    tz: Intl.DateTimeFormat().resolvedOptions().timeZone,
  })
}

// ─── Document export URLs (all games with current filters) ───
// Les fichiers PHP cibles utilisent $urlMode pour ignorer les variables de session
// lorsque des paramètres GET de filtre sont présents (Compet, idEvenement, S).
const docBaseParams = computed(() => {
  const params = new URLSearchParams()
  params.set('S', workContext.season || '')
  params.set('tz', Intl.DateTimeFormat().resolvedOptions().timeZone)
  if (locale.value !== 'fr') params.set('lang', locale.value)

  if (workContext.pageCompetitionCodeAll) {
    // A specific single competition selected → takes priority over event/group
    params.set('Compet', workContext.pageCompetitionCodeAll)
  } else if (workContext.pageEventGroupType === 'event') {
    // Event selected with "All competitions" → pass idEvenement
    params.set('idEvenement', workContext.pageEventGroupValue)
  } else if (workContext.pageEventGroupType === 'group') {
    // Group selected with "All competitions" → pass all group competition codes
    const group = workContext.uniqueGroups.find(g => g.code === workContext.pageEventGroupValue)
    if (group && group.competitions.length > 0) {
      const contextCodes = new Set(workContext.competitionCodes)
      const groupCodes = group.competitions.filter(c => contextCodes.has(c))
      if (groupCodes.length > 0) params.set('Compet', groupCodes.join(','))
    }
  } else if (workContext.selectionType === 'event' && workContext.eventId) {
    // Global work context is an event with no page-level override → pass idEvenement
    params.set('idEvenement', String(workContext.eventId))
  }
  // When no specific filter: pass S alone to trigger urlMode

  if (selectedTour.value) params.set('filtreTour', selectedTour.value)
  if (selectedJournee.value && selectedJournee.value !== '*') params.set('idSelJournee', selectedJournee.value)
  if (selectedDate.value) params.set('filtreJour', selectedDate.value)
  if (selectedTerrain.value) params.set('filtreTerrain', selectedTerrain.value)
  if (unlockedOnly.value) params.set('filtreMatchsNonVerrouilles', 'on')

  const sortMap: Record<string, string> = {
    date_time_terrain: 'Order By a.Date_match, a.Heure_match, a.Terrain, a.Numero_ordre',
    competition_date: 'Order By d.Code_competition, a.Date_match, a.Heure_match, a.Terrain, a.Numero_ordre',
    competition_phase: 'Order By d.Code_competition, d.Niveau, d.Phase, a.Heure_match, a.Terrain, a.Numero_ordre',
    terrain_date: 'Order By a.Terrain, a.Date_match, a.Heure_match, a.Numero_ordre',
    number: 'Order By a.Numero_ordre, a.Date_match, a.Heure_match, a.Terrain',
  }
  if (selectedSort.value && selectedSort.value !== 'date_time_terrain') {
    params.set('orderMatchs', sortMap[selectedSort.value] ?? '')
  }

  return params.toString()
})

// Spreadsheet export (legacy, not a PDF)
const docUrl = (file: string) => `${legacyBase.value}/admin/${file}?${docBaseParams.value}`

// ─── Journee label for dropdown ───
const journeeLabel = (j: GameJournee) => {
  const suffix = j.authorized === false ? ` 🔒` : ''
  if (j.codeTypeclt === 'CP') {
    return `[${j.id}] ${j.codeCompetition} (${j.etape}) ${j.phase || ''}${suffix}`
  }
  return `[${j.id}] ${j.codeCompetition} ${j.dateDebut ? formatDate(j.dateDebut) : ''} ${j.lieu || ''}${suffix}`
}

// ─── Status label ───
// Status as in app2 and on the public site: a finished game not locked yet is « provisional » (orange).
const STATUS_LABELS: Record<GameDisplayStatus, string> = {
  ATT: 'games.status_waiting',
  ON: 'games.status_ongoing',
  PROVISIONAL: 'games.status_provisional',
  END: 'games.status_ended',
}
const statusLabel = (game: Game) => t(STATUS_LABELS[gameDisplayStatus(game.statut, game.validation)])

/** Abbreviated period of a game in progress (`P1`, `OVT 1`), with its full label as title. */
const periodText = (game: Game, short: boolean) => {
  const label = game.statut === 'ON' ? periodLabel(game.periode, short) : null
  return label ? t(`games.period_label.${label.key}`, { n: label.n ?? '' }) : ''
}


const STATUS_CLASSES: Record<GameDisplayStatus, string> = {
  ATT: 'bg-header-100 dark:bg-header-700 text-header-800 dark:text-header-50 border-header-300 dark:border-header-500',
  ON: 'bg-primary-100 dark:bg-primary-800 text-primary-800 dark:text-primary-50 border-primary-300 dark:border-primary-500',
  PROVISIONAL: 'bg-orange-100 dark:bg-orange-800 text-orange-800 dark:text-orange-50 border-orange-300 dark:border-orange-500',
  END: 'bg-success-100 dark:bg-success-800 text-success-800 dark:text-success-50 border-success-300 dark:border-success-500',
}
const statusBtnClass = (game: Game) => STATUS_CLASSES[gameDisplayStatus(game.statut, game.validation)]

// ─── Scoring console (new in-app match console) ───
// Open in a tab. router.resolve() prepends the app base path (/admin2), so the tab targets
// the correct URL.
//
// ONE shared tab for the whole console (window name `scoring`, not `scoring_{id}`): the
// scoring table works on one match at a time, and a per-match name left a trail of stale
// tabs — one per match ever opened. Re-clicking Scoring therefore navigates the existing
// tab to the new match and brings it to the front, instead of piling up windows.
// `focus()` is best-effort: some browsers only honour it for a window this page opened.
const openScoring = (gameId: number) => {
  const { href } = router.resolve(`/games/${gameId}/scoring`)
  const win = window.open(href, 'scoring')
  win?.focus()
}
</script>

<template>
  <div class="space-y-4">
    <!-- Page header -->
    <AdminPageHeader
      :title="t('games.title')"
      :show-all-option="true"
      :competition-filtered-codes="workContext.pageFilteredCompetitionCodes"
      @event-group-change="() => { page = 1 }"
      @competition-change="() => { page = 1 }"
    >
      <template #filters>
        <!-- Tour -->
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-200 mb-1">{{ t('games.filter_round') }}</label>
          <select v-model="selectedTour" class="w-full px-3 py-2 text-sm border rounded-lg focus:ring-2 focus:ring-primary-500" :class="selectedTour ? 'border-warning-400 bg-warning-50 dark:bg-warning-950 text-header-900 dark:text-header-50' : 'border-header-300 dark:border-header-700'">
            <option value="">{{ t('games.all_rounds') }}</option>
            <option v-for="n in 5" :key="n" :value="String(n)">{{ t('games.round_n', { n }) }}</option>
          </select>
        </div>

        <!-- Journee -->
        <div class="min-w-48">
          <label class="block text-sm font-medium text-header-900 dark:text-header-200 mb-1">{{ t('games.filter_journee') }}</label>
          <select v-model="selectedJournee" class="w-full px-3 py-2 text-sm border rounded-lg focus:ring-2 focus:ring-primary-500" :class="selectedJournee !== '*' ? 'border-warning-400 bg-warning-50 dark:bg-warning-950 text-header-900 dark:text-header-50' : 'border-header-300 dark:border-header-700'">
            <option value="*">{{ t('games.all_journees') }}</option>
            <option v-for="j in journees" :key="j.id" :value="String(j.id)">{{ journeeLabel(j) }}</option>
          </select>
        </div>

        <!-- Date -->
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-200 mb-1">{{ t('games.filter_date') }}</label>
          <select v-model="selectedDate" class="w-full px-3 py-2 text-sm border rounded-lg focus:ring-2 focus:ring-primary-500" :class="selectedDate ? 'border-warning-400 bg-warning-50 dark:bg-warning-950 text-header-900 dark:text-header-50' : 'border-header-300 dark:border-header-700'">
            <option value="">{{ t('games.all_dates') }}</option>
            <option v-for="d in availableDates" :key="d" :value="d">{{ formatDate(d) }}</option>
          </select>
        </div>

        <!-- Terrain -->
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-200 mb-1">{{ t('games.filter_terrain') }}</label>
          <select v-model="selectedTerrain" class="w-full px-3 py-2 text-sm border rounded-lg focus:ring-2 focus:ring-primary-500" :class="selectedTerrain ? 'border-warning-400 bg-warning-50 dark:bg-warning-950 text-header-900 dark:text-header-50' : 'border-header-300 dark:border-header-700'">
            <option value="">{{ t('games.all_terrains') }}</option>
            <option v-for="n in 8" :key="n" :value="String(n)">{{ n }}</option>
          </select>
        </div>

        <!-- Sort -->
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-200 mb-1">{{ t('games.filter_sort') }}</label>
          <select v-model="selectedSort" class="w-full px-3 py-2 text-sm border rounded-lg focus:ring-2 focus:ring-primary-500" :class="selectedSort !== 'date_time_terrain' ? 'border-warning-400 bg-warning-50 dark:bg-warning-950 text-header-900 dark:text-header-50' : 'border-header-300 dark:border-header-700'">
            <option value="date_time_terrain">{{ t('games.sort.date_time_terrain') }}</option>
            <option value="competition_date">{{ t('games.sort.competition_date') }}</option>
            <option value="competition_phase">{{ t('games.sort.competition_phase') }}</option>
            <option value="terrain_date">{{ t('games.sort.terrain_date') }}</option>
            <option value="number">{{ t('games.sort.number') }}</option>
          </select>
        </div>

        <!-- Display dropdown: row filter ("Filtres") + optional volunteer-post columns ("Postes") -->
        <div ref="displayRef" class="relative">
          <button
            type="button"
            class="flex items-center gap-1.5 px-3 py-2 text-sm font-medium rounded-lg border"
            :class="activeDisplayCount > 0 ? 'text-primary-700 dark:text-primary-200 border-primary-400 bg-primary-50 dark:bg-primary-950' : 'text-header-900 dark:text-header-200 bg-white dark:bg-header-900 border-header-300 dark:border-header-700 hover:bg-header-50 dark:hover:bg-header-800'"
            @click="displayOpen = !displayOpen"
          >
            <UIcon name="heroicons:adjustments-horizontal" class="w-5 h-5" />
            {{ t('games.display.title') }}
            <span v-if="activeDisplayCount > 0" class="inline-flex items-center justify-center min-w-5 h-5 px-1 text-sm font-semibold text-white bg-primary-600 rounded-full">{{ activeDisplayCount }}</span>
            <UIcon name="heroicons:chevron-down" class="w-4 h-4 transition-transform" :class="{ 'rotate-180': displayOpen }" />
          </button>
          <div v-show="displayOpen" class="absolute z-20 mt-1 w-60 bg-white dark:bg-header-900 border border-header-200 dark:border-header-700 rounded-lg shadow-lg py-1 right-0">
            <!-- Filtres -->
            <div class="px-3 py-1 text-xs font-semibold text-header-900 dark:text-header-300 uppercase tracking-wider">{{ t('games.display.filters_section') }}</div>
            <label class="flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 cursor-pointer hover:bg-header-50 dark:hover:bg-header-800">
              <input v-model="unlockedOnly" type="checkbox" class="rounded border-header-300 dark:border-header-700 text-primary-600">
              {{ t('games.unlocked_only') }}
            </label>
            <!-- Postes -->
            <div class="mt-1 px-3 py-1 text-xs font-semibold text-header-900 dark:text-header-300 uppercase tracking-wider border-t border-header-100 dark:border-header-800">{{ t('games.display.posts_section') }}</div>
            <label
              v-for="col in postColumns"
              :key="col.key"
              class="flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 cursor-pointer hover:bg-header-50 dark:hover:bg-header-800"
            >
              <input v-model="col.model.value" type="checkbox" class="rounded border-header-300 dark:border-header-700 text-primary-600">
              {{ t(col.labelKey) }}
            </label>
          </div>
        </div>

        <!-- Loading spinner -->
        <UIcon v-if="loading" name="heroicons:arrow-path" class="w-5 h-5 text-primary-500 animate-spin" />
      </template>
    </AdminPageHeader>

    <!-- Competition ended banner -->
    <UAlert
      v-if="isAllCompetitionsEnded"
      icon="i-heroicons-lock-closed"
      color="warning"
      variant="soft"
      :title="t('competition.ended_title')"
      :description="t('competition.ended_description')"
    />

    <!-- ═══════ TOOLBAR ═══════ -->
    <AdminToolbar
      v-model:search="searchQuery"
      :search-placeholder="t('games.search_placeholder')"
      :add-label="t('games.add')"
      add-perm="games.edit"
      :show-add="canEdit && hasContextFilter && !isAllCompetitionsEnded"
      :selected-count="selectedIds.length"
      @add="openAddModal"
    >
      <template #left>
        <!-- Total count (when nothing selected) -->
        <span v-if="selectedIds.length === 0 && total > 0" class="text-sm text-header-900 dark:text-header-300">
          <template v-if="unlockedOnly">
            {{ t('games.filtered', { filtered: filteredGames.length, total }) }}
          </template>
          <template v-else>
            {{ t('games.total', { count: total }) }}
          </template>
        </span>

        <button
          v-if="canEdit && selectedIds.length === 0 && games.length > 0 && !isAllCompetitionsEnded"
          type="button"
          class="px-3 py-2 border border-header-300 dark:border-header-700 text-header-900 dark:text-header-50 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 transition-colors text-sm flex items-center gap-1"
          @click="openStartersModal"
        >
          <UIcon name="heroicons:user-group" class="w-5 h-5" />
          {{ t('games.init_starters.button') }}
        </button>

        <!-- Bulk actions dropdown -->
        <RightsBadge v-if="canSelect && selectedIds.length > 0" perm="games.select" />
        <div v-if="canSelect && selectedIds.length > 0" ref="bulkActionsRef" class="relative">
          <button
            class="flex items-center gap-1.5 px-3 py-2 text-sm font-medium text-primary-700 dark:text-primary-200 bg-primary-50 dark:bg-primary-900 border border-primary-200 dark:border-primary-700 rounded-lg hover:bg-primary-100 dark:hover:bg-primary-800"
            @click="bulkActionsOpen = !bulkActionsOpen"
          >
            <UIcon name="heroicons:bolt" class="w-6 h-6" />
            {{ t('games.bulk.actions') }}
            <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-sm font-medium bg-primary-100 dark:bg-primary-800 text-primary-800 dark:text-primary-100">
              {{ selectedIds.length }}
            </span>
            <UIcon name="heroicons:chevron-down" class="w-6 h-6 transition-transform" :class="{ 'rotate-180': bulkActionsOpen }" />
          </button>
          <div v-show="bulkActionsOpen" class="absolute z-20 mt-1 w-72 bg-white dark:bg-header-900 border border-header-200 dark:border-header-700 rounded-lg shadow-lg py-1 left-0">
            <!-- ── Toggle section ── -->
            <div class="px-3 py-1 text-xs font-semibold text-header-900 dark:text-header-300 uppercase tracking-wider">{{ t('games.bulk.toggle_section') }}</div>
            <button
              class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
              @click="bulkPublishConfirmOpen = true; bulkActionsOpen = false"
            >
              <UIcon name="heroicons:eye" class="w-5 h-5 text-success-500" />
              {{ t('games.bulk.publish') }}
            </button>
            <button
              v-if="canLock"
              class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
              @click="bulkLockConfirmOpen = true; bulkActionsOpen = false"
            >
              <UIcon name="heroicons:lock-closed" class="w-5 h-5 text-primary-600" />
              {{ t('games.bulk.lock') }}
            </button>
            <button
              v-if="canLock"
              class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
              @click="bulkLockPublishConfirmOpen = true; bulkActionsOpen = false"
            >
              <UIcon name="heroicons:lock-closed" class="w-5 h-5 text-purple-600" />
              {{ t('games.bulk.lock_publish') }}
            </button>
            <button
              class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
              @click="bulkTogglePrinted(); bulkActionsOpen = false"
            >
              <UIcon name="heroicons:printer" class="w-5 h-5 text-header-900 dark:text-header-300" />
              {{ t('games.bulk.toggle_printed') }}
            </button>

            <!-- ── Edit section ── -->
            <div class="border-t border-header-100 dark:border-header-800 my-1" />
            <div class="px-3 py-1 text-xs font-semibold text-header-900 dark:text-header-300 uppercase tracking-wider">{{ t('games.bulk.edit_section') }}</div>
            <button
              class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
              @click="bulkAutoAssignConfirmOpen = true; bulkActionsOpen = false"
            >
              <UIcon name="heroicons:cpu-chip" class="w-5 h-5 text-emerald-600" />
              {{ t('games.bulk.auto_assign') }}
            </button>
            <button
              class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
              @click="bulkCancelAssignConfirmOpen = true; bulkActionsOpen = false"
            >
              <UIcon name="heroicons:x-circle" class="w-5 h-5 text-warning-500" />
              {{ t('games.bulk.cancel_assign') }}
            </button>
            <button
              class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
              @click="openBulkChangeJournee"
            >
              <UIcon name="heroicons:arrow-right-circle" class="w-5 h-5 text-indigo-600" />
              {{ t('games.bulk.change_journee') }}
            </button>
            <button
              class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
              @click="openBulkRenumber"
            >
              <UIcon name="heroicons:hashtag" class="w-5 h-5 text-orange-600" />
              {{ t('games.bulk.renumber') }}
            </button>
            <button
              class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
              @click="openBulkChangeDate"
            >
              <UIcon name="heroicons:calendar" class="w-5 h-5 text-primary-600" />
              {{ t('games.bulk.change_date') }}
            </button>
            <button
              class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
              @click="openBulkIncrementTime"
            >
              <UIcon name="heroicons:clock" class="w-5 h-5 text-teal-600" />
              {{ t('games.bulk.increment_time') }}
            </button>
            <button
              class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
              @click="openBulkChangeGroup"
            >
              <UIcon name="heroicons:arrow-path" class="w-5 h-5 text-amber-700" />
              {{ t('games.bulk.change_group') }}
            </button>
            <button
              class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
              @click="bulkDuplicateConfirmOpen = true; bulkActionsOpen = false"
            >
              <UIcon name="heroicons:document-duplicate" class="w-5 h-5 text-cyan-600" />
              {{ t('games.bulk.duplicate') }}
            </button>

            <!-- ── Documents section ── -->
            <div class="border-t border-header-100 dark:border-header-800 my-1" />
            <div class="px-3 py-1 text-xs font-semibold text-header-900 dark:text-header-300 uppercase tracking-wider">{{ t('games.bulk.documents_section') }}</div>
            <button
              class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
              @click="openBulkMatchSheets"
            >
              <UIcon name="heroicons:document-text" class="w-5 h-5 text-danger-600" />
              {{ t('games.bulk.match_sheets') }}
            </button>

            <!-- ── Danger section ── -->
            <div class="border-t border-header-100 dark:border-header-800 my-1" />
            <button
              class="w-full flex items-center gap-2 px-4 py-2 text-sm text-danger-600 hover:bg-danger-50"
              @click="bulkDeleteConfirmOpen = true; bulkActionsOpen = false"
            >
              <UIcon name="heroicons:trash" class="w-5 h-5" />
              {{ t('games.bulk.delete') }}
            </button>
          </div>
        </div>
      </template>
      <template #before-search>
        <!-- Refresh button -->
        <button
          class="flex items-center gap-1.5 px-3 py-2 text-sm font-medium text-header-900 dark:text-header-50 bg-white dark:bg-header-900 border border-header-300 dark:border-header-700 rounded-lg hover:bg-header-50 dark:hover:bg-header-800"
          :title="t('common.refresh')"
          @click="loadGames"
        >
          <UIcon name="heroicons:arrow-path" class="w-5 h-5 text-header-900 dark:text-header-300" />
        </button>

        <!-- Conflict detection toolbar toggle -->
        <button
          class="flex items-center gap-1.5 px-3 py-2 text-sm font-medium rounded-lg border"
          :class="conflictBarOpen || selectedTeam ? 'text-warning-700 bg-warning-50 border-warning-400' : 'text-header-900 dark:text-header-50 bg-white dark:bg-header-900 border-header-300 dark:border-header-700 hover:bg-header-50 dark:hover:bg-header-800'"
          :title="t('games.conflict_toolbar_title')"
          @click="conflictBarOpen ? (conflictBarOpen = false, selectedTeam = '', teamSearchInput = '') : (conflictBarOpen = true)"
        >
          <UIcon name="heroicons:shield-exclamation" class="w-5 h-5" :class="conflictBarOpen || selectedTeam ? 'text-warning-500' : 'text-header-900 dark:text-header-300'" />
          <UIcon name="heroicons:chevron-down" class="w-4 h-4 transition-transform" :class="{ 'rotate-180': conflictBarOpen }" />
        </button>

        <!-- Pitches view toggle (§ 2.7) -->
        <button
          class="flex items-center gap-1.5 px-3 py-2 text-sm font-medium rounded-lg border"
          :class="pitchView ? 'text-primary-700 bg-primary-50 border-primary-400 dark:text-primary-200 dark:bg-primary-950' : 'text-header-900 dark:text-header-50 bg-white dark:bg-header-900 border-header-300 dark:border-header-700 hover:bg-header-50 dark:hover:bg-header-800'"
          :title="t('games.pitch_view_title')"
          :aria-pressed="pitchView"
          data-testid="pitch-view-toggle"
          @click="pitchView = !pitchView"
        >
          <UIcon name="heroicons:view-columns" class="w-5 h-5" :class="pitchView ? 'text-primary-500' : 'text-header-900 dark:text-header-300'" />
          <span class="hidden sm:inline">{{ t('games.pitch_view') }}</span>
        </button>

        <!-- Documents dropdown (all games with current filters) -->
        <div v-if="hasContextFilter" ref="documentsRef" class="relative">
          <button
            class="flex items-center gap-1.5 px-3 py-2 text-sm font-medium text-header-900 dark:text-header-50 bg-white dark:bg-header-900 border border-header-300 dark:border-header-700 rounded-lg hover:bg-header-50 dark:hover:bg-header-800"
            @click="documentsOpen = !documentsOpen"
          >
            <UIcon name="heroicons:document-arrow-down" class="w-5 h-5 text-header-900 dark:text-header-300" />
            {{ t('games.documents.title') }}
            <UIcon name="heroicons:chevron-down" class="w-4 h-4 transition-transform" :class="{ 'rotate-180': documentsOpen }" />
          </button>
          <div v-show="documentsOpen" class="absolute z-20 mt-1 w-64 bg-white dark:bg-header-900 border border-header-200 dark:border-header-700 rounded-lg shadow-lg py-1 right-0">
            <div class="px-3 py-1 text-xs font-semibold text-header-900 dark:text-header-300 uppercase tracking-wider">{{ t('games.documents.admin_section') }}</div>
            <button
              type="button"
              class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
              @click="openGamesDocument('games-list')"
            >
              <UIcon name="heroicons:document-text" class="w-5 h-5 text-primary-600" />
              {{ t('games.documents.game_list') }}
            </button>
            <button
              type="button"
              class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
              @click="openGamesDocument('scoresheet')"
            >
              <UIcon name="heroicons:document-duplicate" class="w-5 h-5 text-danger-600" />
              {{ t('games.documents.scoresheets_all') }}
            </button>
            <a
              :href="docUrl('tableau_openspout.php')"
              target="_blank"
              class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
              @click="documentsOpen = false"
            >
              <UIcon name="heroicons:table-cells" class="w-5 h-5 text-success-500" />
              {{ t('games.documents.export_ods') }}
            </a>
            <div class="border-t border-header-100 dark:border-header-800 my-1" />
            <div class="px-3 py-1 text-xs font-semibold text-header-900 dark:text-header-300 uppercase tracking-wider">{{ t('games.documents.public_section') }}</div>
            <a
              :href="publicGamesUrl('games-list', {})"
              target="_blank"
              class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
              @click="documentsOpen = false"
            >
              <UIcon name="heroicons:document-text" class="w-5 h-5 text-header-900 dark:text-header-300" />
              {{ t('games.documents.public_list') }}
            </a>
            <div class="border-t border-header-100 dark:border-header-800 my-1" />
            <div class="px-3 py-1 text-xs font-semibold text-header-900 dark:text-header-300 uppercase tracking-wider">{{ t('games.documents.pitches_section') }}</div>
            <a
              :href="publicGamesUrl('games-grid', { view: 'teams' })"
              target="_blank"
              class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
              @click="documentsOpen = false"
            >
              <UIcon name="heroicons:table-cells" class="w-5 h-5 text-header-900 dark:text-header-300" />
              {{ t('games.documents.pitches_teams') }}
            </a>
            <a
              :href="publicGamesUrl('games-grid', { view: 'phases' })"
              target="_blank"
              class="w-full flex items-center gap-2 px-4 py-2 text-sm text-header-900 dark:text-header-50 hover:bg-header-50 dark:hover:bg-header-800"
              @click="documentsOpen = false"
            >
              <UIcon name="heroicons:table-cells" class="w-5 h-5 text-header-900 dark:text-header-300" />
              {{ t('games.documents.pitches_phases') }}
            </a>
          </div>
        </div>
      </template>
    </AdminToolbar>

    <!-- ═══════ CONFLICT DETECTION TOOLBAR ═══════ -->
    <div v-if="conflictBarOpen" class="flex flex-wrap items-center gap-3 px-3 py-2 bg-white dark:bg-header-900 rounded-lg shadow border border-primary-100">
      <!-- Prev / dropdown / Next navigation -->
      <div class="flex items-center gap-1">
        <button
          class="p-2 rounded-lg border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-300 disabled:opacity-30"
          :disabled="availableTeams.length === 0"
          :title="t('games.team_prev')"
          @click="selectPrevTeam"
        >
          <UIcon name="heroicons:chevron-left" class="w-5 h-5" />
        </button>

        <!-- Team dropdown -->
        <div ref="teamSearchRef" class="relative">
          <button
            class="flex items-center justify-between gap-1.5 px-3 py-2 text-sm font-medium rounded-lg border min-w-62.5"
            :class="selectedTeam ? 'text-primary-700 bg-primary-50 border-primary-400' : 'text-header-900 dark:text-header-50 bg-white dark:bg-header-900 border-header-300 dark:border-header-700 hover:bg-header-50 dark:hover:bg-header-800'"
            @click="teamSearchOpen = !teamSearchOpen"
          >
            <span class="flex items-center gap-1.5 min-w-0">
              <UIcon
                :name="selectedTeamEntity?.isReferee ? 'heroicons:identification' : selectedTeamEntity?.isPlaceholder ? 'heroicons:clock' : 'heroicons:user-group'"
                class="w-5 h-5 shrink-0"
                :class="selectedTeam ? (selectedTeamEntity?.isReferee ? 'text-info-600' : selectedTeamEntity?.isPlaceholder ? 'text-orange-700' : 'text-primary-500') : 'text-header-600 dark:text-header-300'"
              />
              <span
                class="truncate"
                :class="selectedTeamEntity?.isPlaceholder ? 'italic text-orange-700' : selectedTeamEntity?.isReferee ? 'text-info-700' : ''"
              >{{ selectedTeamEntity?.label || t('games.filter_team') }}</span>
              <span
                v-if="selectedTeamEntity?.isReferee"
                class="ml-1 shrink-0 px-1.5 py-0.5 rounded-full bg-info-100 text-info-700 text-xs font-semibold"
                :title="t('games.referee_assignments', { count: selectedTeamEntity.refereeCount ?? 0 })"
              >{{ selectedTeamEntity.refereeCount }}</span>
            </span>
            <button v-if="selectedTeam" class="ml-0.5 p-1 shrink-0 text-primary-500 hover:text-primary-700" :title="t('common.all')" @click.stop="selectedTeam = ''; teamSearchInput = ''">
              <UIcon name="heroicons:x-mark" class="w-5 h-5" />
            </button>
            <UIcon v-else name="heroicons:chevron-down" class="w-4 h-4 transition-transform" :class="{ 'rotate-180': teamSearchOpen }" />
          </button>
          <div v-show="teamSearchOpen" class="absolute z-30 mt-1 w-64 bg-white dark:bg-header-900 border border-header-200 dark:border-header-700 rounded-lg shadow-lg left-0 flex flex-col">
            <div class="p-2 border-b border-header-100 dark:border-header-800">
              <input
                v-model="teamSearchInput"
                type="text"
                :placeholder="t('games.search_team_placeholder')"
                class="w-full px-2 py-1.5 text-sm border border-header-300 dark:border-header-700 rounded focus:ring-1 focus:ring-primary-400 focus:outline-none"
                @click.stop
              >
            </div>
            <div class="max-h-72 overflow-y-auto py-1">
              <!-- All teams option -->
              <button
                class="w-full flex items-center gap-2 px-3 py-1.5 text-sm text-left hover:bg-header-50 dark:hover:bg-header-800"
                :class="!selectedTeam ? 'font-medium text-primary-700' : 'text-header-900 dark:text-header-200'"
                @click="selectedTeam = ''; teamSearchInput = ''; teamSearchOpen = false"
              >
                <UIcon name="heroicons:users" class="w-4 h-4 text-header-900 dark:text-header-300 shrink-0" />
                {{ t('games.all_teams') }}
              </button>

              <!-- Real teams -->
              <template v-if="filteredTeamOptions.some(e => e.kind === 'team')">
                <div v-if="filteredTeamOptions.some(e => e.kind !== 'team')" class="px-3 pt-2 pb-0.5 text-xs font-semibold text-header-900 dark:text-header-300 uppercase tracking-wider">
                  {{ t('games.teams_assigned') }}
                </div>
                <button
                  v-for="entity in filteredTeamOptions.filter(e => e.kind === 'team')"
                  :key="entity.code"
                  class="w-full flex items-center gap-2 px-3 py-1.5 text-sm text-left hover:bg-header-50 dark:hover:bg-header-800 truncate"
                  :class="selectedTeam === entity.code ? 'font-medium text-primary-700 bg-primary-50' : 'text-header-900 dark:text-header-50'"
                  @click="selectedTeam = entity.code; teamSearchInput = ''; teamSearchOpen = false"
                >
                  <UIcon name="heroicons:user-group" class="w-4 h-4 text-header-900 dark:text-header-300 shrink-0" />
                  {{ entity.label }}
                </button>
              </template>

              <!-- Nominative referees (people, identified by matricule; club not shown) -->
              <template v-if="filteredTeamOptions.some(e => e.kind === 'referee' && e.refereeNominative)">
                <div class="px-3 pt-2 pb-0.5 text-xs font-semibold text-header-900 dark:text-header-300 uppercase tracking-wider border-t border-header-100 dark:border-header-800 mt-1">
                  {{ t('games.referees_nominative_section') }}
                </div>
                <button
                  v-for="entity in filteredTeamOptions.filter(e => e.kind === 'referee' && e.refereeNominative)"
                  :key="entity.code"
                  class="w-full flex items-center gap-2 px-3 py-1.5 text-sm text-left hover:bg-info-50 truncate"
                  :class="selectedTeam === entity.code ? 'font-medium text-info-700 bg-info-50' : 'text-header-900 dark:text-header-50'"
                  @click="selectedTeam = entity.code; teamSearchInput = ''; teamSearchOpen = false"
                >
                  <UIcon name="heroicons:identification" class="w-4 h-4 text-info-500 shrink-0" />
                  <span class="truncate">{{ entity.label }}</span>
                  <span
                    class="ml-auto shrink-0 px-1.5 py-0.5 rounded-full bg-info-100 text-info-700 text-xs font-semibold"
                    :title="t('games.referee_assignments', { count: entity.refereeCount ?? 0 })"
                  >{{ entity.refereeCount }}</span>
                </button>
              </template>

              <!-- Team-designated referees (matric=0, e.g. "RKV I") -->
              <template v-if="filteredTeamOptions.some(e => e.kind === 'referee' && !e.refereeNominative)">
                <div class="px-3 pt-2 pb-0.5 text-xs font-semibold text-header-900 dark:text-header-300 uppercase tracking-wider border-t border-header-100 dark:border-header-800 mt-1">
                  {{ t('games.referees_team_section') }}
                </div>
                <button
                  v-for="entity in filteredTeamOptions.filter(e => e.kind === 'referee' && !e.refereeNominative)"
                  :key="entity.code"
                  class="w-full flex items-center gap-2 px-3 py-1.5 text-sm text-left hover:bg-info-50 truncate"
                  :class="selectedTeam === entity.code ? 'font-medium text-info-700 bg-info-50' : 'text-header-900 dark:text-header-50'"
                  @click="selectedTeam = entity.code; teamSearchInput = ''; teamSearchOpen = false"
                >
                  <UIcon name="heroicons:flag" class="w-4 h-4 text-info-500 shrink-0" />
                  <span class="truncate">{{ entity.label }}</span>
                  <span
                    class="ml-auto shrink-0 px-1.5 py-0.5 rounded-full bg-info-100 text-info-700 text-xs font-semibold"
                    :title="t('games.referee_assignments', { count: entity.refereeCount ?? 0 })"
                  >{{ entity.refereeCount }}</span>
                </button>
              </template>

              <!-- Placeholders -->
              <template v-if="filteredTeamOptions.some(e => e.isPlaceholder)">
                <div class="px-3 pt-2 pb-0.5 text-xs font-semibold text-header-900 dark:text-header-300 uppercase tracking-wider border-t border-header-100 dark:border-header-800 mt-1">
                  {{ t('games.teams_placeholder') }}
                </div>
                <button
                  v-for="entity in filteredTeamOptions.filter(e => e.isPlaceholder)"
                  :key="entity.code"
                  class="w-full flex items-center gap-2 px-3 py-1.5 text-sm text-left hover:bg-orange-50 truncate"
                  :class="selectedTeam === entity.code ? 'font-medium text-orange-700 bg-orange-50' : 'text-orange-700'"
                  @click="selectedTeam = entity.code; teamSearchInput = ''; teamSearchOpen = false"
                >
                  <UIcon name="heroicons:clock" class="w-4 h-4 text-orange-600 shrink-0" />
                  <span class="italic">{{ entity.label }}</span>
                  <span class="ml-auto text-xs text-header-600 dark:text-header-300 font-mono shrink-0">{{ entity.code }}</span>
                </button>
              </template>

              <div v-if="filteredTeamOptions.length === 0" class="px-3 py-2 text-sm text-header-900 dark:text-header-300 italic">
                {{ t('common.no_results') }}
              </div>
            </div>
          </div>
        </div>

        <span class="text-sm text-header-900 dark:text-header-50 min-w-10 text-center">
          <template v-if="selectedTeam && selectedTeamIndex >= 0">{{ selectedTeamIndex + 1 }}/{{ availableTeams.length }}</template>
          <template v-else>—</template>
        </span>
        <button
          class="p-2 rounded-lg border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-300 disabled:opacity-30"
          :disabled="availableTeams.length === 0"
          :title="t('games.team_next')"
          @click="selectNextTeam"
        >
          <UIcon name="heroicons:chevron-right" class="w-5 h-5" />
        </button>
      </div>

      <!-- Rest threshold -->
      <div class="flex items-center gap-1.5 text-sm text-header-900 dark:text-header-50" :title="t('games.rest_threshold_tooltip')">
        <UIcon name="heroicons:clock" class="w-4 h-4 text-warning-500 shrink-0" />
        <label class="whitespace-nowrap cursor-help">{{ t('games.rest_threshold') }}</label>
        <input
          v-model.number="restMinutes"
          type="number"
          min="1"
          max="240"
          :title="t('games.rest_threshold_tooltip')"
          class="w-14 px-1.5 py-1 text-sm border border-header-300 dark:border-header-700 rounded focus:ring-1 focus:ring-primary-400 focus:outline-none text-center"
        >
        <span>{{ t('games.rest_minutes') }}</span>
      </div>

      <!-- Terrain min interval threshold -->
      <div class="flex items-center gap-1.5 text-sm text-header-900 dark:text-header-50" :title="t('games.terrain_interval_tooltip')">
        <UIcon name="heroicons:map-pin" class="w-4 h-4 text-danger-500 shrink-0" />
        <label class="whitespace-nowrap cursor-help">{{ t('games.terrain_interval') }}</label>
        <input
          v-model.number="terrainMinInterval"
          type="number"
          min="1"
          max="240"
          :title="t('games.terrain_interval_tooltip')"
          class="w-14 px-1.5 py-1 text-sm border border-header-300 dark:border-header-700 rounded focus:ring-1 focus:ring-primary-400 focus:outline-none text-center"
        >
        <span>{{ t('games.rest_minutes') }}</span>
      </div>

      <!-- Divider -->
      <div class="h-5 w-px bg-header-200 dark:bg-header-700 hidden sm:block" />

      <!-- Legend -->
      <div class="flex flex-wrap items-center gap-3 text-sm text-header-900 dark:text-header-50">
        <span class="flex items-center gap-1.5">
          <span class="inline-block w-3 h-3 rounded-sm bg-danger-200 border border-danger-400 shrink-0" />
          {{ t('games.team_conflict') }}
        </span>
        <span class="flex items-center gap-1.5">
          <span class="inline-block w-3 h-3 rounded-sm bg-warning-200 border border-warning-400 shrink-0" />
          {{ t('games.team_rest_warning') }}
        </span>
        <!-- Terrain double-booking: global, independent of the selected team -->
        <span
          class="flex items-center gap-1.5"
          :class="terrainConflictGameIds.size ? 'text-danger-700 dark:text-danger-300 font-medium' : ''"
          :title="t('games.terrain_conflict_tooltip')"
        >
          <UIcon name="heroicons:map-pin" class="w-4 h-4 text-danger-500 shrink-0" />
          {{ t('games.terrain_conflict') }}
          <span
            v-if="terrainConflictGameIds.size"
            class="px-1.5 py-0.5 rounded-full bg-danger-100 text-danger-700 text-xs font-semibold"
          >{{ terrainConflictGameIds.size }}</span>
        </span>
      </div>

      <!-- Close -->
      <button
        class="ml-auto p-2 text-header-600 dark:text-header-300 hover:text-header-900 dark:hover:text-header-50"
        :title="t('common.close')"
        @click="conflictBarOpen = false; selectedTeam = ''; teamSearchInput = ''"
      >
        <UIcon name="heroicons:x-mark" class="w-5 h-5" />
      </button>
    </div>

    <!-- ═══════ PITCHES VIEW ═══════ -->
    <GamesPitchView
      v-if="pitchView"
      :games="filteredGames"
      :conflict-ids="pitchViewConflictIds"
      :min-interval="terrainMinInterval"
      :show-referees="showReferees"
      :show-shotclock="showShotclock"
      @open="openPitchGame"
    />

    <!-- ═══════ DESKTOP TABLE ═══════ -->
    <div v-if="!pitchView" class="hidden lg:block bg-white dark:bg-header-900 rounded-lg shadow">
      <div class="sticky-thead">
        <table class="font-ops min-w-full divide-y divide-header-200 dark:divide-header-700 text-sm">
          <thead class="bg-header-50 dark:bg-header-800">
            <tr>
              <!-- Checkbox -->
              <th v-if="canSelect" class="w-8 px-1 py-2">
                <input
                  type="checkbox"
                  class="rounded border-header-300 dark:border-header-700"
                  :checked="selectedIds.length === filteredGames.length && filteredGames.length > 0"
                  :indeterminate="selectedIds.length > 0 && selectedIds.length < filteredGames.length"
                  @change="toggleSelectAll"
                >
              </th>
              <!-- Publication -->
              <th v-if="showPublicationColumn" class="w-8 px-1 py-2 text-center"><UIcon name="heroicons:eye" class="w-6 h-6" /><RightsBadge perm="games.publicationColumns" /></th>
              <!-- N° -->
              <th class="w-10 px-1 py-2 text-center text-header-900 dark:text-header-50 font-medium">{{ t('games.field.number') }}</th>
              <!-- Actions -->
              <th v-if="canEdit" class="w-10 px-1 py-2 text-center text-header-900 dark:text-header-50 font-medium">{{ t('games.field.actions') }}</th>
              <!-- Scoresheets -->
              <th v-if="canEdit || canEditScores" class="w-10 px-1 py-2 text-center text-header-900 dark:text-header-50 font-medium">{{ t('games.field.actions') }}</th>
              <!-- Time -->
              <th class="px-1 py-2 text-left text-header-900 dark:text-header-50 font-medium">{{ t('games.field.date_time') }}</th>
              <!-- Terrain -->
              <th class="w-8 px-1 py-2 text-center text-header-900 dark:text-header-50 font-medium">{{ t('games.field.terrain') }}</th>
              <!-- Cat -->
              <th class="px-1 py-2 text-left text-header-900 dark:text-header-50 font-medium">{{ t('games.field.category') }}</th>
              <!-- Phase (conditional) -->
              <th v-if="phaseLibelle" class="px-1 py-2 text-left text-header-900 dark:text-header-50 font-medium">{{ t('games.field.phase') }}</th>
              <!-- Type -->
              <th class="w-8 px-1 py-2 text-center text-header-900 dark:text-header-50 font-medium">{{ t('games.field.type') }}</th>
              <!-- Code (conditional) -->
              <th v-if="phaseLibelle" class="px-1 py-2 text-left text-header-900 dark:text-header-50 font-medium">{{ t('games.field.code') }}</th>
              <!-- Code (non-phaseLibelle) -->
              <th v-if="!phaseLibelle" class="px-1 py-2 text-left text-header-900 dark:text-header-50 font-medium">{{ t('games.field.code') }}</th>
              <!-- Lieu (non-phaseLibelle) -->
              <th v-if="!phaseLibelle" class="px-1 py-2 text-left text-header-900 dark:text-header-50 font-medium">{{ t('games.field.location') }}</th>
              <!-- Team A -->
              <th class="px-1 py-2 text-right text-header-900 dark:text-header-50 font-medium">{{ t('games.field.team_a') }}</th>
              <!-- Score A -->
              <th class="w-8 px-1 py-2 text-center text-header-900 dark:text-header-50 font-medium">{{ t('games.field.score_a') }} <RightsBadge perm="games.score" /></th>
              <!-- Lock -->
              <th class="w-10 px-1 py-2 text-center text-header-900 dark:text-header-50 font-medium">{{ t('games.field.lock') }} <RightsBadge perm="games.lock" /></th>
              <!-- Score B -->
              <th class="w-8 px-1 py-2 text-center text-header-900 dark:text-header-50 font-medium">{{ t('games.field.score_b') }}</th>
              <!-- Team B -->
              <th class="px-1 py-2 text-left text-header-900 dark:text-header-50 font-medium">{{ t('games.field.team_b') }}</th>
              <!-- Referees: one column, principal above secondary -->
              <th v-if="showReferees" class="px-1 py-2 text-left text-header-900 dark:text-header-50 font-medium">{{ t('games.show_referees') }}</th>
              <!-- Shotclock (optional column) -->
              <th v-if="showShotclock" class="px-1 py-2 text-left text-header-900 dark:text-header-50 font-medium">{{ t('games.field.shotclock') }}</th>
              <!-- Printed -->
              <th v-if="showPrintedColumn" class="w-8 px-1 py-2 text-center"><UIcon name="heroicons:inbox-arrow-down" class="w-6 h-6" /></th>
              <!-- Delete -->
              <th v-if="canEdit" class="w-8 px-1 py-2" />
            </tr>
          </thead>
          <tbody class="bg-white dark:bg-header-900 divide-y divide-header-200 dark:divide-header-700">
            <!-- Loading -->
            <tr v-if="loading && games.length === 0">
              <td :colspan="tableColspan" class="px-4 py-8 text-center text-header-900 dark:text-header-300">
                <UIcon name="heroicons:arrow-path" class="w-6 h-6 animate-spin mx-auto mb-2" />
                {{ t('common.loading') }}
              </td>
            </tr>
            <!-- Empty: no context selected -->
            <tr v-else-if="!hasContextFilter">
              <td :colspan="tableColspan" class="px-4 py-12 text-center text-header-900 dark:text-header-300">
                <UIcon name="heroicons:funnel" class="w-8 h-8 mx-auto mb-2 opacity-40" />
                <div class="text-sm">{{ t('games.select_context') }}</div>
              </td>
            </tr>
            <!-- Empty: no results -->
            <tr v-else-if="filteredGames.length === 0">
              <td :colspan="tableColspan" class="px-4 py-8 text-center text-header-900 dark:text-header-300">
                {{ t('games.no_results') }}
              </td>
            </tr>
            <!-- Rows -->
            <tr
              v-for="g in filteredGames"
              :key="g.id"
              class="hover:bg-header-50 dark:hover:bg-header-800"
              :class="{
                'bg-primary-50 dark:bg-primary-950': selectedIds.includes(g.id),
                'bg-amber-50/50 dark:bg-amber-950/40': isLocked(g) && !teamConflictGameIds.has(g.id) && !terrainConflictGameIds.has(g.id) && !teamRestWarningGameIds.has(g.id),
                'bg-danger-100 dark:bg-danger-950 border-l-2 border-danger-400': teamConflictGameIds.has(g.id) || terrainConflictGameIds.has(g.id),
                'bg-warning-100 dark:bg-warning-950 border-l-2 border-warning-400': !teamConflictGameIds.has(g.id) && !terrainConflictGameIds.has(g.id) && teamRestWarningGameIds.has(g.id),
              }"
            >
              <!-- Checkbox -->
              <td v-if="canSelect" class="px-1 py-1" @click.stop>
                <input
                  type="checkbox"
                  class="rounded border-header-300 dark:border-header-700"
                  :checked="selectedIds.includes(g.id)"
                  @change="toggleSelect(g.id)"
                >
              </td>

              <!-- Publication toggle -->
              <td v-if="showPublicationColumn" class="px-1 py-1 text-center">
                <AdminToggleButton
                  :active="g.publication === 'O'"
                  active-icon="heroicons:eye-solid"
                  inactive-icon="heroicons:eye-slash"
                  active-color="success"
                  size="md"
                  :active-title="t('games.published')"
                  :inactive-title="t('games.unpublished')"
                  :disabled="!canEdit || !g.authorized"
                  @toggle="togglePublication(g)"
                />
              </td>

              <!-- N° (inline editable) -->
              <td class="px-1 py-1 text-center">
                <template v-if="editingCell?.id === g.id && editingCell.field === 'Numero_ordre'">
                  <input
                    :id="`inline-${g.id}-Numero_ordre`"
                    v-model="editingValue" v-inline-focus
                    type="tel"
                    maxlength="4"
                    class="w-10 px-0.5 py-0 text-sm text-center border border-primary-400 rounded"
                    @keydown="handleInlineKeydown"
                    @blur="saveInlineEdit"
                  >
                </template>
                <template v-else>
                  <span
                    :class="isGameEditable(g) ? 'editable-cell' : ''"
                    @click="startInlineEdit(g, 'Numero_ordre')"
                  >{{ g.numeroOrdre ?? '' }}</span>
                </template>
              </td>

              <!-- Actions -->
              <td v-if="canEdit" class="px-1 py-1 text-center" @click.stop>
                <button v-if="!isLocked(g) && g.authorized" :title="t('common.edit')" class="p-1.5 text-primary-600 hover:text-primary-800" @click="openEditModal(g)">
                  <UIcon name="heroicons:pencil" class="w-6 h-6" />
                  <br>
                  <span class="text-sm text-header-900 dark:text-header-50">Edit</span>
                </button>
              </td>
              <td v-if="canEdit || canEditScores" class="px-1 py-1 text-center" @click.stop>
                <div class="flex items-center text-center gap-0.5">
                  <button v-if="canEdit && g.authorized" type="button" :title="t('games.scoresheet_pdf')" class="p-1.5 text-danger-600 hover:text-danger-800" @click="openScoresheets([g.id])">
                    <UIcon name="heroicons:document-text" class="w-6 h-6" />
                    <br>
                    <span class="text-sm text-header-900 dark:text-header-50">PDF</span>
                  </button>
                  <button v-if="canScoring && g.authorized" :title="t('scoring.link_title')" class="p-1.5 text-emerald-700 hover:text-emerald-700" @click.stop="openScoring(g.id)">
                    <UIcon name="heroicons:bolt" class="w-6 h-6" />
                    <br>
                    <span class="text-sm text-header-900 dark:text-header-50">{{ t('scoring.link') }}</span>
                  </button>
                </div>
              </td>

              <!-- Time (Date + Heure on same line, inline editable) -->
              <td class="px-1 py-1 whitespace-nowrap">
                <div class="flex items-center gap-3">
                  <!-- Date inline -->
                  <template v-if="editingCell?.id === g.id && editingCell.field === 'Date_match'">
                    <input
                      :id="`inline-${g.id}-Date_match`"
                      v-model="editingValue" v-inline-focus
                      type="date"
                      class="w-28 px-0.5 py-0 text-sm border border-primary-400 rounded"
                      @keydown="handleInlineKeydown"
                      @blur="saveInlineEdit"
                    >
                  </template>
                  <span
                    v-else
                    :class="isGameEditable(g) ? 'editable-cell' : ''"
                    class="text-header-900 dark:text-header-50"
                    @click="startInlineEdit(g, 'Date_match')"
                  >{{ formatDateShort(g.dateMatch) }}</span>
                  <!-- Heure inline -->
                  <template v-if="editingCell?.id === g.id && editingCell.field === 'Heure_match'">
                    <input
                      :id="`inline-${g.id}-Heure_match`"
                      v-model="editingValue" v-inline-focus
                      type="time"
                      class="w-20 px-0.5 py-0 text-sm border border-primary-400 rounded"
                      @keydown="handleInlineKeydown"
                      @blur="saveInlineEdit"
                    >
                  </template>
                  <span
                    v-else
                    :class="isGameEditable(g) ? 'editable-cell' : ''"
                    class="font-medium text-header-900 dark:text-header-50"
                    @click="startInlineEdit(g, 'Heure_match')"
                  >{{ g.heureMatch || '' }}</span>
                </div>
              </td>

              <!-- Terrain (inline editable) -->
              <td class="px-1 py-1 text-center">
                <template v-if="editingCell?.id === g.id && editingCell.field === 'Terrain'">
                  <input
                    :id="`inline-${g.id}-Terrain`"
                    v-model="editingValue" v-inline-focus
                    type="tel"
                    maxlength="2"
                    class="w-8 px-0.5 py-0 text-sm text-center border border-primary-400 rounded"
                    @keydown="handleInlineKeydown"
                    @blur="saveInlineEdit"
                  >
                </template>
                <template v-else>
                  <span
                    :class="isGameEditable(g) ? 'editable-cell' : ''"
                    @click="startInlineEdit(g, 'Terrain')"
                  >{{ g.terrain || '' }}</span>
                </template>
              </td>

              <!-- Category -->
              <td class="px-1 py-1 text-header-900 dark:text-header-50">{{ g.soustitre2 || g.codeCompetition }}</td>

              <!-- Phase (conditional, inline editable via journee select) -->
              <td v-if="phaseLibelle" class="px-1 py-1">
                <template v-if="editingCell?.id === g.id && editingCell.field === 'Phase'">
                  <select
                    :id="`inline-${g.id}-Phase`"
                    v-model="editingValue" v-inline-focus
                    class="w-full px-0.5 py-0 text-sm border border-primary-400 rounded"
                    @change="savePhaseEdit"
                    @keydown="handleTeamKeydown"
                    @blur="savePhaseEdit"
                  >
                    <option v-for="j in journees" :key="j.id" :value="String(j.id)">{{ j.phase || j.codeCompetition }}</option>
                  </select>
                </template>
                <template v-else>
                  <span
                    :class="isGameEditable(g) ? 'editable-cell' : ''"
                    @click="startPhaseEdit(g)"
                  >{{ g.phase || '-' }}</span>
                </template>
              </td>

              <!-- Type toggle -->
              <td class="px-1 py-1 text-center">
                <button
                  :title="g.type === 'C' ? t('games.type_classification') : t('games.type_elimination')"
                  class="p-1.5 rounded"
                  :class="isGameEditable(g) ? 'hover:bg-header-200 dark:hover:bg-header-800 cursor-pointer' : 'cursor-default opacity-60'"
                  :disabled="!isGameEditable(g)"
                  @click="isGameEditable(g) && toggleType(g)"
                >
                  <UIcon
                    :name="g.type === 'C' ? 'heroicons:bars-3' : 'heroicons:arrows-right-left'"
                    class="w-6 h-6"
                    :class="g.type === 'C' ? 'text-primary-900 dark:text-primary-300' : 'text-orange-700'"
                  />
                </button>
              </td>

              <!-- Code / Libelle (inline editable) -->
              <td class="px-1 py-1">
                <template v-if="editingCell?.id === g.id && editingCell.field === 'Libelle'">
                  <input
                    :id="`inline-${g.id}-Libelle`"
                    v-model="editingValue" v-inline-focus
                    type="text"
                    maxlength="30"
                    class="w-full px-0.5 py-0 text-sm border border-primary-400 rounded game-code"
                    @keydown="handleInlineKeydown"
                    @blur="saveInlineEdit"
                  >
                </template>
                <template v-else>
                  <span
                    :class="isGameEditable(g) ? 'editable-cell' : ''"
                    class="game-code"
                    @click="startInlineEdit(g, 'Libelle')"
                  >{{ g.libelle || '-' }}</span>
                </template>
              </td>

              <!-- Lieu (non-phaseLibelle, read-only) -->
              <td v-if="!phaseLibelle" class="px-1 py-1 text-header-900 dark:text-header-50">{{ g.lieu || '-' }}</td>

              <!-- Team A (inline select, right-aligned) -->
              <td class="px-1 py-1 text-right">
                <template v-if="editingCell?.id === g.id && editingCell.field === 'Team_A'">
                  <select
                    :id="`inline-${g.id}-Team_A`"
                    v-model="editingValue" v-inline-focus
                    class="w-full px-0.5 py-0 text-sm border border-primary-400 rounded text-right"
                    @change="saveTeamEdit"
                    @keydown="handleTeamKeydown"
                    @blur="saveTeamEdit"
                  >
                    <option value="">{{ t('games.none') }}</option>
                    <option v-for="tm in inlineTeams" :key="tm.id" :value="String(tm.id)">{{ tm.libelle }}</option>
                  </select>
                </template>
                <template v-else>
                  <span
                    v-if="g.equipeA"
                    :class="[isGameEditable(g) ? 'editable-cell' : '', selectedTeam && g.equipeA === selectedTeam ? 'bg-success-100 dark:bg-success-900 text-header-900 dark:text-header-50 font-semibold' : 'text-header-900 dark:text-header-50']"
                    @click="startTeamEdit(g, 'A')"
                  >{{ g.equipeA }}</span>
                  <span
                    v-else-if="bracketLabels(g.libelle).teamA"
                    class="text-orange-700 italic"
                    :class="isGameEditable(g) ? 'editable-cell' : ''"
                    :title="bracketLabels(g.libelle).teamA!"
                    @click="startTeamEdit(g, 'A')"
                  >({{ bracketLabels(g.libelle).teamA }})</span>
                  <span
                    v-else
                    class="text-danger-600 italic"
                    :class="isGameEditable(g) ? 'editable-cell' : ''"
                    @click="startTeamEdit(g, 'A')"
                  >{{ t('games.team_undefined') }}</span>
                  <NuxtLink
                    v-if="g.idEquipeA"
                    :to="`/presence/match/${g.id}/team/A`"
                    class="block w-fit ml-auto p-1 text-primary-700 hover:text-primary-900 dark:text-primary-300"
                    :title="t('presence.title_match')"
                    @click.stop
                  >
                    <UIcon name="heroicons:user-group" class="w-6 h-6" />
                  </NuxtLink>
                </template>
              </td>

              <!-- Score A (inline editable) -->
              <td class="px-1 py-1 text-center font-bold">
                <template v-if="editingCell?.id === g.id && editingCell.field === 'ScoreA'">
                  <input
                    :id="`inline-${g.id}-ScoreA`"
                    v-model="editingValue" v-inline-focus
                    type="text" inputmode="numeric"
                    maxlength="4"
                    class="w-10 px-0.5 py-0 text-sm text-center border border-primary-400 rounded"
                    @input="onScoreInput"
                    @keydown="handleInlineKeydown"
                    @blur="saveInlineEdit"
                  >
                </template>
                <template v-else>
                  <span
                    :class="[...scoreChipClass(g, 'A'), isScoreEditable(g) ? 'editable-cell' : '']"
                    @click="startInlineEdit(g, 'ScoreA')"
                  >{{ g.scoreA || '' }}</span>
                </template>
              </td>

              <!-- Lock / validation, then provisional score and period, then status: the score block (kept when empty)
                   separates the two clickable controls, so that one is not clicked instead of the other. -->
              <td class="px-1 py-1 text-center">
                <div class="flex flex-col items-center gap-1">
                  <AdminToggleButton
                    v-if="canLock"
                    :active="g.validation === 'O'"
                    active-icon="heroicons:lock-closed-solid"
                    inactive-icon="heroicons:lock-open"
                    active-color="success"
                    size="md"
                    :active-title="t('games.locked')"
                    :inactive-title="t('games.unlocked')"
                    :disabled="!g.authorized"
                    @toggle="toggleValidation(g)"
                  />
                  <UIcon v-else-if="g.validation === 'O'" name="heroicons:lock-closed-solid" class="w-6 h-6 text-primary-500" :title="t('games.locked')" />
                  <div class="min-h-4 text-xs font-semibold leading-4 text-nowrap tabular-nums text-header-900 dark:text-header-50">
                    <template v-if="(g.statut === 'ON' || g.statut === 'END') && (g.scoreDetailA || g.scoreDetailB)">{{ g.scoreDetailA || '0' }}-{{ g.scoreDetailB || '0' }}</template>
                    <span v-if="periodText(g, true)" class="ml-1 text-primary-700 dark:text-primary-200" :title="periodText(g, false)">{{ periodText(g, true) }}</span>
                  </div>
                  <button
                    v-if="isStatutEditable(g)"
                    class="px-1.5 py-1 text-xs font-semibold rounded-full border leading-tight text-nowrap"
                    :class="statusBtnClass(g)"
                    @click="openStatusConfirm(g)"
                  >{{ statusLabel(g) }}</button>
                  <span
                    v-else
                    class="px-1.5 py-1 text-xs font-semibold rounded-full border leading-tight inline-block text-nowrap"
                    :class="statusBtnClass(g)"
                  >{{ statusLabel(g) }}</span>
                </div>
              </td>

              <!-- Score B (inline editable) -->
              <td class="px-1 py-1 text-center font-bold">
                <template v-if="editingCell?.id === g.id && editingCell.field === 'ScoreB'">
                  <input
                    :id="`inline-${g.id}-ScoreB`"
                    v-model="editingValue" v-inline-focus
                    type="text" inputmode="numeric"
                    maxlength="4"
                    class="w-10 px-0.5 py-0 text-sm text-center border border-primary-400 rounded"
                    @input="onScoreInput"
                    @keydown="handleInlineKeydown"
                    @blur="saveInlineEdit"
                  >
                </template>
                <template v-else>
                  <span
                    :class="[...scoreChipClass(g, 'B'), isScoreEditable(g) ? 'editable-cell' : '']"
                    @click="startInlineEdit(g, 'ScoreB')"
                  >{{ g.scoreB || '' }}</span>
                </template>
              </td>

              <!-- Team B (inline select) -->
              <td class="px-1 py-1">
                <template v-if="editingCell?.id === g.id && editingCell.field === 'Team_B'">
                  <select
                    :id="`inline-${g.id}-Team_B`"
                    v-model="editingValue" v-inline-focus
                    class="w-full px-0.5 py-0 text-sm border border-primary-400 rounded"
                    @change="saveTeamEdit"
                    @keydown="handleTeamKeydown"
                    @blur="saveTeamEdit"
                  >
                    <option value="">{{ t('games.none') }}</option>
                    <option v-for="tm in inlineTeams" :key="tm.id" :value="String(tm.id)">{{ tm.libelle }}</option>
                  </select>
                </template>
                <template v-else>
                  <span
                    v-if="g.equipeB"
                    :class="[isGameEditable(g) ? 'editable-cell' : '', selectedTeam && g.equipeB === selectedTeam ? 'bg-success-100 dark:bg-success-900 text-header-900 dark:text-header-50 font-semibold' : 'text-header-900 dark:text-header-50']"
                    @click="startTeamEdit(g, 'B')"
                  >{{ g.equipeB }}</span>
                  <span
                    v-else-if="bracketLabels(g.libelle).teamB"
                    class="text-orange-700 italic"
                    :class="isGameEditable(g) ? 'editable-cell' : ''"
                    :title="bracketLabels(g.libelle).teamB!"
                    @click="startTeamEdit(g, 'B')"
                  >({{ bracketLabels(g.libelle).teamB }})</span>
                  <span
                    v-else
                    class="text-danger-600 italic"
                    :class="isGameEditable(g) ? 'editable-cell' : ''"
                    @click="startTeamEdit(g, 'B')"
                  >{{ t('games.team_undefined') }}</span>
                  <NuxtLink
                    v-if="g.idEquipeB"
                    :to="`/presence/match/${g.id}/team/B`"
                    class="block w-fit p-1 text-primary-700 hover:text-primary-900 dark:text-primary-300"
                    :title="t('presence.title_match')"
                    @click.stop
                  >
                    <UIcon name="heroicons:user-group" class="w-6 h-6" />
                  </NuxtLink>
                </template>
              </td>

              <!-- Referees: one column, principal above secondary -->
              <td v-if="showReferees" class="px-1 py-1 max-w-48">
                <div class="mb-1">
                <span
                  v-if="g.arbitrePrincipal"
                  class="truncate block"
                  :class="[
                    isGameEditable(g) ? 'editable-cell' : '',
                    selectedTeam && extractRefereeTeam(g.arbitrePrincipal, g.matricArbitrePrincipal) === selectedTeam ? 'bg-success-100 dark:bg-success-900 text-header-900 dark:text-header-50 font-semibold' : (g.matricArbitrePrincipal === 0 ? 'text-secondary-700 italic' : 'text-header-900 dark:text-header-50'),
                  ]"
                  :title="g.arbitrePrincipal"
                  @click="startRefereeEdit(g, 'principal')"
                >{{ g.arbitrePrincipal }}</span>
                <span
                  v-else-if="bracketLabels(g.libelle).refereePrincipal"
                  class="truncate block text-orange-700 italic"
                  :class="isGameEditable(g) ? 'editable-cell' : ''"
                  :title="bracketLabels(g.libelle).refereePrincipal!"
                  @click="startRefereeEdit(g, 'principal')"
                >({{ bracketLabels(g.libelle).refereePrincipal }})</span>
                <span
                  v-else
                  :class="isGameEditable(g) ? 'editable-cell text-header-900 dark:text-header-50' : 'text-header-900 dark:text-header-50'"
                  @click="startRefereeEdit(g, 'principal')"
                >-</span>
                </div>
                <div>
                <span
                  v-if="g.arbitreSecondaire"
                  class="truncate block"
                  :class="[
                    isGameEditable(g) ? 'editable-cell' : '',
                    selectedTeam && extractRefereeTeam(g.arbitreSecondaire, g.matricArbitreSecondaire) === selectedTeam ? 'bg-success-100 dark:bg-success-900 text-header-900 dark:text-header-50 font-semibold' : (g.matricArbitreSecondaire === 0 ? 'text-secondary-700 italic' : 'text-header-900 dark:text-header-50'),
                  ]"
                  :title="g.arbitreSecondaire"
                  @click="startRefereeEdit(g, 'secondaire')"
                >{{ g.arbitreSecondaire }}</span>
                <span
                  v-else-if="bracketLabels(g.libelle).refereeSecondaire"
                  class="truncate block text-orange-700 italic"
                  :class="isGameEditable(g) ? 'editable-cell' : ''"
                  :title="bracketLabels(g.libelle).refereeSecondaire!"
                  @click="startRefereeEdit(g, 'secondaire')"
                >({{ bracketLabels(g.libelle).refereeSecondaire }})</span>
                <span
                  v-else
                  :class="isGameEditable(g) ? 'editable-cell text-header-900 dark:text-header-50' : 'text-header-900 dark:text-header-50'"
                  @click="startRefereeEdit(g, 'secondaire')"
                >-</span>
                </div>
              </td>

              <!-- Shotclock (optional column) -->
              <td v-if="showShotclock" class="px-1 py-1 max-w-32">
                <span
                  v-if="g.timeshoot"
                  class="truncate block text-header-900 dark:text-header-50"
                  :class="isGameEditable(g) ? 'editable-cell' : ''"
                  :title="g.timeshoot"
                  @click="startShotclockEdit(g)"
                >{{ g.timeshoot }}</span>
                <span
                  v-else
                  :class="isGameEditable(g) ? 'editable-cell text-header-900 dark:text-header-50' : 'text-header-900 dark:text-header-50'"
                  @click="startShotclockEdit(g)"
                >-</span>
              </td>

              <!-- Printed toggle -->
              <td v-if="showPrintedColumn" class="px-1 py-1 text-center">
                <AdminToggleButton
                  :active="g.imprime === 'O'"
                  active-icon="heroicons:inbox-arrow-down-solid"
                  inactive-icon="heroicons:inbox-arrow-down"
                  active-color="success"
                  size="sm"
                  :active-title="t('games.field.printed')"
                  :inactive-title="t('games.field.printed')"
                  :disabled="!canLock || !g.authorized"
                  @toggle="togglePrinted(g)"
                />
                <!-- Coefficients -->
                <div v-if="g.coeffA !== 1 || g.coeffB !== 1" class="text-xs text-purple-600 leading-tight">
                  {{ g.coeffA }}/{{ g.coeffB }}
                </div>
              </td>

              <!-- Delete -->
              <td v-if="canEdit" class="px-1 py-1" @click.stop>
                <button
                  v-if="isDeletable(g)"
                  class="p-1.5 text-danger-600 hover:text-danger-700"
                  :title="t('common.delete')"
                  @click="openDeleteConfirm(g)"
                >
                  <UIcon name="heroicons:trash" class="w-6 h-6" />
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <AdminPagination
        v-model:page="page"
        v-model:limit="limit"
        :total="total"
        :total-pages="totalPages"
        :showing-text="t('games.total', { count: total })"
        :limit-options="[25, 50, 100, 200]"
        show-all
      />
    </div>

    <!-- ═══════ MOBILE CARDS ═══════ -->
    <AdminCardList v-if="!pitchView" class="font-ops lg:hidden" :loading="loading && games.length === 0" :empty="filteredGames.length === 0" :empty-text="!hasContextFilter ? t('games.select_context') : t('games.no_results')">
      <div
        v-for="g in filteredGames"
        :key="g.id"
        class="rounded-lg"
        :class="{
          'ring-2 ring-danger-400': teamConflictGameIds.has(g.id),
          'ring-2 ring-warning-400': !teamConflictGameIds.has(g.id) && teamRestWarningGameIds.has(g.id),
        }"
      >
      <AdminCard
        :selected="selectedIds.includes(g.id)"
        :show-checkbox="canSelect"
        :checked="selectedIds.includes(g.id)"
        @toggle-select="toggleSelect(g.id)"
      >
        <template #header>
          <div class="flex-1 min-w-0">
            <div class="font-bold text-header-900 dark:text-header-50">
              <!-- Match number (inline editable) -->
              <template v-if="editingCell?.id === g.id && editingCell.field === 'Numero_ordre'">
                <input
                  :id="`inline-${g.id}-Numero_ordre`"
                  v-model="editingValue" v-inline-focus
                  type="tel"
                  maxlength="4"
                  class="w-12 px-1 py-0 text-sm text-center border border-primary-400 rounded"
                  @keydown="handleInlineKeydown"
                  @blur="saveInlineEdit"
                >
              </template>
              <template v-else>
                <span
                  :class="isGameEditable(g) ? 'editable-cell' : ''"
                  @click="startInlineEdit(g, 'Numero_ordre')"
                >{{ t('games.field.game_number') }}{{ g.numeroOrdre }}</span>
              </template>
              — {{ g.soustitre2 || g.codeCompetition }}
              <!-- Phase/Poule (inline editable) -->
              <template v-if="g.phase">
                <template v-if="editingCell?.id === g.id && editingCell.field === 'Phase'">
                  <select
                    :id="`inline-${g.id}-Phase`"
                    v-model="editingValue" v-inline-focus
                    class="px-1 py-0 text-sm border border-primary-400 rounded"
                    @change="savePhaseEdit"
                    @keydown="handleTeamKeydown"
                    @blur="savePhaseEdit"
                  >
                    <option v-for="j in journees" :key="j.id" :value="String(j.id)">{{ j.phase || j.codeCompetition }}</option>
                  </select>
                </template>
                <span
                  v-else
                  class="text-header-900 dark:text-header-50 font-normal"
                  :class="isGameEditable(g) ? 'editable-cell' : ''"
                  @click="startPhaseEdit(g)"
                >{{ g.phase }}</span>
              </template>
            </div>
            <!-- Libelle (inline editable) -->
            <div class="text-sm text-header-900 dark:text-header-50">
              <template v-if="editingCell?.id === g.id && editingCell.field === 'Libelle'">
                <input
                  :id="`inline-${g.id}-Libelle`"
                  v-model="editingValue" v-inline-focus
                  type="text"
                  maxlength="30"
                  class="w-full px-1 py-0 text-sm border border-primary-400 rounded"
                  @keydown="handleInlineKeydown"
                  @blur="saveInlineEdit"
                >
              </template>
              <template v-else>
                <span
                  v-if="g.libelle || isGameEditable(g)"
                  :class="isGameEditable(g) ? 'editable-cell' : ''"
                  @click="startInlineEdit(g, 'Libelle')"
                >{{ g.libelle || '-' }}</span>
              </template>
            </div>
          </div>
        </template>
        <template #header-right>
          <div class="flex items-center gap-1">
            <AdminToggleButton
              v-if="canLock"
              :active="g.validation === 'O'"
              active-icon="heroicons:lock-closed-solid"
              inactive-icon="heroicons:lock-open"
              active-color="primary"
              size="md"
              :active-title="t('games.locked')"
              :inactive-title="t('games.unlocked')"
              :disabled="!g.authorized"
              @toggle="toggleValidation(g)"
            />
            <UIcon v-else-if="g.validation === 'O'" name="heroicons:lock-closed-solid" class="w-5 h-5 text-primary-500" :title="t('games.locked')" />
            <AdminToggleButton
              :active="g.publication === 'O'"
              active-icon="heroicons:eye-solid"
              inactive-icon="heroicons:eye-slash"
              active-color="success"
              size="md"
              @toggle="canEdit && g.authorized && togglePublication(g)"
            />
          </div>
        </template>

        <div class="space-y-2 text-sm">
          <!-- Date / Time / Terrain (inline editable) -->
          <div class="flex items-center gap-2">
            <UIcon name="heroicons:calendar" class="w-5 h-5 text-header-900 dark:text-header-50 shrink-0" />
            <!-- Date inline -->
            <template v-if="editingCell?.id === g.id && editingCell.field === 'Date_match'">
              <input
                :id="`inline-${g.id}-Date_match`"
                v-model="editingValue" v-inline-focus
                type="date"
                class="px-1 py-0.5 text-sm border border-primary-400 rounded"
                @keydown="handleInlineKeydown"
                @blur="saveInlineEdit"
              >
            </template>
            <span
              v-else
              class="text-header-900 dark:text-header-50"
              :class="isGameEditable(g) ? 'editable-cell' : ''"
              @click="startInlineEdit(g, 'Date_match')"
            >{{ formatDate(g.dateMatch) }}</span>
            <!-- Time inline -->
            <template v-if="editingCell?.id === g.id && editingCell.field === 'Heure_match'">
              <input
                :id="`inline-${g.id}-Heure_match`"
                v-model="editingValue" v-inline-focus
                type="time"
                class="px-1 py-0.5 text-sm border border-primary-400 rounded"
                @keydown="handleInlineKeydown"
                @blur="saveInlineEdit"
              >
            </template>
            <span
              v-else-if="g.heureMatch"
              class="font-medium"
              :class="isGameEditable(g) ? 'editable-cell' : ''"
              @click="startInlineEdit(g, 'Heure_match')"
            >{{ g.heureMatch }}</span>
          </div>
          <div class="flex items-center gap-2">
            <UIcon name="heroicons:map-pin" class="w-5 h-5 text-header-900 dark:text-header-300 shrink-0" />
            <!-- Terrain inline -->
            <template v-if="editingCell?.id === g.id && editingCell.field === 'Terrain'">
              <input
                :id="`inline-${g.id}-Terrain`"
                v-model="editingValue" v-inline-focus
                type="tel"
                maxlength="2"
                class="w-10 px-1 py-0.5 text-sm text-center border border-primary-400 rounded"
                @keydown="handleInlineKeydown"
                @blur="saveInlineEdit"
              >
            </template>
            <span
              v-else
              :class="isGameEditable(g) ? 'editable-cell' : ''"
              @click="startInlineEdit(g, 'Terrain')"
            >{{ t('games.field.terrain') }} {{ g.terrain || '-' }}</span>
            <span v-if="g.lieu" class="text-header-900 dark:text-header-50">| {{ g.lieu }}</span>
          </div>

          <!-- Score: centered, team names close to score -->
          <div class="flex items-center justify-center gap-2 py-1">
            <span class="text-right flex-1 truncate">
              <span v-if="g.equipeA" class="font-medium">{{ g.equipeA }}</span>
              <span v-else-if="bracketLabels(g.libelle).teamA" class="font-medium text-orange-700 italic">({{ bracketLabels(g.libelle).teamA }})</span>
              <span v-else class="font-medium text-danger-600 italic">{{ t('games.team_undefined') }}</span>
              <NuxtLink
                v-if="g.idEquipeA"
                :to="`/presence/match/${g.id}/team/A`"
                class="block w-fit ml-auto p-1 text-sm text-primary-700 hover:text-primary-900 dark:text-primary-300 hover:underline"
                @click.stop
              >{{ t('games.presence') }}</NuxtLink>
            </span>
            <!-- Score A inline -->
            <template v-if="editingCell?.id === g.id && editingCell.field === 'ScoreA'">
              <input
                :id="`inline-${g.id}-ScoreA`"
                v-model="editingValue" v-inline-focus
                type="text" inputmode="numeric"
                maxlength="4"
                class="w-10 px-0.5 py-0 text-center font-bold text-lg border border-primary-400 rounded"
                @input="onScoreInput"
                @keydown="handleInlineKeydown"
                @blur="saveInlineEdit"
              >
            </template>
            <span
              v-else
              class="min-w-6 text-center"
              :class="[...scoreChipClass(g, 'A'), isScoreEditable(g) ? 'editable-cell' : '']"
              @click="startInlineEdit(g, 'ScoreA')"
            >{{ g.scoreA || '-' }}</span>
            <span class="text-header-900 dark:text-header-300">-</span>
            <!-- Score B inline -->
            <template v-if="editingCell?.id === g.id && editingCell.field === 'ScoreB'">
              <input
                :id="`inline-${g.id}-ScoreB`"
                v-model="editingValue" v-inline-focus
                type="text" inputmode="numeric"
                maxlength="4"
                class="w-10 px-0.5 py-0 text-center font-bold text-lg border border-primary-400 rounded"
                @input="onScoreInput"
                @keydown="handleInlineKeydown"
                @blur="saveInlineEdit"
              >
            </template>
            <span
              v-else
              class="min-w-6 text-center"
              :class="[...scoreChipClass(g, 'B'), isScoreEditable(g) ? 'editable-cell' : '']"
              @click="startInlineEdit(g, 'ScoreB')"
            >{{ g.scoreB || '-' }}</span>
            <span class="text-left flex-1 truncate">
              <span v-if="g.equipeB" class="font-medium">{{ g.equipeB }}</span>
              <span v-else-if="bracketLabels(g.libelle).teamB" class="font-medium text-orange-700 italic">({{ bracketLabels(g.libelle).teamB }})</span>
              <span v-else class="font-medium text-danger-600 italic">{{ t('games.team_undefined') }}</span>
              <NuxtLink
                v-if="g.idEquipeB"
                :to="`/presence/match/${g.id}/team/B`"
                class="block w-fit p-1 text-sm text-primary-700 hover:text-primary-900 dark:text-primary-300 hover:underline"
                @click.stop
              >{{ t('games.presence') }}</NuxtLink>
            </span>
          </div>

          <!-- Type + Status -->
          <div class="flex items-center gap-3 text-sm text-header-900 dark:text-header-50">
            <button
              :title="g.type === 'C' ? t('games.type_classification') : t('games.type_elimination')"
              class="p-1.5 rounded"
              :class="isGameEditable(g) ? 'hover:bg-header-200 dark:hover:bg-header-800 cursor-pointer' : 'cursor-default opacity-60'"
              :disabled="!isGameEditable(g)"
              @click="isGameEditable(g) && toggleType(g)"
            >
              <UIcon
                :name="g.type === 'C' ? 'heroicons:bars-3' : 'heroicons:arrows-right-left'"
                class="w-5 h-5"
                :class="g.type === 'C' ? 'text-primary-600' : 'text-orange-700'"
              />
            </button>
            <span class="text-header-900 dark:text-header-50">|</span>
            <!-- <span class="text-header-600 dark:text-header-300">{{ t('games.field.status') }}</span> -->
            <button
              v-if="isStatutEditable(g)"
              class="px-2 py-0.5 text-sm font-medium rounded-full border"
              :class="statusBtnClass(g)"
              @click="openStatusConfirm(g)"
            >{{ statusLabel(g) }}</button>
            <span
              v-else
              class="px-2 py-0.5 text-sm font-medium rounded-full border"
              :class="statusBtnClass(g)"
            >{{ statusLabel(g) }}</span>
          </div>

          <div v-if="g.arbitrePrincipal || g.arbitreSecondaire || bracketLabels(g.libelle).refereePrincipal || bracketLabels(g.libelle).refereeSecondaire" class="text-sm text-header-900 dark:text-header-50">
            <span v-if="g.arbitrePrincipal" :class="{ 'italic text-header-900 dark:text-header-50': g.matricArbitrePrincipal === 0 }">{{ g.arbitrePrincipal }}</span>
            <span v-else-if="bracketLabels(g.libelle).refereePrincipal" class="italic text-orange-700">({{ bracketLabels(g.libelle).refereePrincipal }})</span>
            <template v-if="g.arbitreSecondaire || bracketLabels(g.libelle).refereeSecondaire"> /
              <span v-if="g.arbitreSecondaire" :class="{ 'italic text-header-900 dark:text-header-50': g.matricArbitreSecondaire === 0 }">{{ g.arbitreSecondaire }}</span>
              <span v-else-if="bracketLabels(g.libelle).refereeSecondaire" class="italic text-orange-700">({{ bracketLabels(g.libelle).refereeSecondaire }})</span>
            </template>
          </div>
        </div>

        <template #footer-right>
          <AdminActionButton v-if="canEdit && !isLocked(g) && g.authorized" icon="heroicons:pencil" @click="openEditModal(g)">
            {{ t('common.edit') }}
          </AdminActionButton>
          <button v-if="canEdit && g.authorized" type="button" class="inline-flex items-center gap-1.5 px-3 py-2 min-h-10 text-sm font-medium text-danger-600 hover:text-danger-800" :title="t('games.scoresheet_pdf')" :aria-label="t('games.scoresheet_pdf')" @click="openScoresheets([g.id])">
            <UIcon name="heroicons:document-text" class="w-7 h-7" />
            PDF
          </button>
          <button v-if="canScoring && g.authorized" class="inline-flex items-center gap-1.5 px-3 py-2 min-h-10 text-sm font-medium text-emerald-700 hover:text-emerald-800" @click="openScoring(g.id)">
            <UIcon name="heroicons:bolt" class="w-5 h-5" />
            {{ t('scoring.link') }}
          </button>
          <AdminActionButton v-if="isDeletable(g)" variant="danger" icon="heroicons:trash" @click="openDeleteConfirm(g)">
            {{ t('common.delete') }}
          </AdminActionButton>
        </template>
      </AdminCard>
      </div>

      <!-- Mobile Pagination -->
      <AdminPagination
        v-if="filteredGames.length > 0"
        v-model:page="page"
        v-model:limit="limit"
        :total="total"
        :total-pages="totalPages"
        :showing-text="t('games.total', { count: total })"
        :limit-options="[25, 50, 100, 200]"
        show-all
        class="mt-4 rounded-lg shadow"
      />
    </AdminCardList>

    <!-- ═══════ ADD/EDIT MODAL ═══════ -->
    <AdminModal
      :open="formModalOpen"
      :title="editingGame ? t('games.edit') : t('games.add')"
      max-width="xl"
      @close="formModalOpen = false"
    >
      <form class="space-y-4" @submit.prevent="submitForm">
        <!-- Error -->
        <div v-if="formError" class="p-3 bg-danger-50 dark:bg-danger-950 border border-danger-200 dark:border-danger-800 rounded-lg text-danger-800 dark:text-danger-200 text-sm">
          <UIcon name="heroicons:exclamation-triangle" class="w-6 h-6 inline mr-1" />
          {{ formError }}
        </div>

        <!-- Journee -->
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('games.filter_journee') }} *</label>
          <select
            v-model.number="formData.idJournee"
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg"
            @change="onFormJourneeChange"
          >
            <option :value="null" disabled>-- {{ t('games.select_journee_placeholder') }} --</option>
            <option v-for="j in journees" :key="j.id" :value="j.id">{{ journeeLabel(j) }}</option>
          </select>
        </div>

        <!-- Date + Heure + N° -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('games.field.date') }} *</label>
            <input v-model="formData.dateMatch" type="date" required class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg">
          </div>
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('games.field.time') }}</label>
            <input v-model="formData.heureMatch" type="time" class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg">
          </div>
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('games.field.game_number') }}</label>
            <input v-model.number="formData.numeroOrdre" type="number" min="0" class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg">
          </div>
        </div>

        <!-- Terrain + Type + Intervalle -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('games.field.terrain') }}</label>
            <input v-model="formData.terrain" type="text" maxlength="12" class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg">
          </div>
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('games.field.type') }}</label>
            <div class="flex flex-col gap-2 mt-2">
              <label class="flex items-center gap-2">
                <input v-model="formData.type" type="radio" value="C" class="text-primary-600">
                <span class="text-sm">{{ t('games.type_classification') }}</span>
              </label>
              <label class="flex items-center gap-2">
                <input v-model="formData.type" type="radio" value="E" class="text-orange-700">
                <span class="text-sm">{{ t('games.type_elimination') }}</span>
              </label>
            </div>
          </div>
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('games.field.interval') }}</label>
            <input v-model.number="formData.intervalle" type="number" min="0" class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg">
          </div>
        </div>

        <!-- Libelle -->
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('games.field.label_coding') }}</label>
          <input v-model="formData.libelle" type="text" maxlength="30" class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg">
        </div>

        <!-- Teams -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('games.field.team_a') }}</label>
            <select v-model.number="formData.idEquipeA" class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg">
              <option :value="null">{{ t('games.none') }}</option>
              <option v-for="tm in formTeams" :key="tm.id" :value="tm.id">{{ tm.libelle }}</option>
            </select>
          </div>
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('games.field.team_b') }}</label>
            <select v-model.number="formData.idEquipeB" class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg">
              <option :value="null">{{ t('games.none') }}</option>
              <option v-for="tm in formTeams" :key="tm.id" :value="tm.id">{{ tm.libelle }}</option>
            </select>
          </div>
        </div>

        <!-- Coefficients -->
        <div class="grid grid-cols-2 gap-4">
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('games.field.coefficient') }} A</label>
            <input v-model.number="formData.coeffA" type="number" min="1" class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg">
          </div>
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('games.field.coefficient') }} B</label>
            <input v-model.number="formData.coeffB" type="number" min="1" class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg">
          </div>
        </div>

        <!-- Referees -->
        <div class="space-y-4">
            <!-- Referee 1 -->
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-200 mb-1">{{ t('games.field.referee_1') }}</label>
              <AdminRefereeAutocomplete
                v-model="formData.arbitrePrincipal"
                :matric="formData.matricArbitrePrincipal"
                :journee-id="formData.idJournee"
                :disabled="!formData.idJournee"
                @update:matric="formData.matricArbitrePrincipal = $event"
              />
              <!-- Team override for nominative referee -->
              <div v-if="formData.matricArbitrePrincipal > 0" class="mt-1">
                <label class="block text-xs text-header-900 dark:text-header-200 mb-0.5">{{ t('games.referee_team_label') }}</label>
                <select
                  class="w-full px-2 py-1 text-sm border border-header-200 dark:border-header-700 rounded bg-header-50 dark:bg-header-900"
                  :value="extractTeamFromReferee(formData.arbitrePrincipal)"
                  @change="updateRefereeTeam('principal', ($event.target as HTMLSelectElement).value)"
                >
                  <option v-for="tm in formTeams" :key="tm.id" :value="tm.libelle">{{ tm.libelle }}</option>
                </select>
              </div>
            </div>
            <!-- Referee 2 -->
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-200 mb-1">{{ t('games.field.referee_2') }}</label>
              <AdminRefereeAutocomplete
                v-model="formData.arbitreSecondaire"
                :matric="formData.matricArbitreSecondaire"
                :journee-id="formData.idJournee"
                :disabled="!formData.idJournee"
                @update:matric="formData.matricArbitreSecondaire = $event"
              />
              <!-- Team override for nominative referee -->
              <div v-if="formData.matricArbitreSecondaire > 0" class="mt-1">
                <label class="block text-xs text-header-900 dark:text-header-200 mb-0.5">{{ t('games.referee_team_label') }}</label>
                <select
                  class="w-full px-2 py-1 text-sm border border-header-200 dark:border-header-700 rounded bg-header-50 dark:bg-header-900"
                  :value="extractTeamFromReferee(formData.arbitreSecondaire)"
                  @change="updateRefereeTeam('secondaire', ($event.target as HTMLSelectElement).value)"
                >
                  <option v-for="tm in formTeams" :key="tm.id" :value="tm.libelle">{{ tm.libelle }}</option>
                </select>
              </div>
            </div>
            <!-- Shotclock (Timeshoot) — nominative name only, free text allowed -->
            <div>
              <label class="block text-sm font-medium text-header-900 dark:text-header-200 mb-1">{{ t('games.field.shotclock') }}</label>
              <AdminRefereeAutocomplete
                v-model="formData.timeshoot"
                :matric="formShotclockMatric"
                :journee-id="formData.idJournee"
                :placeholder="t('games.shotclock_placeholder')"
                :disabled="!formData.idJournee"
                @update:matric="formShotclockMatric = $event"
              />
            </div>
        </div>

        <!-- Actions -->
        <div class="flex justify-end gap-2 pt-4 border-t border-header-200 dark:border-header-800">
          <button
            type="button"
            class="px-4 py-2 text-sm font-medium text-header-900 dark:text-header-50 bg-white dark:bg-header-900 border border-header-300 dark:border-header-700 rounded-lg hover:bg-header-50 dark:hover:bg-header-800"
            @click="formModalOpen = false"
          >
            {{ t('common.cancel') }}
          </button>
          <button
            v-if="!editingGame"
            type="button"
            class="px-4 py-2 text-sm font-medium text-primary-700 dark:text-primary-200 bg-primary-50 dark:bg-primary-900 border border-primary-300 dark:border-primary-700 rounded-lg hover:bg-primary-100 dark:hover:bg-primary-800 disabled:opacity-50"
            :disabled="formSaving"
            @click="submitFormAndAdd"
          >
            {{ formSaving ? t('common.loading') : t('games.save_and_add') }}
          </button>
          <button
            v-if="editingGame"
            type="button"
            class="px-4 py-2 text-sm font-medium text-cyan-700 dark:text-cyan-200 bg-cyan-50 dark:bg-cyan-900 border border-cyan-300 dark:border-cyan-700 rounded-lg hover:bg-cyan-100 dark:hover:bg-cyan-800 disabled:opacity-50"
            :disabled="formSaving"
            @click="saveAsNewGame"
          >
            {{ formSaving ? t('common.loading') : t('games.save_as_new') }}
          </button>
          <button
            type="submit"
            class="px-4 py-2 text-sm font-medium text-white bg-primary-600 rounded-lg hover:bg-primary-700 disabled:opacity-50"
            :disabled="formSaving"
          >
            {{ formSaving ? t('common.loading') : (editingGame ? t('common.save') : t('games.save_and_close')) }}
          </button>
        </div>
      </form>
    </AdminModal>

    <!-- ═══════ DELETE CONFIRM ═══════ -->
    <AdminConfirmModal
      :open="deleteConfirmOpen"
      :title="t('games.delete_confirm_title')"
      :message="t('games.delete_confirm_message', { id: gameToDelete?.id })"
      :loading="formSaving"
      danger
      @close="deleteConfirmOpen = false"
      @confirm="confirmDelete"
    />

    <!-- ═══════ BULK DELETE CONFIRM ═══════ -->
    <AdminConfirmModal
      :open="bulkDeleteConfirmOpen"
      :title="t('common.delete_selected')"
      :message="t('games.bulk_delete_confirm', { count: selectedIds.length })"
      :loading="formSaving"
      danger
      @close="bulkDeleteConfirmOpen = false"
      @confirm="confirmBulkDelete"
    />

    <!-- ═══════ BULK PUBLISH CONFIRM ═══════ -->
    <AdminConfirmModal
      :open="bulkPublishConfirmOpen"
      :title="t('games.bulk.publish')"
      :message="t('games.bulk_publish_confirm', { count: selectedIds.length })"
      :loading="formSaving"
      @close="bulkPublishConfirmOpen = false"
      @confirm="confirmBulkPublish"
    />

    <!-- ═══════ BULK LOCK CONFIRM ═══════ -->
    <AdminConfirmModal
      :open="bulkLockConfirmOpen"
      :title="t('games.bulk.lock')"
      :message="t('games.bulk_lock_confirm', { count: selectedIds.length })"
      :loading="formSaving"
      @close="bulkLockConfirmOpen = false"
      @confirm="confirmBulkLock"
    />

    <!-- ═══════ BULK LOCK+PUBLISH CONFIRM ═══════ -->
    <AdminConfirmModal
      :open="bulkLockPublishConfirmOpen"
      :title="t('games.bulk.lock_publish')"
      :message="t('games.bulk_lock_publish_confirm', { count: selectedIds.length })"
      :loading="formSaving"
      @close="bulkLockPublishConfirmOpen = false"
      @confirm="confirmBulkLockPublish"
    />

    <!-- ═══════ STATUS CHANGE CONFIRM ═══════ -->
    <AdminConfirmModal
      :open="statusConfirmOpen"
      :title="t('games.confirm_status_change')"
      :message="statusGame ? `${statusGame.statut || 'ATT'} → ${statusGame.statut === 'ATT' ? 'ON' : statusGame.statut === 'ON' ? 'END' : 'ATT'}` : ''"
      variant="warning"
      @close="statusConfirmOpen = false"
      @confirm="confirmToggleStatut"
    />

    <!-- ═══════ BULK CHANGE JOURNÉE ═══════ -->
    <AdminModal
      :open="bulkChangeJourneeOpen"
      :title="t('games.bulk.change_journee_title')"
      max-width="md"
      @close="bulkChangeJourneeOpen = false"
    >
      <div class="space-y-4">
        <label class="block text-sm font-medium text-header-900 dark:text-header-50">{{ t('games.bulk.change_journee_label') }}</label>
        <select
          v-model.number="bulkJourneeId"
          class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg text-sm"
        >
          <option :value="null" disabled>--</option>
          <option v-for="j in bulkJourneeOptions" :key="j.id" :value="j.id">{{ journeeLabel(j) }}</option>
        </select>
      </div>
      <template #footer>
        <button
          type="button"
          class="px-4 py-2 text-sm text-header-900 dark:text-header-50 bg-white dark:bg-header-900 border border-header-300 dark:border-header-700 rounded-lg hover:bg-header-50 dark:hover:bg-header-800"
          @click="bulkChangeJourneeOpen = false"
        >
          {{ t('common.cancel') }}
        </button>
        <button
          type="button"
          class="px-4 py-2 text-sm text-white bg-primary-600 rounded-lg hover:bg-primary-700 disabled:opacity-50"
          :disabled="formSaving || !bulkJourneeId"
          @click="confirmBulkChangeJournee"
        >
          {{ formSaving ? t('common.loading') : t('common.confirm') }}
        </button>
      </template>
    </AdminModal>

    <!-- ═══════ BULK RENUMBER ═══════ -->
    <AdminModal
      :open="bulkRenumberOpen"
      :title="t('games.bulk.renumber_title')"
      max-width="sm"
      @close="bulkRenumberOpen = false"
    >
      <div class="space-y-4">
        <label class="block text-sm font-medium text-header-900 dark:text-header-50">{{ t('games.bulk.renumber_from') }}</label>
        <input
          v-model.number="bulkRenumberFrom"
          type="number"
          min="1"
          class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg text-sm"
        >
      </div>
      <template #footer>
        <button
          type="button"
          class="px-4 py-2 text-sm text-header-900 dark:text-header-50 bg-white dark:bg-header-900 border border-header-300 dark:border-header-700 rounded-lg hover:bg-header-50 dark:hover:bg-header-800"
          @click="bulkRenumberOpen = false"
        >
          {{ t('common.cancel') }}
        </button>
        <button
          type="button"
          class="px-4 py-2 text-sm text-white bg-primary-600 rounded-lg hover:bg-primary-700 disabled:opacity-50"
          :disabled="formSaving"
          @click="confirmBulkRenumber"
        >
          {{ formSaving ? t('common.loading') : t('common.confirm') }}
        </button>
      </template>
    </AdminModal>

    <!-- ═══════ BULK CHANGE DATE ═══════ -->
    <AdminModal
      :open="bulkChangeDateOpen"
      :title="t('games.bulk.change_date_title')"
      max-width="sm"
      @close="bulkChangeDateOpen = false"
    >
      <div class="space-y-4">
        <label class="block text-sm font-medium text-header-900 dark:text-header-50">{{ t('games.bulk.new_date') }}</label>
        <input
          v-model="bulkNewDate"
          type="date"
          class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg text-sm"
        >
      </div>
      <template #footer>
        <button
          type="button"
          class="px-4 py-2 text-sm text-header-900 dark:text-header-50 bg-white dark:bg-header-900 border border-header-300 dark:border-header-700 rounded-lg hover:bg-header-50 dark:hover:bg-header-800"
          @click="bulkChangeDateOpen = false"
        >
          {{ t('common.cancel') }}
        </button>
        <button
          type="button"
          class="px-4 py-2 text-sm text-white bg-primary-600 rounded-lg hover:bg-primary-700 disabled:opacity-50"
          :disabled="formSaving || !bulkNewDate"
          @click="confirmBulkChangeDate"
        >
          {{ formSaving ? t('common.loading') : t('common.confirm') }}
        </button>
      </template>
    </AdminModal>

    <!-- ═══════ BULK INCREMENT TIME ═══════ -->
    <AdminModal
      :open="bulkIncrementTimeOpen"
      :title="t('games.bulk.increment_time_title')"
      max-width="sm"
      @close="bulkIncrementTimeOpen = false"
    >
      <div class="space-y-4">
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('games.bulk.start_time') }}</label>
          <input
            v-model="bulkStartTime"
            type="time"
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg text-sm"
          >
        </div>
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('games.bulk.interval_minutes') }}</label>
          <input
            v-model.number="bulkInterval"
            type="number"
            min="1"
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg text-sm"
          >
        </div>
      </div>
      <template #footer>
        <button
          type="button"
          class="px-4 py-2 text-sm text-header-900 dark:text-header-50 bg-white dark:bg-header-900 border border-header-300 dark:border-header-700 rounded-lg hover:bg-header-50 dark:hover:bg-header-800"
          @click="bulkIncrementTimeOpen = false"
        >
          {{ t('common.cancel') }}
        </button>
        <button
          type="button"
          class="px-4 py-2 text-sm text-white bg-primary-600 rounded-lg hover:bg-primary-700 disabled:opacity-50"
          :disabled="formSaving"
          @click="confirmBulkIncrementTime"
        >
          {{ formSaving ? t('common.loading') : t('common.confirm') }}
        </button>
      </template>
    </AdminModal>

    <!-- ═══════ BULK CHANGE GROUP ═══════ -->
    <AdminModal
      :open="bulkChangeGroupOpen"
      :title="t('games.bulk.change_group_title')"
      max-width="sm"
      @close="bulkChangeGroupOpen = false"
    >
      <div class="space-y-4">
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('games.bulk.old_group') }}</label>
          <input
            :value="bulkOldGroup"
            name="oldGroup"
            type="text"
            maxlength="5"
            pattern="[A-Z]{1,5}"
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg text-sm uppercase"
            @input="forceUppercaseLetters"
          >
        </div>
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">{{ t('games.bulk.new_group') }}</label>
          <input
            :value="bulkNewGroup"
            name="newGroup"
            type="text"
            maxlength="5"
            pattern="[A-Z]{1,5}"
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg text-sm uppercase"
            @input="forceUppercaseLetters"
          >
        </div>
      </div>
      <template #footer>
        <button
          type="button"
          class="px-4 py-2 text-sm text-header-900 dark:text-header-50 bg-white dark:bg-header-900 border border-header-300 dark:border-header-700 rounded-lg hover:bg-header-50 dark:hover:bg-header-800"
          @click="bulkChangeGroupOpen = false"
        >
          {{ t('common.cancel') }}
        </button>
        <button
          type="button"
          class="px-4 py-2 text-sm text-white bg-primary-600 rounded-lg hover:bg-primary-700 disabled:opacity-50"
          :disabled="formSaving || !bulkOldGroup || !bulkNewGroup"
          @click="confirmBulkChangeGroup"
        >
          {{ formSaving ? t('common.loading') : t('common.confirm') }}
        </button>
      </template>
    </AdminModal>

    <!-- ═══════ BULK AUTO-ASSIGN CONFIRM ═══════ -->
    <!-- Init titulaires: scope choice -->
    <AdminModal :open="startersModalOpen" :title="t('games.init_starters.title')" @close="startersModalOpen = false">
      <form class="space-y-4" @submit.prevent="confirmInitStarters">
        <p class="text-sm">{{ t('games.init_starters.description') }}</p>
        <p class="text-sm font-medium text-warning-700 dark:text-warning-300">{{ t('games.init_starters.limit') }}</p>
        <fieldset class="space-y-1">
          <legend class="block text-sm font-medium mb-1">{{ t('games.init_starters.scope') }}</legend>
          <label v-for="scope in (['team', 'journee', 'competition'] as const)" :key="scope" class="flex items-center gap-2 text-sm">
            <input v-model="startersScope" type="radio" name="starters-scope" :value="scope">
            {{ t(`games.init_starters.scope_${scope}`) }}
          </label>
        </fieldset>
        <select v-model="startersValue" class="w-full rounded border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 px-2 py-1.5 text-sm" :aria-label="t('games.init_starters.scope')">
          <option v-for="o in startersChoices" :key="o.value" :value="o.value">{{ o.label }}</option>
        </select>
        <div class="flex justify-end gap-2">
          <button type="button" class="px-3 py-1.5 rounded border border-header-300 dark:border-header-700 text-sm" @click="startersModalOpen = false">{{ t('common.cancel') }}</button>
          <button type="submit" class="px-3 py-1.5 rounded bg-primary-600 text-white text-sm disabled:opacity-50" :disabled="!startersValue || startersLoading">{{ t('common.confirm') }}</button>
        </div>
      </form>
    </AdminModal>

    <AdminConfirmModal
      :open="bulkAutoAssignConfirmOpen"
      :title="t('games.bulk.auto_assign')"
      :message="t('games.bulk_auto_assign_confirm', { count: selectedIds.length })"
      :loading="formSaving"
      @close="bulkAutoAssignConfirmOpen = false"
      @confirm="confirmBulkAutoAssign"
    />

    <!-- ═══════ BULK CANCEL-ASSIGN CONFIRM ═══════ -->
    <AdminConfirmModal
      :open="bulkCancelAssignConfirmOpen"
      :title="t('games.bulk.cancel_assign')"
      :message="t('games.bulk_cancel_assign_confirm', { count: selectedIds.length })"
      :loading="formSaving"
      variant="warning"
      @close="bulkCancelAssignConfirmOpen = false"
      @confirm="confirmBulkCancelAssign"
    />

    <!-- ═══════ BULK DUPLICATE CONFIRM ═══════ -->
    <AdminConfirmModal
      :open="bulkDuplicateConfirmOpen"
      :title="t('games.bulk.duplicate')"
      :message="t('games.bulk_duplicate_confirm', { count: selectedIds.length })"
      :loading="formSaving"
      @close="bulkDuplicateConfirmOpen = false"
      @confirm="confirmBulkDuplicate"
    />

    <!-- ═══════ INLINE REFEREE MODAL ═══════ -->
    <AdminModal
      :open="refereeModalOpen"
      :title="refereeModalField?.field === 'Referee_1' ? t('games.field.referee_1') : t('games.field.referee_2')"
      max-width="sm"
      @close="cancelRefereeModal"
    >
      <div class="space-y-4">
        <div>
          <AdminRefereeAutocomplete
            v-model="editingValue"
            :matric="editingRefereeMatric"
            :journee-id="refereeModalField ? games.find(g => g.id === refereeModalField!.id)?.idJournee ?? null : null"
            @update:matric="editingRefereeMatric = $event"
            @cancel="cancelRefereeModal"
          />
        </div>
        <div v-if="editingRefereeMatric > 0">
          <label class="block text-sm font-medium text-header-900 dark:text-header-200 mb-1">{{ t('games.referee_team_label') }}</label>
          <select
            :value="refereeModalTeamValue"
            class="w-full px-3 py-2 text-sm border border-header-300 dark:border-header-700 rounded-lg bg-white dark:bg-header-900"
            @change="onRefereeModalTeamChange(($event.target as HTMLSelectElement).value)"
          >
            <option value="">--</option>
            <option v-for="tm in refereeModalTeams" :key="tm.id" :value="tm.libelle">{{ tm.libelle }}</option>
          </select>
        </div>
      </div>
      <template #footer>
        <button
          type="button"
          class="px-4 py-2 text-sm text-header-900 dark:text-header-50 bg-white dark:bg-header-900 border border-header-300 dark:border-header-700 rounded-lg hover:bg-header-50 dark:hover:bg-header-800"
          @click="cancelRefereeModal"
        >
          {{ t('common.cancel') }}
        </button>
        <button
          type="button"
          class="px-4 py-2 text-sm text-white bg-primary-600 rounded-lg hover:bg-primary-700"
          @click="confirmRefereeModal"
        >
          {{ t('common.save') }}
        </button>
      </template>
    </AdminModal>

    <!-- ═══════ SHOTCLOCK MODAL ═══════ -->
    <AdminModal
      :open="shotclockModalOpen"
      :title="t('games.field.shotclock')"
      max-width="sm"
      @close="cancelShotclockModal"
    >
      <div class="space-y-4">
        <div>
          <AdminRefereeAutocomplete
            v-model="editingValue"
            :matric="shotclockMatric"
            :journee-id="shotclockModalField ? games.find(g => g.id === shotclockModalField!.id)?.idJournee ?? null : null"
            :placeholder="t('games.shotclock_placeholder')"
            @update:matric="shotclockMatric = $event"
            @cancel="cancelShotclockModal"
          />
        </div>
      </div>
      <template #footer>
        <button
          type="button"
          class="px-4 py-2 text-sm text-header-900 dark:text-header-50 bg-white dark:bg-header-900 border border-header-300 dark:border-header-700 rounded-lg hover:bg-header-50 dark:hover:bg-header-800"
          @click="cancelShotclockModal"
        >
          {{ t('common.cancel') }}
        </button>
        <button
          type="button"
          class="px-4 py-2 text-sm text-white bg-primary-600 rounded-lg hover:bg-primary-700"
          @click="confirmShotclockModal"
        >
          {{ t('common.save') }}
        </button>
      </template>
    </AdminModal>

    <!-- Scroll to top -->
    <AdminScrollToTop :title="t('common.scroll_to_top')" />
  </div>
</template>
