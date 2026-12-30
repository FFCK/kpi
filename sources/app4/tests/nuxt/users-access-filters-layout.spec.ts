// Component tests (project `nuxt`): filtres d'accès de la fiche utilisateur et du formulaire de mandat —
// Saisons, Clubs, Journées à gauche ; Compétitions (avec le filtre « sélectionnées ») à droite.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import UserEditModal from '../../components/admin/UserEditModal.vue'
import UserMandateForm from '../../components/admin/UserMandateForm.vue'
import { bodyButton, track } from './modal-helpers'
import { t } from './helpers'
import { allowsProfile, type PermissionKey } from '../../utils/permissions'

const api = { get: vi.fn(), post: vi.fn(), put: vi.fn(), del: vi.fn() }
const authStore = {
  profile: 1,
  editor: false,
  can: (key: PermissionKey): boolean => (key === 'users.editorCapability' ? authStore.editor : allowsProfile(key, authStore.profile)),
}
mockNuxtImport('useApi', () => () => api)
mockNuxtImport('useAuthStore', () => () => authStore)
mockNuxtImport('useToast', () => () => ({ add: vi.fn() }))

const seasons = [{ code: '2026', active: true }, { code: '2025', active: false }]
const profileOptions = [{ value: 1, label: '1 - Admin' }, { value: 3, label: '3 - Resp. compétition' }, { value: 7, label: '7 - Resp. club/équipe' }]
const groups = { groups: [{ section: 1, sectionLabel: 'Nationales', competitions: [{ code: 'N1H', libelle: 'National 1 Hommes' }, { code: 'N1D', libelle: 'National 1 Dames' }] }] }

beforeEach(() => {
  vi.resetAllMocks()
  api.get.mockImplementation(async (url: string) => (url.includes('filters/competitions') ? groups : []))
})

describe('UserMandateForm', () => {
  it('puts the competitions with their « selected » filter in the right column, after seasons, clubs and gamedays', async () => {
    const wrapper = await mountSuspended(UserMandateForm, { props: { seasons, events: [], profileOptions, adminNiveau: 1 } })
    await wrapper.find('button').trigger('click')
    await flushPromises()
    const text = wrapper.text()
    const at = (key: string) => text.indexOf(t(key))
    expect(at('users.modal.filter_seasons')).toBeLessThan(at('users.modal.filter_clubs'))
    expect(at('users.modal.filter_clubs')).toBeLessThan(at('users.modal.filter_gamedays'))
    expect(at('users.modal.filter_gamedays')).toBeLessThan(text.indexOf(t('users.modal.filter_competitions') + ' '))
    expect(wrapper.find('[data-testid="competitions-selected-only"]').exists()).toBe(true)
  })
})

describe('UserEditModal (création)', () => {
  const open = async () => {
    const wrapper = track(await mountSuspended(UserEditModal, { props: { open: false, user: null, seasons } }))
    await wrapper.setProps({ open: true })
    await flushPromises()
    return wrapper
  }

  it('shows the forced password next to the profile, and the « selected competitions » filter', async () => {
    await open()
    expect(document.body.textContent).toContain(t('users.modal.forced_password'))
    expect(document.body.querySelector('[data-testid="competitions-selected-only"]')).not.toBeNull()
    expect(bodyButton(t('users.modal.save'))).toBeDefined()
  })

  it('unchecks « all competitions » when a competition gets checked', async () => {
    const wrapper = await open()
    wrapper.findComponent({ name: 'AdminCompetitionChecklist' }).vm.$emit('update:modelValue', ['N1H'])
    await flushPromises()
    expect(document.body.textContent).toContain(`${t('users.modal.filter_competitions_selected')} (1)`)
  })

  it('shows the public-site editor capability under the profile, and follows a profile change', async () => {
    authStore.editor = true
    const wrapper = await open()
    expect(document.body.querySelector('[data-testid="editor-capability"]')).not.toBeNull()
    const select = document.body.querySelector<HTMLSelectElement>('select')!
    select.value = '3'
    select.dispatchEvent(new Event('change'))
    await flushPromises()
    expect(select.value).toBe('3')
    wrapper.unmount()
    authStore.editor = false
  })
})
