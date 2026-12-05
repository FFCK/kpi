// components/EventSelector.vue — home page block: followed event or group, and the form to choose another one.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mountSuspended, mockNuxtImport } from '@nuxt/test-utils/runtime'
import EventSelector from '../../components/EventSelector.vue'
import { usePreferenceStore } from '../../stores/preferenceStore'
import { flushPromises, resetStores, t } from './helpers'
import type { FakeDb } from './fakeDb'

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

const SEASON = new Date().getFullYear()
const EVENTS = [
  { id: '41', libelle: 'Coupe de Bretagne', place: 'Rennes', year: SEASON },
  { id: '42', libelle: 'Open de Paris', place: 'Vaires-sur-Marne', year: SEASON },
]
const GROUPS = { sections: [{ section: 1, label: 'National', groups: [{ code: 'N1H', libelle: 'Nationale 1 Hommes' }] }] }

const api = vi.fn<(url: string) => Promise<Response>>()
const respond = (url: string) => new Response(JSON.stringify(url.includes('/groups/') ? GROUPS : EVENTS))

const setPreferences = async (preferences: Record<string, unknown>) => {
  for (const [id, value] of Object.entries(preferences)) await db.current.preferences.put({ id, value })
}

const mountSelector = async () => {
  const wrapper = await mountSuspended(EventSelector)
  await flushPromises()
  return wrapper
}

const button = (wrapper: Awaited<ReturnType<typeof mountSuspended>>, label: string) =>
  wrapper.findAll('button').find(b => b.text().includes(label))!

/** Picks the option whose label contains `label` in the n-th select of the form. */
const choose = (wrapper: Awaited<ReturnType<typeof mountSuspended>>, index: number, label: string) =>
  wrapper.findAll('form select')[index]!.findAll('option').find(o => o.text().includes(label))!.setSelected()

const preference = async (id: string) => (await db.current.preferences.get(id))?.value

beforeEach(() => {
  vi.stubGlobal('fetch', (url: string) => api(url))
  api.mockImplementation(async url => respond(url))
})

afterEach(async () => {
  vi.unstubAllGlobals()
  await db.current.preferences.clear()
  resetStores()
})

describe('EventSelector', () => {
  it('invites to choose an event when nothing is followed', async () => {
    const wrapper = await mountSelector()
    expect(wrapper.text()).toContain(t('Home.ChooseTitle'))
  })

  it('shows the followed event, with its place', async () => {
    await setPreferences({ lastEvent: { id: 42, libelle: 'Open de Paris', place: 'Vaires-sur-Marne', year: SEASON } })
    const wrapper = await mountSelector()
    expect(wrapper.text()).toContain(t('Home.FollowedEvent'))
    expect(wrapper.text()).toContain('Open de Paris')
  })

  it('follows the event chosen in the list, and resets the game filters', async () => {
    const wrapper = await mountSelector()
    await button(wrapper, t('Event.SelectEvent')).trigger('click')
    await flushPromises()
    expect(api).toHaveBeenCalledWith(expect.stringMatching(/\/events\/std$/))

    const options = wrapper.findAll('form select')[1]!.findAll('option').map(o => o.text())
    expect(options.slice(1)).toEqual([`(42) - Open de Paris - Vaires-sur-Marne`, `(41) - Coupe de Bretagne - Rennes`])

    await choose(wrapper, 1, 'Open de Paris')
    await button(wrapper, t('Event.Confirm')).trigger('click')
    await flushPromises()
    expect(await preference('lastEvent')).toMatchObject({ id: 42, libelle: 'Open de Paris' })
    expect(await preference('eventMode')).toBe('std')
    expect(await preference('fav_teams')).toBe('[]')
    expect(wrapper.find('form').exists()).toBe(false)
  })

  it('switches to the competitions of the season and follows the chosen group', async () => {
    const wrapper = await mountSelector()
    await button(wrapper, t('Event.SelectEvent')).trigger('click')
    await flushPromises()
    await button(wrapper, t('Event.Competitions')).trigger('click')
    await flushPromises()
    expect(api).toHaveBeenCalledWith(expect.stringMatching(new RegExp(`/groups/${SEASON}$`)))

    await choose(wrapper, 1, 'Nationale 1 Hommes')
    await button(wrapper, t('Event.Confirm')).trigger('click')
    await flushPromises()
    expect(await preference('lastGroup')).toMatchObject({ code: 'N1H' })
    expect(await preference('lastSeason')).toBe(String(SEASON))
    expect(await preference('lastEvent')).toBeNull()
  })

  it('goes back to the events, and closes the form on cancel', async () => {
    const wrapper = await mountSelector()
    await button(wrapper, t('Event.SelectEvent')).trigger('click')
    await flushPromises()
    await button(wrapper, t('Event.Competitions')).trigger('click')
    await flushPromises()
    await button(wrapper, t('Event.StdEvents')).trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain(t('Event.ModeDescription'))

    await button(wrapper, t('Event.Cancel')).trigger('click')
    expect(wrapper.find('form').exists()).toBe(false)
  })

  it('shows the followed group with its season', async () => {
    await setPreferences({ lastGroup: { code: 'N1H', libelle: 'Nationale 1 Hommes' }, lastSeason: '2025', eventMode: 'group' })
    const wrapper = await mountSelector()
    expect(wrapper.text()).toContain(t('Home.FollowedGroup'))
    expect(wrapper.text()).toContain('N1H - Nationale 1 Hommes')
    expect(usePreferenceStore().preferences.lastSeason).toBe('2025')
  })
})
