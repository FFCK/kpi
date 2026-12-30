<script setup lang="ts">
import type { CmsAlbum, CmsMedia, CmsMediaBulkDeleteResult, CmsMediaFilters } from '~/types/cms'
import { MEDIA_ACCEPT, formatBytes, mediaSrc, validationErrors } from '~/utils/cms'

// Media library (PAGE_CMS.md § 4, CMS-04): search and filters (ADM-CMS-28), grid, drag and drop upload through a dialog
// (album, alt texts, credit, keywords, photo reduction: ADM-CMS-22/23/27), details with alt text and keywords, replace,
// albums, multiple selection with bulk edit (ADM-CMS-24) and bulk delete (ADM-CMS-25).
definePageMeta({ layout: 'admin', middleware: ['auth', 'editorial'] })

const { t, locale } = useI18n()
const toast = useToast()
const cms = useCmsApi()
const authStore = useAuthStore()
const { legacyBaseUrl } = useRuntimeConfig().public
const { keywords, refresh: refreshKeywords } = useMediaKeywords()

const items = ref<CmsMedia[]>([])
const albums = ref<CmsAlbum[]>([])
const filters = ref<CmsMediaFilters>({ q: '', type: '', album: '', keyword: '' })
const page = ref(1)
const pages = ref(1)
const loading = ref(false)
const pendingFiles = ref<File[]>([])
const dragging = ref(false)
const selected = ref<CmsMedia | null>(null)
const errors = ref<Record<string, string>>({})
const albumTitle = ref('')
const albumOpen = ref(false)
const replaceInput = useTemplateRef<HTMLInputElement>('replaceInput')
/** Full screen view of the selected image (ADM-CMS-34): closed by a click or Escape. */
const zoomed = ref(false)
const zoomOverlay = useTemplateRef<HTMLButtonElement>('zoomOverlay')
watch(zoomed, async (open) => {
  if (!open) return
  await nextTick()
  zoomOverlay.value?.focus()
})
/** Checked media by id: kept across pages and filters, refreshed after each load. */
const checked = ref(new Map<number, CmsMedia>())
const selection = computed(() => [...checked.value.values()])
const pageChecked = computed(() => items.value.length > 0 && items.value.every(media => checked.value.has(media.id)))

const albumChoices = computed(() => [{ label: t('cms.media.no_album'), value: 'none' }, ...albums.value.map(item => ({ label: item.title_fr, value: String(item.id) }))])

async function load() {
  loading.value = true
  try {
    const result = await cms.media({ page: page.value, ...filters.value })
    items.value = result.items
    pages.value = result.pages
    for (const media of result.items) {
      if (checked.value.has(media.id)) checked.value.set(media.id, media)
    }
    checked.value = new Map(checked.value)
  } finally {
    loading.value = false
  }
}

async function loadAlbums() {
  albums.value = await cms.albums()
}

function chooseFiles(files: FileList | null | undefined) {
  if (files?.length) pendingFiles.value = Array.from(files)
}

function onPick(event: Event) {
  const input = event.target as HTMLInputElement
  chooseFiles(input.files)
  input.value = '' // the same files can be chosen again
}

function onDrop(event: DragEvent) {
  dragging.value = false
  chooseFiles(event.dataTransfer?.files)
}

async function onUploaded() {
  pendingFiles.value = []
  await Promise.all([load(), loadAlbums(), refreshKeywords()])
}

function toggle(media: CmsMedia) {
  if (checked.value.has(media.id)) checked.value.delete(media.id)
  else checked.value.set(media.id, media)
  checked.value = new Map(checked.value)
}

function togglePage() {
  const check = !pageChecked.value
  for (const media of items.value) {
    if (check) checked.value.set(media.id, media)
    else checked.value.delete(media.id)
  }
  checked.value = new Map(checked.value)
}

function clearSelection() {
  checked.value = new Map()
}

/** While media are checked, a click on a tile checks it too; otherwise it opens its details. */
function onTileClick(media: CmsMedia) {
  if (checked.value.size > 0) toggle(media)
  else selected.value = { ...media }
}

