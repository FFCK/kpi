<script setup lang="ts">
import { formatSqlDateTime } from '~/utils/cms'

// Last modification (date + author) and publication date of a content, shown in the right column of the editors (ADM-CMS-13).
const props = defineProps<{ updatedAt?: string | null, updatedBy?: string | null, publishedAt?: string | null }>()
const { t, locale } = useI18n()
const updated = computed(() => formatSqlDateTime(props.updatedAt, locale.value))
const published = computed(() => formatSqlDateTime(props.publishedAt, locale.value))
</script>

<template>
  <dl v-if="updated || published" class="space-y-1 rounded border border-header-200 dark:border-header-700 bg-header-50 dark:bg-header-800 p-3 text-sm" data-testid="revision-info">
    <div v-if="updated">
      <dt class="font-medium">{{ t('cms.revision.updated') }}</dt>
      <dd>{{ updatedBy ? t('cms.revision.updated_by', { date: updated, author: updatedBy }) : updated }}</dd>
    </div>
    <div v-if="published">
      <dt class="font-medium">{{ t('cms.revision.published') }}</dt>
      <dd>{{ published }}</dd>
    </div>
  </dl>
</template>
