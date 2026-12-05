// pages/about.vue — rating of the app (DOC/specs/APP2_RATING.md): the average from the API, kept in IndexedDB,
// and the vote of this device.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mountSuspended, mockNuxtImport } from '@nuxt/test-utils/runtime'
import AboutPage from '../../pages/about.vue'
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

const UID = '550e8400-e29b-41d4-a716-446655440000'
const api = vi.fn<(url: string, init?: RequestInit) => Promise<Response>>()
const json = (body: unknown, status = 200) => new Response(JSON.stringify(body), { status })
const average = { average: '4.256', count: 12 }
const ratingAccepted = async (url: string) => json(url.endsWith('/rating') ? { success: true } : average)

const posts = () => api.mock.calls.filter(([, init]) => init?.method === 'POST')
const starsRequests = () => api.mock.calls.filter(([url]) => url.endsWith('/stars'))
const preference = async (id: string) => (await db.current.preferences.get(id))?.value

type Wrapper = Awaited<ReturnType<typeof mountSuspended>>
const mountAbout = async () => {
  const wrapper = await mountSuspended(AboutPage, { global: { stubs: { AppFooter: true } } })
  await flushPromises()
  return wrapper
}
const clickStar = async (wrapper: Wrapper, star: number) => {
  await wrapper.findAll('.text-4xl')[star - 1]!.trigger('click')
  await flushPromises()
}

beforeEach(async () => {
  vi.stubGlobal('fetch', (url: string, init?: RequestInit) => api(url, init))
  api.mockReset()
  api.mockImplementation(ratingAccepted)
  await db.current.preferences.put({ id: 'uid', value: UID })
})

afterEach(() => {
  vi.unstubAllGlobals()
  resetFakeDb(db.current)
  resetStores()
})

describe('about page — average rating', () => {
  it('RATE-06: shows the average rating from the API, and keeps it in IndexedDB', async () => {
    const wrapper = await mountAbout()
    expect(starsRequests()).toHaveLength(1)
    expect(wrapper.text()).toContain(t('About.Average'))
    expect(wrapper.text()).toContain('4.26/5')
    expect(await db.current.stars.get('rating')).toMatchObject(average)
  })

  it('RATE-06: shows the cached rating without calling the API again within five minutes', async () => {
    await db.current.preferences.put({ id: 'stars_last_api_load', value: Date.now() })
    await db.current.stars.put({ id: 'rating', average: '3.5', count: 4 })
    const wrapper = await mountAbout()
    expect(api).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('3.50/5')
  })
})

describe('about page — vote', () => {
  it('RATE-02: a star sends the rating of this device to the API', async () => {
    const wrapper = await mountAbout()
    await clickStar(wrapper, 4)
    expect(posts()).toHaveLength(1)
    const [url, init] = posts()[0]!
    expect(url).toMatch(/\/rating$/)
    expect(JSON.parse(init!.body as string)).toEqual({ uid: UID, stars: 4 })
  })

  it('RATE-03: once accepted, keeps the vote, reloads the average and thanks, without taking another vote', async () => {
    await db.current.preferences.put({ id: 'stars_last_api_load', value: Date.now() })
    await db.current.stars.put({ id: 'rating', average: '3.5', count: 4 })
    const wrapper = await mountAbout()
    await clickStar(wrapper, 4)

    expect(await preference('stars')).toBe(4)
    expect(starsRequests()).toHaveLength(1)
    expect(wrapper.text()).toContain('4.26/5')
    expect(wrapper.text()).toContain(t('Rating.Thanks'))

    await clickStar(wrapper, 2)
    expect(posts()).toHaveLength(1)
  })

  it('RATE-04: a refused vote is not kept, nor thanked, and can be sent again', async () => {
    api.mockImplementation(async url => (url.endsWith('/rating') ? json({ error: 'Invalid data' }, 405) : json(average)))
    const wrapper = await mountAbout()
    await clickStar(wrapper, 4)
    expect(await preference('stars')).toBeUndefined()
    expect(wrapper.text()).not.toContain(t('Rating.Thanks'))

    api.mockImplementation(ratingAccepted)
    await clickStar(wrapper, 5)
    expect(posts()).toHaveLength(2)
    expect(await preference('stars')).toBe(5)
  })

  it('RATE-05: shows the rating already given by this device', async () => {
    await db.current.preferences.put({ id: 'stars', value: 3 })
    const wrapper = await mountAbout()
    expect(wrapper.findAll('.text-yellow-400')).toHaveLength(3)
  })
})
