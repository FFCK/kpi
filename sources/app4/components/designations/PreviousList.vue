<script setup lang="ts">
import { holderLabel, type PreviousHolder } from '~/utils/designations'

/** Titulaires de la saison précédente : reprise en un clic, une personne à la fois (REP-01). */
withDefaults(defineProps<{ previous: PreviousHolder[], titled?: boolean }>(), { titled: true })
const emit = defineEmits<{ take: [holder: PreviousHolder] }>()
const { t } = useI18n()
</script>

<template>
  <div class="flex flex-col gap-0.5">
    <span v-if="titled" class="mt-1 text-xs opacity-80">{{ t('designations.previous.title') }}</span>
    <button
      v-for="item in previous"
      :key="`previous-${item.matric}`"
      type="button"
      class="self-start inline-flex items-center gap-1 px-2 py-0.5 text-xs rounded border border-dashed border-current hover:bg-white/30 dark:hover:bg-black/20"
      :aria-label="t('designations.previous.take', { name: holderLabel(item) })"
      :title="t('designations.previous.take', { name: holderLabel(item) })"
      @click="emit('take', item)"
    >
      <UIcon name="heroicons:arrow-uturn-right" class="w-3.5 h-3.5" />
      {{ holderLabel(item) }}
    </button>
  </div>
</template>
