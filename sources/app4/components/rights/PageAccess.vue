<script setup lang="ts">
import { PERMISSION_KEYS, routePermission } from '~/utils/permissions'
import { groupOf } from '~/utils/rightsMatrix'

/**
 * Right of the current page, above its content, in rights mode, with every right of the page: it also covers the
 * actions of the menus, modals and mobile cards, which carry no badge of their own.
 */
const route = useRoute()
const { active } = useRightsMode()
const { permissionLabel } = useRightsDetail()

const perm = computed(() => routePermission(route.path))
const pageRights = computed(() => PERMISSION_KEYS.filter(key => perm.value && groupOf(key) === groupOf(perm.value) && key !== perm.value))
</script>

<template>
  <div v-if="active && perm" data-testid="rights-page" class="mb-2 text-sm text-header-600 dark:text-header-300">
    <p class="inline-flex w-fit items-center gap-2 rounded px-2 py-1 bg-purple-100 text-purple-800 ring-1 ring-purple-300 dark:bg-purple-950 dark:text-purple-200 dark:ring-purple-700">
      {{ $t('rights.page_access') }}
      <RightsBadge :perm="perm" />
    </p>
    <details v-if="pageRights.length" class="mt-1">
      <summary class="w-fit cursor-pointer rounded px-2 py-1 bg-purple-100 text-purple-800 ring-1 ring-purple-300 dark:bg-purple-950 dark:text-purple-200 dark:ring-purple-700">{{ $t('rights.page_rights', { count: pageRights.length }) }}</summary>
      <ul class="mt-1 flex flex-wrap gap-x-4 gap-y-1">
        <li v-for="key in pageRights" :key="key" class="flex items-center gap-1">
          {{ permissionLabel(key) }}
          <RightsBadge :perm="key" />
        </li>
      </ul>
    </details>
  </div>
</template>
