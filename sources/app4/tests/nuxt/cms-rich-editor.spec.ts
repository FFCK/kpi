// PAGE_CMS.md § 2 (ADM-CMS-03) — the rich text editor only offers what the api2 HTML filter keeps.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import type { Editor } from '@tiptap/vue-3'
import RichEditor from '../../components/cms/RichEditor.vue'
import { bodyButton, track } from './modal-helpers'
import { t } from './helpers'

const { media } = vi.hoisted(() => ({ media: vi.fn() }))
mockNuxtImport('useCmsApi', () => () => ({ media, uploadMedia: vi.fn() }))
beforeEach(() => {
  media.mockReset()
  media.mockResolvedValue({ items: [], pages: 1 })
})

const COMMAND_LABELS = [
  'h2', 'h3', 'h4', 'bold', 'italic', 'underline', 'strike', 'align_left', 'align_center', 'align_right', 'align_justify', 'bullet_list', 'ordered_list',
  'quote', 'link', 'image', 'table', 'video', 'undo', 'redo', 'source',
]

const editor = async (html = '<p>Texte</p>') => track(await mountSuspended(RichEditor, { props: { modelValue: html } }))


const TABLE_HTML = '<table><tbody><tr><td><p>a</p></td><td><p>b</p></td></tr><tr><td><p>c</p></td><td><p>d</p></td></tr></tbody></table>'
const IMAGE_HTML = '<img src="/media/content/2026/11/a.png" alt="A">'

const tiptap = async (html: string) => {
  const wrapper = await editor(html)
  await vi.waitFor(() => expect(wrapper.findComponent({ name: 'UEditor' }).vm.editor).toBeTruthy())
  return { wrapper, ed: wrapper.findComponent({ name: 'UEditor' }).vm.editor as Editor }
}
const click = async (wrapper: Awaited<ReturnType<typeof editor>>, label: string) => {
  const button = wrapper.find(`button[aria-label="${label}"]`)
  expect(button.exists(), label).toBe(true)
  button.element.dispatchEvent(new MouseEvent('click', { bubbles: true }))
  await nextTick()
}

