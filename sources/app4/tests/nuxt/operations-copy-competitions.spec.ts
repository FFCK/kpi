// Component test (project `nuxt`): copie de compétitions entre saisons (PAGE_OPERATIONS.md CPY-1 et CPY-2).
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import CodesTab from '../../components/operations/CodesTab.vue'
import { t } from './helpers'

const { get, post, addToast } = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), addToast: vi.fn() }))

mockNuxtImport('useApi', () => () => ({ get, post }))
mockNuxtImport('useToast', () => () => ({ add: addToast }))

const competitions = [
  { code: 'N1H', libelle: 'N1 Hommes', typeClassement: 'CHPT', statut: 'END', section: 2 },
  { code: 'N1F', libelle: 'N1 Dames', typeClassement: 'CHPT', statut: 'END', section: 2 },
]

const result = (details: { code: string, status: string }[]) => ({
  copied: details.filter(d => d.status === 'copied').length, journeesCopied: 8, matchesCopied: 36, details,
})

/** Opens the tab, chooses 2026 → 2027, checks every competition and clicks the copy button. */
const askForCopy = async () => {
  const wrapper = await mountSuspended(CodesTab)
  const byText = (text: string) => wrapper.findAll('button').find(button => button.text().startsWith(text))!
  await byText(t('operations.seasons.copy_competitions')).trigger('click')
  await flushPromises()
  const [source, target] = wrapper.findAll('select')
  await source!.setValue('2026')
  await target!.setValue('2027')
  await flushPromises()
  await byText(t('stats.params.select_all')).trigger('click')
  await wrapper.findAll('button').find(button => button.text().endsWith('(2)'))!.trigger('click')
  await flushPromises()
  return wrapper
}

const confirm = async (wrapper: Awaited<ReturnType<typeof askForCopy>>) => {
  wrapper.findAllComponents({ name: 'AdminConfirmModal' })
    .find(modal => modal.props('open'))!.vm.$emit('confirm')
  await flushPromises()
}

describe('CodesTab — copie de compétitions', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    get.mockImplementation(async (url: string) =>
      url.endsWith('/competitions') ? competitions : [{ code: '2027', active: true }, { code: '2026' }])
  })

  it('CPY-1: nothing is copied before the confirmation', async () => {
    post.mockResolvedValue(result([{ code: 'N1H', status: 'copied' }, { code: 'N1F', status: 'copied' }]))
    const wrapper = await askForCopy()
    expect(post).not.toHaveBeenCalled()

    await confirm(wrapper)

    expect(post).toHaveBeenCalledWith('/admin/operations/seasons/copy-competitions', {
      sourceCode: '2026', targetCode: '2027', competitionCodes: ['N1H', 'N1F'], copyMatches: false,
    })
    expect(addToast).toHaveBeenCalledWith(expect.objectContaining({
      color: 'success',
      description: t('operations.seasons.success_copy_competitions', { copied: 2, journees: 8, matches: 36 }),
    }))
  })

  it('CPY-2: skipped competitions are named in a warning', async () => {
    post.mockResolvedValue(result([{ code: 'N1H', status: 'copied' }, { code: 'N1F', status: 'skipped' }]))

    await confirm(await askForCopy())

    expect(addToast).toHaveBeenCalledWith(expect.objectContaining({
      color: 'warning',
      description: expect.stringContaining(t('operations.seasons.skipped_copy_competitions', { codes: 'N1F' })),
    }))
  })
})
