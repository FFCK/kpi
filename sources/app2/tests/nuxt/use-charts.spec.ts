// composables/useCharts.js — rankings of the selected event or group: API / IndexedDB cache, filters, highlighting.
// The composable keeps its state at module level (shared by every page): each test loads a fresh copy.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { flushPromises, resetStores, setNavigatorOnline, withSetup } from './helpers'
import type { FakeDb } from './fakeDb'

const db = vi.hoisted(() => ({ current: null as unknown as FakeDb }))
vi.mock('~/utils/db', async () => {
  const { createFakeDb } = await import('./fakeDb')
  db.current ??= createFakeDb()
  return { default: db.current }
})

const network = vi.hoisted(() => ({ online: true }))
vi.mock('~/composables/useOnlineStatus', async () => {
  const { ref } = await import('vue')
  return { useOnlineStatus: () => ({ isOnline: ref(network.online), checkConnection: () => network.online }) }
})

const { toastAdd } = vi.hoisted(() => ({ toastAdd: vi.fn() }))
mockNuxtImport('useToast', () => () => ({ add: toastAdd }))

const NOW = new Date('2026-06-14T10:00:00Z')
const MINUTE = 60 * 1000

/** One ranking (CHPT) and one tournament chart (CP) with its rounds, phases, teams and games. */
const CHARTS = [
  { code: 'N1H', libelle: 'Nationale 1', tour: 1, order: 1, ranking: [{ t_label: 'Agen' }, { t_label: 'Acigné' }] },
  {
    code: 'U18', libelle: '', tour: 2, order: 1,
    rounds: {
      1: { phases: { A: { teams: [{ t_label: 'Brest' }], games: [{ t_a_label: 'Brest', t_b_label: 'Caen' }] } } },
      2: { label: 'Final' },
    },
  },
]

const api = vi.fn<(url: string) => Promise<Response>>()
const respondWith = (charts: unknown[]) => api.mockImplementation(async () => new Response(JSON.stringify(charts)))
const setPreferences = async (preferences: Record<string, unknown>) => {
  for (const [id, value] of Object.entries(preferences)) await db.current.preferences.put({ id, value })
}
const selectEvent = () => setPreferences({ eventMode: 'std', lastEvent: { id: 42 } })
const cacheCharts = (key: unknown, charts: unknown[]) =>
  db.current.charts.bulkAdd(charts.map(data => ({ eventId: key, data, timestamp: NOW.getTime() })))

const load = async (force = false) => {
  const { useCharts } = await import('../../composables/useCharts')
  const { usePreferenceStore } = await import('../../stores/preferenceStore')
  const { useChartStore } = await import('../../stores/chartStore')
  const { result } = await withSetup(() => ({ charts: useCharts(), prefs: usePreferenceStore(), store: useChartStore() }))
  await result.prefs.fetchItems()
  await result.charts.loadCharts(force)
  await flushPromises()
  return result
}

beforeEach(() => {
  vi.resetModules()
  vi.useFakeTimers({ toFake: ['Date'] })
  vi.setSystemTime(NOW)
  vi.stubGlobal('fetch', (url: string) => api(url))
  api.mockReset()
  toastAdd.mockClear()
  network.online = true
  setNavigatorOnline(true)
  db.current?.preferences.rows.clear()
  db.current?.charts.rows.clear()
  resetStores()
})

