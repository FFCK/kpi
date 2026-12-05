import { describe, expect, it, vi } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import DefaultLayout from '~/layouts/default.vue'
import SiteBetaBanner from '~/components/site/SiteBetaBanner.vue'
import SiteFooter from '~/components/site/SiteFooter.vue'
import SiteHeader from '~/components/site/SiteHeader.vue'
import SiteScrollArrows from '~/components/site/SiteScrollArrows.vue'
import SiteColorMode from '~/components/site/SiteColorMode.vue'

describe('default layout (SITE_LAYOUT.md)', () => {
  it('LAY-01: renders skip link, beta banner, header, nav, main#content and footer in order', async () => {
    const wrapper = await mountSuspended(DefaultLayout, { slots: { default: () => 'page' } })
    const landmarks = wrapper.findAll('a[href="#content"], [data-testid="beta-banner"], header, nav[aria-label], main, footer')
      .map(element => element.element.tagName.toLowerCase() + (element.attributes('data-testid') ? '#banner' : ''))
    expect(landmarks.filter(tag => tag !== 'nav')).toEqual(['a', 'div#banner', 'header', 'main', 'footer'])
    expect(wrapper.find('main').attributes('id')).toBe('content')
    expect(wrapper.find('nav[aria-label="Navigation principale"]').exists()).toBe(true)
  })
})

describe('beta banner', () => {
  it('LAY-02: is shown in beta and links to the legacy website', async () => {
    const wrapper = await mountSuspended(SiteBetaBanner)
    expect(wrapper.find('[data-testid="beta-banner"] a').attributes('href')).toBe('https://kpi.localhost')
  })
})

describe('site header', () => {
  it('LAY-03: shows the FFCK logo with an alternative text, linking to the home page', async () => {
    const wrapper = await mountSuspended(SiteHeader)
    const home = wrapper.find('[data-testid="home-link"]')
    expect(home.attributes('href')).toBe('/')
    expect(home.find('img').attributes('alt')).toBeTruthy()
  })

  it('LAY-03: shows a visible administration link to admin2', async () => {
    const wrapper = await mountSuspended(SiteHeader)
    const admin = wrapper.find('[data-testid="admin-link"]')
    expect(admin.attributes('href')).toBe('https://kpi.localhost/admin2/')
    expect(admin.text()).toContain('Administration')
  })

  it('LAY-14: on small screens, a « Réglages » button toggles the panel grouping administration, theme and language', async () => {
    const wrapper = await mountSuspended(SiteHeader)
    const toggle = wrapper.find('[data-testid="header-tools-toggle"]')
    const panel = wrapper.find(`#${toggle.attributes('aria-controls')}`)
    expect(toggle.attributes('aria-label')).toBe('Réglages')
    expect(panel.find('[data-testid="admin-link"]').exists()).toBe(true)
    expect(panel.find('[data-testid="color-mode"]').exists()).toBe(true)
    expect(panel.find('nav[aria-label="Choix de la langue"]').exists()).toBe(true)
    expect(toggle.attributes('aria-expanded')).toBe('false')
    await toggle.trigger('click')
    expect(toggle.attributes('aria-expanded')).toBe('true')
    await panel.trigger('keydown', { key: 'Escape' })
    expect(toggle.attributes('aria-expanded')).toBe('false')
  })
})

describe('site footer', () => {
  it('LAY-04: contains the Facebook, app2, legacy and administration links and the year, and no partner', async () => {
    const wrapper = await mountSuspended(SiteFooter)
    const hrefs = wrapper.findAll('a').map(link => link.attributes('href'))
    expect(hrefs).toEqual(expect.arrayContaining([
      'https://www.facebook.com/ffckkp/',
      'https://app.kpi.localhost',
      'https://kpi.localhost',
      'https://kpi.localhost/admin2/',
    ]))
    expect(hrefs).not.toContain('https://www.facebook.com/KIPsport')
    expect(wrapper.find('img[src="/img/kip-sport.png"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="copyright"]').text()).toContain(String(new Date().getFullYear()))
  })
})

describe('links to app2', () => {
  it('LAY-09: every app2 link of the layout opens in a new tab, announced to assistive technologies', async () => {
    const wrapper = await mountSuspended(DefaultLayout, { slots: { default: () => 'page' } })
    const app2Links = wrapper.findAll('a').filter(link => link.attributes('href')?.startsWith('https://app.kpi.localhost'))
    expect(app2Links.length).toBeGreaterThanOrEqual(3) // desktop menu, mobile menu, footer
    for (const link of app2Links) {
      expect(link.attributes('target')).toBe('_blank')
      expect(link.attributes('rel')).toContain('noopener')
      expect(link.text()).toContain('(nouvel onglet)')
    }
    expect(wrapper.findAll('a').some(link => link.attributes('href')?.includes('AdminChoice'))).toBe(false)
  })
})

describe('scroll arrows', () => {
  it('LAY-11: the layout has the floating arrows; « go to bottom » and « back to top » scroll the page', async () => {
    const layout = await mountSuspended(DefaultLayout, { slots: { default: () => 'page' } })
    expect(layout.find('[data-testid="scroll-arrows"]').exists()).toBe(true)
    Object.defineProperty(document.documentElement, 'scrollHeight', { value: 3000, configurable: true })
    Object.defineProperty(window, 'innerHeight', { value: 800, configurable: true })
    const scrollTo = vi.spyOn(window, 'scrollTo').mockImplementation(() => {})
    Object.defineProperty(window, 'scrollY', { value: 1000, configurable: true })
    const wrapper = await mountSuspended(SiteScrollArrows)
    await wrapper.find('[data-testid="scroll-bottom"]').trigger('click')
    expect(scrollTo).toHaveBeenLastCalledWith(expect.objectContaining({ top: 3000 }))
    await wrapper.find('[data-testid="scroll-top"]').trigger('click')
    expect(scrollTo).toHaveBeenLastCalledWith(expect.objectContaining({ top: 0 }))
    expect(wrapper.find('[data-testid="scroll-top"]').attributes('aria-label')).toBe('Retour en haut')
    scrollTo.mockRestore()
  })
})

describe('theme selector (SITE_LAYOUT.md § 3)', () => {
  it('LAY-13: light / dark / system buttons set and mark the colour mode', async () => {
    const wrapper = await mountSuspended(SiteColorMode)
    const buttons = wrapper.findAll('[data-theme]')
    expect(buttons.map(button => button.attributes('title'))).toEqual(['Clair', 'Sombre', 'Système'])
    await buttons[1]!.trigger('click')
    expect(useColorMode().preference).toBe('dark')
    expect(wrapper.find('[data-theme="dark"]').attributes('aria-pressed')).toBe('true')
    expect(wrapper.find('[data-theme="light"]').attributes('aria-pressed')).toBe('false')
    await wrapper.find('[data-theme="system"]').trigger('click')
    expect(useColorMode().preference).toBe('system')
  })
})
