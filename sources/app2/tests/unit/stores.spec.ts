// stores/eventStore.js, groupStore.js, gameStore.js — in-memory state, no persistence.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { useEventStore } from '../../stores/eventStore'
import { useGroupStore } from '../../stores/groupStore'
import { useGameStore } from '../../stores/gameStore'

beforeEach(() => setActivePinia(createPinia()))

describe('eventStore', () => {
  it('replaces the events, with numeric ids, and finds one by id', () => {
    const store = useEventStore()
    store.addEvent({ id: 1 })
    store.clearAndUpdateEvents([{ id: '12', libelle: 'Open' }, { id: '34', libelle: 'N1' }])
    expect(store.eventCount).toBe(2)
    expect(store.getEventById(34)).toEqual({ id: 34, libelle: 'N1' })
    expect(store.getEventById(1)).toBeUndefined()
  })

  it('adds and removes an event', () => {
    const store = useEventStore()
    store.addEvent({ id: 1 })
    store.addEvent({ id: 2 })
    store.removeEvent(1)
    expect(store.events).toEqual([{ id: 2 }])
    store.clearEvents()
    expect(store.eventCount).toBe(0)
  })

  it('logs instead of throwing on unreadable events', () => {
    const error = vi.spyOn(console, 'error').mockImplementation(() => {})
    useEventStore().clearAndUpdateEvents(null)
    expect(error).toHaveBeenCalledOnce()
    error.mockRestore()
  })
})

describe('groupStore', () => {
  const SECTIONS = [
    { label: 'National', groups: [{ code: 'N1H' }, { code: 'N1D' }] },
    { label: 'Regional', groups: [{ code: 'R1' }] },
  ]

  it('finds a group in any section and counts them all', () => {
    const store = useGroupStore()
    expect(store.hasGroups).toBe(false)
    store.setSections(SECTIONS)
    expect(store.hasGroups).toBe(true)
    expect(store.groupCount).toBe(3)
    expect(store.getGroupByCode('R1')).toEqual({ code: 'R1' })
    expect(store.getGroupByCode('X')).toBeNull()
  })

  it('defaults the season to the current year, and keeps a chosen one', () => {
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date('2026-12-02'))
    const store = useGroupStore()
    expect(store.getCurrentSeason).toBe('2026')
    store.initDefaultSeason()
    expect(store.selectedSeason).toBe('2026')
    store.selectSeason('2025')
    store.initDefaultSeason()
    expect(store.getCurrentSeason).toBe('2025')
    vi.useRealTimers()
  })

  it('clears the group but keeps the season, or clears everything', () => {
    const store = useGroupStore()
    store.setSections(SECTIONS)
    store.selectGroup({ code: 'N1H' })
    store.selectSeason('2025')
    store.clearSelection()
    expect(store.selectedGroup).toBeNull()
    expect(store.selectedSeason).toBe('2025')
    store.clearAll()
    expect(store.$state).toMatchObject({ sections: [], selectedGroup: null, selectedSeason: null })
  })
})

describe('gameStore', () => {
  it('replaces the games, then clears them with the error', async () => {
    const store = useGameStore()
    await store.clearAndUpdateGames([{ g_id: 1 }])
    store.error = new Error('HTTP 500')
    expect(store.games).toHaveLength(1)
    store.clearGames()
    expect(store.games).toEqual([])
    expect(store.error).toBeNull()
  })
})
