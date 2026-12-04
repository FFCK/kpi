<script setup lang="ts">
import { getMarkRange, type Editor, type Range } from '@tiptap/vue-3'
import { BubbleMenu } from '@tiptap/vue-3/menus'
import { TableKit } from '@tiptap/extension-table'
import TextAlign from '@tiptap/extension-text-align'
import { Youtube } from '@tiptap/extension-youtube'
import type { CmsMedia } from '~/types/cms'
import { IMAGE_WIDTHS, absolutizeBodyMedia, mediaSrc, relativizeBodyMedia, type LinkDraft } from '~/utils/cms'

// Rich text editor of articles, pages and forms (PAGE_CMS.md § 2, Q-P4-2: TipTap, through Nuxt UI's UEditor).
// The toolbar only offers what the api2 HTML filter keeps (ADM-CMS-03): h2–h4, bold, italic, underline, strike,
// lists, quote, link, image from the media library, table, YouTube video. Contextual bars: table tools
// (ADM-CMS-09), image width (ADM-CMS-10), link text / address / new tab (ADM-CMS-17), all shown as popovers next to
// the table / image / link (ADM-CMS-12); HTML source mode (ADM-CMS-11).
const html = defineModel<string>({ required: true })
const { t } = useI18n()
const { legacyBaseUrl } = useRuntimeConfig().public

// Alignment is stored as `style="text-align: …"` on paragraphs and headings (cells hold paragraphs); api2 keeps only that style.
// A link opens in a new tab only when asked (ADM-CMS-17): no `target` by default (TipTap adds `_blank`); api2 writes `rel`.
const STARTER_KIT = { link: { HTMLAttributes: { target: null, rel: null } } }
const extensions = [TableKit.configure({ table: { resizable: false } }), TextAlign.configure({ types: ['heading', 'paragraph'] }), Youtube.configure({ nocookie: true, controls: true })]
const pickerOpen = ref(false)
const linkOpen = ref(false)
const linkRange = ref<Range>({ from: 0, to: 0 })
const linkDraft = ref<LinkDraft>({ text: '', href: '', newTab: false })
const videoOpen = ref(false)
const url = ref('')
const replacingImage = ref(false)
const sourceOpen = ref(false)
const source = ref('')
let current: Editor | null = null

// Saved YouTube iframes come back without their TipTap wrapper: restore it so that the editor keeps them.
const content = computed({
  get: () => absolutizeBodyMedia(html.value, legacyBaseUrl).replace(/<iframe([^>]*youtube[^>]*)><\/iframe>/g, '<div data-youtube-video><iframe$1></iframe></div>'),
  set: (value: string) => { html.value = relativizeBodyMedia(value, legacyBaseUrl) },
})

type Command = { icon: string, label: string, run: (editor: Editor) => void, active?: (editor: Editor) => boolean }
const alignments = ['left', 'center', 'right', 'justify'] as const
const ALIGN_ICONS = { left: 'heroicons:bars-3-bottom-left', center: 'heroicons:bars-3', right: 'heroicons:bars-3-bottom-right', justify: 'heroicons:bars-4' } as const
const alignCommands: Command[] = alignments.map(align => ({
  icon: ALIGN_ICONS[align],
  label: `cms.editor.align_${align}`,
  run: e => e.chain().focus().setTextAlign(align).run(),
  active: e => e.isActive({ textAlign: align }),
}))

