// Component tests (project `nuxt`): filtres club et journée de la page Utilisateurs (PAGE_UTILISATEURS.md § 2.1.1).
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import UsersPage from '../../pages/users/index.vue'
import { t } from './helpers'

const api = { get: vi.fn(), post: vi.fn(), del: vi.fn(), getBlob: vi.fn() }
const authStore = { profile: 1, can: () => true, hasProfile: () => true, token: null, activeMandate: null }
mockNuxtImport('useApi', () => () => api)
mockNuxtImport('useAuthStore', () => () => authStore)
mockNuxtImport('useToast', () => () => ({ add: vi.fn() }))

const emptyPage = { items: [], total: 0, totalPages: 0, seasons: [] }

beforeEach(() => {
  vi.useFakeTimers({ shouldAdvanceTime: true })
  vi.resetAllMocks()
  api.get.mockResolvedValue(emptyPage)
})
afterEach(() => vi.useRealTimers())

const lastParams = (url: string) => api.get.mock.calls.filter(call => call[0] === url).at(-1)?.[1]

async function mountPage() {
  const wrapper = await mountSuspended(UsersPage)
  await flushPromises()
  return wrapper
}

async function typeIn(wrapper: Awaited<ReturnType<typeof mountPage>>, testId: string, value: string) {
  await wrapper.find(`[data-testid="${testId}"]`).setValue(value)
  await vi.advanceTimersByTimeAsync(400)
  await flushPromises()
}

describe('Users page: club and gameday filters', () => {
  it('sends both filters to the users list', async () => {
    const wrapper = await mountPage()
    await typeIn(wrapper, 'users-filter-club', ' 7603 ')
    await typeIn(wrapper, 'users-filter-gameday', '5775')
    expect(lastParams('/admin/users')).toMatchObject({ club: '7603', gameday: '5775' })
  })

  it('keeps them in the mandates view', async () => {
    const wrapper = await mountPage()
    await typeIn(wrapper, 'users-filter-club', '7603')
    const toggle = wrapper.findAll('button').find(b => b.text() === t('users.view_mode_mandates'))!
    await toggle.trigger('click')
    await flushPromises()
    expect(lastParams('/admin/users/mandate-scopes')).toMatchObject({ club: '7603' })
  })
})
