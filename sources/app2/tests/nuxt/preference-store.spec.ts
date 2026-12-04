// stores/preferenceStore.js — the preferences persisted in IndexedDB (selection, filters, load timestamps).
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { usePreferenceStore } from '../../stores/preferenceStore'
import type { FakeDb } from './fakeDb'
import { flushPromises } from './helpers'

const db = vi.hoisted(() => ({ current: null as unknown as FakeDb }))
vi.mock('~/utils/db', async () => {
  const { createFakeDb } = await import('./fakeDb')
  db.current = createFakeDb()
  return { default: db.current }
})

const flush = flushPromises

beforeEach(async () => {
  setActivePinia(createPinia())
  await usePreferenceStore().removeAllItems()
})

describe('preferenceStore', () => {
  it('reads every stored preference into a map keyed by id', async () => {
    await db.current.preferences.put({ id: 'eventMode', value: 'group' })
    await db.current.preferences.put({ id: 'lastSeason', value: '2026' })
    const store = usePreferenceStore()
    await store.fetchItems()
    expect(store.preferences).toEqual({ eventMode: 'group', lastSeason: '2026' })
  })

  it('writes a preference and refreshes the state', async () => {
    const store = usePreferenceStore()
    await store.putItem('fav_dates', 'Today')
    await store.putItem('fav_dates', 'Next')
    await flush()
    expect(store.preferences.fav_dates).toBe('Next')
    expect(await store.getItem('fav_dates')).toEqual({ id: 'fav_dates', value: 'Next' })
  })

  it('adds, then removes a preference', async () => {
    const store = usePreferenceStore()
    await store.addItem('show_flags', false)
    await flush()
    expect(store.preferences.show_flags).toBe(false)
    await store.removeItem('show_flags')
    await flush()
    expect(store.preferences).not.toHaveProperty('show_flags')
  })

  it('gives the visitor a uid once, and keeps it', async () => {
    const store = usePreferenceStore()
    await store.initUid()
    await flush()
    const uid = store.preferences.uid
    expect(uid).toMatch(/^[0-9a-f-]{36}$/)
    await store.initUid()
    await flush()
    expect(store.preferences.uid).toBe(uid)
  })

  it('replaces all preferences at once', async () => {
    const store = usePreferenceStore()
    await store.putItem('old', 1)
    await store.clearAndUpdateAllItems([{ id: 'a', value: 1 }, { id: 'b', value: 2 }])
    await flush()
    expect(store.preferences).toEqual({ a: 1, b: 2 })
  })

  it('logs instead of throwing when the replacement fails', async () => {
    const error = vi.spyOn(console, 'error').mockImplementation(() => {})
    const store = usePreferenceStore()
    await store.clearAndUpdateAllItems([{ id: 'a', value: 1 }, { id: 'a', value: 2 }])
    expect(error).toHaveBeenCalledOnce()
    error.mockRestore()
  })
})