async function onBulkSaved() {
  await Promise.all([load(), loadAlbums(), refreshKeywords()])
  if (selected.value) selected.value = { ...(items.value.find(media => media.id === selected.value?.id) ?? selected.value) }
}

/** After a bulk delete, only the media kept because in use stay checked. */
async function onBulkDeleted({ in_use: inUse }: CmsMediaBulkDeleteResult) {
  const deleted = [...checked.value.keys()].filter(id => !inUse.includes(id))
  checked.value = new Map([...checked.value].filter(([id]) => inUse.includes(id)))
  if (selected.value && deleted.includes(selected.value.id)) selected.value = null
  await Promise.all([load(), loadAlbums()])
}

async function saveDetails() {
  if (!selected.value) return
  errors.value = {}
  try {
    selected.value = await cms.updateMedia(selected.value.id, {
      alt_fr: selected.value.alt_fr, alt_en: selected.value.alt_en, credit: selected.value.credit, album_id: selected.value.album_id,
      keywords: selected.value.keywords,
    })
    toast.add({ title: t('common.success'), description: t('cms.saved'), color: 'success', duration: 2000 })
    await Promise.all([load(), loadAlbums(), refreshKeywords()])
  } catch (failure) {
    errors.value = validationErrors(failure)
  }
}

async function replace(event: Event) {
  const file = (event.target as HTMLInputElement).files?.[0]
  if (!file || !selected.value) return
  try {
    selected.value = await cms.replaceMedia(selected.value.id, file)
    toast.add({ title: t('common.success'), description: t('cms.media.replaced'), color: 'success', duration: 3000 })
    await load()
  } catch (failure) {
    const code = validationErrors(failure).file
    toast.add({ title: t('common.error'), description: code ? t(`cms.errors.file_${code}`) : '', color: 'error', duration: 5000 })
  }
}

async function remove() {
  if (!selected.value) return
  try {
    await cms.deleteMedia(selected.value.id)
    selected.value = null
    await load()
  } catch {
    toast.add({ title: t('common.error'), description: t('cms.media.in_use'), color: 'error', duration: 5000 })
  }
}

async function createAlbum() {
  if (!albumTitle.value.trim()) return
  await cms.saveAlbum({ title_fr: albumTitle.value })
  albumTitle.value = ''
  albumOpen.value = false
  await loadAlbums()
}

const selectedAlbum = computed({
  get: () => (selected.value?.album_id ? String(selected.value.album_id) : 'none'),
  set: (value: string) => { if (selected.value) selected.value.album_id = value === 'none' ? null : Number(value) },
})

/** Address of a media without its cache-busting query (ADM-CMS-34). */
const mediaPath = (url: string) => url.split('?')[0] ?? url

async function copyUrl(url: string) {
  await navigator.clipboard.writeText(mediaPath(url))
  toast.add({ title: t('cms.media.url_copied'), color: 'success', duration: 2000 })
}

// A new search starts at page 1; both changes in the same tick load the grid once.
watch(filters, () => { page.value = 1 }, { deep: true })
watch([filters, page], load, { deep: true })
onMounted(() => Promise.all([load(), loadAlbums(), refreshKeywords()]))
</script>

