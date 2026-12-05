// pages/team/[[team]].vue — team page: filters, and the final rankings the selected team appears in.
// The data composables are replaced by stand-ins: their own behaviour is tested in use-games / use-charts.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mountSuspended, mockNuxtImport } from '@nuxt/test-utils/runtime'
import { useRuntimeConfig } from '#imports'
import TeamPage from '../../pages/team/[[team]].vue'
import { usePreferenceStore } from '../../stores/preferenceStore'
import { flushPromises, resetStores, t } from './helpers'
import { resetFakeDb, type FakeDb } from './fakeDb'

const db = vi.hoisted(() => ({ current: null as unknown as FakeDb }))
vi.mock('~/utils/db', async () => {
  const { createFakeDb } = await import('./fakeDb')
  db.current ??= createFakeDb()
  return { default: db.current }
})

vi.mock('~/composables/useOnlineStatus', async () => {
  const { ref } = await import('vue')
  return { useOnlineStatus: () => ({ isOnline: ref(true), checkConnection: () => true }) }
})

mockNuxtImport('useToast', () => () => ({ add: vi.fn() }))

const data = vi.hoisted(() => ({
  loadGames: vi.fn(),
  loadCharts: vi.fn(),
  ranking: [
    { t_id: 1, t_label: 'Acigné', t_clt: 1, t_pts: 900, t_logo: 'KIP/logo/ACI-logo.png' },
    { t_id: 2, t_label: 'Agen', t_clt: 2, t_pts: 600, t_logo: '' },
  ],
}))
vi.mock('~/composables/useGames', async () => {
  const { ref } = await import('vue')
  const state = {
    games: ref([{ g_id: 11, g_status: 'END', t_a_id: 1, t_b_id: 2, t_a_label: 'Acigné', t_b_label: 'Agen' }]),
    showRefs: ref(true),
    showFlags: ref(true),
    getFav: vi.fn(),
  }
  return { useGames: () => ({ ...state, loadGames: data.loadGames }) }
})
vi.mock('~/composables/useCharts', async () => {
  const { ref } = await import('vue')
  const state = {
    chartData: ref([{ code: 'N1H', libelle: 'Nationale 1 Hommes', type: 'CHPT', status: 'END', ranking: data.ranking, rounds: {} }]),
    categories: ref(['N1H']),
    teamsFilteredByCategories: ref([]),
    fav_categories: ref([]),
    getFav: vi.fn(),
    changeFav: vi.fn(),
  }
  return { useCharts: () => ({ ...state, loadCharts: data.loadCharts }) }
})
vi.mock('~/composables/useAutoRefresh', () => ({ useAutoRefresh: vi.fn() }))

const api = vi.fn<(url: string) => Promise<Response>>()

const mountTeam = async (route: string) => {
  const wrapper = await mountSuspended(TeamPage, { route })
  await flushPromises()
  return wrapper
}

beforeEach(async () => {
  vi.stubGlobal('fetch', (url: string) => api(url))
  api.mockImplementation(async url => new Response(JSON.stringify(url.includes('/medals/') ? { items: [] } : [])))
  // The page needs a selected event (middleware/event-guard.ts).
  await db.current.preferences.put({ id: 'lastEvent', value: { id: 42, libelle: 'Open de Paris', year: 2026 } })
  usePreferenceStore().preferences = { lastEvent: { id: 42, libelle: 'Open de Paris', year: 2026 } }
})

afterEach(() => {
  vi.unstubAllGlobals()
  vi.clearAllMocks()
  resetFakeDb(db.current)
  resetStores()
})

describe('team page', () => {
  it('shows the final ranking of the selected team, with the logos of the teams that have one', async () => {
    const wrapper = await mountTeam('/team/1')
    expect(wrapper.text()).toContain(t('Team.FinalRanking'))
    expect(wrapper.text()).toContain('Nationale 1 Hommes')
    const logo = `${useRuntimeConfig().public.backendBaseUrl}/img/KIP/logo/ACI-logo.png`
    expect(wrapper.findAll('tbody img').map(img => img.attributes('src'))).toContain(logo)
    expect(await db.current.preferences.get('last_team')).toMatchObject({ value: 'Acigné' })
  })

  it('opens and closes the category filters', async () => {
    const wrapper = await mountTeam('/team/1')
    expect(wrapper.text()).not.toContain(t('Games.Categories'))
    await wrapper.findAll('button')[1]!.trigger('click')
    expect(wrapper.text()).toContain(t('Games.Categories'))
    await wrapper.findAll('button')[1]!.trigger('click')
    expect(wrapper.text()).not.toContain(t('Games.Categories'))
  })

  it('lists the teams of the event to choose from', async () => {
    const wrapper = await mountTeam('/team/1')
    const options = wrapper.get('select').findAll('option').map(option => option.text())
    expect(options).toEqual([t('Teams.PleaseSelectOne'), 'Acigné', 'Agen'])
  })
})
