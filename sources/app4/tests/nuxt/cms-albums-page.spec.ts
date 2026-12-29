// PAGE_CMS.md § 4 bis — albums screen: elements by type, rename (ADM-CMS-36, 37), public and photo of the day
// switches (ADM-CMS-38).
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import AlbumsPage from '../../pages/cms/albums.vue'
import { useAuthStore } from '~/stores/authStore'
import type { CmsAlbum } from '../../types/cms'
import { bodyButton, track } from './modal-helpers'
import { t } from './helpers'

const album = (overrides: Partial<CmsAlbum> = {}): CmsAlbum => ({
  id: 1, slug: 'cdf', title_fr: 'Championnat', title_en: 'Championship', cover_media_id: null, media_count: 5,
  image_count: 4, document_count: 1, is_public: false, in_photo_of_day: false, ...overrides,
})

const api = vi.hoisted(() => ({ albums: vi.fn(), saveAlbum: vi.fn(), setAlbumPublication: vi.fn() }))
mockNuxtImport('useCmsApi', () => () => api)

async function mountAs(profile: number, albums: CmsAlbum[] = [album()]) {
  useAuthStore().user = { profile } as ReturnType<typeof useAuthStore>['user']
  api.albums.mockResolvedValue(albums)
  const wrapper = track(await mountSuspended(AlbumsPage))
  await flushPromises()
  return wrapper
}
const toggle = (wrapper: Awaited<ReturnType<typeof mountAs>>, testid: string) => wrapper.find(`[data-testid="${testid}"]`)

beforeEach(() => {
  api.albums.mockReset()
  api.saveAlbum.mockReset().mockResolvedValue({ id: 1 })
  api.setAlbumPublication.mockReset().mockImplementation((id: number, values: Partial<CmsAlbum>) => Promise.resolve(album({ id, is_public: true, ...values })))
})

describe('Albums page', () => {
  it('ADM-CMS-36: lists every album with its elements by type', async () => {
    const wrapper = await mountAs(1)
    const row = wrapper.find('[data-testid="album-row"]')
    expect(row.text()).toContain('Championnat')
    expect(row.text()).toContain('cdf')
    expect(row.find('[data-testid="album-images"]').text()).toBe('4')
    expect(row.find('[data-testid="album-documents"]').text()).toBe('1')
  })

  it('ADM-CMS-37: renames with both titles, sending the address and cover unchanged', async () => {
    const wrapper = await mountAs(1, [album({ cover_media_id: 9 })])
    await toggle(wrapper, 'album-rename').trigger('click')
    await flushPromises()
    const [fr] = document.body.querySelectorAll<HTMLInputElement>('form input')
    fr!.value = 'Nouveau nom'
    fr!.dispatchEvent(new Event('input'))
    bodyButton(t('common.save'))!.click()
    await flushPromises()
    expect(api.saveAlbum).toHaveBeenCalledWith({ id: 1, slug: 'cdf', title_fr: 'Nouveau nom', title_en: 'Championship', cover_media_id: 9 })
  })

  it('ADM-CMS-38: the photo of the day is inactive for a private album', async () => {
    const wrapper = await mountAs(1)
    expect(toggle(wrapper, 'album-photo-of-day').attributes('disabled')).toBeDefined()
    await toggle(wrapper, 'album-public').trigger('click')
    await flushPromises()
    expect(api.setAlbumPublication).toHaveBeenCalledWith(1, { is_public: true })
    expect(toggle(wrapper, 'album-photo-of-day').attributes('disabled')).toBeUndefined()
    await toggle(wrapper, 'album-photo-of-day').trigger('click')
    expect(api.setAlbumPublication).toHaveBeenLastCalledWith(1, { in_photo_of_day: true })
  })

  it('ADM-CMS-38: an editor publishes but does not choose the photo of the day', async () => {
    const wrapper = await mountAs(4, [album({ is_public: true })])
    expect(toggle(wrapper, 'album-public').attributes('disabled')).toBeUndefined()
    expect(toggle(wrapper, 'album-photo-of-day').attributes('disabled')).toBeDefined()
  })
})
