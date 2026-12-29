// PAGE_CMS.md § 4, ADM-CMS-40 — the album filter shows the full name of every album.
import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { USelect } from '#components'
import MediaFilters from '../../components/cms/MediaFilters.vue'
import type { CmsAlbum } from '../../types/cms'

const TITLE = 'Championnat de France N1 Femmes - Saint-Omer 2026'

describe('CmsMediaFilters', () => {
  it('neither cuts the album names in the list nor in the field', async () => {
    const wrapper = await mountSuspended(MediaFilters, {
      props: {
        modelValue: { q: '', type: '', album: '7', keyword: '' },
        albums: [{ id: 7, title_fr: TITLE, media_count: 12 } as CmsAlbum],
        keywords: [],
      },
    })
    const select = wrapper.findAllComponents(USelect)[1]!
    expect(select.props('items')).toContainEqual({ label: `${TITLE} (12)`, value: '7' })
    expect(select.props('ui')).toMatchObject({ value: 'whitespace-normal', itemLabel: 'whitespace-normal' })
    expect(select.props('ui')!.content).toContain('w-auto')
  })
})
