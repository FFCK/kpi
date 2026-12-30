// FEATURE_ACCESS_RIGHTS_DISPLAY.md § 6: the single table of the access rights.
import { readdirSync, readFileSync } from 'node:fs'
import { join, relative } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'
import fr from '../../i18n/locales/fr.json'
import en from '../../i18n/locales/en.json'
import { canTargetUser, isAllowed, PERMISSION_KEYS, permissionRule, profilesLabel, routePermission, type PermissionKey } from '../../utils/permissions'
import { filterPermissions, groupOf } from '../../utils/rightsMatrix'

const subject = (profile: number, extra: { mainProfile?: number, capabilities?: string[] } = {}) =>
  ({ profile, mainProfile: extra.mainProfile ?? profile, capabilities: extra.capabilities })

describe('isAllowed', () => {
  it('ADM-RGT-01: follows the profiles of the rule, or its capability', () => {
    expect(isAllowed('competitions.edit', subject(3))).toBe(true)
    expect(isAllowed('competitions.edit', subject(4))).toBe(false)
    expect(isAllowed('cms.view', subject(7))).toBe(false)
    expect(isAllowed('cms.view', subject(7, { capabilities: ['editor'] }))).toBe(true)
    expect(isAllowed('competitions.view', subject(99))).toBe(false)
  })

  it('ADM-RGT-02: reads a mainProfile rule on the main profile, the others on the active mandate', () => {
    expect(isAllowed('rights.view', subject(5, { mainProfile: 1 }))).toBe(true)
    expect(isAllowed('rights.view', subject(1, { mainProfile: 2 }))).toBe(false)
    // E5: the former « super admin » actions follow the mandate, as api2 does
    for (const key of ['events.delete', 'groups.delete', 'cms.site', 'users.forcedPassword'] as PermissionKey[]) {
      expect([key, isAllowed(key, subject(5, { mainProfile: 1 }))]).toEqual([key, false])
    }
  })
})

describe('profilesLabel (ADM-RGT-03)', () => {
  it.each<[PermissionKey, string]>([
    ['medals.view', '1'],
    ['competitions.edit', '≤3'],
    ['documents.view', '≤8 −7'],
    ['teams.view', '≤8 +10'],
    ['scrutineering.manage', '≤2 +5 +10'],
    ['cms.view', '≤2 +R'],
    ['rankings.publish', '≤6*'],
    ['rights.view', '1P'],
    ['games.score', '≤6 +9'],
    ['teams.poolDraw', '≤8 −7 +9 +10*'],
  ])('%s → %s', (key, label) => {
    expect(profilesLabel(key)).toBe(label)
  })
})

