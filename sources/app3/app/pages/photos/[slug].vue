<script setup lang="ts">
import { PHOTOS_PATH, albumApiPath, albumPath, galleryOfAlbum, photoIndex, type Album } from '~/utils/photos'

// Thumbnails of a public album and its viewer (PAGE_PHOTOS.md § 2, PHO-04 to PHO-06).
const route = useRoute()
const { t, locale } = useI18n()
const localePath = useLocalePath()
const { legacyBaseUrl } = useRuntimeConfig().public

const slug = computed(() => String(route.params.slug))
if (albumApiPath(slug.value, locale.value) === null) {
  throw createError({ statusCode: 404, fatal: true })
}
const { data: album, error } = await useApiResource<Album>(() => albumApiPath(slug.value, locale.value))

const images = computed(() => galleryOfAlbum(album.value?.media ?? [], legacyBaseUrl))
const opened = ref<number | null>(null)
// The viewer is a modal dialog: it can only be opened by the browser.
onMounted(() => {
  opened.value = photoIndex(album.value?.media ?? [], route.query.photo)
})

const breadcrumb = computed(() => [
  { label: t('nav.home'), to: localePath('/') },
  { label: t('photos.title'), to: localePath(PHOTOS_PATH) },
  { label: album.value?.title ?? '' },
])

const absoluteUrl = useAbsoluteUrl()
const albumUrl = (photoId?: number) => absoluteUrl(albumPath(slug.value, photoId))
const photoTitle = (position: number) => album.value?.media[position]?.alt || album.value?.title || ''

// A shared link previews the photo it points at, else the first one of the album (PHO-10).
const linked = computed(() => photoIndex(album.value?.media ?? [], route.query.photo))
const preview = computed(() => album.value?.media[linked.value ?? 0])

useSeoMeta({
  title: () => album.value?.title,
  description: () => t('photos.description'),
  ogTitle: () => photoTitle(linked.value ?? -1),
  ogUrl: () => albumUrl(linked.value === null ? undefined : preview.value?.id),
  ogImage: () => images.value[linked.value ?? 0]?.src,
  ogImageAlt: () => preview.value?.alt,
  twitterCard: 'summary_large_image',
})
</script>

<template>
  <div class="space-y-4 pb-8">
    <SiteBreadcrumb :items="breadcrumb" />
    <p v-if="error || !album" class="text-kpi-red-600" data-testid="albums-unavailable">{{ $t('photos.unavailable') }}</p>
    <template v-else>
      <UButton :to="localePath(PHOTOS_PATH)" color="neutral" variant="link" icon="i-heroicons-arrow-left" :label="$t('photos.backToAlbums')" class="px-0" data-testid="albums-back" />
      <SitePageHeading :title="album.title" :intro="$t('photos.count', { n: album.media.length }, album.media.length)" />
      <SiteShare :url="albumUrl()" :title="album.title" />
      <p v-if="album.media.length === 0" data-testid="albums-empty">{{ $t('photos.empty') }}</p>
      <ul v-else class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
        <li v-for="(photo, index) in album.media" :key="photo.id">
          <button
            type="button"
            class="block w-full cursor-zoom-in"
            :aria-label="$t('photos.open', { index: index + 1, count: album.media.length })"
            data-testid="album-photo"
            @click="opened = index"
          >
            <ContentImage :media="photo" :width="320" sizes="(min-width: 1024px) 20vw, (min-width: 640px) 33vw, 50vw" class="aspect-square w-full rounded object-cover" />
          </button>
        </li>
      </ul>
      <ContentGallery v-model="opened" :images="images" album>
        <template #actions="{ index }">
          <SiteShare :key="album.media[index]?.id" :url="albumUrl(album.media[index]?.id)" :title="photoTitle(index)" in-viewer />
        </template>
      </ContentGallery>
    </template>
  </div>
</template>
