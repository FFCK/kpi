// PAGE_CMS.md § 4 — media library page: chosen files open the upload dialog (ADM-CMS-22), checked media open the bulk
// edit instead of the details (ADM-CMS-24).
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import MediaPage from '../../pages/cms/media.vue'
import type { CmsMedia } from '../../types/cms'
import { track } from './modal-helpers'

const media = (overrides: Partial<CmsMedia> = {}): CmsMedia => ({
  id: 1, url: '/media/content/a.jpg', thumbnail: '/media/content/a-320.webp', name: 'a.jpg', mime: 'image/jpeg',
  width: 800, height: 600, size: 1000, alt_fr: 'A', alt_en: '', credit: '', album_id: null, created_at: '', updated_at: '', ...overrides,
})

const api = vi.hoisted(() => ({ media: vi.fn(), albums: vi.fn(), uploadMedia: vi.fn(), bulkUpdateMedia: vi.fn() }))
mockNuxtImport('useCmsApi', () => () => api)

const mount = async () => {
  const wrapper = track(await mountSuspended(MediaPage))
  await vi.waitFor(() => expect(wrapper.findAll('[data-testid="media-check"]')).toHaveLength(2))
  return wrapper
}
const checks = (wrapper: Awaited<ReturnType<typeof mount>>) => wrapper.findAll<HTMLInputElement>('[data-testid="media-check"]')

beforeEach(() => {
  api.media.mockReset().mockResolvedValue({ items: [media(), media({ id: 2, name: 'b.jpg' })], pages: 1 })
  api.albums.mockReset().mockResolvedValue([])
})

describe('Media library page', () => {
  it('opens the upload dialog with the chosen files instead of sending them at once', async () => {
    const wrapper = await mount()
    const input = wrapper.find<HTMLInputElement>('[data-testid="media-input"]')
    Object.defineProperty(input.element, 'files', { value: [new File(['x'], 'new.jpg', { type: 'image/jpeg' })], configurable: true })
    await input.trigger('change')
    await nextTick()
    expect(document.body.querySelector('[data-testid="media-upload-files"]')?.textContent).toContain('new.jpg')
    expect(api.uploadMedia).not.toHaveBeenCalled()
  })

  it('shows the bulk edit once a media is checked, and the tiles then check instead of opening', async () => {
    const wrapper = await mount()
    expect(wrapper.find('[data-testid="media-bulk"]').exists()).toBe(false)
    await checks(wrapper)[0]!.setValue(true)
    expect(wrapper.find('[data-testid="media-bulk"]').exists()).toBe(true)

    await wrapper.findAll('ul li button')[1]!.trigger('click')
    expect(checks(wrapper).map(check => check.element.checked)).toEqual([true, true])
    expect(wrapper.find('[data-testid="media-details"]').exists()).toBe(false)
  })

  it('checks and unchecks the whole page', async () => {
    const wrapper = await mount()
    wrapper.findComponent({ name: 'UCheckbox' }).vm.$emit('update:modelValue', true)
    await nextTick()
    expect(checks(wrapper).map(check => check.element.checked)).toEqual([true, true])
    wrapper.findComponent({ name: 'UCheckbox' }).vm.$emit('update:modelValue', false)
    await nextTick()
    expect(checks(wrapper).map(check => check.element.checked)).toEqual([false, false])
  })
})
