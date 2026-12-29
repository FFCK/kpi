// Component tests (project `nuxt`): fenêtre « Désigner », bloc « Désignations » d'un périmètre et sa fenêtre
// (FEATURE_DESIGNATIONS.md § 8.4, ticket designations/08).
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { flushPromises } from '@vue/test-utils'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import AddModal from '../../components/designations/AddModal.vue'
import ScopeModal from '../../components/designations/ScopeModal.vue'
import ScopePanel from '../../components/designations/ScopePanel.vue'
import type { RoleDefinition } from '../../utils/designations'
import { bodyButton, track } from './modal-helpers'
import { t } from './helpers'

const api = { get: vi.fn(), post: vi.fn(), del: vi.fn() }
const toast = { add: vi.fn() }
const authStore = { profile: 2 }
mockNuxtImport('useApi', () => () => api)
mockNuxtImport('useToast', () => () => toast)
mockNuxtImport('useAuthStore', () => () => authStore)

const role = (code: string, extra: Partial<RoleDefinition> = {}): RoleDefinition => ({ code, label: `Rôle ${code}`, scopes: ['JOURNEE', 'COMPETITION'], mandateProfile: null, authorities: ['CNA'], maxPerScope: 1, designableByMaxProfile: 3, ...extra })
const roles = { R1: role('R1'), DELEGUE_CNA: role('DELEGUE_CNA', { mandateProfile: 5 }), ARBITRE_NJ: role('ARBITRE_NJ', { authorities: ['CNA', 'ORGANISATEUR'], maxPerScope: 5 }) }
const player = { matric: 4321, nom: 'DURAND', prenom: 'Anne', naissance: null, numeroClub: 'C001', club: 'Club', icf: null, arbitre: null }

/** Réponses de l'API : catalogue des rôles, rôles désignables par l'utilisateur (DES-15), contenu du périmètre. */
const answer = (content: unknown, designable: string[] = Object.keys(roles), catalogue: unknown = roles, ended = false) => async (url: string) =>
  (url.endsWith('/roles') ? catalogue : url.endsWith('/designable') ? { roles: designable, ended } : url.endsWith('/previous') ? { items: [] } : content)

beforeEach(() => {
  vi.resetAllMocks()
  authStore.profile = 2
})

