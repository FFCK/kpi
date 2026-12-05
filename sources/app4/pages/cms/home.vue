<script setup lang="ts">
import type { CmsAlbum, CmsArticleSummary, CmsHomeBlock, CmsMedia } from '~/types/cms'
import { moveItem, validationErrors } from '~/utils/cms'

// Home blocks of the public site (PAGE_CMS.md § 5, PAGE_CONTENT.md § 4): enable, order and configure alert,
// featured articles, latest news, partners and photo of the day.
definePageMeta({ layout: 'admin', middleware: ['auth', 'editorial'], editorialAdmin: true })

const { t } = useI18n()
const toast = useToast()
const cms = useCmsApi()
const blocks = ref<CmsHomeBlock[]>([])
const articles = ref<CmsArticleSummary[]>([])
const albums = ref<CmsAlbum[]>([])
const errors = ref<Record<string, string>>({})
const saving = ref(false)
const pickerFor = ref<number | null>(null)
const MAX_FEATURED = 3
const levelItems = computed(() => (['info', 'important'] as const).map(value => ({ label: t(`cms.home.level.${value}`), value })))
const articleItems = computed(() => articles.value.map(article => ({ label: article.title, value: article.id })))
const albumItems = computed(() => albums.value.map(album => ({ label: t('cms.home.album_item', { title: album.title_fr, count: album.media_count }), value: album.id })))

function setPartnerLogo(block: CmsHomeBlock, media: CmsMedia) {
  const partner = block.config.partners?.[pickerFor.value ?? -1]
  if (partner) {
    partner.media_id = media.id
    partner.logo = media.thumbnail
  }
  pickerFor.value = null
}

async function save() {
  errors.value = {}
  saving.value = true
  try {
    blocks.value = await cms.saveHomeBlocks(blocks.value)
    toast.add({ title: t('common.success'), description: t('cms.saved'), color: 'success', duration: 3000 })
  } catch (failure) {
    errors.value = validationErrors(failure)
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  const [loaded, published, mediaAlbums] = await Promise.all([cms.homeBlocks(), cms.articles({ status: 'published', page: 1 }), cms.albums()])
  blocks.value = loaded
  articles.value = published.items
  albums.value = mediaAlbums
})
</script>

<template>
  <div class="space-y-4">
    <h1 class="text-2xl font-bold text-header-900 dark:text-header-50">{{ t('cms.home.title') }}</h1>
    <p class="text-sm text-header-600 dark:text-header-300">{{ t('cms.home.help') }}</p>
    <ol class="space-y-3">
      <li v-for="(block, index) in blocks" :key="block.id" class="space-y-3 rounded-lg bg-white dark:bg-header-900 p-4 shadow" :data-block="block.kind">
        <div class="flex items-center gap-2">
          <UButton size="sm" variant="ghost" icon="heroicons:chevron-up" :disabled="index === 0" :aria-label="t('cms.move_up')" @click="blocks = moveItem(blocks, index, -1)" />
          <UButton size="sm" variant="ghost" icon="heroicons:chevron-down" :disabled="index === blocks.length - 1" :aria-label="t('cms.move_down')" @click="blocks = moveItem(blocks, index, 1)" />
          <h2 class="flex-1 font-semibold">{{ t(`cms.home.kind.${block.kind}`) }}</h2>
          <USwitch v-model="block.enabled" :label="t('cms.home.enabled')" />
        </div>

        <template v-if="block.kind === 'alert'">
          <div class="grid gap-3 sm:grid-cols-3">
            <UFormField :label="t('cms.home.alert_level')"><USelect v-model="block.config.level" :items="levelItems" class="w-full" /></UFormField>
            <UFormField :label="t('cms.home.from')" :error="errors[`blocks.${index}.from`] ? t('cms.errors.invalid') : undefined"><UInput :model-value="block.config.from ?? ''" type="date" class="w-full" @update:model-value="block.config.from = String($event) || null" /></UFormField>
            <UFormField :label="t('cms.home.to')" :error="errors[`blocks.${index}.to`] ? t('cms.errors.invalid') : undefined"><UInput :model-value="block.config.to ?? ''" type="date" class="w-full" @update:model-value="block.config.to = String($event) || null" /></UFormField>
          </div>
          <UFormField :label="t('cms.home.alert_text_fr')"><UTextarea v-model="block.config.text_fr" class="w-full" :rows="2" maxlength="500" /></UFormField>
          <UFormField :label="t('cms.home.alert_text_en')"><UTextarea v-model="block.config.text_en" class="w-full" :rows="2" maxlength="500" /></UFormField>
        </template>

        <UFormField v-else-if="block.kind === 'featured'" :label="t('cms.home.featured_articles', { max: MAX_FEATURED })" :error="errors[`blocks.${index}.articles`] ? t(`cms.errors.${errors[`blocks.${index}.articles`]}`) : undefined">
          <USelectMenu v-model="block.config.articles" :items="articleItems" value-key="value" multiple class="w-full" :placeholder="t('cms.home.pick_articles')" />
        </UFormField>

        <UFormField v-else-if="block.kind === 'latest_news'" :label="t('cms.home.latest_count')">
          <UInputNumber v-model="block.config.count" :min="1" :max="12" class="w-32" />
        </UFormField>

        <template v-else-if="block.kind === 'partners'">
          <CmsPartnerRow
            v-for="(partner, partnerIndex) in block.config.partners ?? []"
            :key="partnerIndex"
            :model-value="partner"
            :errors="errors"
            :prefix="`blocks.${index}.partners.${partnerIndex}`"
            @pick="pickerFor = partnerIndex"
            @remove="block.config.partners!.splice(partnerIndex, 1)"
          />
          <UButton size="sm" variant="outline" icon="heroicons:plus" @click="(block.config.partners ??= []).push({ name: '', url: '', media_id: null, logo: null })">{{ t('cms.home.add_partner') }}</UButton>
          <CmsMediaPicker :open="pickerFor !== null" type="image" @close="pickerFor = null" @select="setPartnerLogo(block, $event)" />
        </template>

        <template v-else-if="block.kind === 'photo_of_day'">
          <UFormField :label="t('cms.home.photo_albums')" :help="t('cms.home.photo_help')" :error="errors[`blocks.${index}.albums`] ? t('cms.errors.invalid') : undefined">
            <USelectMenu v-model="block.config.albums" :items="albumItems" value-key="value" multiple class="w-full" :placeholder="t('cms.home.pick_albums')" data-testid="photo-of-day-albums" />
          </UFormField>
        </template>
      </li>
    </ol>
    <UButton :loading="saving" @click="save">{{ t('common.save') }}</UButton>
  </div>
</template>
