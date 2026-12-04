// composables/useGames.js — games of the selected event or group: API / IndexedDB cache, filters, grouping.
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
const EVENT = { id: 42, libelle: 'Open de Paris' }
const GROUP = { code: 'N1H', libelle: 'Nationale 1 Hommes' }

type Game = Record<string, unknown>
const game = (overrides: Game = {}): Game => ({
  g_id: 1,
  g_code: null,
  g_date: '2026-06-14',
  g_status: 'ATT',
  g_score_a: '',
  g_score_b: '',
  c_code: 'N1H',
  c_label: 'N1H',
  t_a_label: 'Acigné',
  t_b_label: 'Agen',
  r_1: null,
  r_2: null,
  r_1_name: null,
  r_2_name: null,
  s_name: null,
  ...overrides,
})

const api = vi.fn<(url: string) => Promise<Response>>()
const respondWith = (games: Game[]) => api.mockImplementation(async () => new Response(JSON.stringify(games)))

const setPreferences = async (preferences: Record<string, unknown>) => {
  for (const [id, value] of Object.entries(preferences)) await db.current.preferences.put({ id, value })
}
const selectEvent = () => setPreferences({ eventMode: 'std', lastEvent: EVENT })
const selectGroup = () => setPreferences({ eventMode: 'group', lastGroup: GROUP, lastSeason: '2026' })
const cacheGames = (key: unknown, games: Game[]) => db.current.games.put({ eventId: key, games, timestamp: NOW.getTime() })

const loadUseGames = async () => {
  const { useGames } = await import('../../composables/useGames')
  const { usePreferenceStore } = await import('../../stores/preferenceStore')
  const { useGameStore } = await import('../../stores/gameStore')
  const { result } = await withSetup(() => ({ games: useGames(), prefs: usePreferenceStore(), store: useGameStore() }))
  await result.prefs.fetchItems()
  return result
}

/** Loads the games and returns the composable, its stores and the games shown (flattened). */
const load = async (force = false) => {
  const context = await loadUseGames()
  await context.games.loadGames(force)
  await flushPromises()
  return context
}

const shown = (filteredGames: { filtered: Game[] }[]) => filteredGames.flatMap(group => group.filtered)

beforeEach(async () => {
  vi.resetModules()
  vi.useFakeTimers({ toFake: ['Date'] })
  vi.setSystemTime(NOW)
  vi.stubGlobal('fetch', (url: string) => api(url))
  api.mockReset()
  toastAdd.mockClear()
  network.online = true
  setNavigatorOnline(true)
  db.current?.preferences.rows.clear()
  db.current?.games.rows.clear()
  resetStores()
})