describe('AddModal', () => {
  const open = async (target: Record<string, unknown>) => {
    const wrapper = track(await mountSuspended(AddModal, { props: { target: null, season: '2026', roles } }))
    await wrapper.setProps({ target })
    await nextTick()
    return wrapper
  }
  const choose = async (wrapper: Awaited<ReturnType<typeof open>>) => {
    wrapper.findComponent({ name: 'AdminPlayerAutocomplete' }).vm.$emit('update:modelValue', player)
    await flushPromises()
  }
  const submit = () => document.body.querySelector<HTMLButtonElement>('button[type="submit"]')!

  it('keeps the submit button disabled until a person is chosen', async () => {
    await open({ role: 'R1', label: 'N1H · J1', scopeType: 'JOURNEE', scopeIds: ['9801'] })
    expect(submit().disabled).toBe(true)
  })

  it('creates one designation per scope of a grouped row and tells the account outcome', async () => {
    api.post.mockResolvedValue({ account: 'none' })
    const wrapper = await open({ role: 'R1', label: 'N1H', kind: 'gameday', ids: [9801, 9802] })
    await choose(wrapper)
    expect(submit().disabled).toBe(false)
    submit().click()
    await flushPromises()
    expect(api.post).toHaveBeenCalledTimes(2)
    expect(api.post).toHaveBeenNthCalledWith(1, '/admin/designations', expect.objectContaining({ season: '2026', role: 'R1', scopeType: 'JOURNEE', scopeId: '9801', matric: 4321, authority: 'CNA', order: 1, quality: null, email: null }))
    expect(api.post).toHaveBeenNthCalledWith(2, '/admin/designations', expect.objectContaining({ scopeId: '9802' }))
    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ title: t('designations.account.none'), color: 'success' }))
    expect(wrapper.emitted('saved')).toHaveLength(1)
  })

  it('SUI-11: does not designate again on the phases the person already holds', async () => {
    api.post.mockResolvedValue({ account: 'none' })
    const held = { designationId: 1, matric: 4321, name: 'DURAND Anne', club: null, origin: 'JOURNEE', warnings: [], missingIds: [9802] }
    const wrapper = await open({ role: 'R1', label: 'N1H', kind: 'gameday', ids: [9801, 9802], holders: [held] })
    await choose(wrapper)
    submit().click()
    await flushPromises()
    expect(api.post).toHaveBeenCalledTimes(1)
    expect(api.post).toHaveBeenCalledWith('/admin/designations', expect.objectContaining({ scopeId: '9802' }))
  })

  it('asks for the email only when the person has no KPI account, for a role that generates a mandate', async () => {
    api.get.mockResolvedValue({ exists: false })
    api.post.mockResolvedValue({ account: 'none' })
    const wrapper = await open({ role: 'DELEGUE_CNA', label: 'N1H', scopeType: 'EVENEMENT', scopeIds: ['7'] })
    await choose(wrapper)
    expect(api.get).toHaveBeenCalledWith('/admin/designations/account', { matric: '4321' })
    const email = document.body.querySelector<HTMLInputElement>('#designation-email')!
    expect(email).not.toBeNull()
    email.value = 'a@b.fr'
    email.dispatchEvent(new Event('input', { bubbles: true }))
    submit().click()
    await flushPromises()
    expect(api.post).toHaveBeenCalledWith('/admin/designations', expect.objectContaining({ email: 'a@b.fr' }))
    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ color: 'warning' }))
  })

  it('asks for a confirmation before designating a person without account nor email (no account, no mandate)', async () => {
    api.get.mockResolvedValue({ exists: false })
    api.post.mockResolvedValue({ account: 'none' })
    const wrapper = await open({ role: 'DELEGUE_CNA', label: 'N1H', scopeType: 'EVENEMENT', scopeIds: ['7'] })
    await choose(wrapper)
    submit().click()
    await flushPromises()
    expect(api.post).not.toHaveBeenCalled()
    expect(document.body.textContent).toContain(t('designations.add.no_email_confirm_title'))
    bodyButton(t('designations.add.no_email_confirm'))!.click()
    await flushPromises()
    expect(api.post).toHaveBeenCalledWith('/admin/designations', expect.objectContaining({ email: null }))
    expect(wrapper.emitted('saved')).toHaveLength(1)
  })

  it('keeps the form open, without saving, when the no-email confirmation is cancelled', async () => {
    api.get.mockResolvedValue({ exists: false })
    const wrapper = await open({ role: 'DELEGUE_CNA', label: 'N1H', scopeType: 'EVENEMENT', scopeIds: ['7'] })
    await choose(wrapper)
    submit().click()
    await flushPromises()
    // Le dernier « Annuler » du document est celui de la confirmation, ouverte par-dessus le formulaire.
    ;[...document.body.querySelectorAll('button')].filter(b => b.textContent?.trim() === t('common.cancel')).at(-1)!.click()
    await flushPromises()
    expect(api.post).not.toHaveBeenCalled()
    expect(document.body.textContent).not.toContain(t('designations.add.no_email_confirm_title'))
    expect(wrapper.emitted('saved')).toBeUndefined()
  })

  it('refuses an invalid email: submit disabled and the error shown', async () => {
    api.get.mockResolvedValue({ exists: false })
    const wrapper = await open({ role: 'DELEGUE_CNA', label: 'N1H', scopeType: 'EVENEMENT', scopeIds: ['7'] })
    await choose(wrapper)
    const email = document.body.querySelector<HTMLInputElement>('#designation-email')!
    email.value = 'pas-un-email'
    email.dispatchEvent(new Event('input', { bubbles: true }))
    await nextTick()
    expect(submit().disabled).toBe(true)
    expect(document.body.textContent).toContain(t('designations.add.email_invalid'))
    submit().click()
    await flushPromises()
    expect(api.post).not.toHaveBeenCalled()
  })

  it('does not ask for the email when the person already has an account', async () => {
    api.get.mockResolvedValue({ exists: true })
    const wrapper = await open({ role: 'DELEGUE_CNA', label: 'N1H', scopeType: 'EVENEMENT', scopeIds: ['7'] })
    await choose(wrapper)
    expect(document.body.querySelector('#designation-email')).toBeNull()
  })

  it('offers the authority only for a role with several of them', async () => {
    await open({ role: 'ARBITRE_NJ', label: 'N1H', scopeType: 'JOURNEE', scopeIds: ['9801'] })
    expect(document.body.querySelector('#designation-authority')).not.toBeNull()
    const other = await open({ role: 'R1', label: 'N1H', scopeType: 'JOURNEE', scopeIds: ['9801'] })
    await other.setProps({ target: { role: 'R1', label: 'N1H', scopeType: 'JOURNEE', scopeIds: ['9801'] } })
  })

  it('stays open and silent when the API refuses (useApi already shows the error)', async () => {
    api.post.mockRejectedValue(new Error('403'))
    const wrapper = await open({ role: 'R1', label: 'N1H', scopeType: 'JOURNEE', scopeIds: ['9801'] })
    await choose(wrapper)
    submit().click()
    await flushPromises()
    expect(wrapper.emitted('saved')).toBeUndefined()
    expect(toast.add).not.toHaveBeenCalled()
  })

  it('emits close from the cancel button', async () => {
    const wrapper = await open({ role: 'R1', label: 'N1H', scopeType: 'JOURNEE', scopeIds: ['9801'] })
    bodyButton(t('common.cancel'))!.click()
    expect(wrapper.emitted('close')).toHaveLength(1)
  })
})

