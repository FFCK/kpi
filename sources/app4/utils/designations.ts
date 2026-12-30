import type { PermissionKey } from '~/utils/permissions'

// Suivi des Désignations (DOC/specs/FEATURE_DESIGNATIONS.md § 4, SUI-01 à SUI-06) : règles d'affichage pures.
// Les états, exigences et titulaires viennent de api2 (GET /admin/designations/coverage) : rien n'est recalculé ici.

export type ScopeType = 'NIVEAU' | 'COMPETITION' | 'EQUIPE' | 'EVENEMENT' | 'JOURNEE'
export type CoverageStatus = 'red' | 'green' | 'empty' | 'not_applicable'

export interface CoverageHolder {
  designationId: number
  matric: number
  name: string
  club: string | null
  origin: ScopeType
  /** Rang de la Désignation dans sa case (les titulaires arrivent déjà triés par rang). */
  order?: number
  warnings: string[]
  /** Toutes les Désignations regroupées sous ce titulaire (phases d'un tournoi) ; à défaut, designationId. */
  designationIds?: number[]
  /** Phases du groupe où cette personne n'est pas désignée ; absent si elle l'est sur toutes (SUI-11). */
  missingIds?: number[]
  authority?: string
  quality?: string | null
}

/** Titulaire de la saison précédente, pas encore désigné sur le périmètre équivalent (D33). */
export interface PreviousHolder {
  role: string
  matric: number
  name: string
  club: string | null
  authority: string
  order: number
  quality: string | null
}

export interface CoverageCell {
  requirement: 'required' | 'optional' | 'not_applicable'
  status: CoverageStatus
  holders: CoverageHolder[]
  previous?: PreviousHolder[]
}

export interface CoverageGameday {
  id: number
  label: string
  place: string
  department: string
  /** Club organisateur, identifié comme dans le classement national des clubs (code saisi, sinon libellé). */
  organiser: { code: string, label: string }
  start: string | null
  end: string | null
  eventIds: number[]
  cells: Record<string, CoverageCell>
}

export interface CoverageTeam {
  id: number
  label: string
  club: string | null
  cells: Record<string, CoverageCell>
}

export interface CoverageCompetition {
  code: string
  label: string
  /** Code_typeclt : CP = tournoi, dont les phases de mêmes dates et lieu sont regroupées. */
  type: string
  /** ATT / ON / END : une compétition terminée (END) est en lecture seule. */
  statut: string
  national: boolean
  cells: Record<string, CoverageCell>
  gamedays: CoverageGameday[]
  teams: CoverageTeam[]
}

export interface CoverageMatrix {
  season: string
  gamedayRoles: string[]
  competitions: CoverageCompetition[]
}

/** Libellé d'un rôle par langue ; il dépend du niveau de la compétition (DES-12). */
export interface RoleLabels {
  fr: string
  en: string
}

export interface RoleDefinition {
  code: string
  /** Libellé français des compétitions nationales (repli quand `labels` manque). */
  label: string
  labels?: { national: RoleLabels, other: RoleLabels }
  scopes: ScopeType[]
  mandateProfile: number | null
  authorities: string[]
  maxPerScope: number | null
  /** Profil le moins élevé (numéro le plus grand) qui peut désigner ce rôle. */
  designableByMaxProfile: number
}

export type RowKind = 'competition' | 'gameday' | 'team' | 'event' | 'level'

const STATUS_CLASSES: Record<CoverageStatus, string> = {
  red: 'bg-red-100 text-red-900 dark:bg-red-900/40 dark:text-red-100',
  green: 'bg-green-100 text-green-900 dark:bg-green-900/40 dark:text-green-100',
  empty: 'bg-white text-header-700 dark:bg-header-900 dark:text-header-200',
  not_applicable: 'bg-header-100 text-header-400 dark:bg-header-800 dark:text-header-500',
}

/** Compétition terminée : ses désignations et ses clubs organisateurs ne se modifient plus (verrou de l'api2). */
export const isCompetitionEnded = (competition: Pick<CoverageCompetition, 'statut'>): boolean => competition.statut === 'END'

/** Couleurs du statut d'une compétition, celles de la page Compétitions. */
export const COMPETITION_STATUS_CLASSES: Record<string, string> = {
  ATT: 'bg-header-600 text-header-50 italic',
  ON: 'bg-success-500 text-success-50 italic',
  END: 'bg-primary-900 text-primary-50 italic',
}

export const statusClasses = (status: CoverageStatus): string => STATUS_CLASSES[status]

/** Périmètre d'une Désignation posée depuis une ligne de la matrice. */
export const scopeOfRow = (kind: RowKind, id: string | number): { scopeType: ScopeType, scopeId: string } => ({
  scopeType: ({ competition: 'COMPETITION', gameday: 'JOURNEE', team: 'EQUIPE', event: 'EVENEMENT', level: 'NIVEAU' } as const)[kind],
  scopeId: String(id),
})

