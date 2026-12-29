<script setup lang="ts">
import { NEW_TAB_ATTRS } from '~/utils/links'
import { shareLinks } from '~/utils/share'

// Share a page of the site: article, editorial page, album or photo (PAGE_NEWS.md § 2.2.6, NEWS-05): the system share sheet (Web Share API) when the browser has
// one, otherwise plain links to the networks — no third-party script. Without JavaScript, `<details>` shows the links.
const props = defineProps<{ url: string, title: string, inViewer?: boolean }>()
const { trackEvent } = useMatomo()
const links = computed(() => shareLinks(props.url, props.title))
const canCopy = ref(false)
const copied = ref(false)

onMounted(() => {
  canCopy.value = typeof navigator.clipboard?.writeText === 'function'
})

async function onToggle(event: MouseEvent) {
  if (typeof navigator.share !== 'function') {
    return
  }
  event.preventDefault()
  try {
    await navigator.share({ url: props.url, title: props.title })
    trackEvent({ category: 'Partage', action: 'natif', name: props.url })
  } catch {
    // Closed by the visitor: nothing to do.
  }
}

async function copy() {
  await navigator.clipboard.writeText(props.url)
  copied.value = true
}
</script>

<template>
  <details class="group relative inline-block" data-testid="share">
    <summary class="flex cursor-pointer list-none items-center gap-1 rounded border px-3 py-1" :class="inViewer ? 'border-white/40 hover:bg-white/15' : 'border-line hover:bg-wash'" @click="onToggle">
      <UIcon name="i-heroicons-share" class="size-5" aria-hidden="true" />
      {{ $t('share.button') }}
    </summary>
    <!-- In the photo viewer (white on black, button low and right of centre) the list opens upwards, to the left. -->
    <ul class="absolute z-20 min-w-48 rounded border border-line bg-surface py-1 text-ink shadow-lg" :class="inViewer ? 'right-0 bottom-full mb-1' : 'mt-1'">
      <li v-for="link in links" :key="link.id">
        <a :href="link.href" v-bind="link.id === 'email' ? {} : NEW_TAB_ATTRS" class="block px-3 py-1 hover:bg-wash" :data-share="link.id" data-analytics-category="Partage" :data-analytics-action="link.id" :data-analytics-name="url">
          {{ $t(`share.on.${link.id}`) }}
          <span v-if="link.id !== 'email'" class="sr-only">{{ $t('a11y.newTab') }}</span>
        </a>
      </li>
      <li v-if="canCopy">
        <button type="button" class="block w-full px-3 py-1 text-left hover:bg-wash" data-testid="share-copy" data-analytics-category="Partage" data-analytics-action="copie" :data-analytics-name="url" @click="copy">
          {{ copied ? $t('share.copied') : $t('share.copyLink') }}
        </button>
      </li>
    </ul>
  </details>
</template>
