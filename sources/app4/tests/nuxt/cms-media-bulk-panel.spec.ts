// PAGE_CMS.md § 4, ADM-CMS-24 — bulk edit of the checked media: shared values shown, only changed fields sent;
// ADM-CMS-25 — bulk delete, confirmed, for content administrators only; ADM-CMS-27 — keywords added to or removed from all.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import MediaBulkPanel from '../../components/cms/MediaBulkPanel.vue'
import type { CmsAlbum, CmsMedia } from '../../types/cms'
import { t } from './helpers'
import { bodyButton, track } from './modal-helpers'

const api = vi.hoisted(() => ({ bulkUpdateMedia: vi.fn(), bulkDeleteMedia: vi.fn(), mediaKeywords: vi.fn() }))
mockNuxtImport('useCmsApi', () => () => api)
const authStore = vi.hoisted(() => {
  const store = { mayDelete: true, can: (key: string) => key === 'cms.delete' && store.mayDelete }
  return store
})
mockNuxtImport('useAuthStore', () => () => authStore)

const media = (overrides: Partial<CmsMedia> = {}): CmsMedia => ({
  id: 1, url: '/media/content/a.jpg', thumbnail: '/media/content/a-320.webp', name: 'a.jpg', mime: 'image/jpeg',
  width: 800, height: 600, size: 1000, alt_fr: 'Finale', alt_en: '', credit: 'A', album_id: 3, keywords: ['jeunes', 'national'], created_at: '', updated_at: '', ...overrides,
})
const albums: CmsAlbum[] = [{ id: 3, slug: 'cdf', title_fr: 'Championnat de France', title_en: '', cover_media_id: null, media_count: 2 }]
const selection = [media(), media({ id: 2, name: 'b.jpg', credit: 'B', album_id: null, keywords: ['national'] })]

const mount = async (items = selection) => track(await mountSuspended(MediaBulkPanel, { props: { selection: items, albums } }))
const field = (wrapper: Awaited<ReturnType<typeof mount>>, name: string) => wrapper.find<HTMLInputElement>(`[data-testid="media-bulk-${name}"] input, input[data-testid="media-bulk-${name}"]`)
const deleteButton = (wrapper: Awaited<ReturnType<typeof mount>>) => wrapper.findAll('button').find(button => button.text() === t('common.delete_selected'))
const saveButton = (wrapper: Awaited<ReturnType<typeof mount>>) => wrapper.findAll('button').find(button => button.text() === t('common.save'))!

beforeEach(() => {
  api.bulkUpdateMedia.mockReset().mockResolvedValue({ updated: 2 })
  api.bulkDeleteMedia.mockReset().mockResolvedValue({ deleted: 2, in_use: [] })
  authStore.mayDelete = true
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

  it('deletes the selection only once confirmed, and reports the media kept because in use', async () => {
    api.bulkDeleteMedia.mockResolvedValue({ deleted: 1, in_use: [2] })
    const wrapper = await mount()
    await deleteButton(wrapper)!.trigger('click')
    expect(api.bulkDeleteMedia).not.toHaveBeenCalled()
    expect(document.body.textContent).toContain(t('cms.media.delete_confirm', { n: 2 }, 2))

    bodyButton(t('common.delete'))!.click()
    await vi.waitFor(() => expect(wrapper.emitted('deleted')).toEqual([[{ deleted: 1, in_use: [2] }]]))
    expect(api.bulkDeleteMedia).toHaveBeenCalledWith([1, 2])
  })

  it('does not delete when the confirmation is cancelled', async () => {
    const wrapper = await mount()
    await deleteButton(wrapper)!.trigger('click')
    bodyButton(t('common.cancel'))!.click()
    await nextTick()
    expect(api.bulkDeleteMedia).not.toHaveBeenCalled()
  })

  it('offers no bulk delete to a profile that cannot administer content', async () => {
    authStore.mayDelete = false
    expect(deleteButton(await mount())).toBeUndefined()
  })

  it('asks to clear the selection', async () => {
    const wrapper = await mount()
    await wrapper.findAll('button').find(button => button.text() === t('cms.media.clear_selection'))!.trigger('click')
    expect(wrapper.emitted('clear')).toHaveLength(1)
  })

  // ADM-CMS-27
  it('lists the keywords of the selection with how many media bear each', async () => {
    const wrapper = await mount()
    expect(wrapper.findAll('[data-testid="media-bulk-keywords"] button').map(button => button.text())).toEqual(['jeunes (1/2)', 'national (2/2)'])
  })

  it('adds keywords to and removes keywords from every checked media, keeping the others', async () => {
    const wrapper = await mount()
    await wrapper.find('[data-testid="media-bulk-keywords"] button').trigger('click')
    expect(wrapper.find('[data-testid="media-bulk-keywords"] button').attributes('aria-pressed')).toBe('true')
    await wrapper.find<HTMLInputElement>('[data-testid="media-bulk-keywords-add"] [data-testid="keywords-field"] input, [data-testid="media-bulk-keywords-add"] input[data-testid="keywords-field"]').setValue('Arbitres,')
    expect(saveButton(wrapper).attributes('disabled')).toBeUndefined()
    await saveButton(wrapper).trigger('click')
    await vi.waitFor(() => expect(api.bulkUpdateMedia).toHaveBeenCalledWith({ ids: [1, 2], keywords_add: ['arbitres'], keywords_remove: ['jeunes'] }))
  })

  it('keeps a keyword whose removal is undone', async () => {
    const wrapper = await mount()
    const chip = () => wrapper.find('[data-testid="media-bulk-keywords"] button')
    await chip().trigger('click')
    await chip().trigger('click')
    expect(chip().attributes('aria-pressed')).toBe('false')
    expect(saveButton(wrapper).attributes('disabled')).toBeDefined()
  })
})