afterEach(() => {
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

describe('useCharts.loadCharts — source of the charts', () => {
  it('loads nothing while no event or group is selected', async () => {
    const { charts } = await load()
    expect(api).not.toHaveBeenCalled()
    expect(charts.chartData.value).toBeNull()
  })

  it('loads the charts of the event from the API and replaces its cache', async () => {
    await selectEvent()
    await cacheCharts(42, [{ code: 'OLD' }])
    respondWith(CHARTS)
    const { charts, prefs } = await load(true)
    expect(api).toHaveBeenCalledWith(expect.stringMatching(/\/event\/42\/charts$/))
    expect(charts.chartData.value?.map(chart => chart.code)).toEqual(['N1H', 'U18'])
    expect(charts.chartIndex.value).toBe(1)
    expect((await db.current.charts.where('eventId').equals(42).toArray()).map(row => (row.data as { code: string }).code))
      .toEqual(['N1H', 'U18'])
    expect(prefs.preferences.charts_last_api_load).toBe(NOW.getTime())
  })

  it('loads the charts of a group of a season', async () => {
    await setPreferences({ eventMode: 'group', lastGroup: { code: 'N1H' }, lastSeason: '2026' })
    respondWith(CHARTS)
    await load()
    expect(api).toHaveBeenCalledWith(expect.stringMatching(/\/group\/2026\/N1H\/charts$/))
  })

  it('serves the cache within 5 minutes of the last load', async () => {
    await selectEvent()
    await setPreferences({ charts_last_api_load: NOW.getTime() - 4 * MINUTE })
    await cacheCharts(42, CHARTS)
    const { charts } = await load()
    expect(api).not.toHaveBeenCalled()
    expect(charts.isFromCache.value).toBe(true)
    expect(charts.chartData.value).toHaveLength(2)
  })

  it('falls back to the cache when the API fails', async () => {
    await selectEvent()
    await cacheCharts(42, CHARTS)
    api.mockRejectedValue(new TypeError('Failed to fetch'))
    const { charts, store } = await load()
    expect(charts.chartData.value).toHaveLength(2)
    expect(charts.isFromCache.value).toBe(true)
    expect(store.error).toBeNull()
  })

  it('reports the API error when there is no cache', async () => {
    await selectEvent()
    api.mockResolvedValue(new Response('', { status: 404 }))
    const { store } = await load()
    expect(store.error?.message).toBe('HTTP 404')
    expect(store.loading).toBe(false)
  })

  it('offline: shows the cache and says so; without cache: OFFLINE_NO_CACHE', async () => {
    network.online = false
    setNavigatorOnline(false)
    await selectEvent()
    expect((await load()).store.error?.message).toBe('OFFLINE_NO_CACHE')

    vi.resetModules()
    resetStores()
    await cacheCharts(42, CHARTS)
    const { charts } = await load()
    expect(charts.isFromCache.value).toBe(true)
    expect(toastAdd).toHaveBeenCalledWith(expect.objectContaining({ id: 'cache-toast' }))
  })

  it('drops the charts cached more than 7 days ago, at most once an hour', async () => {
    await selectEvent()
    await db.current.charts.add({ eventId: 7, data: {}, timestamp: NOW.getTime() - 8 * 24 * 60 * MINUTE })
    respondWith(CHARTS)
    const { prefs } = await load()
    expect(await db.current.charts.where('eventId').equals(7).toArray()).toEqual([])
    expect(prefs.preferences.charts_last_cleanup).toBe(NOW.getTime())
  })
})

describe('useCharts — filters', () => {
  const loadFiltered = async (preferences: Record<string, unknown>) => {
    await selectEvent()
    await setPreferences(preferences)
    respondWith(CHARTS)
    const { charts } = await load()
    await charts.getFav()
    return charts
  }

  it('lists the categories like the charts (tour, then order, descending) and every team', async () => {
    const charts = await loadFiltered({})
    expect(charts.categories.value).toEqual(['U18', 'Nationale 1'])
    expect(charts.teams.value).toEqual(['Acigné', 'Agen', 'Brest', 'Caen'])
    expect(charts.teamsFilteredByCategories.value).toEqual(charts.teams.value)
  })

  it('keeps the charts of the chosen categories, and their teams', async () => {
    const charts = await loadFiltered({ fav_categories: '["U18"]' })
    expect(charts.chartData.value?.map(chart => chart.code)).toEqual(['U18'])
    expect(charts.teamsFilteredByCategories.value).toEqual(['Brest', 'Caen'])
  })

  it('highlights the favourite teams everywhere, without hiding the others', async () => {
    const charts = await loadFiltered({ fav_teams: '["Agen","Caen"]', show_flags: false })
    const [ranking, cup] = charts.chartData.value!
    expect(ranking.ranking.map((team: { t_highlighted: boolean }) => team.t_highlighted)).toEqual([true, false])
    const phase = cup.rounds[1].phases.A
    expect(phase.teams[0].t_highlighted).toBe(false)
    expect(phase.games[0]).toMatchObject({ t_a_highlighted: false, t_b_highlighted: true })
    expect(cup.rounds[2]).toEqual({ label: 'Final' })
    expect(charts.showFlags.value).toBe(false)
  })

  it('saves the filters', async () => {
    const charts = await loadFiltered({})
    charts.fav_categories.value = ['U18']
    charts.fav_teams.value = ['Brest']
    await charts.changeFav()
    expect((await db.current.preferences.get('fav_categories'))?.value).toBe('["U18"]')
    expect((await db.current.preferences.get('fav_teams'))?.value).toBe('["Brest"]')
  })
})
