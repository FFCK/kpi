// Pages of app2 (home, games, charts): the bar above the content — filters toggle and manual refresh.
// The data composables are replaced by stand-ins: their own behaviour is tested in use-games / use-charts.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import IndexPage from '../../pages/index.vue'
import GamesPage from '../../pages/games.vue'
import ChartsPage from '../../pages/charts.vue'
import { resetStores, t } from './helpers'

const data = vi.hoisted(() => ({ loadGames: vi.fn(), loadCharts: vi.fn(), autoRefresh: vi.fn(), changeFav: vi.fn(), state: fakeState }))

async function fakeState() {
  const { ref } = await import('vue')
  return {
    gamesCount: ref(0),
    filteredGames: ref([]),
    filteredGamesCount: ref(0),
    isGroupMode: ref(false),
    categories: ref(['N1H', 'N1D']),
    game_dates: ref(['2026-06-14']),
    teamsFilteredByCategories: ref(['Acigné', 'Agen']),
    showRefs: ref(true),
    showShotclock: ref(false),
    showFlags: ref(true),
    fav_categories: ref([]),
    fav_teams: ref([]),
    fav_dates: ref(''),
    chartData: ref(null),
    chartIndex: ref(0),
    getFav: vi.fn(),
    changeFav: data.changeFav,
  }
}
vi.mock('~/composables/useGames', async () => {
  const { ref } = await import('vue')
  const state = { ...await data.state(), teamsFilteredByCategories: ref({ teams: ['Acigné', 'Agen'], refs: ['DUPONT Jean'] }) }
  return { useGames: () => ({ ...state, loadGames: data.loadGames }) }
})
vi.mock('~/composables/useCharts', async () => {
  const state = await data.state()
  return { useCharts: () => ({ ...state, loadCharts: data.loadCharts }) }
})
vi.mock('~/composables/useAutoRefresh', () => ({ useAutoRefresh: data.autoRefresh }))

type Wrapper = Awaited<ReturnType<typeof mountSuspended>>
// The bar: [previous page] [filters] … [refresh] [next page]
const filtersButton = (wrapper: Wrapper) => wrapper.findAll('button')[1]!
const refreshButton = (wrapper: Wrapper) => wrapper.findAll('button')[2]!

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['setTimeout'] })
})

afterEach(() => {
  vi.useRealTimers()
  vi.clearAllMocks()
  resetStores()
})

describe.each([
  ['games', GamesPage, data.loadGames],
  ['charts', ChartsPage, data.loadCharts],
])('%s page', (_name, page, load) => {
  it('loads its data on arrival, and refreshes it on its own', async () => {
    await mountSuspended(page)
    expect(load).toHaveBeenCalledWith()
    expect(data.autoRefresh).toHaveBeenCalledOnce()
  })

  it('opens and closes the filters', async () => {
    const wrapper = await mountSuspended(page)
    expect(wrapper.text()).not.toContain(t('Games.Categories'))
    await filtersButton(wrapper).trigger('click')
    expect(wrapper.text()).toContain(t('Games.Categories'))
    expect(wrapper.text()).toContain('Acigné')
    await filtersButton(wrapper).trigger('click')
    expect(wrapper.text()).not.toContain(t('Games.Categories'))
  })

  it('searches the teams of the filters, and clears the search', async () => {
    const wrapper = await mountSuspended(page)
    await filtersButton(wrapper).trigger('click')
    await wrapper.get('input[type="text"]').setValue('ag')
    expect(wrapper.text()).toContain('Agen')
    expect(wrapper.text()).not.toContain('Acigné')

    await wrapper.get('input[type="text"] + button').trigger('click')
    expect((wrapper.get('input[type="text"]').element as HTMLInputElement).value).toBe('')
    expect(wrapper.text()).toContain('Acigné')
  })

  it('forces a reload on refresh, and hides the button for 5 seconds', async () => {
    const wrapper = await mountSuspended(page)
    const buttons = wrapper.findAll('button').length
    await refreshButton(wrapper).trigger('click')
    expect(load).toHaveBeenLastCalledWith(true)
    expect(wrapper.findAll('button')).toHaveLength(buttons - 1)

    vi.advanceTimersByTime(5000)
    await wrapper.vm.$nextTick()
    expect(wrapper.findAll('button')).toHaveLength(buttons)
  })
})

describe('games page', () => {
  it('saves the date filter and the display switches as preferences', async () => {
    const wrapper = await mountSuspended(GamesPage)
    await wrapper.get('select').findAll('option')[1]!.setSelected()
    expect(data.changeFav).toHaveBeenCalledTimes(1)

    await filtersButton(wrapper).trigger('click')
    const switches = wrapper.findAll('input[type="checkbox"]')
    expect(switches).toHaveLength(3)
    for (const toggle of switches) await toggle.setValue(!(toggle.element as HTMLInputElement).checked)
    expect(data.changeFav).toHaveBeenCalledTimes(4)
  })
})

describe('home page', () => {
  it('has no refresh button and invites to follow an event', async () => {
    const wrapper = await mountSuspended(IndexPage, {
      global: { stubs: { EventSelector: { template: '<p>event-selector</p>' }, UpcomingFixtures: true, AppFooter: true } },
    })
    expect(wrapper.find('h1').text()).toBe('KPI Application')
    expect(wrapper.text()).toContain('event-selector')
    expect(wrapper.text()).not.toContain(t('Home.QuickAccess'))
    expect(wrapper.findAll('button')).toHaveLength(2)
  })
})
