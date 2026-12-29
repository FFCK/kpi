import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { expectNotFound, mountRoute } from './results-setup'

// Albums list and album with its viewer (PAGE_PHOTOS.md); api2 `GET /albums` and `/albums/{slug}`.
const { api2 } = vi.hoisted(() => ({ api2: vi.fn() }))
mockNuxtImport('useApi2', () => () => api2)

const media = (name: string) => ({
  url: `/media/content/${name}.jpg`, mime: 'image/jpeg', alt: `Photo ${name}`, credit: name === 'a' ? 'Jean' : '',
  width: 1600, height: 900, variants: [],
})
const albums = [{ slug: 'cdf-2026', title: 'Championnat 2026', count: 2, cover: media('a') }]
const album = { slug: 'cdf-2026', title: 'Championnat 2026', media: [{ id: 1, ...media('a') }, { id: 2, ...media('b') }] }
const notFound = () => Promise.reject(Object.assign(new Error('404'), { statusCode: 404 }))

beforeEach(() => {
  api2.mockReset()
  api2.mockImplementation((path: string) => {
    if (path === '/albums') return Promise.resolve(albums)
    return path === '/albums/cdf-2026' ? Promise.resolve(album) : notFound()
  })
  clearNuxtData()
})
afterEach(() => vi.useRealTimers())

describe('albums list', () => {
  it('PHO-03: one card per album, with its cover, title and number of photos', async () => {
    const wrapper = await mountRoute('/photos')
    expect(wrapper.find('h1').text()).toBe('Photos')
    const card = wrapper.find('[data-testid="album-card"]')
    expect(card.find('a').attributes('href')).toBe('/photos/cdf-2026')
    expect(card.text()).toContain('Championnat 2026')
    expect(card.text()).toContain('2 photos')
    expect(card.find('img').attributes('src')).toBe('https://kpi.localhost/media/content/a.jpg')
  })

  it('PHO-03: a message without album, another when api2 fails', async () => {
    api2.mockResolvedValue([])
    expect((await mountRoute('/photos')).find('[data-testid="albums-empty"]').exists()).toBe(true)
    clearNuxtData()
    api2.mockRejectedValue(Object.assign(new Error('down'), { statusCode: 500 }))
    expect((await mountRoute('/photos')).find('[data-testid="albums-unavailable"]').exists()).toBe(true)
  })
})

describe('album and viewer', () => {
  const viewer = (wrapper: Awaited<ReturnType<typeof mountRoute>>) => wrapper.find('[data-testid="gallery"]')
  const shown = (wrapper: Awaited<ReturnType<typeof mountRoute>>) => viewer(wrapper).find('[data-testid="gallery-image"]').attributes('alt')

  async function openAt(index: number) {
    const wrapper = await mountRoute('/photos/cdf-2026')
    await wrapper.findAll('[data-testid="album-photo"]')[index]!.trigger('click')
    await flushPromises()
    return wrapper
  }

  it('PHO-04: thumbnails, a click opens the viewer on the chosen photo, with caption and credit', async () => {
    const wrapper = await mountRoute('/photos/cdf-2026')
    expect(wrapper.find('h1').text()).toBe('Championnat 2026')
    expect(wrapper.findAll('[data-testid="album-photo"]')).toHaveLength(2)
    expect(viewer(wrapper).find('img').exists()).toBe(false)
    await wrapper.findAll('[data-testid="album-photo"]')[0]!.trigger('click')
    await flushPromises()
    expect(shown(wrapper)).toBe('Photo a')
    expect(viewer(wrapper).find('[data-testid="gallery-caption"]').text()).toBe('Photo a')
    expect(viewer(wrapper).find('[data-testid="gallery-credit"]').text()).toBe('© Jean')
  })

  it('PHO-04: a private or unknown album is the site 404', async () => {
    expect(await expectNotFound('/photos/prive')).toBe(404)
  })

  it('PHO-05: arrows, swipe and thumbnail strip change the photo', async () => {
    const wrapper = await openAt(0)
    await viewer(wrapper).trigger('keydown', { key: 'ArrowRight' })
    expect(shown(wrapper)).toBe('Photo b')
    await viewer(wrapper).trigger('touchstart', { touches: [{ clientX: 100, clientY: 0 }] })
    await viewer(wrapper).trigger('touchend', { changedTouches: [{ clientX: 220, clientY: 0 }] })
    expect(shown(wrapper)).toBe('Photo a')
    const thumbnails = viewer(wrapper).findAll('[data-testid="gallery-thumbnail"]')
    await thumbnails[1]!.trigger('click')
    expect(shown(wrapper)).toBe('Photo b')
    expect(thumbnails[1]!.attributes('aria-current')).toBe('true')
  })

  it('PHO-05: the slideshow advances every 5 s and stops on pause', async () => {
    const wrapper = await openAt(0)
    vi.useFakeTimers()
    const button = viewer(wrapper).find('[data-testid="gallery-slideshow"]')
    await button.trigger('click')
    await vi.advanceTimersByTimeAsync(5000)
    expect(shown(wrapper)).toBe('Photo b')
    await button.trigger('click')
    await vi.advanceTimersByTimeAsync(15000)
    expect(shown(wrapper)).toBe('Photo b')
  })

  it('PHO-06: ?photo= opens the viewer on that photo', async () => {
    const wrapper = await mountRoute('/photos/cdf-2026?photo=2')
    await flushPromises()
    expect(shown(wrapper)).toBe('Photo b')
  })

  const BASE = 'https://kpi.localhost/photos/cdf-2026'
  const facebook = (url: string) => `https://www.facebook.com/sharer/sharer.php?u=${encodeURI(url).replaceAll('/', '%2F')}`

  it('PHO-09: the album is shared with its address', async () => {
    const wrapper = await mountRoute('/photos/cdf-2026')
    expect(wrapper.find('[data-testid="share"] [data-share="facebook"]').attributes('href')).toBe(facebook(BASE))
  })

  it('PHO-09: the viewer shares the photo on screen, and sharing stops the slideshow', async () => {
    const share = vi.fn().mockResolvedValue(undefined)
    vi.stubGlobal('navigator', { ...navigator, share })
    const wrapper = await openAt(0)
    await viewer(wrapper).trigger('keydown', { key: 'ArrowRight' })
    vi.useFakeTimers()
    await viewer(wrapper).find('[data-testid="gallery-slideshow"]').trigger('click')
    await viewer(wrapper).find('[data-testid="share"] summary').trigger('click')
    expect(share).toHaveBeenCalledWith({ url: `${BASE}?photo=2`, title: 'Photo b' })
    await vi.advanceTimersByTimeAsync(15000)
    expect(shown(wrapper)).toBe('Photo b')
    vi.unstubAllGlobals()
  })

  it('PHO-10: a shared photo link previews that photo', async () => {
    await mountRoute('/photos/cdf-2026?photo=2')
    await flushPromises()
    const meta = (property: string) => document.head.querySelector(`meta[property="${property}"]`)?.getAttribute('content')
    await vi.waitFor(() => expect(meta('og:url')).toBe(`${BASE}?photo=2`))
    expect(meta('og:image')).toBe('https://kpi.localhost/media/content/b.jpg')
    expect(meta('og:title')).toBe('Photo b')
  })
})
