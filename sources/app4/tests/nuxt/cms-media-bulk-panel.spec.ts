// PAGE_CMS.md § 4, ADM-CMS-24 — bulk edit of the checked media: shared values shown, only changed fields sent.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import MediaBulkPanel from '../../components/cms/MediaBulkPanel.vue'
import type { CmsAlbum, CmsMedia } from '../../types/cms'
import { t } from './helpers'

const api = vi.hoisted(() => ({ bulkUpdateMedia: vi.fn() }))
mockNuxtImport('useCmsApi', () => () => api)

const media = (overrides: Partial<CmsMedia> = {}): CmsMedia => ({
  id: 1, url: '/media/content/a.jpg', thumbnail: '/media/content/a-320.webp', name: 'a.jpg', mime: 'image/jpeg',
  width: 800, height: 600, size: 1000, alt_fr: 'Finale', alt_en: '', credit: 'A', album_id: 3, created_at: '', updated_at: '', ...overrides,
})
const albums: CmsAlbum[] = [{ id: 3, slug: 'cdf', title_fr: 'Championnat de France', title_en: '', cover_media_id: null, media_count: 2 }]
const selection = [media(), media({ id: 2, name: 'b.jpg', credit: 'B', album_id: null })]

const mount = (items = selection) => mountSuspended(MediaBulkPanel, { props: { selection: items, albums } })
const field = (wrapper: Awaited<ReturnType<typeof mount>>, name: string) => wrapper.find<HTMLInputElement>(`[data-testid="media-bulk-${name}"] input, input[data-testid="media-bulk-${name}"]`)
const saveButton = (wrapper: Awaited<ReturnType<typeof mount>>) => wrapper.findAll('button').find(button => button.text() === t('common.save'))!

beforeEach(() => {
  api.bulkUpdateMedia.mockReset().mockResolvedValue({ updated: 2 })
})

describe('CmsMediaBulkPanel', () => {
  it('shows a value shared by the whole selection, and « multiple values » otherwise', async () => {
    const wrapper = await mount()
    expect(field(wrapper, 'alt_fr').element.value).toBe('Finale')
    expect(field(wrapper, 'credit').element.value).toBe('')
    expect(field(wrapper, 'credit').attributes('placeholder')).toBe(t('cms.media.multiple_values'))
  })

  it('cannot save before a field is changed', async () => {
    const wrapper = await mount()
    expect(saveButton(wrapper).attributes('disabled')).toBeDefined()
  })

  it('sends only the changed fields, for every checked media', async () => {
    const wrapper = await mount()
    await field(wrapper, 'credit').setValue('C. Martin')
    wrapper.findComponent({ name: 'USelect' }).vm.$emit('update:modelValue', 'none')
    await nextTick()
    await saveButton(wrapper).trigger('click')
    await vi.waitFor(() => expect(wrapper.emitted('saved')).toHaveLength(1))
    expect(api.bulkUpdateMedia).toHaveBeenCalledWith({ ids: [1, 2], credit: 'C. Martin', album_id: null })
  })

  it('can empty a field for the whole selection', async () => {
    const wrapper = await mount()
    await field(wrapper, 'alt_fr').setValue('')
    await saveButton(wrapper).trigger('click')
    await vi.waitFor(() => expect(api.bulkUpdateMedia).toHaveBeenCalledWith({ ids: [1, 2], alt_fr: '' }))
  })

  it('shows the error of the server next to the field', async () => {
    api.bulkUpdateMedia.mockRejectedValue({ error: 'validation_failed', errors: { credit: 'too_long' } })
    const wrapper = await mount()
    await field(wrapper, 'credit').setValue('x'.repeat(300))
    await saveButton(wrapper).trigger('click')
    await vi.waitFor(() => expect(wrapper.text()).toContain(t('cms.errors.too_long')))
    expect(wrapper.emitted('saved')).toBeUndefined()
  })

  it('asks to clear the selection', async () => {
    const wrapper = await mount()
    await wrapper.findAll('button').find(button => button.text() === t('cms.media.clear_selection'))!.trigger('click')
    expect(wrapper.emitted('clear')).toHaveLength(1)
  })
})
