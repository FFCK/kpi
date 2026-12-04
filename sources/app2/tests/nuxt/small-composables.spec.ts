// Small composables of app2: event guard, loading state, group label, swipe navigation, medal catalogue,
// auto-refresh and IndexedDB games cache.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { reactive } from 'vue'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { useNuxtApp } from '#imports'
import { useEventGuard } from '../../composables/useEventGuard'
import { useLoadingState } from '../../composables/useLoadingState'
import { useGroupLabel } from '../../composables/useGroupLabel'
import { useNavigation } from '../../composables/useNavigation'
import { useMedalCatalog } from '../../composables/useMedalCatalog'
import { useAutoRefresh } from '../../composables/useAutoRefresh'
import { useIndexedDB } from '../../composables/useIndexedDB'
import { usePreferenceStore } from '../../stores/preferenceStore'
import { useGameStore } from '../../stores/gameStore'
import { useChartStore } from '../../stores/chartStore'
import { useEventStore } from '../../stores/eventStore'
import { resetStores, withSetup } from './helpers'
import type { FakeDb } from './fakeDb'

const db = vi.hoisted(() => ({ current: null as unknown as FakeDb }))
vi.mock('~/utils/db', async () => {
  const { createFakeDb } = await import('./fakeDb')
  db.current ??= createFakeDb()
  return { default: db.current }
})

const route = reactive({ path: '/' })
mockNuxtImport('useRoute', () => () => route)

beforeEach(() => {
  resetStores()
  db.current?.games.rows.clear()
})

afterEach(() => {
  vi.unstubAllGlobals()
  vi.useRealTimers()
  vi.restoreAllMocks()
})

describe('useEventGuard', () => {
  it.each([
    [{}, false],
    [{ lastEvent: null, lastGroup: null }, false],
    [{ lastEvent: { id: 1 } }, true],
    [{ lastGroup: { code: 'N1H' } }, true],
  ])('with the preferences %j, an event or group is selected: %s', async (preferences, selected) => {
    usePreferenceStore().preferences = preferences
    expect((await withSetup(useEventGuard)).result.hasEventSelected.value).toBe(selected)
  })
})

describe('useLoadingState', () => {
  it('is loading while the games, the charts or the events load', async () => {
    const { isLoading } = (await withSetup(useLoadingState)).result
    expect(isLoading.value).toBe(false)
    for (const store of [useGameStore(), useChartStore(), useEventStore()]) {
      store.loading = true
      expect(isLoading.value).toBe(true)
      store.loading = false
    }
  })
})

describe('useGroupLabel', () => {
  afterEach(async () => { await useNuxtApp().$i18n.setLocale('fr') })

  it('shows the English label in English when there is one, the French one otherwise', async () => {
    await useNuxtApp().$i18n.setLocale('fr')
    const { getGroupLabel } = (await withSetup(useGroupLabel)).result
    const group = { libelle: 'Nationale 1', libelle_en: 'National 1' }
    expect(getGroupLabel(group)).toBe('Nationale 1')
    await useNuxtApp().$i18n.setLocale('en')
    expect(getGroupLabel(group)).toBe('National 1')
    expect(getGroupLabel({ libelle: 'Coupe', libelle_en: null })).toBe('Coupe')
  })
})

describe('useNavigation', () => {
  it.each([
    ['/', '/about', '/games'],
    ['/games', '/', '/charts'],
    ['/team/Agen', '/charts', '/about'],
    ['/about', '/team', '/'],
    ['/game/12', '/about', '/'],
  ])('from %s, swipes back to %s and forward to %s', async (path, previous, next) => {
    route.path = path
    const { previousPage, nextPage } = (await withSetup(useNavigation)).result
    expect([previousPage.value, nextPage.value]).toEqual([previous, next])
  })
})