<template>
  <div>
    <h1 class="mb-6 text-2xl font-bold text-header-900 dark:text-header-50">{{ t('cms.media.title') }}</h1>
    <div class="mb-4 flex flex-wrap items-center gap-3">
      <CmsMediaFilters v-model="filters" :albums="albums" :keywords="keywords" class="flex-1" />
      <UButton variant="outline" icon="heroicons:folder-plus" @click="albumOpen = true">{{ t('cms.media.new_album') }}</UButton>
    </div>

    <label
      class="mb-4 flex cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed p-6 text-sm"
      :class="dragging ? 'border-primary-500 bg-primary-50 dark:bg-primary-950' : 'border-header-300 dark:border-header-700'"
      data-testid="media-dropzone"
      @dragover.prevent="dragging = true"
      @dragleave="dragging = false"
      @drop.prevent="onDrop"
    >
      <UIcon name="heroicons:arrow-up-tray" class="h-8 w-8" />
      <span>{{ t('cms.media.drop') }}</span>
      <span class="text-sm text-header-600 dark:text-header-300">{{ t('cms.media.limits') }}</span>
      <input type="file" multiple :accept="MEDIA_ACCEPT" class="sr-only" data-testid="media-input" @change="onPick">
    </label>

    <div class="grid gap-6 lg:grid-cols-[1fr_22rem]">
      <div>
        <div v-if="items.length > 0" class="mb-2 flex flex-wrap items-center gap-3 text-sm">
          <UCheckbox :model-value="pageChecked" :label="t('cms.media.select_page')" data-testid="media-select-page" @update:model-value="togglePage" />
          <template v-if="checked.size > 0">
            <span data-testid="media-selected-count">{{ t('cms.media.selected', { n: checked.size }, checked.size) }}</span>
            <UButton size="xs" variant="link" @click="clearSelection">{{ t('cms.media.clear_selection') }}</UButton>
          </template>
        </div>
        <p v-if="loading && items.length === 0" class="py-6 text-center">{{ t('common.loading') }}</p>
        <p v-else-if="items.length === 0" class="py-6 text-center">{{ t(Object.values(filters).some(Boolean) ? 'cms.media.no_result' : 'cms.media.empty') }}</p>
        <ul class="grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-6">
          <li v-for="media in items" :key="media.id" class="relative">
            <input
              type="checkbox"
              class="absolute left-2 top-2 z-10 h-5 w-5 cursor-pointer accent-primary-600"
              :checked="checked.has(media.id)"
              :aria-label="t('cms.media.select_item', { name: media.name })"
              data-testid="media-check"
              @change="toggle(media)"
            >
            <button
              type="button"
              class="w-full rounded border p-1 text-left"
              :class="checked.has(media.id) || (checked.size === 0 && selected?.id === media.id) ? 'border-primary-500 ring-2 ring-primary-500' : 'border-header-200 dark:border-header-700'"
              @click="onTileClick(media)"
            >
              <img v-if="media.mime.startsWith('image/')" :src="mediaSrc(media.thumbnail, legacyBaseUrl)" :alt="media.alt_fr" class="h-24 w-full object-cover" loading="lazy">
              <span v-else class="flex h-24 items-center justify-center"><CmsDocumentBadge :name="media.name" large /></span>
              <span class="mt-1 block truncate text-sm">{{ media.name }}</span>
            </button>
          </li>
        </ul>
        <CmsPager v-if="pages > 1" v-model:page="page" :pages="pages" class="mt-4" />
      </div>

      <CmsMediaBulkPanel v-if="checked.size > 0" :selection="selection" :albums="albums" @saved="onBulkSaved" @clear="clearSelection" @deleted="onBulkDeleted" />
      <aside v-else-if="selected" class="space-y-3 rounded-lg bg-white dark:bg-header-900 p-4 shadow" data-testid="media-details">
        <button v-if="selected.mime.startsWith('image/')" type="button" class="block w-full cursor-zoom-in!" :aria-label="t('cms.media.zoom')" data-testid="media-zoom" @click="zoomed = true">
          <img :src="mediaSrc(selected.url, legacyBaseUrl)" :alt="selected.alt_fr" class="max-h-48 w-full rounded object-contain">
        </button>
        <p v-else class="flex justify-center py-4"><CmsDocumentBadge :name="selected.name" large /></p>
        <p class="break-all text-sm font-medium">{{ selected.name }}</p>
        <p class="text-sm text-header-600 dark:text-header-300">
          {{ selected.mime }} · {{ formatBytes(selected.size, locale === 'en' ? 'en-GB' : 'fr-FR') }}<template v-if="selected.width"> · {{ selected.width }}×{{ selected.height }}</template>
        </p>
        <p class="break-all font-mono text-sm text-header-600 dark:text-header-300" data-testid="media-path">{{ mediaPath(selected.url) }}</p>
        <div class="flex flex-wrap gap-2">
          <UButton size="sm" variant="outline" icon="heroicons:clipboard" @click="copyUrl(selected.url)">{{ t('cms.media.copy_url') }}</UButton>
          <UButton
            v-if="selected.mime.startsWith('image/')"
            size="sm" variant="outline" icon="heroicons:arrow-top-right-on-square"
            :href="mediaPath(selected.url)" external target="_blank" rel="noopener" data-testid="media-open"
          >{{ t('cms.media.open') }}</UButton>
          <UButton
            v-else
            size="sm" variant="outline" icon="heroicons:arrow-down-tray"
            :href="mediaPath(selected.url)" external :download="selected.name" data-testid="media-download"
          >{{ t('cms.media.download') }}</UButton>
        </div>
        <UFormField :label="t('cms.media.alt_fr')" :required="selected.mime.startsWith('image/')" :error="errors.alt_fr ? t(`cms.errors.${errors.alt_fr}`) : undefined">
          <UInput v-model="selected.alt_fr" class="w-full" />
        </UFormField>
        <UFormField :label="t('cms.media.alt_en')">
          <UInput v-model="selected.alt_en" class="w-full" />
        </UFormField>
        <UFormField :label="t('cms.media.credit')">
          <UInput v-model="selected.credit" class="w-full" />
        </UFormField>
        <UFormField :label="t('cms.media.album')">
          <USelect v-model="selectedAlbum" :items="albumChoices" class="w-full" />
        </UFormField>
        <UFormField :label="t('cms.media.keywords')" :error="errors.keywords ? t(`cms.errors.${errors.keywords}`) : undefined">
          <CmsKeywordsInput v-model="selected.keywords" :suggestions="keywords.map(item => item.keyword)" data-testid="media-keywords" />
        </UFormField>
        <div class="flex flex-wrap gap-2">
          <UButton size="sm" @click="saveDetails">{{ t('common.save') }}</UButton>
          <UButton size="sm" variant="outline" icon="heroicons:arrow-path" @click="replaceInput?.click()">{{ t('cms.media.replace') }}</UButton>
          <input ref="replaceInput" type="file" class="sr-only" :accept="selected.mime" @change="replace">
          <UButton v-if="authStore.can('cms.delete')" size="sm" color="error" variant="ghost" icon="heroicons:trash" @click="remove">{{ t('common.delete') }}</UButton>
        </div>
        <p class="text-sm text-header-600 dark:text-header-300">{{ t('cms.media.replace_help') }}</p>
      </aside>
    </div>

    <CmsMediaUploadDialog
      :files="pendingFiles"
      :albums="albums"
      :album-id="filters.album ? Number(filters.album) : null"
      @close="pendingFiles = []"
      @uploaded="onUploaded"
    />

    <Teleport to="body">
      <button
        v-if="zoomed && selected"
        ref="zoomOverlay"
        type="button"
        class="fixed inset-0 z-9999 flex cursor-zoom-out! items-center justify-center bg-black/85 p-4"
        :aria-label="t('common.close')"
        data-testid="media-zoomed"
        @click="zoomed = false"
        @keydown.esc="zoomed = false"
      >
        <img :src="mediaSrc(selected.url, legacyBaseUrl)" :alt="selected.alt_fr" class="max-h-full max-w-full object-contain">
      </button>
    </Teleport>

    <AdminModal :open="albumOpen" :title="t('cms.media.new_album')" @close="albumOpen = false">
      <form class="space-y-3" @submit.prevent="createAlbum">
        <UFormField :label="t('cms.fields.title')"><UInput v-model="albumTitle" class="w-full" autofocus /></UFormField>
        <UButton type="submit">{{ t('common.save') }}</UButton>
      </form>
    </AdminModal>
  </div>
</template>
