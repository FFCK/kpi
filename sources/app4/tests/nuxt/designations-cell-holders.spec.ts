// Component test (project `nuxt`): titulaires d'une case du suivi des Désignations (SUI-03, SUI-04).
import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import CellHolders from '../../components/designations/CellHolders.vue'
import type { CoverageCell, CoverageHolder } from '../../utils/designations'
import { t } from './helpers'

const holder = (origin: CoverageHolder['origin'], warnings: string[] = []): CoverageHolder => ({ designationId: 1, matric: 5, name: 'DURAND Anne', club: 'C001', origin, warnings })
const cell = (status: CoverageCell['status'], holders: CoverageHolder[] = []): CoverageCell => ({ requirement: 'required', status, holders })

describe('CellHolders', () => {
  it('shows « not applicable » for a role that does not apply', async () => {
    const wrapper = await mountSuspended(CellHolders, { props: { cell: cell('not_applicable'), kind: 'gameday', canAdd: false } })
    expect(wrapper.text()).toContain(t('designations.not_applicable'))
  })

  it('shows an own holder with a remove button that emits the holder', async () => {
    const own = holder('JOURNEE')
    const wrapper = await mountSuspended(CellHolders, { props: { cell: cell('green', [own]), kind: 'gameday', canAdd: false } })
    expect(wrapper.text()).toContain('DURAND Anne (C001)')
    await wrapper.find('button').trigger('click')
    expect(wrapper.emitted('remove')?.[0]).toEqual([own])
  })

  it('marks an inherited holder with its origin and offers no remove button', async () => {
    const wrapper = await mountSuspended(CellHolders, { props: { cell: cell('green', [holder('COMPETITION')]), kind: 'gameday', canAdd: false } })
    expect(wrapper.text()).toContain(t('designations.origin.COMPETITION'))
    expect(wrapper.find('button').exists()).toBe(false)
  })

  it('hides the remove button when read-only', async () => {
    const wrapper = await mountSuspended(CellHolders, { props: { cell: cell('green', [holder('JOURNEE')]), kind: 'gameday', canAdd: false, readonly: true } })
    expect(wrapper.find('button').exists()).toBe(false)
  })

  it('flags a holder with warnings, with a visible icon and a tooltip, the cell staying green', async () => {
    const wrapper = await mountSuspended(CellHolders, { props: { cell: cell('green', [holder('JOURNEE', ['no_email'])]), kind: 'gameday', canAdd: false } })
    const warning = wrapper.find(`[title="${t('designations.warning.no_email')}"]`)
    expect(warning.exists()).toBe(true)
    expect(warning.classes()).toContain('w-5')
  })

  it('offers to add a holder, with a distinct label for a missing required role', async () => {
    const wrapper = await mountSuspended(CellHolders, { props: { cell: cell('red'), kind: 'gameday', canAdd: true } })
    const add = wrapper.find('button')
    expect(add.attributes('aria-label')).toBe(t('designations.missing_add'))
    await add.trigger('click')
    expect(wrapper.emitted('add')).toHaveLength(1)
    const optional = await mountSuspended(CellHolders, { props: { cell: cell('empty'), kind: 'gameday', canAdd: true } })
    expect(optional.find('button').attributes('aria-label')).toBe(t('designations.add.button'))
  })

  it('shows the order before each holder and proposes the next one when adding', async () => {
    const ranked = (order: number, name: string): CoverageHolder => ({ ...holder('JOURNEE'), designationId: order, name, order })
    const wrapper = await mountSuspended(CellHolders, { props: { cell: cell('green', [ranked(1, 'A Anne'), ranked(2, 'B Bob')]), kind: 'gameday', canAdd: true } })
    expect(wrapper.text()).toMatch(/1\.\s*A Anne[\s\S]*2\.\s*B Bob/)
    await wrapper.findAll('button').at(-1)!.trigger('click')
    expect(wrapper.emitted('add')?.[0]).toEqual([3])
  })

  it('SUI-11: tells how many phases a partial holder covers and offers to extend it', async () => {
    const partial = { ...holder('JOURNEE'), missingIds: [2, 3] }
    const props = { cell: cell('red', [partial]), kind: 'gameday' as const, canAdd: false, phases: 5 }
    const wrapper = await mountSuspended(CellHolders, { props })
    expect(wrapper.text()).toContain(t('designations.partial', { n: 3, total: 5 }))
    await wrapper.find(`button[title="${t('designations.extend.button')}"]`).trigger('click')
    expect(wrapper.emitted('extend')?.[0]).toEqual([partial])
    const readonly = await mountSuspended(CellHolders, { props: { ...props, readonly: true } })
    expect(readonly.text()).toContain(t('designations.partial', { n: 3, total: 5 }))
    expect(readonly.find('button').exists()).toBe(false)
  })
})
