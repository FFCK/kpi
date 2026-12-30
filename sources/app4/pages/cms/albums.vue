<script setup lang="ts">
import type { CmsAlbum } from '~/types/cms'
import { validationErrors } from '~/utils/cms'

// Albums of the media library (PAGE_CMS.md § 4 bis): elements by type, rename, publication on the Photos page of the
// site, and inclusion in the photo of the day of the home page (profiles 1–2, ADM-CMS-38).
definePageMeta({ layout: 'admin', middleware: ['auth', 'editorial'] })

const { t } = useI18n()
const toast = useToast()
const cms = useCmsApi()
const authStore = useAuthStore()
const canChoosePhotoOfDay = computed(() => authStore.can('cms.photoOfDay'))
const albums = ref<CmsAlbum[]>([])
const loading = ref(true)
const renamed = ref<CmsAlbum | null>(null)
const errors = ref<Record<string, string>>({})

async function publish(album: CmsAlbum, values: Partial<Pick<CmsAlbum, 'is_public' | 'in_photo_of_day'>>) {
  try {
    const saved = await cms.setAlbumPublication(album.id, values)
    albums.value = albums.value.map(item => (item.id === saved.id ? saved : item))
    toast.add({ title: t('common.success'), description: t('cms.saved'), color: 'success', duration: 2000 })
  } catch {
    toast.add({ title: t('common.error'), color: 'error', duration: 5000 })
  }
}

function startRename(album: CmsAlbum) {
  errors.value = {}
  renamed.value = { ...album }
}

async function rename() {
  if (!renamed.value) return
  const { id, slug, title_fr, title_en, cover_media_id } = renamed.value
  errors.value = {}
  try {
    await cms.saveAlbum({ id, slug, title_fr, title_en, cover_media_id })
    renamed.value = null
    albums.value = await cms.albums()
  } catch (failure) {
    errors.value = validationErrors(failure)
  }
}

onMounted(async () => {
  try {
    albums.value = await cms.albums()
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div>
    <h1 class="mb-2 text-2xl font-bold text-header-900 dark:text-header-50">{{ t('cms.albums.title') }}</h1>
    <p class="mb-6 text-sm text-header-600 dark:text-header-300">{{ t('cms.albums.help') }}</p>
    <div class="sticky-thead rounded-lg bg-white dark:bg-header-900 shadow">
      <table class="min-w-full divide-y divide-header-200 dark:divide-header-700 text-sm">
        <thead class="bg-header-50 dark:bg-header-900">
          <tr>
            <th class="px-4 py-2 text-left">{{ t('cms.fields.title') }}</th>
            <th class="px-4 py-2 text-right">{{ t('cms.albums.images') }}</th>
            <th class="px-4 py-2 text-right">{{ t('cms.albums.documents') }}</th>
            <th class="px-4 py-2 text-center">{{ t('cms.albums.public') }}</th>
            <th class="px-4 py-2 text-center">{{ t('cms.albums.photo_of_day') }}</th>
            <th class="px-4 py-2" />
          </tr>
        </thead>
        <tbody class="divide-y divide-header-200 dark:divide-header-700">
          <tr v-if="loading"><td colspan="6" class="px-4 py-6 text-center">{{ t('common.loading') }}</td></tr>
          <tr v-else-if="albums.length === 0"><td colspan="6" class="px-4 py-6 text-center">{{ t('cms.albums.empty') }}</td></tr>
          <tr v-for="album in albums" :key="album.id" class="hover:bg-header-50 dark:hover:bg-header-800" data-testid="album-row">
            <td class="px-4 py-2">
              <span class="font-medium">{{ album.title_fr }}</span>
              <span class="block font-mono text-xs text-header-600 dark:text-header-300">{{ album.slug }}</span>
            </td>
            <td class="px-4 py-2 text-right tabular-nums" data-testid="album-images">{{ album.image_count }}</td>
            <td class="px-4 py-2 text-right tabular-nums" data-testid="album-documents">{{ album.document_count }}</td>
            <td class="px-4 py-2">
              <USwitch
                class="justify-center"
                :model-value="album.is_public"
                :aria-label="t('cms.albums.public_of', { title: album.title_fr })"
                data-testid="album-public"
                @update:model-value="publish(album, { is_public: $event })"
              />
            </td>
            <td class="px-4 py-2">
              <USwitch
                class="justify-center"
                :model-value="album.in_photo_of_day"
                :disabled="!album.is_public || !canChoosePhotoOfDay"
                :aria-label="t('cms.albums.photo_of_day_of', { title: album.title_fr })"
                data-testid="album-photo-of-day"
                @update:model-value="publish(album, { in_photo_of_day: $event })"
              />
              <RightsBadge perm="cms.photoOfDay" />
            </td>
            <td class="px-4 py-2 text-right">
              <UButton
                size="sm" variant="ghost" icon="heroicons:pencil"
                :aria-label="t('cms.albums.rename_of', { title: album.title_fr })"
                data-testid="album-rename"
                @click="startRename(album)"
              />
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <AdminModal :open="renamed !== null" :title="t('cms.albums.rename')" focus-first-field @close="renamed = null">
      <form v-if="renamed" class="space-y-3" @submit.prevent="rename">
        <UFormField :label="t('cms.fields.title')" :error="errors.title_fr ? t(`cms.errors.${errors.title_fr}`) : undefined">
          <UInput v-model="renamed.title_fr" class="w-full" />
        </UFormField>
        <UFormField :label="t('cms.albums.title_en')">
          <UInput v-model="renamed.title_en" class="w-full" />
        </UFormField>
        <UButton type="submit">{{ t('common.save') }}</UButton>
      </form>
    </AdminModal>
  </div>
</template>