const commands: Command[] = [
  { icon: 'heroicons:h2', label: 'cms.editor.h2', run: e => e.chain().focus().toggleHeading({ level: 2 }).run(), active: e => e.isActive('heading', { level: 2 }) },
  { icon: 'heroicons:h3', label: 'cms.editor.h3', run: e => e.chain().focus().toggleHeading({ level: 3 }).run(), active: e => e.isActive('heading', { level: 3 }) },
  { icon: 'heroicons:hashtag', label: 'cms.editor.h4', run: e => e.chain().focus().toggleHeading({ level: 4 }).run(), active: e => e.isActive('heading', { level: 4 }) },
  { icon: 'heroicons:bold', label: 'cms.editor.bold', run: e => e.chain().focus().toggleBold().run(), active: e => e.isActive('bold') },
  { icon: 'heroicons:italic', label: 'cms.editor.italic', run: e => e.chain().focus().toggleItalic().run(), active: e => e.isActive('italic') },
  { icon: 'heroicons:underline', label: 'cms.editor.underline', run: e => e.chain().focus().toggleUnderline().run(), active: e => e.isActive('underline') },
  { icon: 'heroicons:strikethrough', label: 'cms.editor.strike', run: e => e.chain().focus().toggleStrike().run(), active: e => e.isActive('strike') },
  ...alignCommands,
  { icon: 'heroicons:list-bullet', label: 'cms.editor.bullet_list', run: e => e.chain().focus().toggleBulletList().run(), active: e => e.isActive('bulletList') },
  { icon: 'heroicons:numbered-list', label: 'cms.editor.ordered_list', run: e => e.chain().focus().toggleOrderedList().run(), active: e => e.isActive('orderedList') },
  { icon: 'heroicons:chat-bubble-bottom-center-text', label: 'cms.editor.quote', run: e => e.chain().focus().toggleBlockquote().run(), active: e => e.isActive('blockquote') },
  { icon: 'heroicons:link', label: 'cms.editor.link', run: openLinkDialog, active: e => e.isActive('link') },
  { icon: 'heroicons:photo', label: 'cms.editor.image', run: (e) => { current = e; pickerOpen.value = true } },
  { icon: 'heroicons:table-cells', label: 'cms.editor.table', run: e => e.chain().focus().insertTable({ rows: 3, cols: 3, withHeaderRow: true }).run() },
  { icon: 'heroicons:film', label: 'cms.editor.video', run: (e) => { current = e; url.value = ''; videoOpen.value = true } },
  { icon: 'heroicons:arrow-uturn-left', label: 'cms.editor.undo', run: e => e.chain().focus().undo().run() },
  { icon: 'heroicons:arrow-uturn-right', label: 'cms.editor.redo', run: e => e.chain().focus().redo().run() },
  { icon: 'heroicons:code-bracket', label: 'cms.editor.source', run: openSource },
]

const tableTools: Command[] = [
  { icon: 'heroicons:arrow-up-on-square', label: 'cms.editor.row_before', run: e => e.chain().focus().addRowBefore().run() },
  { icon: 'heroicons:arrow-down-on-square', label: 'cms.editor.row_after', run: e => e.chain().focus().addRowAfter().run() },
  { icon: 'heroicons:arrow-left-on-rectangle', label: 'cms.editor.col_before', run: e => e.chain().focus().addColumnBefore().run() },
  { icon: 'heroicons:arrow-right-on-rectangle', label: 'cms.editor.col_after', run: e => e.chain().focus().addColumnAfter().run() },
  { icon: 'heroicons:minus-circle', label: 'cms.editor.delete_row', run: e => e.chain().focus().deleteRow().run() },
  { icon: 'heroicons:x-circle', label: 'cms.editor.delete_col', run: e => e.chain().focus().deleteColumn().run() },
  { icon: 'heroicons:arrows-pointing-in', label: 'cms.editor.merge_cells', run: e => e.chain().focus().mergeCells().run() },
  { icon: 'heroicons:arrows-pointing-out', label: 'cms.editor.split_cell', run: e => e.chain().focus().splitCell().run() },
  { icon: 'heroicons:queue-list', label: 'cms.editor.header_row', run: e => e.chain().focus().toggleHeaderRow().run() },
  ...alignCommands,
  { icon: 'heroicons:trash', label: 'cms.editor.delete_table', run: e => e.chain().focus().deleteTable().run() },
]

// Width in the `width` attribute only (kept by the api2 filter); the height is left to the browser, which keeps the ratio.
function setImageWidth(editor: Editor, width: number | null) {
  editor.chain().focus().updateAttributes('image', { width, height: null }).run()
}

const imageSelected = (editor: Editor) => editor.isActive('image')
const inLink = (editor: Editor) => editor.isActive('link') && !editor.isActive('image')
// An image or a link inside a cell gets its own tools, not the table ones.
const inTableOutsideImage = (editor: Editor) => editor.isActive('table') && !editor.isActive('image') && !editor.isActive('link')
const POPOVER_OPTIONS = { placement: 'top-start' as const }

// The table tools hang from the whole table, not from the caret, so they stay put while one types in a cell.
function tableElement(editor: Editor): HTMLElement | null {
  const node = editor.view.domAtPos(editor.state.selection.from).node
  const element = node instanceof HTMLElement ? node : node.parentElement
  return element?.closest('table') ?? null
}

function tableAnchor(editor: Editor) {
  const table = tableElement(editor)
  return table ? { getBoundingClientRect: () => table.getBoundingClientRect(), getClientRects: () => table.getClientRects() } : undefined
}

function openSource() {
  source.value = html.value
  sourceOpen.value = true
}

function applySource() {
  html.value = source.value.trim()
  sourceOpen.value = false
}

function replaceImage(editor: Editor) {
  current = editor
  replacingImage.value = true
  pickerOpen.value = true
}

function closePicker() {
  pickerOpen.value = false
  replacingImage.value = false
}

