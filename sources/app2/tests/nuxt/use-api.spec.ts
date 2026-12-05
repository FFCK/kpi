// composables/useApi.js — GET and POST on the public API with error classification and toasts.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { useRuntimeConfig } from '#imports'
import { useApi } from '../../composables/useApi'
import { setNavigatorOnline as setOnline, t, withSetup } from './helpers'

const { toastAdd } = vi.hoisted(() => ({ toastAdd: vi.fn() }))
mockNuxtImport('useToast', () => () => ({ add: toastAdd }))

const response = (status: number, body: unknown = {}) => new Response(JSON.stringify(body), { status })
const api = async () => (await withSetup(useApi)).result
const lastToast = () => toastAdd.mock.lastCall?.[0]

beforeEach(() => {
  toastAdd.mockClear()
  setOnline(true)
})

afterEach(() => {
  vi.unstubAllGlobals()
  vi.useRealTimers()
})

describe('useApi.getApi', () => {
  it('calls the API base URL without any cache and returns the response', async () => {
    const fetch = vi.fn(async () => response(200, [{ id: 1 }]))
    vi.stubGlobal('fetch', fetch)
    const result = await (await api()).getApi('/events/std')
    expect(fetch).toHaveBeenCalledWith(
      `${useRuntimeConfig().public.apiBaseUrl}/events/std`,
      { headers: { 'Cache-Control': 'no-cache', Pragma: 'no-cache', Expires: '0' } },
    )
    expect(await result.json()).toEqual([{ id: 1 }])
    expect(toastAdd).not.toHaveBeenCalled()
  })

  it.each([
    [404, 'errors.http.404.title', 'warning'],
    [403, 'errors.http.4xx.title', 'warning'],
    [503, 'errors.http.5xx.title', 'error'],
  ])('rejects an HTTP %i and says so in a toast', async (status, titleKey, color) => {
    vi.stubGlobal('fetch', vi.fn(async () => response(status)))
    await expect((await api()).getApi('/x')).rejects.toThrow(`HTTP ${status}`)
    expect(lastToast()).toMatchObject({ title: t(titleKey), color })
  })

  it('puts the status in the description of a 5xx', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => response(502)))
    await expect((await api()).getApi('/x')).rejects.toThrow()
    expect(lastToast().description).toBe(t('errors.http.5xx.description', { status: 502 }))
  })

  it('stays silent on request', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => response(500)))
    await expect((await api()).getApi('/x', { silentErrors: true })).rejects.toThrow()
    vi.stubGlobal('fetch', vi.fn(async () => { throw new TypeError('Failed to fetch') }))
    await expect((await api()).getApi('/x', { silentErrors: true })).rejects.toThrow()
    expect(toastAdd).not.toHaveBeenCalled()
  })

  it('reports a network failure', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => { throw new TypeError('Failed to fetch') }))
    await expect((await api()).getApi('/x')).rejects.toThrow('Failed to fetch')
    expect(lastToast()).toMatchObject({ title: t('errors.network.failed.title'), color: 'error' })
  })

  it('gives up after 10 seconds and reports a timeout', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout'] })
    vi.stubGlobal('fetch', vi.fn(() => new Promise(() => {})))
    const request = (await api()).getApi('/x')
    const assertion = expect(request).rejects.toThrow('Request timeout')
    await vi.advanceTimersByTimeAsync(10_000)
    await assertion
    expect(lastToast()).toMatchObject({ title: t('errors.network.timeout.title') })
  })

  it('leaves the offline case to useOnlineStatus (no toast of its own)', async () => {
    setOnline(false)
    vi.stubGlobal('fetch', vi.fn(async () => { throw new TypeError('Failed to fetch') }))
    await expect((await api()).getApi('/x')).rejects.toThrow()
    expect(toastAdd).not.toHaveBeenCalled()
  })
})

describe('useApi.postApi (APP2_RATING.md RATE-01)', () => {
  it('posts the data as JSON to the API base URL and returns the response', async () => {
    const fetch = vi.fn(async () => response(200, { success: true }))
    vi.stubGlobal('fetch', fetch)
    const result = await (await api()).postApi('/rating', { uid: 'u', stars: 4 })
    expect(fetch).toHaveBeenCalledWith(`${useRuntimeConfig().public.apiBaseUrl}/rating`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ uid: 'u', stars: 4 }),
    })
    expect(await result.json()).toEqual({ success: true })
  })

  it('rejects an HTTP error and says so in a toast, unless asked to stay silent', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => response(405)))
    await expect((await api()).postApi('/rating', {})).rejects.toThrow('HTTP 405')
    expect(lastToast()).toMatchObject({ title: t('errors.http.4xx.title') })

    toastAdd.mockClear()
    await expect((await api()).postApi('/rating', {}, { silentErrors: true })).rejects.toThrow('HTTP 405')
    expect(toastAdd).not.toHaveBeenCalled()
  })
})

describe('useApi.showCacheToast', () => {
  it('announces the offline data once per 3 seconds, however many pages ask', async () => {
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date('2026-12-02T10:00:00Z'))
    const { showCacheToast } = await api()
    showCacheToast()
    showCacheToast()
    expect(toastAdd).toHaveBeenCalledOnce()
    expect(lastToast()).toMatchObject({ id: 'cache-toast', title: t('errors.cache.usingOfflineData.title') })
    vi.setSystemTime(new Date('2026-12-02T10:00:03Z'))
    showCacheToast()
    expect(toastAdd).toHaveBeenCalledTimes(2)
  })
})