/** Un titulaire hérité (SUI-03) se supprime depuis la ligne où il a été désigné, pas depuis la journée. */
export const isInherited = (holder: CoverageHolder, kind: RowKind): boolean => holder.origin !== scopeOfRow(kind, '').scopeType

/** On peut encore désigner sur ce périmètre tant que le nombre maximal de titulaires propres n'est pas atteint. */
export const canAddHolder = (cell: CoverageCell, kind: RowKind, role: RoleDefinition | undefined): boolean => {
  if (!role || cell.status === 'not_applicable') {
    return false
  }
  const own = cell.holders.filter(holder => !isInherited(holder, kind)).length
  return role.maxPerScope === null || own < role.maxPerScope
}

/** Droit (table des permissions) qui permet de désigner un rôle : les rôles de la CNA et les RC ont un droit propre. */
export const designationRight = (role: RoleDefinition): PermissionKey => {
  if (role.code === 'BUREAU_CNA' || role.code === 'MEMBRE_CNA') return 'designations.designateCna'
  return role.code === 'RC' ? 'designations.designateRc' : 'designations.designate'
}

/** Un rôle se modifie (ajout, retrait) si l'utilisateur en a le droit ; sinon il se consulte seulement. */
export const canEditRole = (role: RoleDefinition | undefined, can: (key: PermissionKey) => boolean): boolean => !!role && can(designationRight(role))

/**
 * Libellé d'un rôle (DES-12) dans la langue de l'interface : celui des nationales ou des autres sections ; niveau
 * inconnu (en-têtes communs à tous les niveaux) = les deux, « Représentant CNA / Officiel principal ».
 */
export const roleLabel = (role: RoleDefinition | undefined, locale: string, national?: boolean, fallback = ''): string => {
  if (!role) return fallback
  if (!role.labels) return role.label
  const lang: keyof RoleLabels = locale === 'en' ? 'en' : 'fr'
  const nationalLabel = role.labels.national[lang]
  const otherLabel = role.labels.other[lang]
  if (national === undefined) {
    return nationalLabel === otherLabel ? nationalLabel : `${nationalLabel} / ${otherLabel}`
  }
  return national ? nationalLabel : otherLabel
}

/** Club étranger : code pays sur trois lettres suivi d'un numéro (ITA01) ; les clubs et comités français n'en ont pas. */
const FOREIGN_CLUB = /^([A-Z]{3})\d+$/

/** Club d'un officiel tel qu'affiché : le pays seul pour un club étranger (ITA01 → ITA), le code sinon. */
export const clubLabel = (club: string): string => FOREIGN_CLUB.exec(club)?.[1] ?? club

export const holderLabel = (holder: Pick<CoverageHolder, 'name' | 'club'>): string => (holder.club ? `${holder.name} (${clubLabel(holder.club)})` : holder.name)

/** Rang proposé pour la prochaine Désignation d'une case : dernier rang des titulaires propres + 1 (1 si aucun). */
export const nextHolderOrder = (cell: CoverageCell, kind: RowKind): number =>
  Math.max(0, ...cell.holders.filter(holder => !isInherited(holder, kind)).map(holder => holder.order ?? 0)) + 1

export const WARNING_NO_EMAIL = 'no_email'

/** Nombre de cases rouges, et de cases dont un titulaire n'a pas d'email (ni compte ni mandat), pour l'en-tête. */
export const countStatuses = (matrix: CoverageMatrix): Record<'red' | 'noEmail', number> => {
  const counts = { red: 0, noEmail: 0 }
  const tally = (cells: Record<string, CoverageCell>) => {
    for (const cell of Object.values(cells)) {
      if (cell.status === 'red') counts.red++
      if (cell.holders.some(holder => holder.warnings.includes(WARNING_NO_EMAIL))) counts.noEmail++
    }
  }
  for (const competition of matrix.competitions) {
    tally(competition.cells)
    competition.gamedays.forEach(gameday => tally(gameday.cells))
    competition.teams.forEach(team => tally(team.cells))
  }
  return counts
}

/** Date d'une journée, « 07/03 » ou « 07/03 – 08/03 ». */
export const gamedayDates = (start: string | null, end: string | null): string => {
  const short = (date: string | null) => (date ? `${date.slice(8, 10)}/${date.slice(5, 7)}` : '')
  return end && end !== start ? `${short(start)} – ${short(end)}` : short(start)
}

/** Une ligne du tableau des journées : une journée, ou les phases d'un tournoi (CP) de mêmes dates et lieu. */
export interface GamedayRow {
  key: string
  ids: number[]
  labels: string[]
  place: string
  department: string
  organiser: { code: string, label: string }
  start: string | null
  end: string | null
  cells: Record<string, CoverageCell>
}

