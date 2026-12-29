// Page tests (project `nuxt`): suivi des Désignations ouvert depuis la page Journées (SUI-10) et extension d'un officiel
// aux phases manquantes d'un tournoi (SUI-11), FEATURE_DESIGNATIONS.md § 9.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import DesignationsPage from '../../pages/designations/index.vue'
import { useAuthStore } from '../../stores/authStore'
import { useWorkContextStore } from '../../stores/workContextStore'
import type { CoverageHolder, CoverageMatrix } from '../../utils/designations'
import { track } from './modal-helpers'
import { t } from './helpers'

const api = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), put: vi.fn(), del: vi.fn(), getBlob: vi.fn() }))
const toast = vi.hoisted(() => ({ add: vi.fn() }))
// une vraie navigation serait détournée vers /login par le middleware d'authentification
const route = vi.hoisted(() => ({ path: '/designations', fullPath: '/designations', name: 'designations', params: {}, hash: '', meta: {}, matched: [], query: {} as Record<string, string> }))
mockNuxtImport('useRoute', () => () => route)
mockNuxtImport('useApi', () => () => api)
mockNuxtImport('useToast', () => () => toast)
mockNuxtImport('useGuidedTour', () => () => ({ maybeAutoStart: vi.fn() }))

const own: CoverageHolder = { designationId: 11, matric: 5, name: 'DURAND Anne', club: 'C001', origin: 'JOURNEE', warnings: [], order: 2, authority: 'ORGANISATEUR', quality: null }
const phase = (id: number, holders: CoverageHolder[]) => ({
  id, label: `Phase ${id}`, place: 'Combourg', department: '35', organiser: { code: '', label: '' }, start: '2026-06-06', end: '2026-06-07', eventIds: [],
  cells: { R1: { requirement: 'required' as const, status: holders.length ? 'green' as const : 'red' as const, holders } },
})
const matrix = (statut: string): CoverageMatrix => ({
  season: '2026',
  gamedayRoles: ['R1'],
  competitions: [{
    code: 'NPOH', label: 'PlayOff Hommes', type: 'CP', statut, national: true, teams: [],
    cells: { RC: { requirement: 'required', status: 'red', holders: [] } },
    gamedays: [phase(1, [own]), phase(2, []), phase(3, [])],
  }],
})
const role = (code: string, scopes: string[]) => ({ code, label: code, scopes, mandateProfile: null, authorities: ['CNA'], maxPerScope: null, designableByMaxProfile: 3 })

const serve = (statut = 'ON') => api.get.mockImplementation(async (url: string) => {
  if (url.endsWith('/roles')) return { R1: role('R1', ['JOURNEE']), RC: role('RC', ['COMPETITION']) }
  if (url.endsWith('/coverage')) return matrix(statut)
  if (url.endsWith('/designable')) return { roles: [], ended: false }
  if (url === '/admin/designations' || url.endsWith('/previous')) return { items: [] }
  return { groups: [{ section: 1, sectionLabel: 'S', competitions: [{ code: 'NPOH', libelle: 'PlayOff Hommes' }, { code: 'N1H', libelle: 'N1H' }] }] }
})
const mountPage = async (query: Record<string, string> = {}) => {
  route.query = query
  useAuthStore().$patch({ user: { profile: 2, capabilities: [] } as never, effectiveProfile: null })
  useWorkContextStore().$patch({ season: '2026', initialized: true, competitionCodes: ['NPOH', 'N1H'] })
  const wrapper = track(await mountSuspended(DesignationsPage))
  await flushPromises()
  return wrapper
}
const extendButton = (wrapper: Awaited<ReturnType<typeof mountPage>>) => wrapper.find(`button[title="${t('designations.extend.button')}"]`)
const coverageCalls = () => api.get.mock.calls.filter(([url]) => url === '/admin/designations/coverage')

beforeEach(() => {
  vi.resetAllMocks()
  localStorage.clear()
  serve()
})

describe('SUI-10: the tracking opened on one competition', () => {
  const saved = JSON.stringify({ hiddenRoles: [], onlyGaps: true, competitionCodes: ['N1H'] })

  it('the competition of the link replaces the saved filters', async () => {
    localStorage.setItem('app4_designations_display', saved)
    await mountPage({ competition: 'NPOH' })
    expect(coverageCalls().at(-1)?.[1]).toEqual({ season: '2026', onlyGaps: '0', competitions: 'NPOH' })
  })

  it('without a link, the saved filters apply', async () => {
    localStorage.setItem('app4_designations_display', saved)
    await mountPage()
    expect(coverageCalls().at(-1)?.[1]).toEqual({ season: '2026', onlyGaps: '1', competitions: 'N1H' })
  })
})

