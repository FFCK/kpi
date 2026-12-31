/**
 * Single table of the access rights of app4 (DOC/specs/FEATURE_ACCESS_RIGHTS_DISPLAY.md). It decides what a page
 * shows (`authStore.can`), feeds the rights badges and the rights matrix. No Nuxt import: unit-tested with Vitest.
 *
 * Every new or changed permission is made here, and checked against the guard of api2 for the same action.
 * The profile decides alone: state conditions (lock, status, past season) stay in the pages and are only named here.
 */

export const PROFILE_LEVELS = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10] as const
/** Highest level of the linear hierarchy: 9 "Table de marque" and 10 "Contrôle équipement" are outside it. */
const HIERARCHY_MAX = 8

export type RuleCondition =
  | 'notLocked' | 'statusOn' | 'statusEnd' | 'statusPending' | 'notEnded' | 'pastSeason'
  | 'emptyGroup' | 'perimeter' | 'serverThreshold' | 'publishedOnly'

export interface PermissionRule {
  profiles: readonly number[]
  /** Capability that also opens the right, whatever the profile. */
  capability?: 'editor'
  condition?: RuleCondition
}

const upTo = (max: number): number[] => PROFILE_LEVELS.filter(level => level <= max)
const rule = (profiles: number[], extra: Omit<PermissionRule, 'profiles'> = {}): PermissionRule => ({ profiles, ...extra })

const SUPER_ADMIN = upTo(1)
const ADMINS = upTo(2)
const ALL_BUT_TEAM = PROFILE_LEVELS.filter(level => level !== 7)

