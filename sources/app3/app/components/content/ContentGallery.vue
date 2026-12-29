<script setup lang="ts">
// Image viewer of an article (PAGE_NEWS.md § 2.2.4, NEWS-07) and of a photo album (PAGE_PHOTOS.md § 2): native modal
// dialog (focus kept inside, rest of the page inert), arrows or swipe to browse, Escape to close; focus returns to the
// image that opened it. Credit under the image (NEWS-12). `album` adds the caption, the thumbnail strip and the slideshow.
import type { GalleryImage } from '~/utils/content'
import { SLIDESHOW_INTERVAL_MS, swipeStep } from '~/utils/photos'

const props = defineProps<{ images: GalleryImage[], album?: boolean }>()
const index = defineModel<number | null>({ required: true })

const dialog = useTemplateRef<HTMLDialogElement>('dialog')
const current = computed(() => (index.value === null ? null : props.images[index.value] ?? null))
let opener: HTMLElement | null = null
const playing = ref(false)
let timer: ReturnType<typeof setInterval> | null = null
let touchStart: { x: number, y: number } | null = null

function stopSlideshow() {
  if (timer) {
    clearInterval(timer)
    timer = null
  }
  playing.value = false
}

function toggleSlideshow() {
  if (playing.value) {
    stopSlideshow()
    return
  }
  playing.value = true
  timer = setInterval(() => move(1), SLIDESHOW_INTERVAL_MS)
}

onBeforeUnmount(stopSlideshow)

watch(index, async (value, previous) => {
  if (value === null) {
    stopSlideshow()
  }
  await nextTick()
  if (value !== null && previous === null) {
    opener = document.activeElement instanceof HTMLElement ? document.activeElement : null
    if (dialog.value && !dialog.value.open) {
      dialog.value.showModal()
    }
  } else if (value === null && dialog.value?.open) {
    dialog.value.close()
  }
})

function close() {
  index.value = null
  opener?.focus()
}

function move(step: number) {
  if (index.value !== null && props.images.length > 0) {
    index.value = (index.value + step + props.images.length) % props.images.length
  }
}

function onTouchStart(event: TouchEvent) {
  const touch = event.touches[0]
  touchStart = touch ? { x: touch.clientX, y: touch.clientY } : null
}

function onTouchEnd(event: TouchEvent) {
  const touch = event.changedTouches[0]
  if (touchStart && touch) {
    const step = swipeStep(touch.clientX - touchStart.x, touch.clientY - touchStart.y)
    if (step !== 0) {
      move(step)
    }
  }
  touchStart = null
}

function onKeydown(event: KeyboardEvent) {
  const steps: Record<string, number> = { ArrowRight: 1, ArrowLeft: -1 }
  if (event.key === 'Escape') {
    event.preventDefault()
    close()
  } else if (event.key in steps) {
    event.preventDefault()
    move(steps[event.key]!)
  }
}
</script>

<template>
  <dialog
    ref="dialog"
    :aria-label="$t('news.gallery')"
    class="m-auto max-h-none max-w-none bg-transparent p-0"
    :class="album ? 'backdrop:bg-black/95' : 'backdrop:bg-black/85'"
    data-testid="gallery"
    @keydown="onKeydown"
    @cancel.prevent="close"
    @touchstart.passive="onTouchStart"
    @touchend.passive="onTouchEnd"
  >
    <div v-if="current" class="flex h-dvh w-dvw flex-col items-center justify-center gap-3 p-4 text-white">
      <img
        :src="current.src"
        :alt="current.alt"
        class="max-w-full object-contain"
        :class="album ? 'min-h-0 flex-1' : 'max-h-[80dvh]'"
        data-testid="gallery-image"
      >
      <p v-if="album && current.alt" class="text-center" data-testid="gallery-caption">{{ current.alt }}</p>
      <p v-if="current.credit" class="text-sm opacity-80" data-testid="gallery-credit">{{ current.credit }}</p>
      <p class="text-sm" aria-live="polite">{{ $t('news.galleryPosition', { index: (index ?? 0) + 1, count: images.length }) }}</p>
      <div class="flex gap-2">
        <UButton v-if="images.length > 1" color="neutral" variant="subtle" icon="i-heroicons-arrow-left" :aria-label="$t('news.galleryPrevious')" data-testid="gallery-previous" @click="move(-1)" />
        <UButton
          v-if="album"
          color="neutral"
          variant="subtle"
          icon="i-heroicons-squares-2x2"
          :label="$t('photos.backToAlbum')"
          autofocus
          data-testid="gallery-close"
          @click="close"
        />
        <UButton v-else color="neutral" variant="subtle" icon="i-heroicons-x-mark" :aria-label="$t('news.galleryClose')" autofocus data-testid="gallery-close" @click="close" />
        <UButton v-if="images.length > 1" color="neutral" variant="subtle" icon="i-heroicons-arrow-right" :aria-label="$t('news.galleryNext')" data-testid="gallery-next" @click="move(1)" />
        <UButton
          v-if="album && images.length > 1"
          color="neutral"
          variant="subtle"
          :icon="playing ? 'i-heroicons-pause' : 'i-heroicons-play'"
          :aria-label="$t(playing ? 'photos.slideshowPause' : 'photos.slideshowPlay')"
          :aria-pressed="playing"
          data-testid="gallery-slideshow"
          @click="toggleSlideshow"
        />
        <!-- Actions on the image on screen: using one stops the slideshow. -->
        <div v-if="$slots.actions" @click.capture="stopSlideshow">
          <slot name="actions" :index="index ?? 0" />
        </div>
      </div>
      <ul v-if="album && images.length > 1" class="flex max-w-full shrink-0 gap-2 overflow-x-auto p-1" :aria-label="$t('photos.thumbnails')">
        <li v-for="(image, position) in images" :key="position" class="shrink-0">
          <button
            type="button"
            class="block cursor-pointer rounded opacity-60 hover:opacity-100 aria-current:opacity-100 aria-current:ring-2 aria-current:ring-white"
            :aria-current="position === index ? 'true' : undefined"
            :aria-label="$t('news.galleryPosition', { index: position + 1, count: images.length })"
            data-testid="gallery-thumbnail"
            @click="index = position"
          >
            <img :src="image.thumbnail ?? image.src" alt="" class="h-14 w-20 rounded object-cover" loading="lazy">
          </button>
        </li>
      </ul>
    </div>
  </dialog>
</template>
