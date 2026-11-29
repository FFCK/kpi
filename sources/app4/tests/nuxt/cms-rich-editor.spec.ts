// PAGE_CMS.md § 2 (ADM-CMS-03) — the rich text editor only offers what the api2 HTML filter keeps.
import { describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import type { Editor } from '@tiptap/vue-3'
import RichEditor from '../../components/cms/RichEditor.vue'
import { bodyButton, track } from './modal-helpers'
import { t } from './helpers'

mockNuxtImport('useCmsApi', () => () => ({ media: vi.fn().mockResolvedValue({ items: [], pages: 1 }), uploadMedia: vi.fn() }))

const COMMAND_LABELS = [
  'h2', 'h3', 'h4', 'bold', 'italic', 'underline', 'strike', 'bullet_list', 'ordered_list',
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
    expect(bodyButton(t('common.validate'))).toBeDefined()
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
})