/** Keys are `<page>.<action>`; `<page>.view` is the access to the page (menu, home tile). */
export const PERMISSIONS = {
  'competitions.view': rule(upTo(8)),
  'competitions.create': rule(ADMINS),
  'competitions.edit': rule(upTo(3)),
  'competitions.delete': rule(ADMINS),
  'competitions.publish': rule(upTo(4)),
  'competitions.lock': rule(upTo(4), { condition: 'notEnded' }),
  'competitions.status': rule(upTo(4)),
  'competitions.statusPastSeason': rule(ADMINS, { condition: 'pastSeason' }),
  'competitions.designations': rule(ADMINS),
  'competitions.importedCode': rule(ADMINS),
  'competitions.images': rule(upTo(3)),
  'competitions.imageUpload': rule(ADMINS),

  'documents.view': rule([...upTo(6), 8]),
  'documents.events': rule(ADMINS),
  'documents.control': rule(upTo(6)),
  'documents.birthdateSheet': rule(ADMINS),
  'documents.schema': rule(ADMINS),

  'teams.view': rule([...upTo(8), 10]),
  'teams.edit': rule(upTo(6), { condition: 'notLocked' }),
  'teams.specialOps': rule(upTo(4), { condition: 'notLocked' }),
  'teams.addDelete': rule(upTo(3), { condition: 'notLocked' }),
  'teams.properties': rule(ADMINS, { condition: 'notLocked' }),
  'teams.poolDraw': rule(ALL_BUT_TEAM, { condition: 'statusPending' }),

  'gamedays.view': rule(upTo(8)),
  'gamedays.edit': rule(upTo(4)),
  'gamedays.select': rule(upTo(3)),
  'gamedays.designations': rule(upTo(5)),

  'games.view': rule(upTo(9)),
  'games.edit': rule(upTo(6)),
  'games.score': rule([...upTo(6), 9]),
  'games.lock': rule(upTo(6)),
  'games.select': rule(upTo(6)),
  'games.publicationColumns': rule(ALL_BUT_TEAM),

  'rankings.view': rule(upTo(8)),
  'rankings.computed': rule(upTo(6)),
  'rankings.edit': rule(upTo(6), { condition: 'statusOn' }),
  'rankings.removePhaseTeam': rule(upTo(4), { condition: 'statusOn' }),
  'rankings.publish': rule(upTo(6), { condition: 'statusOn' }),
  'rankings.unpublish': rule(upTo(3), { condition: 'statusOn' }),
  'rankings.consolidate': rule(upTo(6), { condition: 'statusOn' }),
  'rankings.transfer': rule(upTo(4), { condition: 'statusEnd' }),
  'rankings.changeType': rule(ADMINS),
  'rankings.changeStatus': rule(upTo(3)),
  'rankings.changeStatusPastSeason': rule(ADMINS, { condition: 'pastSeason' }),
  'rankings.initial': rule(upTo(6)),
  'rankings.initialEdit': rule(upTo(3), { condition: 'notEnded' }),

  'stats.view': rule(upTo(8)),
  'stats.restricted': rule(upTo(6)),

  'groups.view': rule(ADMINS),
  'groups.delete': rule(SUPER_ADMIN, { condition: 'emptyGroup' }),

  'events.view': rule(ADMINS),
  'events.associate': rule(ADMINS),
  'events.designations': rule(ADMINS),
  'events.delete': rule(SUPER_ADMIN),

  'clubs.view': rule(upTo(8)),
  'clubs.edit': rule(ADMINS),
  'athletes.view': rule(upTo(8)),
  'athletes.edit': rule(ADMINS),
  'athletes.filter': rule(upTo(4)),

  'surclassements.view': rule(upTo(8)),
  'surclassements.manage': rule(ADMINS),
  'surclassements.editPce': rule(SUPER_ADMIN),
  'surclassements.categories': rule(SUPER_ADMIN),

  'refereesPool.view': rule(ADMINS),
  'refereesPool.manage': rule(ADMINS),
  'designations.view': rule(upTo(3)),
  'designations.statements': rule(ADMINS),
  'designations.designate': rule(upTo(3)),
  'designations.designateRc': rule(ADMINS),
  'designations.designateCna': rule(SUPER_ADMIN),
  'reports.view': rule(upTo(8)),
  'cardSuspensions.view': rule(ADMINS),
  'cardSuspensions.manage': rule(ADMINS),

  'presence.teamView': rule([...upTo(8), 10]),
  'presence.matchView': rule(upTo(9)),
  'presence.teamWrite': rule([...upTo(7), 10], { condition: 'perimeter' }),
  'presence.matchWrite': rule([...upTo(7), 9], { condition: 'notLocked' }),
  'presence.copyMatchDay': rule(upTo(6), { condition: 'notLocked' }),
  'presence.copyMatchCompetition': rule(upTo(4), { condition: 'notLocked' }),
  'presence.createPlayer': rule([...upTo(4), 10], { condition: 'notLocked' }),
  'presence.searchLicense': rule([...ADMINS, 10]),
  'presence.override': rule(ADMINS, { condition: 'serverThreshold' }),
  'presence.initStarters': rule(upTo(6)),

  'scoring.access': rule([...upTo(6), 9]),
  'scoring.validate': rule(upTo(6)),
  'scrutineering.manage': rule([...ADMINS, 5, 10]),

  'copy.view': rule(ADMINS),
  'operations.view': rule(ADMINS),
  'operations.mercure': rule(SUPER_ADMIN),
  'medals.view': rule(SUPER_ADMIN),
  'clubRanking.view': rule(SUPER_ADMIN),
  'tv.view': rule(ADMINS),
  'eventCache.view': rule(ADMINS),

  'users.view': rule(upTo(4)),
  'users.edit': rule(upTo(3)),
  'users.mandates': rule(upTo(4)),
  'users.delete': rule(ADMINS),
  'users.export': rule(ADMINS),
  'users.anyTarget': rule(SUPER_ADMIN),
  'users.events': rule(ADMINS),
  'users.editorCapability': rule(ADMINS),
  'users.forcedPassword': rule(SUPER_ADMIN),
  'journal.view': rule(ADMINS),

  'cms.view': rule(ADMINS, { capability: 'editor' }),
  'cms.delete': rule(ADMINS),
  'cms.photoOfDay': rule(ADMINS),
  'cms.site': rule(SUPER_ADMIN),

  'rights.view': rule(SUPER_ADMIN),

  // Admin PDF documents. Keep in step with sources/api2/src/Pdf/PdfCatalog.php (PDF_GOTENBERG.md § 7).
  'pdf.teams-groups': rule(upTo(8)),
  'pdf.presence': rule([...upTo(8), 10]),
  'pdf.scrutineering-control': rule([...ADMINS, 5, 10]),
  'pdf.referees-pool': rule(ADMINS),
  'pdf.instances': rule(upTo(8)),
  'pdf.games-list': rule(upTo(9)),
  'pdf.scoresheet': rule(upTo(9)),
  'pdf.ranking': rule(upTo(6)),
  'pdf.ranking-team-detail': rule(upTo(6)),
  'pdf.ranking-gameday-detail': rule(upTo(6)),
  'pdf.ranking-phases': rule(upTo(6)),
  'pdf.ranking-tiebreak': rule(upTo(6)),
  'pdf.stats': rule(upTo(8)),
  'pdf.cards': rule(upTo(6)),
  'pdf.schema': rule(upTo(8)),
  'pdf.club-ranking': rule(SUPER_ADMIN),
  'pdf.rules-catalog': rule(SUPER_ADMIN),
  // Options adding data to the presence sheet (PDF_GOTENBERG.md § 7.2, I2)
  'pdfOption.visa': rule(upTo(6)),
  'pdfOption.u21': rule(upTo(6)),
  'pdfOption.birthdate': rule(ADMINS),
} satisfies Record<string, PermissionRule>

export type PermissionKey = keyof typeof PERMISSIONS

export const PERMISSION_KEYS = Object.keys(PERMISSIONS) as PermissionKey[]

export const permissionRule = (key: PermissionKey): PermissionRule => PERMISSIONS[key]

export interface PermissionSubject {
  /** Effective profile (active mandate, else main profile) */
  profile: number
  /** Main profile of the account */
  capabilities?: readonly string[]
}

/** Profile rule only: for the pure helpers that receive a profile. */
export function allowsProfile(key: PermissionKey, profile: number): boolean {
  return permissionRule(key).profiles.includes(profile)
}

