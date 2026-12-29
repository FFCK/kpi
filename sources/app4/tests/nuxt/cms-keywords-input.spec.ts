// PAGE_CMS.md § 4, ADM-CMS-27 — keywords of a media: chips, typed keywords, known keywords in one click;
// ADM-CMS-32 — icon of the type of a document.
import { describe, expect, it } from 'vitest'
import { nextTick } from 'vue'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import KeywordsInput from '../../components/cms/KeywordsInput.vue'
import DocumentBadge from '../../components/cms/DocumentBadge.vue'
import { t } from './helpers'

const mount = (modelValue: string[], suggestions: string[] = []) => mountSuspended(KeywordsInput, {
  props: { modelValue, suggestions, 'onUpdate:modelValue': () => {} },
})
type Wrapper = Awaited<ReturnType<typeof mount>>
const field = (wrapper: Wrapper) => wrapper.find<HTMLInputElement>('[data-testid="keywords-field"] input, input[data-testid="keywords-field"]')
const lastValue = (wrapper: Wrapper) => wrapper.emitted<[string[]]>('update:modelValue')?.at(-1)?.[0]

describe('CmsKeywordsInput', () => {
  it('adds the typed keyword on Enter, written as api2 stores it', async () => {
    const wrapper = await mount(['jeunes'])
    await field(wrapper).setValue('  Table   de MARQUE ')
    await field(wrapper).trigger('keydown', { key: 'Enter' })
    expect(lastValue(wrapper)).toEqual(['jeunes', 'table de marque'])
    expect(field(wrapper).element.value).toBe('')
  })

  it('closes a keyword with a comma, and ignores a keyword already there', async () => {
    const wrapper = await mount(['jeunes'])
    await field(wrapper).setValue('Jeunes, gardiens, coa')
    expect(lastValue(wrapper)).toEqual(['jeunes', 'gardiens'])
    expect(field(wrapper).element.value).toBe(' coa')
  })

  it('adds what is left in the field when leaving it', async () => {
    const wrapper = await mount([])
    await field(wrapper).setValue('bénévoles')
    await field(wrapper).trigger('blur')
    expect(lastValue(wrapper)).toEqual(['bénévoles'])
  })

  it('removes a keyword from its chip', async () => {
    const wrapper = await mount(['jeunes', 'national'])
    await wrapper.find(`button[aria-label="${t('cms.media.keyword_remove', { keyword: 'jeunes' })}"]`).trigger('click')
    expect(lastValue(wrapper)).toEqual(['national'])
  })

  it('offers the known keywords not chosen yet, in one click and in the completion', async () => {
    const wrapper = await mount(['jeunes'], ['jeunes', 'arbitres', 'situation de jeu'])
    const suggested = wrapper.findAll('[data-testid="keywords-suggestions"] button')
    expect(suggested.map(button => button.text())).toEqual(['arbitres', 'situation de jeu'])
    expect(wrapper.findAll('datalist option').map(option => option.attributes('value'))).toEqual(['arbitres', 'situation de jeu'])
    expect(field(wrapper).attributes('list')).toBe(wrapper.find('datalist').attributes('id'))
    await suggested[1]!.trigger('click')
    expect(lastValue(wrapper)).toEqual(['jeunes', 'situation de jeu'])
  })

  it('offers every known keyword, not only the first ones (ADM-CMS-41)', async () => {
    const known = Array.from({ length: 30 }, (_, index) => `mot ${index}`)
    const wrapper = await mount([], known)
    expect(wrapper.findAll('[data-testid="keywords-suggestions"] button').map(button => button.text())).toEqual(known)
  })

  it('shows no chip list and no suggestion when there is none', async () => {
    const wrapper = await mount([])
    await nextTick()
    expect(wrapper.find('ul').exists()).toBe(false)
    expect(wrapper.find('[data-testid="keywords-suggestions"]').exists()).toBe(false)
  })
})

describe('CmsDocumentBadge', () => {
  it.each([
    ['reglement.pdf', 'pdf', 'pdf'],
    ['compte-rendu.docx', 'docx', 'text'],
    ['classement.XLSX', 'xlsx', 'sheet'],
    ['diaporama.odp', 'odp', 'slides'],
  ])('shows %s with its extension, in the colour of its family', async (name, extension, family) => {
    const wrapper = await mountSuspended(DocumentBadge, { props: { name } })
    const badge = wrapper.find('[data-testid="document-badge"]')
    expect(badge.text()).toBe(extension)
    expect(badge.classes()).toEqual(expect.arrayContaining(['kpi-doc-badge', `kpi-doc-badge--${family}`]))
    expect(badge.attributes('aria-hidden')).toBe('true')
  })

  it('falls back on a plain document icon for another file', async () => {
    const wrapper = await mountSuspended(DocumentBadge, { props: { name: 'archive.zip' } })
    expect(wrapper.find('[data-testid="document-badge"]').exists()).toBe(false)
  })
})
