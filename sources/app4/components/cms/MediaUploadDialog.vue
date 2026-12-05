<script setup lang="ts">
import type { CmsAlbum } from '~/types/cms'
import { formatBytes, validationErrors } from '~/utils/cms'

// Upload dialog of the media library (PAGE_CMS.md § 4, ADM-CMS-22/23): the album, alternative texts, credit and photo
// reduction chosen here apply to every file. The album titles fill the alternative texts as long as they are untouched.
const props = defineProps<{ files: File[], albums: CmsAlbum[], albumId: number | null }>()
const emit = defineEmits<{ close: [], uploaded: [count: number] }>()
const { t, locale } = useI18n()
const toast = useToast()
const cms = useCmsApi()

const NO_ALBUM = 'none'
const album = ref(NO_ALBUM)
const altFr = ref('')
const altEn = ref('')
const credit = ref('')
const resize = ref(true)
const errors = ref<Record<string, string>>({})
const uploading = ref(false)
/** Texts last filled from an album: replaced on the next album change only if the user left them as they were. */
let filled = { fr: '', en: '' }

const open = computed(() => props.files.length > 0)
const albumChoices = computed(() => [{ label: t('cms.media.no_album'), value: NO_ALBUM }, ...props.albums.map(item => ({ label: item.title_fr, value: String(item.id) }))])
const hasImages = computed(() => props.files.some(file => file.type.startsWith('image/')))

function fillFromAlbum(value: string) {
  const chosen = props.albums.find(item => String(item.id) === value)
  const titles = { fr: chosen?.title_fr ?? '', en: chosen?.title_en ?? '' }
  if (altFr.value === filled.fr) altFr.value = titles.fr
  if (altEn.value === filled.en) altEn.value = titles.en
  filled = titles
}

function reset() {
  altFr.value = ''
  altEn.value = ''
  credit.value = ''
  resize.value = true
  errors.value = {}
  filled = { fr: '', en: '' }
  album.value = props.albumId === null ? NO_ALBUM : String(props.albumId)
  fillFromAlbum(album.value)
}

async function send() {
  errors.value = {}
  if (hasImages.value && !altFr.value.trim()) {
    errors.value = { alt_fr: 'required' }
    return
  }
  const meta = {
    alt_fr: altFr.value, alt_en: altEn.value, credit: credit.value, resize: resize.value ? '1' : '0',
    ...(album.value === NO_ALBUM ? {} : { album_id: album.value }),
  }
  uploading.value = true
  let sent = 0
  try {
    for (const file of props.files) {
      try {
        await cms.uploadMedia(file, meta)
        sent++
      } catch (failure) {
        const code = validationErrors(failure).file
        toast.add({ title: file.name, description: code ? t(`cms.errors.file_${code}`) : t('common.error'), color: 'error', duration: 5000 })
      }
    }
  } finally {
    uploading.value = false
  }
  if (sent > 0) toast.add({ title: t('common.success'), description: t('cms.media.uploaded', { n: sent }, sent), color: 'success', duration: 3000 })
  emit('uploaded', sent)
}

watch(album, fillFromAlbum)
watch(open, (isOpen) => { if (isOpen) reset() }, { immediate: true })
</script>

<template>
  <AdminModal :open="open" :title="t('cms.media.upload_title', { n: files.length }, files.length)" max-width="lg" @close="emit('close')">
    <form class="space-y-3" data-testid="media-upload-dialog" @submit.prevent="send">
      <ul class="max-h-32 space-y-1 overflow-y-auto text-sm" data-testid="media-upload-files">
        <li v-for="file in files" :key="file.name + file.size" class="flex justify-between gap-3">
          <span class="truncate">{{ file.name }}</span>
          <span class="shrink-0 text-header-600 dark:text-header-300">{{ formatBytes(file.size, locale === 'en' ? 'en-GB' : 'fr-FR') }}</span>
        </li>
      </ul>
      <p class="text-sm text-header-600 dark:text-header-300">{{ t('cms.media.applies_to_all') }}</p>
      <UFormField :label="t('cms.media.album')">
        <USelect v-model="album" :items="albumChoices" class="w-full" data-testid="media-upload-album" />
      </UFormField>
      <UFormField :label="t('cms.media.alt_fr')" :required="hasImages" :error="errors.alt_fr ? t(`cms.errors.${errors.alt_fr}`) : undefined">
        <UInput v-model="altFr" class="w-full" data-testid="media-upload-alt-fr" />
      </UFormField>
      <UFormField :label="t('cms.media.alt_en')">
        <UInput v-model="altEn" class="w-full" data-testid="media-upload-alt-en" />
      </UFormField>
      <UFormField :label="t('cms.media.credit')">
        <UInput v-model="credit" class="w-full" data-testid="media-upload-credit" />
      </UFormField>
      <UCheckbox v-model="resize" :label="t('cms.media.resize')" :description="t('cms.media.resize_help')" data-testid="media-upload-resize" />
      <div class="flex justify-end gap-2">
        <UButton variant="outline" :disabled="uploading" @click="emit('close')">{{ t('common.cancel') }}</UButton>
        <UButton type="submit" icon="heroicons:arrow-up-tray" :loading="uploading">{{ t('cms.media.upload') }}</UButton>
      </div>
    </form>
  </AdminModal>
</template>
