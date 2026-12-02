// PAGE_CMS.md (ADM-CMS-13) — last modification and publication date in the right column of the editors.
import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import RevisionInfo from '../../components/cms/RevisionInfo.vue'
import { track } from './modal-helpers'
import { t } from './helpers'

const mount = async (props: Record<string, unknown>) => track(await mountSuspended(RevisionInfo, { props }))

describe('CmsRevisionInfo', () => {
  it('shows the date and the author of the last modification', async () => {
    const wrapper = await mount({ updatedAt: '2026-11-30 14:05:00', updatedBy: 'Marie Dupont' })
    expect(wrapper.text()).toContain(t('cms.revision.updated'))
    expect(wrapper.text()).toContain('Marie Dupont')
    expect(wrapper.text()).toContain('2026')
  })

  it('shows the publication date when there is one', async () => {
    const wrapper = await mount({ updatedAt: '2026-11-30 14:05:00', publishedAt: '2026-12-01 09:00:00' })
    expect(wrapper.text()).toContain(t('cms.revision.published'))
  })

  it('omits the publication line without a date, and everything without data', async () => {
    expect((await mount({ updatedAt: '2026-11-30 14:05:00' })).text()).not.toContain(t('cms.revision.published'))
    expect((await mount({})).find('[data-testid="revision-info"]').exists()).toBe(false)
  })
})
