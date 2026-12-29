<script setup lang="ts">
import { albumPath, albumsApiPath, type AlbumSummary } from '~/utils/photos'

// Public photo albums, by title, descending (PAGE_PHOTOS.md § 2, PHO-03).
const { t, locale } = useI18n()
const localePath = useLocalePath()
const api2 = useApi2()

const { data: albums, error } = await useAsyncData(
  () => `albums:${locale.value}`,
  () => api2<AlbumSummary[]>(albumsApiPath(locale.value)),
)

useSeoMeta({ title: () => t('photos.title'), description: () => t('photos.description') })
</script>

<template>
  <div class="space-y-6 pb-8">
    <SitePageHeading :title="$t('photos.title')" />
    <p v-if="error || !albums" class="text-kpi-red-600" data-testid="albums-unavailable">{{ $t('photos.unavailable') }}</p>
    <p v-else-if="albums.length === 0" data-testid="albums-empty">{{ $t('photos.empty') }}</p>
    <ul v-else class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
      <li v-for="album in albums" :key="album.slug" data-testid="album-card">
        <NuxtLink :to="localePath(albumPath(album.slug))" class="group block">
          <ContentImage :media="album.cover" :width="768" sizes="(min-width: 1024px) 33vw, (min-width: 640px) 50vw, 100vw" class="aspect-4/3 w-full rounded object-cover" />
          <h2 class="mt-2 text-xl font-semibold group-hover:underline">{{ album.title }}</h2>
        </NuxtLink>
        <p class="text-sm text-muted">{{ $t('photos.count', { n: album.count }, album.count) }}</p>
      </li>
    </ul>
  </div>
</template>