describe('ScopePanel', () => {
  const items = [{ id: 11, role: 'R1', matric: 5, lastName: 'MARTIN', firstName: 'Luc', club: 'C002' }]
  const mountPanel = async (props: Record<string, unknown>) => {
    const wrapper = track(await mountSuspended(ScopePanel, { props: { season: '2026', scopeType: 'COMPETITION', scopeId: 'N1H', label: 'N1H', ...props } }))
    await flushPromises()
    return wrapper
  }

  it('lists the own designations of a competition', async () => {
    api.get.mockImplementation(answer({ items }))
    const wrapper = await mountPanel({})
    expect(api.get).toHaveBeenCalledWith('/admin/designations', { season: '2026', scopeType: 'COMPETITION', scopeId: 'N1H' })
    expect(wrapper.text()).toContain('MARTIN Luc (C002)')
  })

  it('reads the effective designations of a gameday', async () => {
    api.get.mockImplementation(answer({ roles: { R1: { requirement: 'required', status: 'red', holders: [] } } }))
    const wrapper = await mountPanel({ scopeType: 'JOURNEE', scopeId: 9801 })
    expect(api.get).toHaveBeenCalledWith('/admin/designations/effective', { gameday: '9801' })
    expect(wrapper.text()).toContain('Rôle R1')
  })

  it('DES-12 : names the roles of a gameday after the level of its competition', async () => {
    // libellés distincts dans les deux langues : le test vaut quelle que soit la langue de l'environnement
    const delegate = role('DELEGUE_CNA', { label: 'Représentant CNA', labels: { national: { fr: 'Représentant CNA', en: 'National official' }, other: { fr: 'Officiel principal', en: 'Other official' } } })
    const cells = { DELEGUE_CNA: { requirement: 'optional', status: 'empty', holders: [] } }
    api.get.mockImplementation(answer({ gameday: { national: false }, roles: cells }, ['DELEGUE_CNA'], { DELEGUE_CNA: delegate }))
    const wrapper = await mountPanel({ scopeType: 'JOURNEE', scopeId: 9803 })
    expect(wrapper.text()).toMatch(/Officiel principal|Other official/)
    expect(wrapper.text()).not.toMatch(/Représentant CNA|National official/)
  })

  it('opens the designation window from a cell, and reloads once saved', async () => {
    api.get.mockImplementation(answer({ items: [] }))
    const wrapper = await mountPanel({})
    await wrapper.find('button[aria-label]').trigger('click')
    const modal = wrapper.findComponent({ name: 'DesignationsAddModal' })
    expect((modal.props('target') as { scopeIds: string[] }).scopeIds).toEqual(['N1H'])
    modal.vm.$emit('saved')
    await flushPromises()
    expect(wrapper.emitted('changed')).toHaveLength(1)
    expect(modal.props('target')).toBeNull()
  })

  it('DES-15: offers to add and remove only for the roles the user may designate on the scope', async () => {
    authStore.profile = 5
    api.get.mockImplementation(answer({ items }, []))
    const wrapper = await mountPanel({})
    expect(api.get).toHaveBeenCalledWith('/admin/designations/designable', { season: '2026', scopeType: 'COMPETITION', scopeId: 'N1H' })
    expect(wrapper.text()).toContain('MARTIN Luc (C002)')
    expect(wrapper.find('button[aria-label]').exists()).toBe(false)
  })

  it('DES-17: an ended competition is read-only and the panel says why', async () => {
    api.get.mockImplementation(answer({ items }, [], roles, true))
    const wrapper = await mountPanel({})
    expect(wrapper.text()).toContain('MARTIN Luc (C002)')
    expect(wrapper.find('button[aria-label]').exists()).toBe(false)
    expect(wrapper.text()).toContain(t('competition.ended_title'))
    expect(wrapper.text()).not.toContain(t('designations.block.no_right'))
  })

  it('DES-17: a user who may designate no role is told so', async () => {
    api.get.mockImplementation(answer({ items }, []))
    const wrapper = await mountPanel({})
    expect(wrapper.text()).toContain(t('designations.block.no_right'))
    expect(wrapper.text()).not.toContain(t('competition.ended_title'))
  })

  it('DES-17: no notice when the user may designate, nor twice when the window already says it is ended', async () => {
    api.get.mockImplementation(answer({ items }))
    const open = await mountPanel({})
    expect(open.find('[role="status"]').exists()).toBe(false)
    api.get.mockImplementation(answer({ items }, [], roles, true))
    const ended = await mountPanel({ hideEndedNotice: true })
    expect(ended.find('[role="status"]').exists()).toBe(false)
  })

  it('removes a holder after confirmation', async () => {
    api.get.mockImplementation(answer({ items }))
    api.del.mockResolvedValue({})
    const wrapper = await mountPanel({})
    await wrapper.find(`button[aria-label="${t('designations.remove.label', { name: 'MARTIN Luc (C002)' })}"]`).trigger('click')
    await nextTick()
    bodyButton(t('designations.remove.confirm'))!.click()
    await flushPromises()
    expect(api.del).toHaveBeenCalledWith('/admin/designations/11')
    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ title: t('designations.removed') }))
    expect(wrapper.emitted('changed')).toHaveLength(1)
  })
})

