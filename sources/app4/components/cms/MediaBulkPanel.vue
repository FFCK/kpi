<script setup lang="ts">
import type { CmsAlbum, CmsMedia, CmsMediaBulkDeleteResult, CmsMediaBulkUpdate } from '~/types/cms'
import { commonValue, validationErrors } from '~/utils/cms'

// Bulk edit of the checked media (PAGE_CMS.md § 4, ADM-CMS-24): a field shows the value shared by the whole selection,
// or stays empty with « Valeurs multiples » ; only the fields the user changed are sent. Keywords (ADM-CMS-27): those
// of the selection are listed with how many media bear them, each can be removed from all; new ones are added to all.
// Content administrators can also delete the selection once confirmed; media in use are kept (ADM-CMS-25).
const props = defineProps<{ selection: CmsMedia[], albums: CmsAlbum[] }>()
const emit = defineEmits<{ saved: [], clear: [], deleted: [result: CmsMediaBulkDeleteResult] }>()
const { t } = useI18n()
const toast = useToast()
const cms = useCmsApi()
const { keywords: knownKeywords } = useMediaKeywords()
const authStore = useAuthStore()

type TextField = 'alt_fr' | 'alt_en' | 'credit'
const TEXT_FIELDS: readonly TextField[] = ['alt_fr', 'alt_en', 'credit']
const NO_ALBUM = 'none'
const MIXED = 'mixed'

const texts = reactive<Record<TextField, string>>({ alt_fr: '', alt_en: '', credit: '' })
const album = ref(MIXED)
const changed = ref(new Set<TextField | 'album_id'>())
const keywordsAdd = ref<string[]>([])
const keywordsRemove = ref(new Set<string>())
/** Keywords of the selection, with the number of selected media that bear each. */
const selectionKeywords = computed(() => {
  const counts = new Map<string, number>()
  for (const media of props.selection) {
    for (const keyword of media.keywords ?? []) counts.set(keyword, (counts.get(keyword) ?? 0) + 1)
  }
  return [...counts].sort(([a], [b]) => a.localeCompare(b, 'fr')).map(([keyword, count]) => ({ keyword, count }))
})
const hasChanges = computed(() => changed.value.size > 0 || keywordsAdd.value.length > 0 || keywordsRemove.value.size > 0)

function toggleRemoval(keyword: string) {
  if (keywordsRemove.value.has(keyword)) keywordsRemove.value.delete(keyword)
  else keywordsRemove.value.add(keyword)
  keywordsRemove.value = new Set(keywordsRemove.value)
}
const errors = ref<Record<string, string>>({})
const saving = ref(false)
const confirmingDelete = ref(false)
const deleting = ref(false)

const sharedAlbum = computed(() => commonValue(props.selection, 'album_id'))
const albumChoices = computed(() => [
  ...(sharedAlbum.value === undefined ? [{ label: t('cms.media.multiple_values'), value: MIXED }] : []),
  { label: t('cms.media.no_album'), value: NO_ALBUM },
  ...props.albums.map(item => ({ label: item.title_fr, value: String(item.id) })),
])

const isMixed = (field: TextField) => commonValue(props.selection, field) === undefined

/** Shows the shared values, keeping what the user is typing. */
function refresh() {
  for (const field of TEXT_FIELDS) {
    if (!changed.value.has(field)) texts[field] = commonValue(props.selection, field) ?? ''
  }
  if (!changed.value.has('album_id')) {
    album.value = sharedAlbum.value === undefined ? MIXED : sharedAlbum.value === null ? NO_ALBUM : String(sharedAlbum.value)
  }
}

function editText(field: TextField, value: string) {
  texts[field] = value
  changed.value.add(field)
}

function editAlbum(value: string) {
  album.value = value
  if (value !== MIXED) changed.value.add('album_id')
}

async function save() {
  const update: CmsMediaBulkUpdate = { ids: props.selection.map(media => media.id) }
  for (const field of TEXT_FIELDS) {
    if (changed.value.has(field)) update[field] = texts[field]
  }
  if (changed.value.has('album_id')) update.album_id = album.value === NO_ALBUM ? null : Number(album.value)
  if (keywordsAdd.value.length > 0) update.keywords_add = keywordsAdd.value
  if (keywordsRemove.value.size > 0) update.keywords_remove = [...keywordsRemove.value]
  errors.value = {}
  saving.value = true
  try {
    const { updated } = await cms.bulkUpdateMedia(update)
    changed.value = new Set()
    keywordsAdd.value = []
    keywordsRemove.value = new Set()
    toast.add({ title: t('common.success'), description: t('cms.media.bulk_saved', { n: updated }, updated), color: 'success', duration: 3000 })
    emit('saved')
  } catch (failure) {
    errors.value = validationErrors(failure)
  } finally {
    saving.value = false
  }
}

