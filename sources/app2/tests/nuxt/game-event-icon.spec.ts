// Card pictograms of app2 (FEATURE_CARTON_NOIR.md § 3, § 4.1).
import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import GameEventIcon from '../../components/GameEventIcon.vue'
import TeamPlayerStats from '../../components/TeamPlayerStats.vue'
import { t } from './helpers'

const mountIcon = (type: string, size?: string) => mountSuspended(GameEventIcon, { props: { type, ...(size ? { size } : {}) } })

describe('GameEventIcon', () => {
  it('CN-01: a red card (R) is a single plain red card, with no yellow card behind it', async () => {
    const wrapper = await mountIcon('R')
    const cards = wrapper.findAll('[data-card]')
    expect(cards).toHaveLength(1)
    expect(cards[0]!.classes()).toContain('bg-red-500')
    expect(wrapper.html()).not.toContain('bg-yellow-400')
    expect(cards[0]!.attributes('aria-label')).toBe(t('MatchSheet.Card.R'))
  })

  it('CN-01: a D fact is the black card, with no letter', async () => {
    const wrapper = await mountIcon('D')
    const card = wrapper.get('[data-card="D"]')
    expect(card.classes()).toContain('bg-black')
    expect(card.text()).toBe('')
    expect(card.attributes('aria-label')).toBe('Black card')
  })

  it('CN-02: the size follows the table it is used in', async () => {
    expect((await mountIcon('V', 'sm')).get('[data-card]').classes()).toContain('w-3')
    expect((await mountIcon('V', 'lg')).get('[data-card]').classes()).toContain('w-6')
  })
})

describe('TeamPlayerStats', () => {
  it('CN-02: the card column headers are green, yellow, plain red and black', async () => {
    const wrapper = await mountSuspended(TeamPlayerStats, { props: { players: [] } })
    expect(wrapper.findAll('thead [data-card]').map(card => card.attributes('data-card'))).toEqual(['V', 'J', 'R', 'D'])
    expect(wrapper.find('thead').text()).not.toContain('E')
  })
})