describe('CmsRichEditor', () => {
  it('offers exactly the formatting the HTML filter of api2 keeps', async () => {
    const wrapper = await editor()
    await vi.waitFor(() => expect(wrapper.find('[role="toolbar"]').exists()).toBe(true))
    const labels = wrapper.findAll('[role="toolbar"] button').map(b => b.attributes('aria-label'))
    expect(labels).toEqual(COMMAND_LABELS.map(label => t(`cms.editor.${label}`)))
  })

  it('names its toolbar', async () => {
    const wrapper = await editor()
    await vi.waitFor(() => expect(wrapper.find('[role="toolbar"]').exists()).toBe(true))
    expect(wrapper.find('[role="toolbar"]').attributes('aria-label')).toBe(t('cms.editor.toolbar'))
  })

  it('opens the link dialog from the toolbar, with its help', async () => {
    const wrapper = await editor()
    await vi.waitFor(() => expect(wrapper.find('[role="toolbar"]').exists()).toBe(true))
    wrapper.find(`[role="toolbar"] button[aria-label="${t('cms.editor.link')}"]`).element.dispatchEvent(new MouseEvent('click', { bubbles: true }))
    await nextTick()
    await vi.waitFor(() => expect(document.body.textContent).toContain(t('cms.editor.link_help')))
    expect(bodyButton(t('cms.editor.link_apply'))).toBeDefined()
  })

  it('opens the video dialog from the toolbar', async () => {
    const wrapper = await editor()
    await vi.waitFor(() => expect(wrapper.find('[role="toolbar"]').exists()).toBe(true))
    wrapper.find(`[role="toolbar"] button[aria-label="${t('cms.editor.video')}"]`).element.dispatchEvent(new MouseEvent('click', { bubbles: true }))
    await nextTick()
    await vi.waitFor(() => expect(document.body.textContent).toContain(t('cms.editor.video_url')))
  })

  it('opens the media library from the image button', async () => {
    const wrapper = await editor()
    await vi.waitFor(() => expect(wrapper.find('[role="toolbar"]').exists()).toBe(true))
    wrapper.find(`[role="toolbar"] button[aria-label="${t('cms.editor.image')}"]`).element.dispatchEvent(new MouseEvent('click', { bubbles: true }))
    await nextTick()
    await vi.waitFor(() => expect(document.body.textContent).toContain(t('cms.media.pick')))
  })

  // ADM-CMS-09
  it('shows the table tools only while the cursor is in a table', async () => {
    const { wrapper, ed } = await tiptap('<p>Texte</p>' + TABLE_HTML)
    ed.commands.setTextSelection(1)
    await nextTick()
    expect(wrapper.find(`[role="toolbar"][aria-label="${t('cms.editor.table_tools')}"]`).exists()).toBe(false)
    ed.commands.setTextSelection(ed.state.doc.content.size - 3)
    await vi.waitFor(() => expect(wrapper.find(`[role="toolbar"][aria-label="${t('cms.editor.table_tools')}"]`).exists()).toBe(true))
  })

  it('adds and removes rows and columns of a table', async () => {
    const { wrapper, ed } = await tiptap(TABLE_HTML)
    ed.commands.setTextSelection(3)
    await vi.waitFor(() => expect(wrapper.find(`button[aria-label="${t('cms.editor.row_after')}"]`).exists()).toBe(true))
    const count = (selector: string) => new DOMParser().parseFromString(ed.getHTML(), 'text/html').querySelectorAll(selector).length
    await click(wrapper, t('cms.editor.row_after'))
    expect(count('tr')).toBe(3)
    await click(wrapper, t('cms.editor.col_after'))
    expect(count('tr:first-child > *')).toBe(3)
    await click(wrapper, t('cms.editor.delete_row'))
    expect(count('tr')).toBe(2)
    await click(wrapper, t('cms.editor.delete_col'))
    expect(count('tr:first-child > *')).toBe(2)
    await click(wrapper, t('cms.editor.delete_table'))
    expect(count('table')).toBe(0)
  })

  // ADM-CMS-10
  it('sets and clears the width of the selected image, never writing a height', async () => {
    const { wrapper, ed } = await tiptap(IMAGE_HTML)
    ed.commands.setNodeSelection(0) // the image is a block node of the editor
    await vi.waitFor(() => expect(wrapper.find(`[role="toolbar"][aria-label="${t('cms.editor.image_tools')}"]`).exists()).toBe(true))
    await click(wrapper, t('cms.editor.width_px', { px: 300 }))
    expect(ed.getHTML()).toContain('width="300"')
    expect(ed.getHTML()).not.toContain('height=')
    await click(wrapper, t('cms.editor.width_original'))
    expect(ed.getHTML()).not.toContain('width=')
  })

  // ADM-CMS-16
  it('aligns the text from the toolbar: a style on the paragraph', async () => {
    const { wrapper, ed } = await tiptap('<p>Texte</p>')
    ed.commands.setTextSelection(2)
    await click(wrapper, t('cms.editor.align_center'))
    expect(ed.getHTML()).toContain('text-align: center')
    await click(wrapper, t('cms.editor.align_justify'))
    expect(ed.getHTML()).toContain('text-align: justify')
  })

  it('aligns the text of a cell from the table popover', async () => {
    const { wrapper, ed } = await tiptap(TABLE_HTML)
    ed.commands.setTextSelection(3)
    await vi.waitFor(() => expect(wrapper.find(`[role="toolbar"][aria-label="${t('cms.editor.table_tools')}"] button[aria-label="${t('cms.editor.align_right')}"]`).exists()).toBe(true))
    await click(wrapper, t('cms.editor.align_right'))
    const first = new DOMParser().parseFromString(ed.getHTML(), 'text/html').querySelector('td p')
    expect(first?.getAttribute('style')).toContain('text-align: right')
  })

  // ADM-CMS-12
  it('shows the image tools as a popover next to the image, with a button to replace it', async () => {
    const { wrapper, ed } = await tiptap(IMAGE_HTML)
    ed.commands.setNodeSelection(0)
    await vi.waitFor(() => expect(wrapper.find(`button[aria-label="${t('cms.editor.image_replace')}"]`).exists()).toBe(true))
    // The popover lives next to the content, not in the fixed toolbar at the top of the editor.
    expect(wrapper.find('[role="toolbar"][aria-label="' + t('cms.editor.toolbar') + '"] button[aria-label="' + t('cms.editor.image_replace') + '"]').exists()).toBe(false)
    await click(wrapper, t('cms.editor.width_px', { px: 300 }))
    await click(wrapper, t('cms.editor.image_replace'))
    await vi.waitFor(() => expect(document.body.textContent).toContain(t('cms.media.pick')))
  })

  it('shows the table tools as a popover while the cursor is in a cell, but the image tools when an image is selected there', async () => {
    const { wrapper, ed } = await tiptap('<table><tbody><tr><td><p>a</p></td><td><img src="/media/content/2026/11/a.png" alt="A"></td></tr></tbody></table>')
    ed.commands.setTextSelection(3)
    await vi.waitFor(() => expect(wrapper.find(`[role="toolbar"][aria-label="${t('cms.editor.table_tools')}"]`).exists()).toBe(true))
    expect(wrapper.find(`[role="toolbar"][aria-label="${t('cms.editor.image_tools')}"]`).exists()).toBe(false)
    let imagePos = -1
    ed.state.doc.descendants((node, pos) => { if (node.type.name === 'image') imagePos = pos })
    ed.commands.setNodeSelection(imagePos)
    await vi.waitFor(() => expect(wrapper.find(`[role="toolbar"][aria-label="${t('cms.editor.image_tools')}"]`).exists()).toBe(true))
    expect(wrapper.find(`[role="toolbar"][aria-label="${t('cms.editor.table_tools')}"]`).exists()).toBe(false)
  })

  it('hides the image tools when no image is selected', async () => {
    const { wrapper } = await tiptap('<p>Texte</p>')
    expect(wrapper.find(`[role="toolbar"][aria-label="${t('cms.editor.image_tools')}"]`).exists()).toBe(false)
  })

  // ADM-CMS-11
  it('edits the HTML source and applies it to the editor', async () => {
    const wrapper = await editor('<p>Avant</p>')
    await vi.waitFor(() => expect(wrapper.find('[role="toolbar"]').exists()).toBe(true))
    await click(wrapper, t('cms.editor.source'))
    const area = wrapper.find('textarea')
    expect(area.element.value).toBe('<p>Avant</p>')
    await area.setValue('<p>Après</p>')
    await click(wrapper, t('cms.editor.source_apply'))
    expect(wrapper.emitted('update:modelValue')?.at(-1)).toEqual(['<p>Après</p>'])
    expect(wrapper.find('textarea').exists()).toBe(false)
  })

  it('leaves the content untouched when the source is cancelled', async () => {
    const wrapper = await editor('<p>Avant</p>')
    await vi.waitFor(() => expect(wrapper.find('[role="toolbar"]').exists()).toBe(true))
    await click(wrapper, t('cms.editor.source'))
    await wrapper.find('textarea').setValue('<p>Autre</p>')
    await click(wrapper, t('cms.editor.source_cancel'))
    expect(wrapper.emitted('update:modelValue')).toBeUndefined()
    expect(wrapper.find('textarea').exists()).toBe(false)
  })

  // ADM-CMS-17
  describe('links', () => {
    const LINK_TOOLS = () => `[role="group"][aria-label="${t('cms.editor.link_tools')}"]`
    const html = (ed: Editor) => new DOMParser().parseFromString(ed.getHTML(), 'text/html')
    const linkForm = (root: ParentNode) => ({
      text: root.querySelector<HTMLInputElement>('[data-testid="link-text"]')!,
      href: root.querySelector<HTMLInputElement>('[data-testid="link-href"]')!,
      newTab: root.querySelector<HTMLButtonElement>('[data-testid="link-new-tab"]')!,
    })
    const type = async (input: HTMLInputElement, value: string) => {
      input.value = value
      input.dispatchEvent(new Event('input', { bubbles: true }))
      await nextTick()
    }
    // The popover form starts afresh with the link the cursor is in, a tick after the selection moved.
    const openLink = async (wrapper: Awaited<ReturnType<typeof editor>>, href: string) => {
      await vi.waitFor(() => expect(wrapper.find(LINK_TOOLS()).find<HTMLInputElement>('[data-testid="link-href"]').element.value).toBe(href))
      return linkForm(wrapper.find(LINK_TOOLS()).element)
    }
    const checked = (checkbox: HTMLElement) => checkbox.getAttribute('aria-checked') === 'true' || checkbox.getAttribute('data-state') === 'checked'

    it('never adds a new tab to a link that does not ask for it', async () => {
      const { ed } = await tiptap('<p><a href="/competitions/2026/N1H">Résultats</a></p>')
      expect(html(ed).querySelector('a')?.hasAttribute('target')).toBe(false)
    })

    it('shows the link popover next to the link the cursor is in, with its text, address and new tab state', async () => {
      const { wrapper, ed } = await tiptap('<p>Voir <a href="https://www.ffck.org" target="_blank">la FFCK</a> ici</p>')
      expect(wrapper.find(LINK_TOOLS()).exists()).toBe(false)
      ed.commands.setTextSelection(9)
      const form = await openLink(wrapper, 'https://www.ffck.org')
      expect(wrapper.find('[role="toolbar"][aria-label="' + t('cms.editor.toolbar') + '"] [data-testid="link-href"]').exists()).toBe(false)
      expect(form.text.value).toBe('la FFCK')
      expect(form.href.value).toBe('https://www.ffck.org')
      expect(checked(form.newTab)).toBe(true)
    })

    it('changes the text, the address and the new tab of the whole link', async () => {
      const { wrapper, ed } = await tiptap('<p>Voir <a href="https://www.ffck.org" target="_blank">la FFCK</a> ici</p>')
      ed.commands.setTextSelection(9)
      const form = await openLink(wrapper, 'https://www.ffck.org')
      await type(form.text, 'les résultats')
      await type(form.href, '/competitions/2026/N1H')
      form.newTab.click()
      await nextTick()
      expect(checked(form.newTab)).toBe(false)
      // The popover is not attached to the test document: jsdom submits only connected forms.
      expect(wrapper.find(LINK_TOOLS()).find(`button[type="submit"][aria-label="${t('cms.editor.link_apply')}"]`).exists()).toBe(true)
      await wrapper.find(LINK_TOOLS()).find('form').trigger('submit')
      const link = html(ed).querySelector('a')!
      expect(link.textContent).toBe('les résultats')
      expect(link.getAttribute('href')).toBe('/competitions/2026/N1H')
      expect(link.hasAttribute('target')).toBe(false)
      expect(html(ed).body.textContent).toBe('Voir les résultats ici')
    })

    it('removes the link, keeping its text', async () => {
      const { wrapper, ed } = await tiptap('<p>Voir <a href="/x">ici</a></p>')
      ed.commands.setTextSelection(7)
      await openLink(wrapper, '/x')
      await click(wrapper, t('cms.editor.link_remove'))
      expect(html(ed).querySelector('a')).toBeNull()
      expect(html(ed).body.textContent).toBe('Voir ici')
    })

    it('creates a link from the toolbar: the selection as text, a new tab checked for an external address', async () => {
      const { wrapper, ed } = await tiptap('<p>Voir la FFCK</p>')
      ed.commands.setTextSelection({ from: 6, to: 13 })
      await click(wrapper, t('cms.editor.link'))
      await vi.waitFor(() => expect(document.body.querySelector('[data-testid="link-href"]')).not.toBeNull())
      const form = linkForm(document.body)
      expect(form.text.value).toBe('la FFCK')
      expect(checked(form.newTab)).toBe(false)
      await type(form.href, 'https://www.ffck.org')
      expect(checked(form.newTab)).toBe(true)
      await type(form.href, '/competitions')
      expect(checked(form.newTab)).toBe(false)
      await type(form.href, '/media/content/2026/11/reglement.pdf')
      expect(checked(form.newTab)).toBe(true)
      bodyButton(t('cms.editor.link_apply'))!.click()
      await vi.waitFor(() => expect(html(ed).querySelector('a')?.getAttribute('target')).toBe('_blank'))
      expect(html(ed).querySelector('a')?.textContent).toBe('la FFCK')
    })

    it('inserts a document of the media library as a link opening in a new tab', async () => {
      media.mockResolvedValue({ items: [{ id: 3, name: 'reglement.pdf', mime: 'application/pdf', url: '/media/content/2026/11/reglement.pdf?v=1', thumbnail: '', alt_fr: '', alt_en: '', credit: '' }], pages: 1 })
      const { wrapper, ed } = await tiptap('<p>Texte</p>')
      ed.commands.setTextSelection(6)
      await click(wrapper, t('cms.editor.image'))
      await vi.waitFor(() => expect(bodyButton('reglement.pdf')).toBeDefined())
      bodyButton('reglement.pdf')!.click()
      await vi.waitFor(() => expect(html(ed).querySelector('a')?.getAttribute('target')).toBe('_blank'))
      expect(html(ed).querySelector('a')?.textContent).toBe('reglement.pdf')
    })
  })
})