/** Du pire au meilleur : l'état d'un groupe de phases est le pire de ses phases. */
const STATUS_ORDER: CoverageStatus[] = ['red', 'empty', 'green', 'not_applicable']

const mergeCells = (gamedays: CoverageGameday[], role: string): CoverageCell => {
  const cells = gamedays.map(gameday => gameday.cells[role]).filter(cell => cell !== undefined)
  const holders = new Map<string, CoverageHolder>()
  const missingOf = (matric: number) => gamedays
    .filter(gameday => !gameday.cells[role]?.holders.some(holder => holder.origin === 'JOURNEE' && holder.matric === matric))
    .map(gameday => gameday.id)
  for (const cell of cells) {
    for (const holder of cell.holders) {
      // une Désignation héritée est commune aux phases ; une Désignation propre se répète sur chaque phase
      const key = holder.origin === 'JOURNEE' ? `own-${holder.matric}` : `inherited-${holder.designationId}`
      const known = holders.get(key)
      const ids = [...(known?.designationIds ?? []), ...(holder.designationIds ?? [holder.designationId])]
      holders.set(key, { ...(known ?? holder), designationIds: [...new Set(ids)] })
    }
  }
  return {
    requirement: cells[0]?.requirement ?? 'optional',
    status: STATUS_ORDER.find(status => cells.some(cell => cell.status === status)) ?? 'empty',
    holders: [...holders.values()].map((holder) => {
      const missingIds = holder.origin === 'JOURNEE' ? missingOf(holder.matric) : []
      return missingIds.length > 0 ? { ...holder, missingIds } : holder
    }),
  }
}

export const gamedayRows = (competition: Pick<CoverageCompetition, 'type' | 'gamedays'>): GamedayRow[] => {
  const groups = new Map<string, CoverageGameday[]>()
  for (const gameday of competition.gamedays) {
    const key = competition.type === 'CP' ? `${gameday.start}|${gameday.end}|${gameday.place}` : String(gameday.id)
    groups.set(key, [...(groups.get(key) ?? []), gameday])
  }
  return [...groups.entries()].map(([key, gamedays]) => {
    const roles = [...new Set(gamedays.flatMap(gameday => Object.keys(gameday.cells)))]
    return {
      key,
      ids: gamedays.map(gameday => gameday.id),
      labels: gamedays.map(gameday => gameday.label),
      place: gamedays[0].place,
      department: gamedays[0].department,
      // les phases d'un tournoi ont le même organisateur ; on garde le premier renseigné
      organiser: gamedays.map(gameday => gameday.organiser).find(organiser => organiser.label !== '') ?? gamedays[0].organiser,
      start: gamedays[0].start,
      end: gamedays[0].end,
      cells: Object.fromEntries(roles.map(role => [role, mergeCells(gamedays, role)])),
    }
  })
}

/** Rôles affichés : tous sauf ceux masqués par le menu Affichage, dans l'ordre de l'API. */
export const visibleRoles = (roles: string[], hidden: string[]): string[] => roles.filter(role => !hidden.includes(role))

/** Identifiants à supprimer pour retirer un titulaire (toutes ses Désignations regroupées). */
export const designationIdsOf = (holder: CoverageHolder): number[] => holder.designationIds ?? [holder.designationId]

/** Désignations à créer pour étendre un titulaire aux phases du groupe où il manque, à l'identique (SUI-11). */
export const phaseExtension = (season: string, role: string, holder: CoverageHolder) => (holder.missingIds ?? []).map(id => ({
  season,
  role,
  ...scopeOfRow('gameday', id),
  matric: holder.matric,
  authority: holder.authority,
  order: holder.order ?? 1,
  quality: holder.quality ?? null,
}))

/**
 * Lignes où désigner une personne (SUI-11) : seulement les phases où elle manque, api2 refusant un doublon. Personne
 * absente du groupe, ou déjà désignée partout (le refus est alors affiché) : toutes.
 */
export const idsToDesignate = (target: Pick<DesignationTarget, 'ids' | 'holders'>, matric: number): (string | number)[] =>
  target.holders?.find(holder => holder.matric === matric && holder.missingIds)?.missingIds ?? target.ids ?? []

/** Cible de la fenêtre « Désigner » : une ligne du suivi (kind + ids) ou un périmètre direct (scopeType + scopeIds). */
export interface DesignationTarget {
  role: string
  label: string
  /** Niveau de la compétition, pour le libellé du rôle (DES-12) ; absent = inconnu. */
  national?: boolean
  kind?: RowKind
  ids?: (string | number)[]
  /** Titulaires actuels de la case, pour ne pas redésigner sur les phases déjà pourvues. */
  holders?: CoverageHolder[]
  scopeType?: ScopeType
  scopeIds?: string[]
  /** Rang proposé à la nouvelle Désignation : celui du dernier titulaire propre + 1. */
  nextOrder?: number
}

