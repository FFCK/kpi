<script setup lang="ts">
import type { CmsPartner } from '~/types/cms'

// A partner of the home block (PAGE_CMS.md § 5): name, website and logo, whose thumbnail is shown (ADM-CMS-20).
const partner = defineModel<CmsPartner>({ required: true })
defineProps<{ errors: Record<string, string>, prefix: string }>()
defineEmits<{ pick: [], remove: [] }>()
const { t } = useI18n()
</script>

<template>
  <div class="flex flex-wrap items-end gap-2">
    <UFormField :label="t('cms.home.partner_name')" :error="errors[`${prefix}.name`] ? t('cms.errors.required') : undefined"><UInput v-model="partner.name" class="w-48" /></UFormField>
    <UFormField :label="t('cms.home.partner_url')" :error="errors[`${prefix}.url`] ? t('cms.errors.invalid') : undefined"><UInput v-model="partner.url" class="w-64" placeholder="https://…" /></UFormField>
    <img
      v-if="partner.logo"
      :src="partner.logo"
      :alt="t('cms.home.logo_of', { name: partner.name })"
      class="h-10 w-16 rounded border border-header-200 dark:border-header-700 bg-white object-contain p-0.5"
      data-testid="partner-logo"
    >
    <UButton size="sm" variant="outline" icon="heroicons:photo" data-testid="partner-pick-logo" @click="$emit('pick')">{{ partner.media_id ? t('cms.home.logo_change') : t('cms.home.logo_pick') }}</UButton>
    <UButton size="sm" variant="ghost" color="error" icon="heroicons:trash" :aria-label="t('common.delete')" @click="$emit('remove')" />
  </div>
</template>
