import { describe, expect, it, vi } from 'vitest'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import NavMain from '~/components/nav/NavMain.vue'
import NavGroup from '~/components/nav/NavGroup.vue'
import SiteLanguageSwitcher from '~/components/site/SiteLanguageSwitcher.vue'
import { fakeApi2 } from '../fixtures/api2'

// The menu hides /medals when api2 publishes no medal (MED-MENU): the fixture catalogue has some.
const { api2 } = vi.hoisted(() => ({ api2: vi.fn() }))
mockNuxtImport('useApi2', () => () => api2)
api2.mockImplementation(fakeApi2)

const group = {
  id: 'competitions',
  children: [{ id: 'history', kind: 'legacy' as const, href: 'https://kpi.localhost/kphistorique.php?lang=fr' }],
}

const editorialGroup = {
  id: 'editorial',
  children: [
    { id: 'editorial-0', kind: 'label' as const, label: 'Ressources', level: 1, subLinks: [
      { id: 'editorial-1', kind: 'internal' as const, href: '/regles', to: '/regles', label: 'Règles', level: 2 },
    ] },
    { id: 'editorial-2', kind: 'internal' as const, href: '/a-propos', to: '/a-propos', label: 'À propos', level: 1 },
  ],
}

describe('NavGroup editorial sub-menus', () => {
  it('CNT-04: a label entry opens its sub-entries in place, and is not a link', async () => {
    const wrapper = await mountSuspended(NavGroup, { props: { group: editorialGroup, isActive: () => false } })
    await wrapper.find('button').trigger('click')
    const toggle = wrapper.find('[data-testid="nav-sub-toggle"]')
    expect(toggle.text()).toContain('Ressources')
    expect(toggle.attributes('aria-expanded')).toBe('false')
    expect(wrapper.find('#nav-sub-editorial-0').attributes('style')).toContain('display: none')

    await toggle.trigger('click')
    expect(toggle.attributes('aria-expanded')).toBe('true')
    expect(wrapper.find('#nav-sub-editorial-0').attributes('style') ?? '').not.toContain('display: none')
    expect(wrapper.find('#nav-sub-editorial-0 a').attributes('href')).toBe('/regles')
    expect(wrapper.findAll('a').some(link => link.text() === 'Ressources')).toBe(false)
  })

  it('CNT-04: the sub-menu holding the current page starts open', async () => {
    const wrapper = await mountSuspended(NavGroup, { props: { group: editorialGroup, isActive: link => link.id === 'editorial-1' } })
    await wrapper.find('button').trigger('click')
    expect(wrapper.find('[data-testid="nav-sub-toggle"]').attributes('aria-expanded')).toBe('true')
  })
})

describe('NavGroup', () => {
  it('NAV-07: the button toggles aria-expanded and shows the entries; Escape closes it', async () => {
    const wrapper = await mountSuspended(NavGroup, { props: { group, isActive: () => false } })
    const button = wrapper.find('button')
    expect(button.attributes('aria-expanded')).toBe('false')

    await button.trigger('click')
    expect(button.attributes('aria-expanded')).toBe('true')
    expect(wrapper.find('ul').isVisible()).toBe(true)

    await wrapper.trigger('keydown', { key: 'Escape' })
    expect(button.attributes('aria-expanded')).toBe('false')
  })

  it('marks legacy links for assistive technologies', async () => {
    const wrapper = await mountSuspended(NavGroup, { props: { group, isActive: () => false } })
    expect(wrapper.find('a[data-kind="legacy"] .sr-only').text()).toBe('(site actuel)')
  })
})

describe('NavMain', () => {
  it('NAV-08: the mobile toggle opens and closes the panel', async () => {
    const wrapper = await mountSuspended(NavMain)
    const toggle = wrapper.find('[data-testid="mobile-menu-toggle"]')
    expect(toggle.attributes('aria-expanded')).toBe('false')
    await toggle.trigger('click')
    expect(toggle.attributes('aria-expanded')).toBe('true')
    expect(wrapper.find('[data-testid="main-nav-mobile"]').isVisible()).toBe(true)
    await toggle.trigger('click')
    expect(toggle.attributes('aria-expanded')).toBe('false')
  })

  it('NAV-10: delivered pages (phase 4: all of them) are internal, the current one marked; the others external', async () => {
    const wrapper = await mountSuspended(NavMain, { route: '/' })
    const desktop = wrapper.find('[data-testid="main-nav-desktop"]')
    const internal = desktop.findAll('a[data-kind="internal"]:not([href^="/le-kayak-polo"])')
    expect(internal.map(link => link.attributes('href'))).toEqual(['/', '/news', '/calendar', '/events', '/competitions', '/history', '/medals', '/clubs'])
    expect(internal[0]?.attributes('aria-current')).toBe('page')
    expect(desktop.findAll('a').length).toBeGreaterThan(internal.length)
  })
})

describe('SiteLanguageSwitcher', () => {
  it('NAV-09: links each language to the current page, the current one marked', async () => {
    const wrapper = await mountSuspended(SiteLanguageSwitcher, { route: '/' })
    const links = wrapper.findAll('a')
    expect(links.map(link => link.attributes('href'))).toEqual(['/', '/en'])
    expect(links[0]?.attributes('aria-current')).toBe('true')
  })
})
