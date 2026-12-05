// PAGE_CMS.md § 4, ADM-CMS-22/23 — upload dialog of the media library: album, alternative texts, credit, photo reduction.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import MediaUploadDialog from '../../components/cms/MediaUploadDialog.vue'
import type { CmsAlbum } from '../../types/cms'
import { bodyButton, track } from './modal-helpers'
import { t } from './helpers'

const api = vi.hoisted(() => ({ uploadMedia: vi.fn() }))
mockNuxtImport('useCmsApi', () => () => api)

const albums: CmsAlbum[] = [
  { id: 3, slug: 'cdf', title_fr: 'Championnat de France', title_en: 'French championship', cover_media_id: null, media_count: 0 },
  { id: 4, slug: 'coupe', title_fr: 'Coupe de France', title_en: '', cover_media_id: null, media_count: 2 },
]
const photo = (name = 'photo.jpg') => new File(['x'], name, { type: 'image/jpeg' })
const pdf = () => new File(['x'], 'rules.pdf', { type: 'application/pdf' })

const mount = async (files: File[], albumId: number | null = null) => {
  const wrapper = track(await mountSuspended(MediaUploadDialog, { props: { files: [], albums, albumId } }))
  await wrapper.setProps({ files })
  await nextTick()
  return wrapper
}
const input = (name: string) => document.body.querySelector<HTMLInputElement>(`[data-testid="media-upload-${name}"] input, input[data-testid="media-upload-${name}"]`)!
const type = async (name: string, value: string) => {
  input(name).value = value
  input(name).dispatchEvent(new Event('input', { bubbles: true }))
  await nextTick()
}
const chooseAlbum = async (wrapper: Awaited<ReturnType<typeof mount>>, value: string) => {
  wrapper.findComponent({ name: 'USelect' }).vm.$emit('update:modelValue', value)
  await nextTick()
  await nextTick()
}
const send = () => bodyButton(t('cms.media.upload'))!.click()

beforeEach(() => {
  api.uploadMedia.mockReset().mockResolvedValue({})
})

describe('CmsMediaUploadDialog', () => {
  it('opens with the list of the files to send', async () => {
    await mount([photo('a.jpg'), photo('b.jpg')])
    const listed = document.body.querySelector('[data-testid="media-upload-files"]')!.textContent
    expect(listed).toContain('a.jpg')
    expect(listed).toContain('b.jpg')
  })

  it('fills the alternative texts with the titles of the album of the library filter', async () => {
    await mount([photo()], 3)
    expect(input('alt-fr').value).toBe('Championnat de France')
    expect(input('alt-en').value).toBe('French championship')
  })

  it('follows the chosen album as long as the alternative text is untouched', async () => {
    const wrapper = await mount([photo()], 3)
    await chooseAlbum(wrapper, '4')
    expect(input('alt-fr').value).toBe('Coupe de France')
    expect(input('alt-en').value).toBe('')
  })

  it('keeps an alternative text typed by the user when the album changes', async () => {
    const wrapper = await mount([photo()], 3)
    await type('alt-fr', 'Finale dames')
    await chooseAlbum(wrapper, '4')
    expect(input('alt-fr').value).toBe('Finale dames')
  })

  it('requires an alternative text for images and sends nothing without it', async () => {
    await mount([photo()])
    send()
    await nextTick()
    expect(api.uploadMedia).not.toHaveBeenCalled()
    expect(document.body.textContent).toContain(t('cms.errors.required'))
  })

  it('sends every file with the album, the texts, the credit and the reduction', async () => {
    const wrapper = await mount([photo('a.jpg'), pdf()], 3)
    await type('credit', 'J. Dupont')
    send()
    await vi.waitFor(() => expect(wrapper.emitted('uploaded')).toEqual([[2]]))
    const meta = { alt_fr: 'Championnat de France', alt_en: 'French championship', credit: 'J. Dupont', resize: '1', album_id: '3' }
    expect(api.uploadMedia).toHaveBeenNthCalledWith(1, expect.objectContaining({ name: 'a.jpg' }), meta)
    expect(api.uploadMedia).toHaveBeenNthCalledWith(2, expect.objectContaining({ name: 'rules.pdf' }), meta)
  })

  it('keeps the original size when the reduction is unchecked, and sends no album when none is chosen', async () => {
    const wrapper = await mount([pdf()])
    wrapper.findComponent({ name: 'UCheckbox' }).vm.$emit('update:modelValue', false)
    await nextTick()
    send()
    await vi.waitFor(() => expect(wrapper.emitted('uploaded')).toHaveLength(1))
    expect(api.uploadMedia).toHaveBeenCalledWith(expect.any(File), { alt_fr: '', alt_en: '', credit: '', resize: '0' })
  })

  it('goes on with the other files when one is refused', async () => {
    api.uploadMedia.mockRejectedValueOnce({ error: 'validation_failed', errors: { file: 'type' } })
    const wrapper = await mount([pdf(), pdf()])
    send()
    await vi.waitFor(() => expect(wrapper.emitted('uploaded')).toEqual([[1]]))
    expect(api.uploadMedia).toHaveBeenCalledTimes(2)
  })
})
