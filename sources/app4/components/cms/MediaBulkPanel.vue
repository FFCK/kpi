<script setup lang="ts">
import type { CmsAlbum, CmsMedia, CmsMediaBulkUpdate } from '~/types/cms'
import { commonValue, validationErrors } from '~/utils/cms'

// Bulk edit of the checked media (PAGE_CMS.md § 4, ADM-CMS-24): a field shows the value shared by the whole selection,
// or stays empty with « Valeurs multiples » ; only the fields the user changed are sent.
const props = defineProps<{ selection: CmsMedia[], albums: CmsAlbum[] }>()
const emit = defineEmits<{ saved: [], clear: [] }>()
const { t } = useI18n()
const toast = useToast()
const cms = useCmsApi()

type TextField = 'alt_fr' | 'alt_en' | 'credit'
const TEXT_FIELDS: readonly TextField[] = ['alt_fr', 'alt_en', 'credit']
const NO_ALBUM = 'none'
const MIXED = 'mixed'

const texts = reactive<Record<TextField, string>>({ alt_fr: '', alt_en: '', credit: '' })
const album = ref(MIXED)
const changed = ref(new Set<TextField | 'album_id'>())
const errors = ref<Record<string, string>>({})
const saving = ref(false)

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
  errors.value = {}
  saving.value = true
  try {
    const { updated } = await cms.bulkUpdateMedia(update)
    changed.value = new Set()
    toast.add({ title: t('common.success'), description: t('cms.media.bulk_saved', { n: updated }, updated), color: 'success', duration: 3000 })
    emit('saved')
  } catch (failure) {
    errors.value = validationErrors(failure)
  } finally {
    saving.value = false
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
    <p v-if="errors.ids" class="text-sm text-error-600">{{ fieldError('ids') }}</p>
    <div class="flex flex-wrap gap-2">
      <UButton size="sm" :loading="saving" :disabled="changed.size === 0" @click="save">{{ t('common.save') }}</UButton>
      <UButton size="sm" variant="outline" @click="emit('clear')">{{ t('cms.media.clear_selection') }}</UButton>
    </div>
  </aside>
</template>