async function deleteSelection() {
  deleting.value = true
  try {
    const result = await cms.bulkDeleteMedia(props.selection.map(media => media.id))
    confirmingDelete.value = false
    if (result.deleted > 0) toast.add({ title: t('common.success'), description: t('cms.media.bulk_deleted', { n: result.deleted }, result.deleted), color: 'success', duration: 3000 })
    if (result.in_use.length > 0) toast.add({ title: t('common.warning'), description: t('cms.media.bulk_in_use', { n: result.in_use.length }, result.in_use.length), color: 'warning', duration: 8000 })
    emit('deleted', result)
  } catch (failure) {
    confirmingDelete.value = false
    errors.value = validationErrors(failure)
  } finally {
    deleting.value = false
  }
}

const fieldError = (field: string) => (errors.value[field] ? t(`cms.errors.${errors.value[field]}`) : undefined)

watch(() => props.selection, refresh, { immediate: true })
</script>

<template>
  <aside class="space-y-3 rounded-lg bg-white p-4 shadow dark:bg-header-900" data-testid="media-bulk">
    <p class="font-medium">{{ t('cms.media.selected', { n: selection.length }, selection.length) }}</p>
    <p class="text-sm text-header-600 dark:text-header-300">{{ t('cms.media.bulk_help') }}</p>
    <UFormField v-for="field in TEXT_FIELDS" :key="field" :label="t(`cms.media.${field}`)" :error="fieldError(field)">
      <UInput
        :model-value="texts[field]"
        :placeholder="isMixed(field) && !changed.has(field) ? t('cms.media.multiple_values') : undefined"
        class="w-full"
        :data-testid="`media-bulk-${field}`"
        @update:model-value="editText(field, String($event ?? ''))"
      />
    </UFormField>
    <UFormField :label="t('cms.media.album')" :error="fieldError('album_id')">
      <USelect :model-value="album" :items="albumChoices" class="w-full" data-testid="media-bulk-album" @update:model-value="editAlbum(String($event))" />
    </UFormField>
    <UFormField :label="t('cms.media.keywords')" :error="fieldError('keywords_add') ?? fieldError('keywords_remove')">
      <ul v-if="selectionKeywords.length > 0" class="mb-2 flex flex-wrap gap-1" data-testid="media-bulk-keywords">
        <li v-for="{ keyword, count } in selectionKeywords" :key="keyword">
          <UButton
            size="xs"
            :color="keywordsRemove.has(keyword) ? 'error' : 'primary'"
            :variant="keywordsRemove.has(keyword) ? 'outline' : 'soft'"
            :trailing-icon="keywordsRemove.has(keyword) ? 'heroicons:arrow-uturn-left' : 'heroicons:x-mark'"
            :class="{ 'line-through': keywordsRemove.has(keyword) }"
            :aria-label="t(keywordsRemove.has(keyword) ? 'cms.media.keyword_keep' : 'cms.media.keyword_remove_all', { keyword })"
            :aria-pressed="keywordsRemove.has(keyword)"
            @click="toggleRemoval(keyword)"
          >{{ keyword }} ({{ count }}/{{ selection.length }})</UButton>
        </li>
      </ul>
      <CmsKeywordsInput
        v-model="keywordsAdd"
        :suggestions="knownKeywords.map(item => item.keyword)"
        :label="t('cms.media.keywords_add')"
        data-testid="media-bulk-keywords-add"
      />
    </UFormField>
    <p v-if="errors.ids" class="text-sm text-error-600">{{ fieldError('ids') }}</p>
    <div class="flex flex-wrap gap-2">
      <UButton size="sm" :loading="saving" :disabled="!hasChanges" @click="save">{{ t('common.save') }}</UButton>
      <UButton size="sm" variant="outline" @click="emit('clear')">{{ t('cms.media.clear_selection') }}</UButton>
      <UButton v-if="authStore.can('cms.delete')" size="sm" color="error" variant="ghost" icon="heroicons:trash" @click="confirmingDelete = true">{{ t('common.delete_selected') }}</UButton>
    </div>
    <AdminConfirmModal
      :open="confirmingDelete"
      :title="t('cms.media.delete_confirm', { n: selection.length }, selection.length)"
      :message="t('cms.media.delete_confirm_help')"
      :confirm-text="t('common.delete')"
      :cancel-text="t('common.cancel')"
      :loading="deleting"
      @close="confirmingDelete = false"
      @confirm="deleteSelection"
    />
  </aside>
</template>
