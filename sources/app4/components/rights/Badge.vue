<script setup lang="ts">
import { profilesLabel, type PermissionKey } from '~/utils/permissions'

/**
 * Badge of the profiles that have a right, shown in rights mode only (FEATURE_ACCESS_RIGHTS_DISPLAY.md § 4).
 * Never put it inside a button or a link: it is a control of its own.
 */
const props = defineProps<{ perm: PermissionKey }>()

const { active } = useRightsMode()
const { permissionLabel, conditionLabel, profileNames } = useRightsDetail()

const summary = computed(() => [permissionLabel(props.perm), profileNames(props.perm).join(', '), conditionLabel(props.perm)]
  .filter(Boolean).join(' — '))
</script>

<template>
  <UPopover v-if="active" mode="hover" :open-delay="150" :close-delay="100" :content="{ side: 'top', sideOffset: 6 }">
    <button
      type="button"
      data-testid="rights-badge"
      :data-perm="perm"
      :aria-label="summary"
      class="inline-flex shrink-0 items-center rounded px-1 py-0.5 text-[11px] leading-none font-semibold whitespace-nowrap normal-case tracking-normal bg-purple-100 text-purple-800 ring-1 ring-purple-300 dark:bg-purple-950 dark:text-purple-200 dark:ring-purple-700 cursor-help"
      @click.stop.prevent
    >
      {{ profilesLabel(perm) }}
    </button>
    <template #content>
      <div class="w-72 max-w-[90vw] p-3 text-sm text-left normal-case font-normal">
        <p class="font-semibold">{{ permissionLabel(perm) }}</p>
        <ul class="mt-1">
          <li v-for="name in profileNames(perm)" :key="name">{{ name }}</li>
        </ul>
        <p v-if="conditionLabel(perm)" class="mt-1 italic">* {{ conditionLabel(perm) }}</p>
      </div>
    </template>
  </UPopover>
</template>
