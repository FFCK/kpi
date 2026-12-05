// components/GameSheet.vue — match sheet of a game: header, score, team logos, compositions, timeline.
import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { useRuntimeConfig } from '#imports'
import GameSheet from '../../components/GameSheet.vue'
import { t } from './helpers'

type Data = Record<string, unknown>
const stats = { goals: 2, green_cards: 0, yellow_cards: 1, red_cards: 0, exclusions: 0 }
const team = (id: number, label: string, logo: string, players: Data[] = []) => ({ id, label, logo, players })
const matchData = (game: Data = {}, extra: Data = {}) => ({
  game: {
    c_label: 'N1H',
    d_phase: 'Poule A',
    d_place: 'Gravelines',
    g_number: 3,
    g_pitch: '1',
    g_date: '2026-06-14',
    g_time: '10:00:00',
    g_time_end: '00:00:00',
    g_status: 'END',
    g_validation: 'O',
    g_score_a: 5,
    g_score_b: 2,
    g_referee_1: 'DUPONT Jean (FRA) INT-B',
    g_referee_2: 'MARTIN Paul (BEL) NAT',
    ...game,
  },
  team_a: team(1, 'Acigné', 'KIP/logo/ACI-logo.png', [
    { licence: 'A1', number: 4, captain: 'C', firstname: 'Jean', name: 'DUPONT', stats },
    { licence: 'A2', number: 0, captain: 'E', firstname: 'Luc', name: 'DURAND', stats },
  ]),
  team_b: team(2, 'Agen', 'KIP/logo/AGE-logo.png', [
    { licence: 'B1', number: 7, captain: '', firstname: 'Paul', name: 'MARTIN', stats },
  ]),
  ...extra,
})

const mountSheet = (data: Data | null, props: Data = {}) => mountSuspended(GameSheet, { props: { matchData: data, gameId: 11, ...props } })
const img = (logo: string) => `${useRuntimeConfig().public.backendBaseUrl}/img/${logo}`

describe('GameSheet', () => {
  it('shows both team logos from the backend and links each team', async () => {
    const wrapper = await mountSheet(matchData())
    expect(wrapper.findAll('img').map(i => i.attributes('src'))).toEqual([img('KIP/logo/ACI-logo.png'), img('KIP/logo/AGE-logo.png')])
    expect(wrapper.find('a[href="/team/1"]').text()).toBe('Acigné')
    expect(wrapper.find('a[href="/team/2"]').text()).toBe('Agen')
  })

  it('shows no logo for a team without one', async () => {
    const data = matchData()
    data.team_a.logo = ''
    data.team_b.logo = ''
    expect((await mountSheet(data)).find('img').exists()).toBe(false)
  })

  it('shows the score, the final status and the referees without their level', async () => {
    const text = (await mountSheet(matchData())).text().replace(/\s+/g, ' ')
    expect(text).toContain(t('Games.Status.END'))
    expect(text).toContain('DUPONT Jean (FRA) / MARTIN Paul (BEL)')
    expect(text).not.toContain('INT-B')
  })

  it('hides the score of a pending game', async () => {
    const wrapper = await mountSheet(matchData({ g_status: 'ATT' }))
    expect(wrapper.find('.lcd').exists()).toBe(false)
    expect(wrapper.text()).toContain(t('Games.Status.ATT'))
  })

  it('shows the period of a game in progress, and the timeline of its events', async () => {
    const events = [
      { e_id: 1, e_period: 'M1', e_time: '00:02:10', e_team: 'A', e_type: 'B', e_firstname: 'Jean', e_name: 'DUPONT', e_number: 4 },
      { e_id: 2, e_period: 'M1', e_time: '00:05:00', e_team: 'B', e_type: 'J', e_firstname: 'Paul', e_name: 'MARTIN', e_number: 7 },
    ]
    const text = (await mountSheet(matchData({ g_status: 'ON', g_period: 'M2' }, { events }))).text()
    expect(text).toContain(t('Games.Period.M2'))
    expect(text).toContain(t('MatchSheet.Timeline'))
    expect(text).toContain('MARTIN')
  })

  it('says it is loading, or shows the error, while there is no match sheet', async () => {
    expect((await mountSheet(null, { loading: true })).text()).toContain(t('MatchSheet.Loading'))
    expect((await mountSheet(null, { error: 'Boom' })).text()).toContain('Boom')
  })
})
