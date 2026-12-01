// Black card in the roster of a team (FEATURE_CARTON_NOIR.md § 4.2).
import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import TeamRoster from '~/components/team/TeamRoster.vue'
import type { RosterPlayer } from '~/utils/teams'

const player: RosterPlayer = {
  first_name: 'Jeanne', last_name: 'NOIR', number: 7, category: 'SEN', role: null,
  goals: 2, green: 1, yellow: 0, red: 1, red_final: 1,
}

const mountRoster = () => mountSuspended(TeamRoster, { props: { players: [player], caption: 'Composition' } })

describe('TeamRoster', () => {
  it('CN-03: the code D column is the black card, with a black pictogram and an accessible label', async () => {
    const wrapper = await mountRoster()
    const headers = wrapper.findAll('thead th')
    const last = headers[headers.length - 1]!
    expect(last.text()).toBe('Cartons noirs')
    expect(last.find('[data-testid="card-icon"]').classes()).toContain('bg-black')
    expect(wrapper.html()).not.toContain('définitif')
  })

  it('CN-03: the red card column is a plain red card', async () => {
    const wrapper = await mountRoster()
    const headers = wrapper.findAll('thead th')
    const red = headers[headers.length - 2]!
    expect(red.text()).toBe('Cartons rouges')
    expect(red.find('[data-testid="card-icon"]').classes()).toContain('bg-kpi-red-500')
  })

  it('CN-08: the counts still come from the api2 keys red and red_final', async () => {
    const wrapper = await mountRoster()
    const cells = wrapper.findAll('[data-testid="roster-player"] td')
    expect(cells.slice(-4).map(c => c.text())).toEqual(['1', '', '1', '1'])
  })
})
