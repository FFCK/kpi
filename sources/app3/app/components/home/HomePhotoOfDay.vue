<script setup lang="ts">
import type { PhotoOfDayBlock } from '~/utils/home'
import { creditLabel } from '~/utils/news'

// Photo of the day, below the latest news (PAGE_CONTENT.md § 4, CNT-10): drawn by api2 from the enabled albums,
// with its caption (alternative text of the media) and credit.
const props = defineProps<{ block: PhotoOfDayBlock }>()
const credit = computed(() => creditLabel(props.block.photo.credit))
</script>

<template>
  <section aria-labelledby="home-photo-of-day" class="mt-8 first:mt-0" data-testid="home-photo-of-day">
    <h2 id="home-photo-of-day" class="mb-3.5 text-[1.875rem] leading-none text-kpi-blue-700">{{ $t('home.photoOfDay') }}</h2>
    <figure class="space-y-2">
      <ContentImage :media="block.photo" :width="960" sizes="(min-width: 1024px) 60vw, 100vw" class="w-full rounded object-cover" />
      <figcaption class="flex flex-wrap justify-between gap-x-4 gap-y-1 text-sm text-muted">
        <span>{{ block.photo.alt || block.album }}</span>
        <span v-if="credit" data-testid="photo-credit">{{ credit }}</span>
      </figcaption>
    </figure>
  </section>
</template>
