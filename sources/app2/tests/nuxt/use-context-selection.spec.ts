// composables/useContextSelection.js — selects the event or the group of a shared link or a game sheet.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { useContextSelection } from '../../composables/useContextSelection'
import { usePreferenceStore } from '../../stores/preferenceStore'
import { flushPromises, resetStores, withSetup } from './helpers'
import type { FakeDb } from './fakeDb'

const db = vi.hoisted(() => ({ current: null as unknown as FakeDb }))
vi.mock('~/utils/db', async () => {
  const { createFakeDb } = await import('./fakeDb')
  db.current ??= createFakeDb()
  return { default: db.current }
})

const { toastAdd } = vi.hoisted(() => ({ toastAdd: vi.fn() }))
mockNuxtImport('useToast', () => () => ({ add: toastAdd }))

const ROUTES: Record<string, unknown> = {
  '/events/std': [{ id: '12', libelle: 'Open de Paris' }],
  '/events/champ': [{ id: '34', libelle: 'Championnat N1' }],
  '/groups/2026': { sections: [{ label: 'National', groups: [{ code: 'N1H', libelle: 'N1 Hommes' }] }] },
}
const api = vi.fn(async (url: string) => {
  const route = Object.keys(ROUTES).find(path => url.endsWith(path))
  return route ? new Response(JSON.stringify(ROUTES[route])) : new Response('', { status: 404 })
})

const setPreferences = async (preferences: Record<string, unknown>) => {
  for (const [id, value] of Object.entries(preferences)) await db.current.preferences.put({ id, value })
}
const preference = async (id: string) => (await db.current.preferences.get(id))?.value

const setup = async () => (await withSetup(() => ({ selection: useContextSelection(), prefs: usePreferenceStore() }))).result
const run = async <T>(action: Promise<T>) => {
  const result = await action
  await flushPromises()
  return result
}

beforeEach(() => {
  vi.stubGlobal('fetch', (url: string) => api(url))
  api.mockClear()
  vi.spyOn(console, 'error').mockImplementation(() => {})
  db.current?.preferences.rows.clear()
  db.current?.games.rows.clear()
  db.current?.charts.rows.clear()
  resetStores()
})

afterEach(() => {
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
})

describe('useContextSelection.selectEvent', () => {
  it('selects a championship event and leaves the group mode', async () => {
    await setPreferences({ lastGroup: { code: 'N1H' }, last_team: 'Agen' })
    const { selection } = await setup()
    expect(await run(selection.selectEvent(34))).toBe(true)
    expect(await preference('lastEvent')).toMatchObject({ id: 34, type: 'champ' })
    expect(await preference('eventMode')).toBe('champ')
    expect(await preference('lastGroup')).toBeNull()
    expect(await preference('last_team')).toBeNull()
  })

  it('selects a standard event', async () => {
    const { selection } = await setup()
    expect(await run(selection.selectEvent(12))).toBe(true)
    expect(await preference('eventMode')).toBe('std')
  })

  it('forgets the cached games and charts of another event', async () => {
    await setPreferences({ lastEvent: { id: 12 }, games_last_api_load: 1 })
    await db.current.games.put({ eventId: 12, games: [], timestamp: 0 })
    await db.current.charts.add({ eventId: 12, data: {}, timestamp: 0 })
    const { selection } = await setup()
    await run(selection.selectEvent(34))
    expect(db.current.games.rows.size).toBe(0)
    expect(db.current.charts.rows.size).toBe(0)
    expect(await preference('games_last_api_load')).toBe(0)
  })

  it('keeps the cache when the same event is selected again', async () => {
    await setPreferences({ lastEvent: { id: 12 } })
    await db.current.games.put({ eventId: 12, games: [], timestamp: 0 })
    const { selection } = await setup()
    await run(selection.selectEvent(12))
    expect(db.current.games.rows.size).toBe(1)
  })

  it('fails on an unknown event, or when the events cannot be read', async () => {
    const { selection } = await setup()
    expect(await run(selection.selectEvent(99))).toBe(false)
    api.mockResolvedValueOnce(new Response('', { status: 500 }))
    expect(await run(selection.selectEvent(12))).toBe(false)
    expect(await preference('lastEvent')).toBeUndefined()
  })
})

describe('useContextSelection.selectGroup', () => {
  it('selects the group of a season and leaves the event mode', async () => {
    await setPreferences({ lastEvent: { id: 12 } })
    const { selection } = await setup()
    expect(await run(selection.selectGroup('2026', 'N1H'))).toBe(true)
    expect(await preference('lastGroup')).toMatchObject({ code: 'N1H' })
    expect(await preference('lastSeason')).toBe('2026')
    expect(await preference('lastEvent')).toBeNull()
    expect(await preference('eventMode')).toBe('group')
  })

  it('forgets the cache of another group or another season', async () => {
    await setPreferences({ lastGroup: { code: 'N1H' }, lastSeason: '2025' })
    await db.current.games.put({ eventId: 'group_2025_N1H', games: [], timestamp: 0 })
    const { selection } = await setup()
    await run(selection.selectGroup('2026', 'N1H'))
    expect(db.current.games.rows.size).toBe(0)
  })

  it('fails on an unknown group, or when the groups cannot be read', async () => {
    const { selection } = await setup()
    expect(await run(selection.selectGroup('2026', 'N2D'))).toBe(false)
    expect(await run(selection.selectGroup('2019', 'N1H'))).toBe(false)
  })
})

describe('useContextSelection.selectForGame', () => {
  const GAME = { season: '2026', group: 'N1H', events: [12, 34] }

  it('selects the event of the link when it lists the game', async () => {
    const { selection } = await setup()
    expect(await run(selection.selectForGame(GAME, 34))).toBe(true)
    expect(await preference('lastEvent')).toMatchObject({ id: 34 })
  })

  it('does nothing when the event of the link is already selected', async () => {
    await setPreferences({ lastEvent: { id: 34 } })
    const { selection } = await setup()
    expect(await run(selection.selectForGame(GAME, 34))).toBe(true)
    expect(api).not.toHaveBeenCalled()
  })

  it('keeps the current event, or the current group, when it lists the game', async () => {
    await setPreferences({ lastEvent: { id: '12' } })
    const { selection } = await setup()
    expect(await run(selection.selectForGame(GAME))).toBe(true)

    await setPreferences({ lastEvent: null, lastGroup: { code: 'N1H' }, lastSeason: '2026' })
    expect(await run(selection.selectForGame(GAME, 99))).toBe(true)
    expect(api).not.toHaveBeenCalled()
  })

  it('otherwise selects the group of the game, if it has one', async () => {
    const { selection } = await setup()
    expect(await run(selection.selectForGame(GAME))).toBe(true)
    expect(await preference('eventMode')).toBe('group')
    expect(await run(selection.selectForGame({ ...GAME, group: null }))).toBe(false)
  })
})
