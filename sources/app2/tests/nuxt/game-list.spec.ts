// components/GameList.vue — games table: event mode (grouped by date) and group mode (competition → place → date).
import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { useRuntimeConfig } from '#imports'
import GameList from '../../components/GameList.vue'
import { t } from './helpers'

type Game = Record<string, unknown>
const game = (overrides: Game = {}): Game => ({
  g_id: 11,
  g_number: 3,
  g_date: '2026-06-14',
  g_time: '10:00',
  g_pitch: '1',
  g_status: 'END',
  g_validation: 'O',
  g_score_a: '5',
  g_score_b: '2',
  c_label: 'N1H',
  d_phase: 'Poule A',
  t_a_id: 1,
  t_b_id: 2,
  t_a_label: 'Acigné',
  t_b_label: 'Agen',
  t_a_logo: 'KIP/logo/ACI-logo.png',
  t_b_logo: 'KIP/logo/AGE-logo.png',
  r_1: 'DUPONT Jean (FRA)',
  r_2: 'MARTIN Paul (FRA)',
  r_1_highlighted: true,
  r_2_highlighted: false,
  s_name: 'DURAND Luc',
  s_highlighted: true,
  ...overrides,
})

const byDate = (games: Game[]) => [{ goupDate: '2026-06-14', groupPlace: 'Plan d\'eau de Gravelines', filtered: games }]
const byCompetition = (games: Game[]) => [{
  competition: { code: 'N1H', label: 'Nationale 1 Hommes' },
  locations: [{ place: 'Gravelines', dates: [{ goupDate: '2026-06-14', filtered: games }] }],
}]

const img = (logo: string) => `${useRuntimeConfig().public.backendBaseUrl}/img/${logo}`
const logos = (wrapper: Awaited<ReturnType<typeof mountSuspended>>) => wrapper.findAll('table img').map(i => i.attributes('src'))

describe('GameList — event mode', () => {
  it('shows both team logos from the backend when flags are on', async () => {
    const wrapper = await mountSuspended(GameList, { props: { games: byDate([game()]) } })
    expect(logos(wrapper)).toEqual([img('KIP/logo/ACI-logo.png'), img('KIP/logo/AGE-logo.png')])
  })

  it('shows no logo when flags are off', async () => {
    const wrapper = await mountSuspended(GameList, { props: { games: byDate([game()]), showFlags: false } })
    expect(logos(wrapper)).toEqual([])
  })

  it('counts the filtered games and links the match sheet', async () => {
    const wrapper = await mountSuspended(GameList, { props: { games: byDate([game()]), filteredGamesCount: 1, gamesCount: 4 } })
    expect(wrapper.get('caption').text()).toBe(`1/4 ${t('Games.games')}`)
    expect(wrapper.find('a[href="/game/11"]').exists()).toBe(true)
    expect(wrapper.text()).toContain('Plan d\'eau de Gravelines')
  })

  it('highlights the selected referee and shotclock operator, not the others', async () => {
    const wrapper = await mountSuspended(GameList, { props: { games: byDate([game()]), showShotclock: true } })
    const highlighted = wrapper.findAll('table .bg-yellow-200').map(span => span.text())
    expect(highlighted).toContain('DUPONT Jean (FRA)')
    expect(highlighted).toContain('DURAND Luc')
    expect(highlighted).not.toContain('MARTIN Paul (FRA)')
  })

  it('labels a game in progress with its period, and does not link a game without status', async () => {
    const wrapper = await mountSuspended(GameList, {
      props: { games: byDate([game({ g_status: 'ON', g_period: 'M2' }), game({ g_id: 12, g_status: '' })]) },
    })
    expect(wrapper.text()).toContain(t('Games.Period.M2'))
    expect(wrapper.find('a[href="/game/12"]').exists()).toBe(false)
  })
})

describe('GameList — group mode', () => {
  it('groups the games by competition and place, with both team logos', async () => {
    const wrapper = await mountSuspended(GameList, { props: { games: byCompetition([game()]), isGroupMode: true } })
    expect(wrapper.text()).toContain('Nationale 1 Hommes')
    expect(wrapper.text()).toContain('Gravelines')
    expect(logos(wrapper)).toEqual([img('KIP/logo/ACI-logo.png'), img('KIP/logo/AGE-logo.png')])
  })

  it('names an unknown place', async () => {
    const games = byCompetition([game({ g_status: 'END', g_validation: 'N' })])
    games[0]!.locations[0]!.place = ''
    const wrapper = await mountSuspended(GameList, { props: { games, isGroupMode: true, showFlags: false } })
    expect(wrapper.text()).toContain(t('Games.UnknownLocation'))
    expect(wrapper.text()).toContain(t('Games.Status.Provisional'))
    expect(logos(wrapper)).toEqual([])
  })
})
