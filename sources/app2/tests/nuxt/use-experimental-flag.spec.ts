// composables/useExperimentalFlag.ts — « experimental preprod » banner, read from experimental-flag.json at runtime.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { useRuntimeConfig } from '#imports'
import { useExperimentalFlag } from '../../composables/useExperimentalFlag'
import { flushPromises, withSetup } from './helpers'

const publicConfig = () => useRuntimeConfig().public
let original: { appEnv: unknown, baseUrl: unknown }

const NOW = new Date('2026-06-14T10:00:00Z')
const FLAG = { branch: 'feature/x', sha: 'abc', deployed_at: '2026-06-14T08:00:00Z', expires_at: '2026-06-14T12:30:00Z' }

const fetchFlag = vi.fn<(url: string, init?: RequestInit) => Promise<Response>>()
const banner = async () => {
  const mounted = await withSetup(useExperimentalFlag)
  await flushPromises()
  return mounted
}

beforeEach(() => {
  original = { appEnv: publicConfig().appEnv, baseUrl: publicConfig().baseUrl }
  Object.assign(publicConfig(), { appEnv: 'preprod', baseUrl: '/app2' })
  vi.useFakeTimers({ toFake: ['Date', 'setInterval', 'clearInterval'] })
  vi.setSystemTime(NOW)
  fetchFlag.mockReset().mockResolvedValue(new Response(JSON.stringify(FLAG)))
  vi.stubGlobal('fetch', fetchFlag)
})

afterEach(() => {
  Object.assign(publicConfig(), original)
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

describe('useExperimentalFlag', () => {
  it('shows the deployed branch and the hours left, reading the file uncached', async () => {
    const { result } = await banner()
    expect(fetchFlag).toHaveBeenCalledWith('/app2/experimental-flag.json', { cache: 'no-store' })
    expect(result.isExperimental.value).toBe(true)
    expect(result.flag.value?.branch).toBe('feature/x')
    expect(result.hoursLeft.value).toBe(3)
  })

  it('makes no request outside preprod', async () => {
    publicConfig().appEnv = 'production'
    const { result } = await banner()
    expect(fetchFlag).not.toHaveBeenCalled()
    expect(result.isExperimental.value).toBe(false)
    expect(result.hoursLeft.value).toBe(0)
  })

  it.each([
    ['the file is absent', () => new Response('', { status: 404 })],
    ['the file is not JSON', () => new Response('<html>')],
    ['the flag has expired', () => new Response(JSON.stringify({ ...FLAG, expires_at: '2026-06-14T09:00:00Z' }))],
  ])('shows nothing when %s', async (_case, reply) => {
    fetchFlag.mockResolvedValue(reply())
    expect((await banner()).result.isExperimental.value).toBe(false)
  })

  it('checks again every 5 minutes, and hides the banner once the preprod is back on main', async () => {
    const { result, wrapper } = await banner()
    fetchFlag.mockResolvedValue(new Response('', { status: 404 }))
    vi.advanceTimersByTime(5 * 60 * 1000)
    await flushPromises()
    expect(result.isExperimental.value).toBe(false)
    wrapper.unmount()
    vi.advanceTimersByTime(5 * 60 * 1000)
    expect(fetchFlag).toHaveBeenCalledTimes(2)
  })
})