/** ADM-RGT-06: rights as the pages applied them before the table, with the owner decisions E2, E3 and E4. */
const EXPECTED: Record<string, string> = {
  'competitions.view': '≤8', 'competitions.create': '≤2', 'competitions.edit': '≤3', 'competitions.delete': '≤2',
  'competitions.publish': '≤4', 'competitions.lock': '≤4*', 'competitions.status': '≤4', 'competitions.statusPastSeason': '≤2*',
  'competitions.designations': '≤2', 'competitions.importedCode': '≤2', 'competitions.images': '≤3', 'competitions.imageUpload': '≤2',
  'documents.view': '≤8 −7', 'documents.events': '≤2', 'documents.control': '≤6', 'documents.birthdateSheet': '≤2', 'documents.schema': '≤2',
  'teams.view': '≤8 +10', 'teams.edit': '≤6*', 'teams.specialOps': '≤4*', 'teams.addDelete': '≤3*', 'teams.properties': '≤2*', 'teams.poolDraw': '≤8 −7 +9 +10*',
  'gamedays.view': '≤8', 'gamedays.edit': '≤4', 'gamedays.select': '≤3', 'gamedays.designations': '≤5',
  'games.view': '≤8 +9', 'games.edit': '≤6', 'games.score': '≤6 +9', 'games.lock': '≤6', 'games.select': '≤6', 'games.publicationColumns': '≤8 −7 +9 +10',
  'rankings.view': '≤8', 'rankings.computed': '≤6', 'rankings.edit': '≤6*', 'rankings.removePhaseTeam': '≤4*', 'rankings.publish': '≤6*', 'rankings.unpublish': '≤3*',
  'rankings.consolidate': '≤6*', 'rankings.transfer': '≤4*', 'rankings.changeType': '≤2', 'rankings.changeStatus': '≤3',
  'rankings.changeStatusPastSeason': '≤2*', 'rankings.initial': '≤6', 'rankings.initialEdit': '≤3*',
  'stats.view': '≤8', 'stats.restricted': '≤6',
  'groups.view': '≤2', 'groups.delete': '1*', 'events.view': '≤2', 'events.associate': '≤2', 'events.designations': '≤2', 'events.delete': '1',
  'clubs.view': '≤8', 'clubs.edit': '≤2', 'athletes.view': '≤8', 'athletes.edit': '≤2', 'athletes.filter': '≤4',
  'surclassements.view': '≤8', 'surclassements.manage': '≤2', 'surclassements.editPce': '1', 'surclassements.categories': '1',
  'refereesPool.view': '≤2', 'refereesPool.manage': '≤2', 'designations.view': '≤3', 'designations.statements': '≤2',
  'designations.designate': '≤3', 'designations.designateRc': '≤2', 'designations.designateCna': '1',
  'reports.view': '≤8', 'cardSuspensions.view': '≤2', 'cardSuspensions.manage': '≤2',
  'presence.teamView': '≤8 +10', 'presence.matchView': '≤8 +9', 'presence.teamWrite': '≤7 +10*', 'presence.matchWrite': '≤7 +9*', 'presence.copyMatchDay': '≤6*',
  'presence.copyMatchCompetition': '≤4*', 'presence.createPlayer': '≤4 +10*', 'presence.searchLicense': '≤2 +10',
  'presence.override': '≤2*', 'presence.initStarters': '≤6',
  'scoring.access': '≤6 +9', 'scoring.validate': '≤6', 'scrutineering.manage': '≤2 +5 +10',
  'copy.view': '≤2', 'operations.view': '≤2', 'operations.mercure': '1', 'medals.view': '1', 'clubRanking.view': '1',
  'tv.view': '≤2', 'eventCache.view': '≤2',
  'users.view': '≤4', 'users.edit': '≤3', 'users.mandates': '≤4', 'users.delete': '≤2', 'users.export': '≤2', 'users.anyTarget': '1', 'users.events': '≤2',
  'users.editorCapability': '≤2', 'users.forcedPassword': '1', 'journal.view': '≤2',
  'cms.view': '≤2 +R', 'cms.delete': '≤2', 'cms.photoOfDay': '≤2', 'cms.site': '1', 'rights.view': '1P',
  'pdf.teams-groups': '≤8', 'pdf.presence': '≤8 +10', 'pdf.scrutineering-control': '≤2 +5 +10', 'pdf.referees-pool': '≤2',
  'pdf.instances': '≤8', 'pdf.games-list': '≤8 +9', 'pdf.scoresheet': '≤8 +9', 'pdf.ranking': '≤6', 'pdf.ranking-team-detail': '≤6',
  'pdf.ranking-gameday-detail': '≤6', 'pdf.ranking-phases': '≤6', 'pdf.ranking-tiebreak': '≤6', 'pdf.stats': '≤8', 'pdf.cards': '≤6',
  'pdf.schema': '≤8', 'pdf.club-ranking': '1', 'pdf.rules-catalog': '1',
  'pdfOption.visa': '≤6', 'pdfOption.u21': '≤6', 'pdfOption.birthdate': '≤2',
}

describe('users page targets', () => {
  it('lets profile 1 act on any account, the others on a strictly higher level number', () => {
    expect(canTargetUser('edit', 1, 1)).toBe(true)
    expect(canTargetUser('delete', 2, 2)).toBe(false)
    expect(canTargetUser('delete', 2, 3)).toBe(true)
    expect(canTargetUser('edit', 3, 4)).toBe(true)
    expect(canTargetUser('edit', 4, 5)).toBe(false)
  })

  it('opens the mandates on the same level, and from level 3 for profiles 3 and 4', () => {
    expect(canTargetUser('mandates', 2, 2)).toBe(true)
    expect(canTargetUser('mandates', 2, 1)).toBe(false)
    expect(canTargetUser('mandates', 4, 3)).toBe(true)
    expect(canTargetUser('mandates', 4, 2)).toBe(false)
    expect(canTargetUser('mandates', 5, 7)).toBe(false)
  })
})

