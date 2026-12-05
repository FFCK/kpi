// PAGE_CMS.md § 5 (ADM-CMS-20) — a partner of the home block shows the thumbnail of its logo.
import { describe, expect, it } from 'vitest'
import { reactive } from 'vue'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import PartnerRow from '../../components/cms/PartnerRow.vue'
import type { CmsPartner } from '../../types/cms'
import { t } from './helpers'

const partner = (overrides: Partial<CmsPartner> = {}): CmsPartner => ({
  name: 'Kamin', url: 'https://www.youtube.com/@Kamin', media_id: 12, logo: '/img/content/2026/12/kamin-480.webp', ...overrides,
})
const row = (model: CmsPartner) => mountSuspended(PartnerRow, { props: { modelValue: reactive(model), errors: {}, prefix: 'blocks.3.partners.0' } })

describe('CmsPartnerRow', () => {
  it('ADM-CMS-20: shows the thumbnail of the partner logo, named after the partner', async () => {
    const wrapper = await row(partner())
    const logo = wrapper.find('[data-testid="partner-logo"]')
    expect(logo.attributes('src')).toBe('/img/content/2026/12/kamin-480.webp')
    expect(logo.attributes('alt')).toBe(t('cms.home.logo_of', { name: 'Kamin' }))
    expect(wrapper.text()).toContain(t('cms.home.logo_change'))
  })

  it('ADM-CMS-20: a partner without logo shows no thumbnail and offers to pick one', async () => {
    const wrapper = await row(partner({ media_id: null, logo: null }))
    expect(wrapper.find('[data-testid="partner-logo"]').exists()).toBe(false)
    expect(wrapper.text()).toContain(t('cms.home.logo_pick'))
  })

  it('asks for the media picker and removes the partner', async () => {
    const wrapper = await row(partner())
    await wrapper.find('[data-testid="partner-pick-logo"]').trigger('click')
    await wrapper.find(`button[aria-label="${t('common.delete')}"]`).trigger('click')
    expect(wrapper.emitted('pick')).toHaveLength(1)
    expect(wrapper.emitted('remove')).toHaveLength(1)
  })
})
