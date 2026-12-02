<script setup lang="ts">
import { isWithinActive } from '~/utils/navigation'
import type { ResolvedLink } from '~/utils/navigation'

// One entry of the editorial menu: a plain link, or an entry with sub-entries that open in place (PAGE_CONTENT.md § 3,
// CNT-04). An entry that has a destination keeps its link next to the toggle; a label-only entry is the toggle itself.
const props = defineProps<{ link: ResolvedLink, isActive: (link: ResolvedLink) => boolean }>()
const emit = defineEmits<{ navigate: [] }>()

const open = ref(isWithinActive(props.link, props.isActive))
const panelId = computed(() => `nav-sub-${props.link.id}`)
const subLinks = computed(() => props.link.subLinks ?? [])
const toggleLabel = computed(() => props.link.label ?? '')
</script>

<template>
  <div :data-level="link.level">
    <NavLink v-if="subLinks.length === 0" :link="link" :active="isActive(link)" class="px-4 py-2 hover:bg-kpi-blue-50" @click="emit('navigate')" />
    <template v-else>
      <div class="flex items-center hover:bg-kpi-blue-50">
        <NavLink v-if="link.kind !== 'label'" :link="link" :active="isActive(link)" class="flex-1 py-2 pl-4" @click="emit('navigate')" />
        <button
          type="button"
          class="flex items-center gap-1 py-2 pr-4 font-semibold"
          :class="link.kind === 'label' ? 'flex-1 pl-4 text-left' : 'pl-2'"
          :aria-expanded="open"
          :aria-controls="panelId"
          data-testid="nav-sub-toggle"
          @click="open = !open"
        >
          <span :class="link.kind === 'label' ? '' : 'sr-only'">{{ toggleLabel }}</span>
          <UIcon name="i-heroicons-chevron-down" class="size-4 transition-transform" :class="{ 'rotate-180': open }" aria-hidden="true" />
        </button>
      </div>
      <ul v-show="open" :id="panelId" class="border-l border-line ml-4 text-sm">
        <li v-for="sub in subLinks" :key="sub.id">
          <NavSubMenu :link="sub" :is-active="isActive" @navigate="emit('navigate')" />
        </li>
      </ul>
    </template>
  </div>
</template>