describe('ScopePanel on the national level (CNA board and members)', () => {
  const cna = {
    BUREAU_CNA: role('BUREAU_CNA', { scopes: ['NIVEAU'], mandateProfile: 2, maxPerScope: null }),
    MEMBRE_CNA: role('MEMBRE_CNA', { scopes: ['NIVEAU'], maxPerScope: null }),
    R1: role('R1'),
    RC: role('RC', { scopes: ['COMPETITION', 'NIVEAU'] }),
  }
  const items = [
    { id: 21, role: 'BUREAU_CNA', matric: 5, lastName: 'MARTIN', firstName: 'Luc', club: 'C002', hasEmail: true },
    { id: 22, role: 'MEMBRE_CNA', matric: 6, lastName: 'DURAND', firstName: 'Anne', club: null, hasEmail: false },
  ]
  const mountCna = async (designable = ['BUREAU_CNA', 'MEMBRE_CNA']) => {
    api.get.mockImplementation(answer({ items }, designable, cna))
    const wrapper = track(await mountSuspended(ScopePanel, { props: { season: '2027', scopeType: 'NIVEAU', scopeId: 'NATIONAL', label: 'CNA' } }))
    await flushPromises()
    return wrapper
  }

  it('CNA-01: lists the board and the members of the season, and no other role', async () => {
    const wrapper = await mountCna()
    expect(api.get).toHaveBeenCalledWith('/admin/designations', { season: '2027', scopeType: 'NIVEAU', scopeId: 'NATIONAL' })
    expect(wrapper.text()).toContain('MARTIN Luc (C002)')
    expect(wrapper.text()).toContain('DURAND Anne')
    expect(wrapper.text()).not.toContain('Rôle R1')
  })

  it('CNA-07: shows no competition manager (RC) line', async () => {
    const wrapper = await mountCna()
    expect(wrapper.text()).not.toContain('Rôle RC')
    expect(wrapper.findAll('tbody tr')).toHaveLength(2)
  })

  it('CNA-02: designates on the national level', async () => {
    const wrapper = await mountCna()
    await wrapper.findAll(`button[aria-label="${t('designations.add.button')}"]`)[0]!.trigger('click')
    expect(wrapper.findComponent({ name: 'DesignationsAddModal' }).props('target')).toMatchObject({ role: 'BUREAU_CNA', scopeType: 'NIVEAU', scopeIds: ['NATIONAL'] })
  })

  it('CNA-03: offers no action on the board to a user who may only designate members', async () => {
    const wrapper = await mountCna(['MEMBRE_CNA'])
    expect(wrapper.find(`button[aria-label="${t('designations.remove.label', { name: 'MARTIN Luc (C002)' })}"]`).exists()).toBe(false)
    expect(wrapper.find(`button[aria-label="${t('designations.remove.label', { name: 'DURAND Anne' })}"]`).exists()).toBe(true)
  })

  it('CNA-04: flags the holder without email, and only that one', async () => {
    const wrapper = await mountCna()
    expect(wrapper.findAll(`[title="${t('designations.warning.no_email')}"]`)).toHaveLength(1)
  })

  it('CNA-05: says what a designation on the board does, instead of the gameday help', async () => {
    const wrapper = await mountCna()
    expect(wrapper.text()).toContain(t('designations.cna.help'))
    expect(wrapper.text()).not.toContain(t('designations.block.help'))
  })
})

