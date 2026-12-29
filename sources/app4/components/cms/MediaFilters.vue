<script setup lang="ts">
import type { CmsAlbum, CmsMediaFilters, CmsMediaKeyword } from '~/types/cms'

// Search and filters of the media library and of the media picker (PAGE_CMS.md § 4, ADM-CMS-28): the search (file
// name, alternative text, album, keyword) is sent once typing pauses; type, album and keyword at once.
// `fixedType`: the picker of an image hides the type, which is imposed.
const filters = defineModel<CmsMediaFilters>({ required: true })
defineProps<{ albums: CmsAlbum[], keywords: CmsMediaKeyword[], fixedType?: boolean }>()
const { t } = useI18n()

const SEARCH_DELAY_MS = 300
const ALL = 'all'
// Album names are long: the list and the field grow to show them in full (ADM-CMS-40).
const FULL_NAMES = {
  content: 'z-50 w-auto min-w-(--reka-select-trigger-width) max-w-[calc(100vw-2rem)]',
  value: 'whitespace-normal',
  itemLabel: 'whitespace-normal',
}
const search = ref(filters.value.q)
let timer: ReturnType<typeof setTimeout> | undefined

function set(changes: Partial<CmsMediaFilters>) {
  filters.value = { ...filters.value, ...changes }
}

const select = (key: 'type' | 'album' | 'keyword') => computed({
  get: () => filters.value[key] || ALL,
  set: (value: string) => set({ [key]: value === ALL ? '' : value }),
})
const type = select('type')
const album = select('album')
const keyword = select('keyword')

watch(search, (value) => {
  clearTimeout(timer)
  timer = setTimeout(() => set({ q: value.trim() }), SEARCH_DELAY_MS)
})
watch(() => filters.value.q, (value) => { if (value !== search.value.trim()) search.value = value })
onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <div class="flex flex-wrap items-center gap-2" data-testid="media-filters">
    <UInput
      v-model="search"
      type="search"
      icon="heroicons:magnifying-glass"
      :placeholder="t('cms.media.search_placeholder')"
      :aria-label="t('cms.media.search')"
      class="min-w-56 flex-1"
      data-testid="media-search"
    />
    <!-- Not portalled: inside the picker, a list portalled to <body> would open under AdminModal (z-9999). -->
    <USelect
      v-if="!fixedType"
      v-model="type"
      :items="[{ label: t('cms.media.all_types'), value: ALL }, { label: t('cms.media.images'), value: 'image' }, { label: t('cms.media.documents'), value: 'document' }]"
      :portal="false"
      :ui="{ content: 'z-50' }"
      class="w-40"
      :aria-label="t('cms.media.type')"
      data-testid="media-filter-type"
    />
    <USelect
      v-model="album"
      :items="[{ label: t('cms.media.all_albums'), value: ALL }, ...albums.map(item => ({ label: `${item.title_fr} (${item.media_count})`, value: String(item.id) }))]"
      :portal="false"
      :ui="FULL_NAMES"
      class="min-w-52 max-w-full"
      :aria-label="t('cms.media.album')"
      data-testid="media-filter-album"
    />
    <USelect
      v-model="keyword"
      :items="[{ label: t('cms.media.all_keywords'), value: ALL }, ...keywords.filter(item => item.count > 0).map(item => ({ label: `${item.keyword} (${item.count})`, value: item.keyword }))]"
      :portal="false"
      :ui="{ content: 'z-50' }"
      class="w-52"
      :aria-label="t('cms.media.keyword')"
      data-testid="media-filter-keyword"
    />
  </div>
</template>