describe('useMedalCatalog', () => {
  it('indexes the app2 medals by code', async () => {
    const fetch = vi.fn(async () => new Response(JSON.stringify({ items: [{ code: 'WALL' }, { code: 'SNIPER' }] })))
    vi.stubGlobal('fetch', fetch)
    const { catalog, load } = (await withSetup(useMedalCatalog)).result
    await load()
    expect(fetch).toHaveBeenCalledWith(expect.stringMatching(/\/medals\/catalog\?surface=app2$/), expect.anything())
    expect([...catalog.value.keys()]).toEqual(['WALL', 'SNIPER'])
  })

  it('stays empty, without blocking the page, when the catalogue cannot be read', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => { throw new TypeError('Failed to fetch') }))
    const { catalog, load } = (await withSetup(useMedalCatalog)).result
    await load()
    expect(catalog.value.size).toBe(0)
  })
})

describe('useAutoRefresh', () => {
  const FIVE_MINUTES = 5 * 60 * 1000
  const setVisibility = (state: DocumentVisibilityState) => {
    Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => state })
    document.dispatchEvent(new Event('visibilitychange'))
  }

  const mount = async (lastLoad: number) => {
    vi.useFakeTimers({ toFake: ['setInterval', 'clearInterval', 'Date'] })
    vi.setSystemTime(new Date('2026-06-14T10:00:00Z'))
    usePreferenceStore().preferences = { games_last_api_load: Date.now() - lastLoad }
    const refresh = vi.fn(async () => {})
    const { wrapper } = await withSetup(() => useAutoRefresh(refresh, 'games_last_api_load'))
    return { refresh, wrapper }
  }

  afterEach(() => { Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => 'visible' }) })

  it('refreshes every 5 minutes while the page is visible, and stops once unmounted', async () => {
    const { refresh, wrapper } = await mount(0)
    vi.advanceTimersByTime(FIVE_MINUTES)
    expect(refresh).toHaveBeenCalledOnce()
    wrapper.unmount()
    vi.advanceTimersByTime(FIVE_MINUTES)
    expect(refresh).toHaveBeenCalledOnce()
  })

  it('pauses while the page is hidden', async () => {
    const { refresh } = await mount(0)
    setVisibility('hidden')
    vi.advanceTimersByTime(2 * FIVE_MINUTES)
    expect(refresh).not.toHaveBeenCalled()
  })

  it('refreshes at once on coming back after more than 5 minutes, not before', async () => {
    const recent = await mount(FIVE_MINUTES - 1)
    setVisibility('hidden')
    setVisibility('visible')
    expect(recent.refresh).not.toHaveBeenCalled()
    recent.wrapper.unmount()

    const stale = await mount(FIVE_MINUTES + 1)
    setVisibility('hidden')
    setVisibility('visible')
    expect(stale.refresh).toHaveBeenCalledOnce()
  })
})

describe('useIndexedDB', () => {
  it('saves the games of an event, reads them back and drops those older than 7 days', async () => {
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date('2026-06-14T10:00:00Z'))
    const { saveGames, loadGames, clearOldGames } = useIndexedDB()
    await saveGames(42, [{ g_id: 1 }])
    await db.current.games.put({ eventId: 7, games: [], timestamp: Date.now() - 8 * 24 * 3600 * 1000 })
    expect(await loadGames(42)).toEqual([{ g_id: 1 }])
    expect(await loadGames(99)).toBeNull()
    await clearOldGames()
    expect([...db.current.games.rows.keys()]).toEqual([42])
  })

  it('logs instead of throwing when IndexedDB fails', async () => {
    const error = vi.spyOn(console, 'error').mockImplementation(() => {})
    const broken = async () => { throw new Error('QuotaExceededError') }
    vi.spyOn(db.current.games, 'put').mockImplementation(broken)
    vi.spyOn(db.current.games, 'get').mockImplementation(broken)
    vi.spyOn(db.current.games, 'where').mockImplementation(() => { throw new Error('closed') })
    const { saveGames, loadGames, clearOldGames } = useIndexedDB()
    await saveGames(42, [])
    expect(await loadGames(42)).toBeNull()
    await clearOldGames()
    expect(error).toHaveBeenCalledTimes(3)
  })
})