afterEach(() => {
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

describe('useGames.loadGames — source of the games', () => {
  it('loads nothing while no event or group is selected', async () => {
    const { games } = await load()
    expect(api).not.toHaveBeenCalled()
    expect(games.gamesCount.value).toBe(0)
  })

  it('loads the games of the selected event from the API, caches them and records the load', async () => {
    await selectEvent()
    respondWith([game()])
    const { games, prefs } = await load()
    expect(api).toHaveBeenCalledWith(expect.stringMatching(/\/event\/42\/games$/))
    expect(games.gamesCount.value).toBe(1)
    expect(games.isFromCache.value).toBe(false)
    expect((await db.current.games.get(42))?.games).toHaveLength(1)
    expect(prefs.preferences.games_last_api_load).toBe(NOW.getTime())
  })

  it('loads the games of the selected group of a season', async () => {
    await selectGroup()
    respondWith([game()])
    await load()
    expect(api).toHaveBeenCalledWith(expect.stringMatching(/\/group\/2026\/N1H\/games$/))
    expect(await db.current.games.get('group_2026_N1H')).toBeDefined()
  })

  it('serves the cache, without calling the API, within 5 minutes of the last load', async () => {
    await selectEvent()
    await setPreferences({ games_last_api_load: NOW.getTime() - 4 * MINUTE })
    await cacheGames(42, [game(), game({ g_id: 2 })])
    const { games } = await load()
    expect(api).not.toHaveBeenCalled()
    expect(games.gamesCount.value).toBe(2)
    expect(games.isFromCache.value).toBe(true)
  })

  it('calls the API again after 5 minutes, or when forced', async () => {
    await selectEvent()
    await cacheGames(42, [game()])
    await setPreferences({ games_last_api_load: NOW.getTime() - 6 * MINUTE })
    respondWith([game(), game({ g_id: 2 })])
    expect((await load()).games.gamesCount.value).toBe(2)

    vi.resetModules()
    await setPreferences({ games_last_api_load: NOW.getTime() })
    await load(true)
    expect(api).toHaveBeenCalledTimes(2)
  })

  it('falls back to the cache when the API fails', async () => {
    await selectEvent()
    await cacheGames(42, [game()])
    api.mockRejectedValue(new TypeError('Failed to fetch'))
    const { games, store } = await load()
    expect(games.gamesCount.value).toBe(1)
    expect(games.isFromCache.value).toBe(true)
    expect(store.error).toBeNull()
  })

  it('reports the API error when there is no cache to fall back on', async () => {
    await selectEvent()
    api.mockResolvedValue(new Response('', { status: 500 }))
    const { store } = await load()
    expect(store.error?.message).toBe('HTTP 500')
    expect(store.loading).toBe(false)
  })

  it('offline: shows the cache and says so', async () => {
    network.online = false
    setNavigatorOnline(false)
    await selectEvent()
    await cacheGames(42, [game()])
    const { games } = await load()
    expect(api).not.toHaveBeenCalled()
    expect(games.isFromCache.value).toBe(true)
    expect(toastAdd).toHaveBeenCalledWith(expect.objectContaining({ id: 'cache-toast' }))
  })

  it('offline without cache: OFFLINE_NO_CACHE', async () => {
    network.online = false
    await selectEvent()
    const { store } = await load()
    expect(store.error?.message).toBe('OFFLINE_NO_CACHE')
  })

  it('drops the games cached more than 7 days ago, at most once an hour', async () => {
    await selectEvent()
    await db.current.games.put({ eventId: 7, games: [], timestamp: NOW.getTime() - 8 * 24 * 60 * MINUTE })
    respondWith([game()])
    const { prefs } = await load()
    expect(await db.current.games.get(7)).toBeUndefined()
    expect(prefs.preferences.games_last_cleanup).toBe(NOW.getTime())

    vi.resetModules()
    await db.current.games.put({ eventId: 7, games: [], timestamp: 0 })
    await load(true)
    expect(await db.current.games.get(7)).toBeDefined()
  })
})

describe('useGames.loadGames — game data', () => {
  const loadOne = async (overrides: Game) => {
    await selectEvent()
    respondWith([game(overrides)])
    const { games } = await load()
    return shown(games.filteredGames.value)[0]!
  }

  it('cleans the scores, the referee levels and the shot clock name', async () => {
    expect(await loadOne({
      g_score_a: '3?', g_score_b: '?', g_score_detail_a: '2', g_score_detail_b: null,
      r_1: 'DUPONT Jean (Acigné) INT-A', r_2: '-1', s_name: 'MARTIN Paul (123456) REG-B',
    })).toMatchObject({
      g_score_a: '3', g_score_b: '?', g_score_detail_a: 2, g_score_detail_b: 0,
      r_1: 'DUPONT Jean (Acigné)', r_2: null, s_name: 'MARTIN Paul',
    })
  })

  it.each([
    ['[1A-2B-W3-L4]', '¤|1|Group|A', '¤|2|Group|B', '¤||Winner|3', '¤||Looser|4'],
    ['[V1/P2*G3;D4]', '¤||Winner|1', '¤||Looser|2', '¤||Winner|3', '¤||Team|4'],
    ['[T5,X6]', '¤||Team|5', null, null, null],
  ])('decodes the placeholders of the game code %s', async (code, teamA, teamB, ref1, ref2) => {
    expect(await loadOne({ g_code: code, t_a_label: null, t_b_label: null })).toMatchObject({
      t_a_label: teamA, t_b_label: teamB, r_1: ref1, r_2: ref2,
    })
  })

  it('keeps the known teams over the game code', async () => {
    expect(await loadOne({ g_code: '[1A-2B]' })).toMatchObject({ t_a_label: 'Acigné', t_b_label: 'Agen' })
  })
})

describe('useGames — filter lists', () => {
  const loadList = async () => {
    await selectEvent()
    respondWith([
      game({ g_id: 1, c_label: 'U18', g_date: '2026-06-15', t_a_label: 'Brest', t_b_label: '¤|1|Group|A', r_1_name: 'DUPONT JEAN' }),
      game({ g_id: 2, c_label: 'N1H', t_a_label: 'Agen', t_b_label: 'Acigné', r_1_name: 'DUPONT Jean', s_name: 'MARTIN Paul (1) REG' }),
    ])
    return (await load()).games
  }

  it('lists the categories, dates and real teams, sorted', async () => {
    const games = await loadList()
    expect(games.categories.value).toEqual(['N1H', 'U18'])
    expect(games.game_dates.value).toEqual(['2026-06-14', '2026-06-15'])
    expect(games.teams.value).toEqual(['Acigné', 'Agen', 'Brest'])
  })

  it('lists each official once whatever the case, in its most readable spelling', async () => {
    expect((await loadList()).refs.value).toEqual(['DUPONT Jean', 'MARTIN Paul'])
  })

  it('narrows the team and official lists to the chosen categories', async () => {
    const games = await loadList()
    games.fav_categories.value = ['U18']
    expect(games.teamsFilteredByCategories.value).toEqual({ teams: ['Brest'], refs: ['DUPONT JEAN'] })
  })
})

describe('useGames — filters', () => {
  const GAMES = [
    game({ g_id: 1, c_label: 'N1H', g_date: '2026-06-13', g_status: 'END', t_a_label: 'Acigné', t_b_label: 'Agen' }),
    game({ g_id: 2, c_label: 'U18', g_date: '2026-06-14', g_status: 'ON', t_a_label: 'Brest', t_b_label: 'Caen', r_1: 'DUPONT Jean (Acigné) NAT-B', r_1_name: 'DUPONT Jean' }),
    game({ g_id: 3, c_label: 'N1H', g_date: '2026-06-15', g_status: 'ATT', t_a_label: 'Caen', t_b_label: 'Agen', r_2: 'MARTIN Paul (Brest)', s_name: 'LEROY Marc' }),
  ]

  const loadFiltered = async (preferences: Record<string, unknown>) => {
    await selectEvent()
    await setPreferences(preferences)
    respondWith(GAMES.map(item => ({ ...item })))
    const { games } = await load()
    await games.getFav()
    return games
  }
  const ids = (games: Awaited<ReturnType<typeof loadFiltered>>) => shown(games.filteredGames.value).map(item => item.g_id)

  it('shows every game, grouped by date, without any filter', async () => {
    const games = await loadFiltered({})
    expect(games.filteredGames.value.map((group: { goupDate: string }) => group.goupDate))
      .toEqual(['2026-06-13', '2026-06-14', '2026-06-15'])
    expect(games.filteredGamesCount.value).toBe(3)
  })

  it.each([
    ['Next', [2, 3]],
    ['Prev', [1, 2]],
    ['Today', [2]],
    ['Tomorow', [3]],
    ['2026-06-13', [1]],
  ])('keeps the games of the date filter « %s »', async (dates, expected) => {
    expect(ids(await loadFiltered({ fav_dates: dates }))).toEqual(expected)
  })

  it('keeps the games of the chosen categories', async () => {
    expect(ids(await loadFiltered({ fav_categories: '["U18"]' }))).toEqual([2])
  })

  it('keeps the games of a favourite team and highlights it', async () => {
    const games = await loadFiltered({ fav_teams: '["Agen"]' })
    expect(ids(games)).toEqual([1, 3])
    expect(shown(games.filteredGames.value)[0]).toMatchObject({ t_a_highlighted: false, t_b_highlighted: true })
  })

  it('keeps the games of an official, whatever the case, and marks the name', async () => {
    const games = await loadFiltered({ fav_teams: '["dupont jean"]' })
    expect(ids(games)).toEqual([2])
    expect(shown(games.filteredGames.value)[0]!.r_1).toBe('<mark>DUPONT Jean</mark> (Acigné)')
  })

  it('keeps the games refereed by a club, and those of a shot clock operator', async () => {
    expect(ids(await loadFiltered({ fav_teams: '["Brest"]' }))).toEqual([2, 3])
    const games = await loadFiltered({ fav_teams: '["LEROY Marc"]' })
    expect(ids(games)).toEqual([3])
    expect(shown(games.filteredGames.value)[0]).toMatchObject({ s_highlighted: true })
  })

  it('marks the second referee too', async () => {
    const games = await loadFiltered({ fav_teams: '["MARTIN Paul"]' })
    expect(shown(games.filteredGames.value)[0]!.r_2).toBe('<mark>MARTIN Paul</mark> (Brest)')
  })

  it('reads the display options', async () => {
    const games = await loadFiltered({ show_flags: false, show_shotclock: true })
    expect(games.showFlags.value).toBe(false)
    expect(games.showShotclock.value).toBe(true)
  })

  it('saves the filters and applies them', async () => {
    const games = await loadFiltered({})
    games.fav_categories.value = ['N1H']
    games.fav_dates.value = 'Next'
    await games.changeFav()
    await flushPromises()
    expect(ids(games)).toEqual([3])
    expect((await db.current.preferences.get('fav_categories'))?.value).toBe('["N1H"]')
    expect((await db.current.preferences.get('fav_dates'))?.value).toBe('Next')
  })

  it('resets every filter, in memory and in the preferences', async () => {
    const games = await loadFiltered({ fav_teams: '["Agen"]', fav_dates: 'Next', show_flags: false })
    await games.resetAllFilters()
    await flushPromises()
    expect(ids(games)).toEqual([1, 2, 3])
    expect(games.showFlags.value).toBe(true)
    expect((await db.current.preferences.get('fav_teams'))?.value).toBe('[]')
  })

  it('forgets every game when the event or the group changes', async () => {
    const games = await loadFiltered({})
    games.clearAllData()
    expect(games.gamesCount.value).toBe(0)
    expect(games.filteredGamesCount.value).toBe(0)
    expect(games.categories.value).toEqual([])
  })
})

describe('useGames — group mode', () => {
  it('groups the games by competition (tour, then order), place and date', async () => {
    await selectGroup()
    respondWith([
      game({ g_id: 1, c_code: 'J2', c_label: 'Day 2', c_tour: 2, c_order: 1, d_place: 'Brest', g_date: '2026-06-20' }),
      game({ g_id: 2, c_code: 'J1B', c_label: 'Day 1 B', c_tour: 1, c_order: 2, d_place: 'Agen' }),
      game({ g_id: 3, c_code: 'J1A', c_label: 'Day 1 A', c_tour: 1, c_order: 1, d_place: 'Caen', g_date: '2026-06-14' }),
      game({ g_id: 4, c_code: 'J1A', c_label: 'Day 1 A', c_tour: 1, c_order: 1, d_place: 'Caen', g_date: '2026-06-13' }),
      game({ g_id: 5, c_code: 'J1A', c_label: 'Day 1 A', c_tour: 1, c_order: 1, d_place: 'Angers', g_date: '2026-06-14' }),
    ])
    const { games } = await load()
    expect(games.isGroupMode.value).toBe(true)
    const tree = games.filteredGames.value
    expect(tree.map((comp: { competition: { code: string } }) => comp.competition.code)).toEqual(['J1A', 'J1B', 'J2'])
    expect(tree[0].locations.map((loc: { place: string }) => loc.place)).toEqual(['Angers', 'Caen'])
    expect(tree[0].locations[1].dates.map((date: { goupDate: string }) => date.goupDate)).toEqual(['2026-06-13', '2026-06-14'])
    expect(games.filteredGamesCount.value).toBe(5)
  })

  it('orders the places of a championship by their first date, then by name', async () => {
    await selectGroup()
    respondWith([
      game({ g_id: 1, c_type: 'CHPT', d_place: 'Agen', g_date: '2026-06-20' }),
      game({ g_id: 2, c_type: 'CHPT', d_place: 'Caen', g_date: '2026-06-13' }),
      game({ g_id: 3, c_type: 'CHPT', d_place: 'Brest', g_date: '2026-06-13' }),
      game({ g_id: 4, c_type: 'CHPT', d_place: undefined, g_date: '2026-06-27' }),
    ])
    const { games } = await load()
    expect(games.filteredGames.value[0].locations.map((loc: { place: string }) => loc.place))
      .toEqual(['Brest', 'Caen', 'Agen', ''])
  })
})
