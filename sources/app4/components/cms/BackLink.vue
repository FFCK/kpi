<script setup lang="ts">
// Back arrow of the editorial edit screens (ADM-CMS-19): same icon button as the header of the admin pages.
defineProps<{ to: string, label: string }>()
const { t } = useI18n()
</script>

<template>
  <NuxtLink
    :to="to"
    :title="t('cms.back_to', { label })"
    :aria-label="t('cms.back_to', { label })"
    class="inline-flex items-center p-1.5 text-header-900 dark:text-header-200 hover:text-header-900 dark:hover:text-header-50 hover:bg-header-200 dark:hover:bg-header-800 rounded-lg transition-colors"
  >
    <UIcon name="heroicons:arrow-left" class="w-5 h-5" />
  </NuxtLink>
</template>
