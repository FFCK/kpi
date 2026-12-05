// ANA-21 (DOC/specs/public/FEATURE_ANALYTICS.md § 6.6) — the « Share » QR code is tagged, the copied link is not.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { computed } from 'vue'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import EventQrCode from '../../components/EventQrCode.vue'
import { usePreferenceStore } from '../../stores/preferenceStore'
import { flushPromises, resetStores } from './helpers'

const { toCanvas } = vi.hoisted(() => ({ toCanvas: vi.fn(async () => {}) }))
vi.mock('qrcode', () => ({ default: { toCanvas } }))

mockNuxtImport('useEventGuard', () => () => ({ hasEventSelected: computed(() => true) }))

const writeText = vi.fn(async () => {})
Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true })

const mountWithEvent = async (eventId: number) => {
  usePreferenceStore().preferences = { lastEvent: { id: eventId } }
  const wrapper = await mountSuspended(EventQrCode)
  await flushPromises()
  return wrapper
}

describe('EventQrCode (ANA-21)', () => {
  beforeEach(() => {
    resetStores()
    toCanvas.mockClear()
    writeText.mockClear()
  })

  it('ANA-21: encodes the event address with the qrcode campaign', async () => {
    await mountWithEvent(77)
    const encoded = toCanvas.mock.calls.at(-1)?.[1] as string
    expect(encoded).toMatch(/\/event\/77\?mtm_campaign=qrcode&mtm_medium=qr&mtm_source=app2&mtm_content=evt-77$/)
  })

  it('ANA-21: copies the clean event address on click', async () => {
    const wrapper = await mountWithEvent(77)
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(writeText).toHaveBeenCalledOnce()
    expect(writeText.mock.calls[0]?.[0]).toMatch(/\/event\/77$/)
  })
})