function insertImage(media: CmsMedia) {
  const replacing = replacingImage.value
  closePicker()
  const src = media.url.split('?')[0] ?? media.url
  if (replacing) {
    // Same node, same width: only the picture and its description change.
    current?.chain().focus().updateAttributes('image', { src: mediaSrc(src, legacyBaseUrl), alt: media.alt_fr }).run()
  } else if (media.mime.startsWith('image/')) {
    current?.chain().focus().setImage({ src: mediaSrc(src, legacyBaseUrl), alt: media.alt_fr }).run()
  } else {
    // A document opens in a new tab (ADM-CMS-17).
    current?.chain().focus().insertContent({ type: 'text', text: media.name, marks: [{ type: 'link', attrs: { href: src, target: '_blank' } }] }).run()
  }
}

/** The whole link the cursor is in, or the selection. */
function currentLinkRange(editor: Editor): Range {
  const { from, to, $from } = editor.state.selection
  return getMarkRange($from, editor.schema.marks.link!) ?? { from, to }
}

function currentLink(editor: Editor): LinkDraft {
  const { from, to } = currentLinkRange(editor)
  const attributes = editor.getAttributes('link')
  return { text: editor.state.doc.textBetween(from, to), href: attributes.href ?? '', newTab: attributes.target === '_blank' }
}

/** Identifies the link of the popover: its form starts afresh when the cursor moves to another link. */
function linkKey(editor: Editor): string {
  const { from, to } = currentLinkRange(editor)
  return `${from}-${to}-${editor.getAttributes('link').href ?? ''}`
}

function openLinkDialog(editor: Editor) {
  current = editor
  linkRange.value = currentLinkRange(editor)
  linkDraft.value = currentLink(editor)
  linkOpen.value = true
}

/** Writes the text (when changed), address and new tab of the link over its range; an empty address removes it. */
function applyLink(editor: Editor, range: Range, draft: LinkDraft) {
  const href = draft.href.trim()
  const chain = editor.chain().focus()
  if (!href) {
    chain.setTextSelection(range).unsetLink().run()
    return
  }
  const attrs = { href, target: draft.newTab ? '_blank' : null }
  const text = draft.text.trim() ? draft.text : href
  if (text === editor.state.doc.textBetween(range.from, range.to)) {
    chain.setTextSelection(range).setLink(attrs).run()
  } else {
    chain.insertContentAt(range, { type: 'text', text, marks: [{ type: 'link', attrs }] }).run()
  }
}

function applyLinkDialog(draft: LinkDraft) {
  linkOpen.value = false
  if (current) applyLink(current, linkRange.value, draft)
}

function removeLink(editor: Editor) {
  editor.chain().focus().setTextSelection(currentLinkRange(editor)).unsetLink().run()
}

function insertVideo() {
  videoOpen.value = false
  if (url.value.trim()) {
    current?.chain().focus().setYoutubeVideo({ src: url.value.trim() }).run()
  }
}
</script>