/**
 * Cases d'un périmètre autre qu'une journée (compétition, événement, équipe) : ses Désignations propres, par rôle
 * autorisé sur ce périmètre. Pas d'exigence ici : le suivi de couverture la porte.
 */
export const scopeCells = (
  scopeType: ScopeType,
  roles: RoleDefinition[],
  items: { id: number, role: string, order?: number, matric: number, lastName: string | null, firstName: string | null, club: string | null, hasEmail?: boolean }[],
): Record<string, CoverageCell> => Object.fromEntries(roles
  .filter(role => role.scopes.includes(scopeType))
  .map((role) => {
    const holders: CoverageHolder[] = items.filter(item => item.role === role.code).map(item => ({
      designationId: item.id,
      matric: item.matric,
      name: `${item.lastName ?? ''} ${item.firstName ?? ''}`.trim(),
      club: item.club,
      origin: scopeType,
      order: item.order,
      warnings: item.hasEmail === false ? [WARNING_NO_EMAIL] : [],
    }))
    return [role.code, { requirement: 'optional', status: holders.length ? 'green' : 'empty', holders }]
  }))

/** Ligne de suivi correspondant à un périmètre (pour savoir quels titulaires sont hérités). */
export const rowKindOf = (scopeType: ScopeType): RowKind =>
  ({ COMPETITION: 'competition', JOURNEE: 'gameday', EQUIPE: 'team', EVENEMENT: 'event', NIVEAU: 'level' } as const)[scopeType]

/** `perimetre_id` des Désignations du niveau national : bureau et membres de la CNA (D16, D21). */
export const NATIONAL_LEVEL = 'NATIONAL'

/** Corps de la Désignation qui reprend un titulaire de la saison précédente, sur un périmètre de la saison. */
export const designationOfPrevious = (season: string, scope: { scopeType: ScopeType, scopeId: string }, holder: PreviousHolder) => ({
  season,
  role: holder.role,
  ...scope,
  matric: holder.matric,
  authority: holder.authority,
  order: holder.order,
  quality: holder.quality,
})

/** Périmètre ouvert dans la fenêtre « Désignations » d'une page compétitions, événements ou équipes. */
export interface ScopeModalTarget { season: string, scopeType: ScopeType, scopeId: string | number, label: string }

/**
 * Compétitions affichées (SUI-09) : celles cochées dans le filtre, restreintes au contexte de travail actif ; aucune
 * cochée (ou aucune dans le contexte) = tout le contexte. Jamais une compétition hors du contexte.
 */
export const contextCompetitionCodes = (selected: string[], context: string[]): string[] => {
  const inContext = selected.filter(code => context.includes(code))
  return inContext.length > 0 ? inContext : [...context]
}

/** Filtres du suivi mémorisés dans le navigateur. */
interface SavedFilters { competitionCodes?: string[], onlyGaps?: boolean }

/** Suivi des Désignations ouvert sur une compétition (SUI-10). */
export const designationsLink = (competition: string) => ({ path: '/designations', query: { competition } })

/**
 * Filtres à l'ouverture du suivi (SUI-10) : la compétition du lien l'emporte sur les filtres mémorisés, et « Seulement
 * les manques » est levé, sinon une compétition entièrement pourvue n'apparaîtrait pas.
 */
export const initialFilters = (linked: unknown, saved: SavedFilters): Required<SavedFilters> & { fromLink: boolean } => {
  if (typeof linked === 'string' && linked !== '') return { competitionCodes: [linked], onlyGaps: false, fromLink: true }
  return {
    competitionCodes: Array.isArray(saved.competitionCodes) ? saved.competitionCodes : [],
    onlyGaps: saved.onlyGaps === true,
    fromLink: false,
  }
}

/** Longueur maximale d'un email, celle de api2 (AdminDesignationsController::MAX_EMAIL_LENGTH). */
const MAX_EMAIL_LENGTH = 100
/** Partie locale, @, domaine d'au moins deux libellés non vides : ce que filter_var(FILTER_VALIDATE_EMAIL) accepte en pratique. */
const EMAIL_PATTERN = /^[^\s@]+@[^\s@.]+(\.[^\s@.]+)+$/

/** Email acceptable par api2 pour créer le compte d'un licencié désigné (D5). */
export const isValidEmail = (email: string): boolean => {
  const trimmed = email.trim()
  return trimmed.length <= MAX_EMAIL_LENGTH && EMAIL_PATTERN.test(trimmed)
}
