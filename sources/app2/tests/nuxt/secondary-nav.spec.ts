// components/app/SecondaryNav.vue — previous / next arrows of the page carousel, and the selected event.
import { afterEach, describe, expect, it, vi } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { useRouter } from '#imports'
import SecondaryNav from '../../components/app/SecondaryNav.vue'
import { usePreferenceStore } from '../../stores/preferenceStore'
import { resetStores } from './helpers'

const arrows = (wrapper: Awaited<ReturnType<typeof mountSuspended>>) => wrapper.findAll('button')
const goHome = () => useRouter().push('/')
const expectRoute = (path: string) => vi.waitFor(() => expect(useRouter().currentRoute.value.path).toBe(path))
// The pages behind / need a selected event (middleware/event-guard.ts).
const selectEvent = () => { usePreferenceStore().preferences = { lastEvent: { id: 42, libelle: 'Open de Paris', year: 2026 } } }

describe('SecondaryNav', () => {
  afterEach(async () => {
    resetStores()
    await goHome()
  })

  it('the left arrow goes to the previous page of the carousel, wrapping round to the last one', async () => {
    await goHome()
    const wrapper = await mountSuspended(SecondaryNav)
    await arrows(wrapper)[0]!.trigger('click')
    await expectRoute('/about')
  })

  it('the right arrow goes to the next page of the carousel', async () => {
    selectEvent()
    await goHome()
    const wrapper = await mountSuspended(SecondaryNav)
    await arrows(wrapper)[1]!.trigger('click')
    await expectRoute('/games')
  })

  it('hides the arrows it is asked to hide', async () => {
    expect(arrows(await mountSuspended(SecondaryNav, { props: { hideLeft: true, hideRight: true } }))).toHaveLength(0)
    expect(arrows(await mountSuspended(SecondaryNav, { props: { hideLeft: true } }))).toHaveLength(1)
  })

  it('shows the selected event, then the selected group, with their season', async () => {
    const preferences = usePreferenceStore()
    selectEvent()
    expect((await mountSuspended(SecondaryNav, { props: { showEventInfo: true } })).text()).toContain('Open de Paris (2026)')

    preferences.preferences = { lastGroup: { code: 'N1H', libelle: 'Nationale 1 Hommes' }, lastSeason: '2026' }
    expect((await mountSuspended(SecondaryNav, { props: { showEventInfo: true } })).text()).toContain('Nationale 1 Hommes (2026)')

    expect((await mountSuspended(SecondaryNav)).find('a').exists()).toBe(false)
  })
})
