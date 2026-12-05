// Ranking tables of the charts page: championship (ChartChptRanking) and cup (ChartCpRanking).
import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { useRuntimeConfig } from '#imports'
import ChartChptRanking from '../../components/ChartChptRanking.vue'
import ChartCpRanking from '../../components/ChartCpRanking.vue'
import { t } from './helpers'

const team = (overrides: Record<string, unknown> = {}) => ({
  t_id: 7,
  t_label: 'Acigné',
  t_clt: 1,
  t_cltlv: 1,
  t_pts: 9,
  t_pld: 3,
  t_won: 3,
  t_logo: 'KIP/logo/ACI-logo.png',
  ...overrides,
})

const logoUrl = (logo: string) => `${useRuntimeConfig().public.backendBaseUrl}/img/${logo}`

describe.each([
  ['ChartChptRanking', ChartChptRanking],
  ['ChartCpRanking', ChartCpRanking],
])('%s', (_name, component) => {
  it('shows the team logo from the backend when flags are on', async () => {
    const wrapper = await mountSuspended(component, { props: { chartRanking: [team()] } })
    expect(wrapper.get('tbody img').attributes('src')).toBe(logoUrl('KIP/logo/ACI-logo.png'))
    expect(wrapper.get('tbody').text()).toContain('Acigné')
  })

  it('hides the logo when flags are off or the team has none', async () => {
    const noFlags = await mountSuspended(component, { props: { chartRanking: [team()], showFlags: false } })
    expect(noFlags.find('tbody img').exists()).toBe(false)
    const noLogo = await mountSuspended(component, { props: { chartRanking: [team({ t_logo: '' })] } })
    expect(noLogo.find('tbody img').exists()).toBe(false)
  })

  it('says there is no data when the ranking is empty', async () => {
    const wrapper = await mountSuspended(component, { props: { chartRanking: [] } })
    expect(wrapper.find('table').exists()).toBe(false)
    expect(wrapper.text()).toContain(t('Charts.NoData'))
  })
})