describe('table', () => {
  it('ADM-RGT-06: holds the expected rights, one by one (update this list with every change of a right)', () => {
    expect(Object.fromEntries(PERMISSION_KEYS.map(key => [key, profilesLabel(key)]))).toEqual(EXPECTED)
  })

  it('ADM-RGT-04: every right, group and condition is translated in French and English', () => {
    const lookup = (messages: unknown, path: string) =>
      path.split('.').reduce<unknown>((node, part) => (node as Record<string, unknown> | undefined)?.[part], messages)
    const paths = PERMISSION_KEYS.flatMap((key) => {
      const { condition } = permissionRule(key)
      return [`rights.perm.${key}`, `rights.group.${groupOf(key)}`, ...(condition ? [`rights.condition.${condition}`] : [])]
    })
    for (const path of paths) {
      expect(typeof lookup(fr, path), `fr ${path}`).toBe('string')
      expect(typeof lookup(en, path), `en ${path}`).toBe('string')
    }
  })

  it('gives the right of a page from its route', () => {
    expect(routePermission('/competitions/copy')).toBe('copy.view')
    expect(routePermission('/competitions')).toBe('competitions.view')
    expect(routePermission('/presence/team/12')).toBe('presence.teamView')
    expect(routePermission('/presence/match/12/team/A')).toBe('presence.matchView')
    expect(routePermission('/events/12/gamedays')).toBe('events.associate')
    expect(routePermission('/games/4/scoring')).toBe('scoring.access')
    expect(routePermission('/')).toBeNull()
  })
})

/**
 * ADM-RGT-05: no profile comparison outside the table. Allowed lines are rules about values (which levels a user may
 * give to another), not about what is shown to the current one.
 */
const APP_ROOT = fileURLToPath(new URL('../../', import.meta.url))
const SCANNED = ['pages', 'components', 'layouts', 'middleware', 'composables', 'stores', 'utils']
const PROFILE_COMPARISON = /(\bprofile(\.value)?|adminNiveau(\.value)?|\.profile\b)\s*(<=|>=|<|>|===|!==)\s*\d|hasProfile\(/
const ALLOWED: Record<string, RegExp> = {
  'pages/users/index.vue': /userNiveau|minVisible|minProfile|authStore\.profile === 1\) return true/,
  'components/admin/UserEditModal.vue': /adminNiveau\.value (<=|>=|===|>) \d/,
}

describe('source scan (ADM-RGT-05)', () => {
  it('finds no profile comparison outside utils/permissions.ts', () => {
    const offenders = SCANNED.flatMap(folder =>
      readdirSync(join(APP_ROOT, folder), { recursive: true, encoding: 'utf8' })
        .filter(file => /\.(vue|ts)$/.test(file))
        .map(file => relative(APP_ROOT, join(APP_ROOT, folder, file)))
        .flatMap(file => readFileSync(join(APP_ROOT, file), 'utf8').split('\n')
          .map((line, index) => ({ line, at: `${file}:${index + 1}` }))
          .filter(({ line }) => PROFILE_COMPARISON.test(line) && !/^\s*(\/\/|\*|<!--)/.test(line))
          .filter(({ line }) => !ALLOWED[file]?.test(line))
          .map(({ line, at }) => `${at} ${line.trim()}`)))
    expect(offenders).toEqual([])
  })
})

describe('matrix filters', () => {
  const labels: Partial<Record<PermissionKey, string>> = { 'events.delete': 'Supprimer un événement', 'clubs.edit': 'Modifier les clubs' }
  const label = (key: PermissionKey) => labels[key] ?? key
  const keys: PermissionKey[] = ['events.delete', 'clubs.edit', 'games.publicationColumns']

  it('ADM-RGT-22: keeps the rights of the chosen profile', () => {
    expect(filterPermissions(keys, { search: '', profile: 2 }, label)).toEqual(['clubs.edit', 'games.publicationColumns'])
    expect(filterPermissions(keys, { search: '', profile: 7 }, label)).toEqual([])
  })

  it('ADM-RGT-23: searches the translated label, ignoring case and accents', () => {
    expect(filterPermissions(keys, { search: 'EVENEMENT', profile: null }, label)).toEqual(['events.delete'])
  })
})