export function isAllowed(key: PermissionKey, subject: PermissionSubject): boolean {
  const { profiles, capability } = permissionRule(key)
  if (capability && subject.capabilities?.includes(capability)) return true
  return profiles.includes(subject.profile)
}

/** Highest level of the hierarchy that has the right, for the thresholds that api2 may override. */
export const maxProfileOf = (key: PermissionKey): number => Math.max(...permissionRule(key).profiles)

/** Short text of a badge: « 1 », « ≤3 », « ≤8 −7 », « ≤2 +5 +10 », « ≤2 +R* » (§ 4.1 of the spec). */
export function profilesLabel(key: PermissionKey): string {
  const { profiles, capability, condition } = permissionRule(key)
  const parts = levelsLabel(profiles)
  if (capability === 'editor') parts.push('+R')
  return `${parts.join(' ')}${condition ? '*' : ''}`
}

/**
 * Shortest reading of a list of profiles: « ≤9 » for every level up to 9, « ≠7 » for all of them but one, otherwise
 * the range of the hierarchy followed by the levels outside it.
 */
function levelsLabel(levels: readonly number[]): string[] {
  const max = Math.max(...levels)
  if (levels.length === max) return [max === 1 ? '1' : `≤${max}`]
  const excluded = PROFILE_LEVELS.filter(level => !levels.includes(level))
  if (excluded.length === 1) return [`≠${excluded[0]}`]
  return [
    ...hierarchyLabel(levels.filter(level => level <= HIERARCHY_MAX)),
    ...levels.filter(level => level > HIERARCHY_MAX).map(level => `+${level}`)
  ]
}

function hierarchyLabel(levels: readonly number[]): string[] {
  const max = Math.max(...levels)
  const missing = upTo(max).filter(level => !levels.includes(level))
  const range = (to: number) => (to === 1 ? '1' : `≤${to}`)
  if (missing.length === 0) return [range(max)]
  if (missing.length === 1) return [range(max), `−${missing[0]}`]
  const prefix = missing[0]! - 1
  return [range(prefix), ...levels.filter(level => level > prefix).map(level => `+${level}`)]
}

/**
 * Account a user may act on in the users page (api2 AdminUsersController): profile 1 reaches any account, the others
 * only the accounts of a strictly higher level number (edit, delete). Mandates also open on the accounts of the same
 * level, and profiles 3 and 4 reach the accounts from level 3.
 */
const MANDATE_FLOOR: Readonly<Record<number, number>> = { 3: 3, 4: 3 }

export function canTargetUser(action: 'edit' | 'delete' | 'mandates', profile: number, targetProfile: number): boolean {
  if (!allowsProfile(`users.${action}`, profile)) return false
  if (allowsProfile('users.anyTarget', profile)) return true
  return action === 'mandates' ? targetProfile >= (MANDATE_FLOOR[profile] ?? profile) : targetProfile > profile
}

/** Page access of each route, the longest prefix first: badge of the page and rights matrix order. */
const ROUTE_PERMISSIONS: ReadonlyArray<readonly [string, PermissionKey]> = [
  ['/competitions/copy', 'copy.view'],
  ['/competitions', 'competitions.view'],
  ['/documents', 'documents.view'],
  ['/teams', 'teams.view'],
  ['/gamedays', 'gamedays.view'],
  ['/games', 'games.view'],
  ['/rankings/initial', 'rankings.initial'],
  ['/rankings', 'rankings.view'],
  ['/stats', 'stats.view'],
  ['/groups', 'groups.view'],
  ['/events', 'events.view'],
  ['/clubs', 'clubs.view'],
  ['/athletes', 'athletes.view'],
  ['/surclassements', 'surclassements.view'],
  ['/referees-pool', 'refereesPool.view'],
  ['/designations', 'designations.view'],
  ['/reports', 'reports.view'],
  ['/card-suspensions', 'cardSuspensions.view'],
  ['/operations', 'operations.view'],
  ['/medals', 'medals.view'],
  ['/club-ranking', 'clubRanking.view'],
  ['/tv', 'tv.view'],
  ['/live/cache-manager', 'eventCache.view'],
  ['/users', 'users.view'],
  ['/journal', 'journal.view'],
  ['/cms/menu', 'cms.site'],
  ['/cms/home', 'cms.site'],
  ['/cms/redirects', 'cms.site'],
  ['/cms/categories', 'cms.site'],
  ['/cms', 'cms.view'],
  ['/presence/team', 'presence.teamView'],
  ['/presence/match', 'presence.matchView'],
  ['/scrutineering', 'scrutineering.manage'],
  ['/access-rights', 'rights.view'],
]

const EVENT_ASSOCIATION_ROUTE = /^\/events\/[^/]+\/gamedays/
const SCORING_ROUTE = /^\/games\/[^/]+\/scoring/

export function routePermission(path: string): PermissionKey | null {
  if (EVENT_ASSOCIATION_ROUTE.test(path)) return 'events.associate'
  if (SCORING_ROUTE.test(path)) return 'scoring.access'
  return ROUTE_PERMISSIONS.find(([prefix]) => path === prefix || path.startsWith(`${prefix}/`))?.[1] ?? null
}
