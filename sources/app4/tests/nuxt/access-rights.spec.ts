// FEATURE_ACCESS_RIGHTS_DISPLAY.md § 6: rights mode, badges and rights matrix.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import { useState } from '#imports'
import AdminHeader from '../../components/admin/Header.vue'
import RightsBadge from '../../components/rights/Badge.vue'
import MatrixPage from '../../pages/access-rights/index.vue'
import { useAuthStore } from '../../stores/authStore'
import { PERMISSION_KEYS } from '../../utils/permissions'
import { t } from './helpers'

const navigateTo = vi.hoisted(() => vi.fn())
mockNuxtImport('navigateTo', () => navigateTo)

const STORAGE_KEY = 'kpi_admin_rights_mode'
const global = { stubs: { UTooltip: { template: '<slot />' }, UPopover: { template: '<div><slot /></div>' } } }

const signIn = (profile: number, effectiveProfile: number | null = null) =>
  useAuthStore().$patch({ user: { profile, capabilities: [], name: 'N', firstname: 'F' } as never, effectiveProfile })

const setMode = (on: boolean) => {
  localStorage.setItem(STORAGE_KEY, on ? '1' : '0')
  useState<boolean>('rights-mode').value = on
}

const mountHeader = async () => mountSuspended(AdminHeader, { props: { user: null, mobileMenuOpen: false }, global })

beforeEach(() => {
  useAuthStore().$reset()
  navigateTo.mockReset()
  localStorage.clear()
  setMode(false)
})

describe('rights mode', () => {
  const openUserMenu = async () => {
    const wrapper = await mountHeader()
    await wrapper.find('[data-tour="mandate"] button').trigger('click')
    return wrapper
  }

  it('ADM-RGT-10: the switch is offered to an effective profile 1 only', async () => {
    for (const [main, effective, offered] of [[1, null, true], [1, 2, false], [2, null, false], [3, 1, true]] as const) {
      signIn(main, effective)
      const wrapper = await openUserMenu()
      expect([main, effective, wrapper.find('[data-testid="rights-mode-toggle"]').exists()]).toEqual([main, effective, offered])
      wrapper.unmount()
    }
  })

  it('ADM-RGT-11: shows no badge while it is off', async () => {
    signIn(1)
    const wrapper = await mountHeader()
    expect(wrapper.find('[data-testid="rights-badge"]').exists()).toBe(false)
  })

  it('ADM-RGT-12: badges the menu entries once switched on, and remembers it', async () => {
    signIn(1)
    const wrapper = await openUserMenu()
    await wrapper.find('[data-testid="rights-mode-toggle"]').trigger('click')
    expect(localStorage.getItem(STORAGE_KEY)).toBe('1')
    const badge = wrapper.find('[data-perm="documents.view"]')
    expect(badge.text()).toBe('≤8 −7')
    expect(badge.element.closest('a')).toBeNull()
  })

  it('ADM-RGT-13: a remembered choice has no effect for another account', async () => {
    setMode(true)
    signIn(2)
    const wrapper = await mountHeader()
    expect(wrapper.find('[data-testid="rights-badge"]').exists()).toBe(false)
  })

  it('ADM-RGT-13: a mandate below 1 hides the badges of a remembered choice', async () => {
    setMode(true)
    signIn(1, 2)
    const wrapper = await mountHeader()
    expect(wrapper.find('[data-testid="rights-badge"]').exists()).toBe(false)
  })

  it('ADM-RGT-14: a badge names the right and its profiles, and keeps the click to itself', async () => {
    setMode(true)
    signIn(1)
    const clicked = vi.fn()
    const wrapper = await mountSuspended({
      components: { RightsBadge },
      template: '<div @click="clicked"><RightsBadge perm="rankings.unpublish" /></div>',
      methods: { clicked },
    }, { global })
    const badge = wrapper.find('button')
    expect(badge.attributes('aria-label')).toContain(t('rights.perm.rankings.unpublish'))
    expect(badge.attributes('aria-label')).toContain(t('users.profiles.3'))
    expect(badge.attributes('aria-label')).toContain(t('rights.condition.statusOn'))
    await badge.trigger('click')
    expect(clicked).not.toHaveBeenCalled()
  })
})

describe('rights matrix', () => {
  it.each([[2, null], [1, 2]])('ADM-RGT-20: sends the profile %s (mandate %s) back to the home page, without menu entry', async (main, mandate) => {
    signIn(main, mandate)
    await mountSuspended(MatrixPage, { global })
    expect(navigateTo).toHaveBeenCalledWith('/')
    const header = await mountHeader()
    expect(header.text()).not.toContain(t('menu.access_rights'))
  })

  it('ADM-RGT-21: shows one row per right of the table', async () => {
    signIn(1)
    const wrapper = await mountSuspended(MatrixPage, { global })
    await flushPromises()
    expect(navigateTo).not.toHaveBeenCalled()
    expect(wrapper.findAll('tr[data-perm]')).toHaveLength(PERMISSION_KEYS.length)
  })
})
