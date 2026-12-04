// composables/useOnlineStatus.ts — network status shared by the whole app, with an offline / back-online toast.
// The status is a per-document singleton: each test loads a fresh copy (and its own listeners).
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { setNavigatorOnline, t, withSetup } from './helpers'

const { toastAdd } = vi.hoisted(() => ({ toastAdd: vi.fn() }))
mockNuxtImport('useToast', () => () => ({ add: toastAdd }))

const listeners: [EventTarget, string, EventListenerOrEventListenerObject][] = []
const track = (target: EventTarget) => {
  const add = target.addEventListener.bind(target)
  return vi.spyOn(target, 'addEventListener').mockImplementation((type, listener, options) => {
    listeners.push([target, type, listener!])
    add(type, listener, options)
  })
}

const load = async () => {
  const { useOnlineStatus } = await import('../../composables/useOnlineStatus')
  return (await withSetup(useOnlineStatus)).result
}
const setVisibility = (state: DocumentVisibilityState) =>
  Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => state })

beforeEach(() => {
  vi.resetModules()
  toastAdd.mockClear()
  setNavigatorOnline(true)
  setVisibility('visible')
  track(window)
  track(document)
})

afterEach(() => {
  listeners.splice(0).forEach(([target, type, listener]) => target.removeEventListener(type, listener))
  vi.restoreAllMocks()
})

describe('useOnlineStatus', () => {
  it('starts from the browser status and listens once, however many components call it', async () => {
    setNavigatorOnline(false)
    const { isOnline } = await load()
    await load()
    expect(isOnline.value).toBe(false)
    expect(listeners.filter(([, type]) => type === 'offline')).toHaveLength(1)
  })

  it('warns when the network drops, and says when it is back', async () => {
    const { isOnline } = await load()
    window.dispatchEvent(new Event('offline'))
    expect(isOnline.value).toBe(false)
    expect(toastAdd).toHaveBeenLastCalledWith(expect.objectContaining({ id: 'offline-status', title: t('status.Offline') }))
    window.dispatchEvent(new Event('online'))
    expect(isOnline.value).toBe(true)
    expect(toastAdd).toHaveBeenLastCalledWith(expect.objectContaining({ id: 'online-status', title: t('status.BackOnline') }))
  })

  it('does not announce « back online » without a drop first', async () => {
    await load()
    window.dispatchEvent(new Event('online'))
    expect(toastAdd).not.toHaveBeenCalled()
  })

  it('re-reads the status when the app comes back to the foreground', async () => {
    const { isOnline } = await load()
    setNavigatorOnline(false)
    setVisibility('hidden')
    document.dispatchEvent(new Event('visibilitychange'))
    expect(isOnline.value).toBe(true)
    setVisibility('visible')
    document.dispatchEvent(new Event('visibilitychange'))
    expect(isOnline.value).toBe(false)
    setNavigatorOnline(true)
    document.dispatchEvent(new Event('visibilitychange'))
    expect(isOnline.value).toBe(true)
  })

  it('checkConnection reads the browser status and updates the shared one', async () => {
    const { isOnline, checkConnection } = await load()
    setNavigatorOnline(false)
    expect(checkConnection()).toBe(false)
    expect(isOnline.value).toBe(false)
  })
})