<template>
  <div class="rounded border border-header-300 dark:border-header-700" data-testid="rich-editor">
    <div v-if="sourceOpen" class="space-y-2 p-2">
      <p class="text-sm text-header-600 dark:text-header-300">{{ t('cms.editor.source_help') }}</p>
      <textarea
        v-model="source"
        class="w-full min-h-64 rounded border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 p-2 font-mono text-sm"
        :aria-label="t('cms.editor.source_label')"
        spellcheck="false"
      />
      <div class="flex gap-2">
        <UButton size="sm" :aria-label="t('cms.editor.source_apply')" @click="applySource">{{ t('cms.editor.source_apply') }}</UButton>
        <UButton size="sm" variant="ghost" color="neutral" :aria-label="t('cms.editor.source_cancel')" @click="sourceOpen = false">{{ t('cms.editor.source_cancel') }}</UButton>
      </div>
    </div>
    <UEditor v-else v-slot="{ editor }" v-model="content" content-type="html" :starter-kit="STARTER_KIT" :extensions="extensions" :mention="false" class="min-h-64">
      <div class="flex flex-wrap gap-0.5 border-b border-header-200 dark:border-header-700 p-1" role="toolbar" :aria-label="t('cms.editor.toolbar')">
        <UButton
          v-for="command in commands"
          :key="command.label"
          :icon="command.icon"
          size="sm"
          :variant="command.active?.(editor) ? 'soft' : 'ghost'"
          :color="command.active?.(editor) ? 'primary' : 'neutral'"
          :aria-label="t(command.label)"
          :title="t(command.label)"
          @click="command.run(editor)"
        />
      </div>
      <BubbleMenu
        :editor="editor"
        plugin-key="cmsTableTools"
        :should-show="() => inTableOutsideImage(editor)"
        :get-referenced-virtual-element="() => tableAnchor(editor)"
        :options="POPOVER_OPTIONS"
        :update-delay="0"
      >
        <div class="flex max-w-sm flex-wrap gap-0.5 rounded-lg border border-header-300 dark:border-header-600 bg-white dark:bg-header-900 p-1 shadow-lg" role="toolbar" :aria-label="t('cms.editor.table_tools')">
          <UButton
            v-for="command in tableTools"
            :key="command.label"
            :icon="command.icon"
            size="xs"
            :variant="command.active?.(editor) ? 'soft' : 'ghost'"
            :color="command.active?.(editor) ? 'primary' : 'neutral'"
            :aria-label="t(command.label)"
            :title="t(command.label)"
            @click="command.run(editor)"
          />
        </div>
      </BubbleMenu>
      <BubbleMenu
        :editor="editor"
        plugin-key="cmsImageTools"
        :should-show="() => imageSelected(editor)"
        :options="POPOVER_OPTIONS"
        :update-delay="0"
      >
        <div class="flex max-w-md flex-wrap items-center gap-1 rounded-lg border border-header-300 dark:border-header-600 bg-white dark:bg-header-900 p-1 shadow-lg" role="toolbar" :aria-label="t('cms.editor.image_tools')">
          <span class="px-1 text-xs">{{ t('cms.editor.image_width') }}</span>
          <UButton
            v-for="width in IMAGE_WIDTHS"
            :key="width"
            size="xs"
            :variant="editor.getAttributes('image').width === width ? 'soft' : 'ghost'"
            color="neutral"
            :aria-label="t('cms.editor.width_px', { px: width })"
            @click="setImageWidth(editor, width)"
          >{{ t('cms.editor.width_px', { px: width }) }}</UButton>
          <UButton size="xs" variant="ghost" color="neutral" :aria-label="t('cms.editor.width_original')" @click="setImageWidth(editor, null)">{{ t('cms.editor.width_original') }}</UButton>
          <UButton size="xs" variant="outline" color="neutral" icon="heroicons:arrow-path" :aria-label="t('cms.editor.image_replace')" @click="replaceImage(editor)">{{ t('cms.editor.image_replace') }}</UButton>
        </div>
      </BubbleMenu>
      <BubbleMenu
        :editor="editor"
        plugin-key="cmsLinkTools"
        :should-show="() => inLink(editor)"
        :options="POPOVER_OPTIONS"
        :update-delay="0"
      >
        <div class="w-80 rounded-lg border border-header-300 dark:border-header-600 bg-white dark:bg-header-900 p-2 shadow-lg" role="group" :aria-label="t('cms.editor.link_tools')">
          <CmsLinkForm
            :key="linkKey(editor)"
            :initial="currentLink(editor)"
            @apply="draft => applyLink(editor, currentLinkRange(editor), draft)"
            @remove="removeLink(editor)"
          />
        </div>
      </BubbleMenu>
    </UEditor>
    <CmsMediaPicker :open="pickerOpen" :type="replacingImage ? 'image' : undefined" @close="closePicker" @select="insertImage" />
    <AdminModal :open="linkOpen" :title="t('cms.editor.link')" @close="linkOpen = false">
      <CmsLinkForm :initial="linkDraft" :auto="!linkDraft.href" @apply="applyLinkDialog" @remove="applyLinkDialog({ ...linkDraft, href: '' })" />
    </AdminModal>
    <AdminModal :open="videoOpen" :title="t('cms.editor.video')" @close="videoOpen = false">
      <form class="space-y-3" @submit.prevent="insertVideo">
        <UFormField :label="t('cms.editor.video_url')">
          <UInput v-model="url" class="w-full" placeholder="https://www.youtube.com/watch?v=…" autofocus />
        </UFormField>
        <UButton type="submit">{{ t('common.validate') }}</UButton>
      </form>
    </AdminModal>
  </div>
</template>

<style scoped>
/* Visible cell borders while editing, and an outline on the selected image (ADM-CMS-12): editor-only, never saved. */
:deep(.ProseMirror table) {
  border-collapse: collapse;
}
:deep(.ProseMirror td),
:deep(.ProseMirror th) {
  border: 1px dashed var(--ui-border-accented, #94a3b8);
  min-width: 3rem;
  padding: 0.25rem 0.5rem;
}
:deep(.ProseMirror th) {
  background: var(--ui-bg-elevated, #f1f5f9);
}
:deep(.ProseMirror .selectedCell) {
  background: color-mix(in srgb, var(--ui-primary, #2563eb) 15%, transparent);
}
:deep(.ProseMirror img.ProseMirror-selectednode) {
  outline: 3px solid var(--ui-primary, #2563eb);
  outline-offset: 2px;
}
</style>