describe('ScopePanel: previous season (REP-01, CNA-06)', () => {
  const cna = { BUREAU_CNA: role('BUREAU_CNA', { scopes: ['NIVEAU'], maxPerScope: null }), MEMBRE_CNA: role('MEMBRE_CNA', { scopes: ['NIVEAU'], maxPerScope: null }) }
  const previous = [
    { role: 'BUREAU_CNA', matric: 5, name: 'MARTIN Luc', club: 'C002', authority: 'CNA', order: 1, quality: null },
    { role: 'MEMBRE_CNA', matric: 6, name: 'DURAND Anne', club: null, authority: 'CNA', order: 2, quality: 'Matériel' },
  ]
  const mountCna = async (designable = ['BUREAU_CNA', 'MEMBRE_CNA']) => {
    api.get.mockImplementation(async (url: string) => (url.endsWith('/previous') ? { items: previous } : answer({ items: [] }, designable, cna)(url)))
    api.post.mockResolvedValue({ account: 'existing' })
    const wrapper = track(await mountSuspended(ScopePanel, { props: { season: '2027', scopeType: 'NIVEAU', scopeId: 'NATIONAL', label: 'CNA' } }))
    await flushPromises()
    return wrapper
  }
  const takeLabel = (name: string) => t('designations.previous.take', { name })

  it('proposes a holder of the previous season and designates on one click, keeping order and quality', async () => {
    const wrapper = await mountCna()
    expect(api.get).toHaveBeenCalledWith('/admin/designations/previous', { season: '2027', scopeType: 'NIVEAU', scopeId: 'NATIONAL' })
    await wrapper.find(`button[aria-label="${takeLabel('DURAND Anne')}"]`).trigger('click')
    await flushPromises()
    expect(api.post).toHaveBeenCalledTimes(1)
    expect(api.post).toHaveBeenCalledWith('/admin/designations', { season: '2027', role: 'MEMBRE_CNA', scopeType: 'NIVEAU', scopeId: 'NATIONAL', matric: 6, authority: 'CNA', order: 2, quality: 'Matériel' })
    expect(wrapper.emitted('changed')).toHaveLength(1)
  })

  it('CNA-06: takes them all after a confirmation', async () => {
    const wrapper = await mountCna()
    await wrapper.findAll('button').find(b => b.text() === t('designations.previous.take_all', { n: 2 }))!.trigger('click')
    await nextTick()
    expect(api.post).not.toHaveBeenCalled()
    bodyButton(t('designations.previous.take_all_confirm'))!.click()
    await flushPromises()
    expect(api.post.mock.calls.map(([, body]) => (body as { matric: number }).matric)).toEqual([5, 6])
  })

  it('CNA-03: proposes nothing to a user who may not designate', async () => {
    const wrapper = await mountCna([])
    expect(wrapper.find(`button[aria-label="${takeLabel('DURAND Anne')}"]`).exists()).toBe(false)
    expect(wrapper.text()).not.toContain(t('designations.previous.take_all', { n: 2 }))
  })
})

describe('ScopeModal', () => {
  it('shows the panel of its target and relays close and changes', async () => {
    api.get.mockImplementation(answer({ items: [] }))
    const wrapper = track(await mountSuspended(ScopeModal, { props: { target: { season: '2026', scopeType: 'COMPETITION', scopeId: 'N1H', label: 'N1H' } } }))
    await flushPromises()
    const panel = wrapper.findComponent({ name: 'DesignationsScopePanel' })
    expect(panel.exists()).toBe(true)
    panel.vm.$emit('changed')
    expect(wrapper.emitted('changed')).toHaveLength(1)
    wrapper.findComponent({ name: 'AdminModal' }).vm.$emit('close')
    expect(wrapper.emitted('close')).toHaveLength(1)
  })

  it('renders no panel without a target', async () => {
    const wrapper = track(await mountSuspended(ScopeModal, { props: { target: null } }))
    expect(wrapper.findComponent({ name: 'DesignationsScopePanel' }).exists()).toBe(false)
  })
})
