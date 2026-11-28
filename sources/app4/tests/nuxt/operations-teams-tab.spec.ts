// Component test (project `nuxt`): « Équipes » tab of Operations — probable duplicates and teams without entries.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import TeamsTab from '../../components/operations/TeamsTab.vue'

const api = { get: vi.fn(), post: vi.fn() }
const toast = { add: vi.fn() }
mockNuxtImport('useApi', () => () => api)
mockNuxtImport('useToast', () => () => toast)

const team = (numero: number, extra: Record<string, unknown> = {}) => ({
  numero, libelle: 'Lyon KP', codeClub: '6901', club: 'Lyon', competitions: 2, ...extra
})
const group = { name: 'Lyon KP', kind: 'same_club', teams: [team(1), team(2)] }
const unengaged = (numero: number, extra: Record<string, unknown> = {}) => ({
  numero, libelle: `Team ${numero}`, codeClub: null, club: null, placeholder: false, clubCodeInName: false, ...extra
})

// eslint-disable-next-line @typescript-eslint/no-explicit-any
const mountTab = async (): Promise<{ wrapper: any, vm: any }> => {
  const wrapper = await mountSuspended(TeamsTab)
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  return { wrapper, vm: wrapper.vm as any }
}

beforeEach(() => {
  vi.resetAllMocks()
})

describe('TeamsTab — probable duplicates', () => {
  it('searches all kinds without filter, then filters by kind', async () => {
    api.get.mockResolvedValue([group])
    const { vm } = await mountTab()

    await vm.searchDuplicates()
    expect(api.get).toHaveBeenCalledWith('/admin/operations/teams/duplicates', {})
    expect(vm.duplicateGroups).toHaveLength(1)
    expect(vm.duplicatesSearched).toBe(true)

    vm.duplicateKind = 'same_club'
    await vm.searchDuplicates()
    expect(api.get).toHaveBeenLastCalledWith('/admin/operations/teams/duplicates', { kind: 'same_club' })
  })

  it('reports a search failure', async () => {
    api.get.mockRejectedValue(new Error('boom'))
    const { vm } = await mountTab()

    await vm.searchDuplicates()
    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ color: 'error' }))
    expect(vm.duplicatesLoading).toBe(false)
  })

  it('pre-fills the merge form: the chosen team is kept, the other one deleted', async () => {
    const { vm } = await mountTab()

    vm.prepareMerge(team(2), team(1))
    expect(vm.selectedMergeSource.numero).toBe(2)
    expect(vm.selectedMergeTarget.numero).toBe(1)
    expect(vm.mergeSourceSearch).toContain('Lyon KP (2)')
    expect(vm.confirmMergeModal).toBe(true)
  })

  it('drops the merged team and dissolves groups left with a single team', async () => {
    api.get.mockResolvedValue([group])
    api.post.mockResolvedValue({})
    const { vm } = await mountTab()
    await vm.searchDuplicates()

    vm.prepareMerge(team(2), team(1))
    await vm.confirmMerge()
    expect(api.post).toHaveBeenCalledWith('/admin/operations/teams/merge', { sourceId: 2, targetId: 1 })
    expect(vm.duplicateGroups).toEqual([])
    expect(vm.confirmMergeModal).toBe(false)
  })
})

describe('TeamsTab — teams without entries', () => {
  const load = async () => {
    api.get.mockResolvedValue([
      unengaged(1, { placeholder: true }),
      unengaged(2, { clubCodeInName: true }),
      unengaged(3)
    ])
    const mounted = await mountTab()
    await mounted.vm.loadUnengaged()
    await flushPromises()
    return mounted.vm
  }

  it('filters the list and defaults to placeholders', async () => {
    const vm = await load()
    expect(vm.visibleUnengaged.map((x: { numero: number }) => x.numero)).toEqual([1])
    vm.unengagedFilter = 'clubCode'
    expect(vm.visibleUnengaged.map((x: { numero: number }) => x.numero)).toEqual([2])
    vm.unengagedFilter = 'all'
    expect(vm.visibleUnengaged).toHaveLength(3)
  })

  it('selects and unselects every visible team, and resets the selection on filter change', async () => {
    const vm = await load()
    vm.unengagedFilter = 'all'
    await flushPromises()

    vm.toggleAllUnengaged()
    expect(vm.selectedUnengaged).toEqual([1, 2, 3])
    vm.toggleAllUnengaged()
    expect(vm.selectedUnengaged).toEqual([])

    vm.selectedUnengaged = [1]
    vm.unengagedFilter = 'placeholder'
    await flushPromises()
    expect(vm.selectedUnengaged).toEqual([])
  })

  it('deletes the selection and removes it from the list', async () => {
    api.post.mockResolvedValue({ deleted: 2 })
    const vm = await load()
    vm.unengagedFilter = 'all'
    await flushPromises()
    vm.selectedUnengaged = [1, 3]

    await vm.confirmDeleteUnengaged()
    expect(api.post).toHaveBeenCalledWith('/admin/operations/teams/bulk-delete', { teamIds: [1, 3] })
    expect(vm.unengagedTeams.map((x: { numero: number }) => x.numero)).toEqual([2])
    expect(vm.confirmDeleteModal).toBe(false)
  })

  it('keeps the list when the deletion fails', async () => {
    api.post.mockRejectedValue(new Error('boom'))
    const vm = await load()
    vm.selectedUnengaged = [1]

    await vm.confirmDeleteUnengaged()
    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ color: 'error' }))
    expect(vm.unengagedTeams).toHaveLength(3)
  })

  it('reports a loading failure', async () => {
    api.get.mockRejectedValue(new Error('boom'))
    const { vm } = await mountTab()

    await vm.loadUnengaged()
    expect(toast.add).toHaveBeenCalledWith(expect.objectContaining({ color: 'error' }))
    expect(vm.unengagedLoaded).toBe(false)
  })
})