describe('SUI-11: an official designated on some phases of a tournament', () => {
  it('is extended to the missing phases only, then the matrix is reloaded', async () => {
    api.post.mockResolvedValue({ account: 'existing' })
    const wrapper = await mountPage()
    expect(wrapper.text()).toContain(t('designations.partial', { n: 1, total: 3 }))
    const before = coverageCalls().length
    await extendButton(wrapper).trigger('click')
    await flushPromises()
    expect(api.post.mock.calls.map(([, body]) => body)).toEqual(['2', '3'].map(scopeId => (
      { season: '2026', role: 'R1', scopeType: 'JOURNEE', scopeId, matric: 5, authority: 'ORGANISATEUR', order: 2, quality: null })))
    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ color: 'success' }))
    expect(coverageCalls()).toHaveLength(before + 1)
  })

  it('a refusal announces no success and still reloads what was saved', async () => {
    api.post.mockRejectedValue(new Error('refused'))
    const wrapper = await mountPage()
    const before = coverageCalls().length
    await extendButton(wrapper).trigger('click')
    await flushPromises()
    expect(toast.add).not.toHaveBeenCalled()
    expect(coverageCalls()).toHaveLength(before + 1)
  })

  it('gives the current holders to the designation window', async () => {
    const wrapper = await mountPage()
    await wrapper.findAll(`button[aria-label="${t('designations.missing_add')}"]`).at(-1)!.trigger('click')
    const target = wrapper.findComponent({ name: 'DesignationsAddModal' }).props('target') as { ids: number[], holders: CoverageHolder[] }
    expect(target.ids).toEqual([1, 2, 3])
    expect(target.holders[0]?.missingIds).toEqual([2, 3])
  })

  it('DES-16: is not offered on an ended competition', async () => {
    serve('END')
    const wrapper = await mountPage()
    expect(wrapper.text()).toContain('DURAND Anne')
    expect(extendButton(wrapper).exists()).toBe(false)
  })
})

describe('CNA-01: the CNA tab', () => {
  it('shows the national level of the season of the work context', async () => {
    const wrapper = await mountPage()
    expect(wrapper.findComponent({ name: 'DesignationsScopePanel' }).exists()).toBe(false)
    await wrapper.findAll('button[role="tab"]').find(tab => tab.text() === t('designations.tab.cna'))!.trigger('click')
    await flushPromises()
    expect(wrapper.findComponent({ name: 'DesignationsScopePanel' }).props()).toMatchObject({ season: '2026', scopeType: 'NIVEAU', scopeId: 'NATIONAL' })
  })
})

describe('REP-01: a holder of the previous season proposed in the matrix', () => {
  const previous = [{ role: 'RC', matric: 9, name: 'PETIT Zoé', club: null, authority: 'CNA', order: 1, quality: null }]
  const servePrevious = (statut: string) => api.get.mockImplementation(async (url: string) => {
    if (url.endsWith('/roles')) return { R1: role('R1', ['JOURNEE']), RC: role('RC', ['COMPETITION']) }
    const data = matrix(statut)
    data.competitions[0]!.cells.RC!.previous = previous
    if (url.endsWith('/coverage')) return data
    return { groups: [] }
  })
  const take = () => `button[aria-label="${t('designations.previous.take', { name: 'PETIT Zoé' })}"]`

  it('is designated on the competition, then the matrix is reloaded', async () => {
    servePrevious('ON')
    api.post.mockResolvedValue({ account: 'existing' })
    const wrapper = await mountPage()
    const before = coverageCalls().length
    await wrapper.find(take()).trigger('click')
    await flushPromises()
    expect(api.post).toHaveBeenCalledWith('/admin/designations', { season: '2026', role: 'RC', scopeType: 'COMPETITION', scopeId: 'NPOH', matric: 9, authority: 'CNA', order: 1, quality: null })
    expect(coverageCalls()).toHaveLength(before + 1)
  })

  it('REP-03: is not proposed on an ended competition', async () => {
    servePrevious('END')
    const wrapper = await mountPage()
    expect(wrapper.find(take()).exists()).toBe(false)
  })
})
