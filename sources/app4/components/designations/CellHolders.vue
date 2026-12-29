<script setup lang="ts">
import { holderLabel, isInherited, nextHolderOrder, type CoverageCell, type CoverageHolder, type PreviousHolder, type RowKind } from '~/utils/designations'

/** Titulaires d'une case du suivi : hérités en italique (SUI-03), alertes (SUI-04), retrait des titulaires propres. */
const props = defineProps<{ cell: CoverageCell, kind: RowKind, canAdd: boolean, readonly?: boolean,
  /** Nombre de phases regroupées dans la ligne (tournoi). */
  phases?: number,
  /** Reprises affichées hors de la case (colonne dédiée du panneau). */
  previousApart?: boolean }>()
const emit = defineEmits<{ add: [order: number], remove: [holder: CoverageHolder], extend: [holder: CoverageHolder], take: [holder: PreviousHolder] }>()
const partialLabel = (holder: CoverageHolder) => t('designations.partial', { n: props.phases! - holder.missingIds!.length, total: props.phases! })
const { t } = useI18n()
const warningsOf = (holder: CoverageHolder) => holder.warnings.map(w => t(`designations.warning.${w}`)).join(', ')
</script>

<template>
  <div class="flex flex-col gap-0.5 min-w-[8rem]">
    <span v-if="props.cell.status === 'not_applicable'" class="text-xs">{{ t('designations.not_applicable') }}</span>
    <span v-for="holder in props.cell.holders" :key="holder.designationId" class="inline-flex items-center gap-1" :class="{ italic: isInherited(holder, props.kind) }">
      <Icon v-if="holder.warnings.length" name="heroicons:exclamation-triangle" class="w-5 h-5 shrink-0 text-amber-600 dark:text-amber-400" :aria-label="warningsOf(holder)" :title="warningsOf(holder)" />
      <span v-if="holder.order !== undefined" class="text-xs font-mono tabular-nums opacity-70" :title="t('designations.add.order')">{{ holder.order }}.</span>
      <span>{{ holderLabel(holder) }}</span>
      <span v-if="isInherited(holder, props.kind)" class="text-xs">({{ t(`designations.origin.${holder.origin}`) }})</span>
      <template v-if="props.phases && holder.missingIds">
        <span class="text-xs whitespace-nowrap">({{ partialLabel(holder) }})</span>
        <button
          v-if="!props.readonly"
          type="button"
          class="text-primary-600 dark:text-primary-300 hover:text-primary-800 dark:hover:text-primary-200"
          :aria-label="t('designations.extend.label', { name: holderLabel(holder) })"
          :title="t('designations.extend.button')"
          @click="emit('extend', holder)"
        >
          <UIcon name="heroicons:squares-plus" class="w-5 h-5" />
        </button>
      </template>
      <button
        v-if="!isInherited(holder, props.kind) && !props.readonly"
        type="button"
        class="ml-auto text-danger-600 dark:text-danger-300 hover:text-danger-800 dark:hover:text-danger-200"
        :aria-label="t('designations.remove.label', { name: holderLabel(holder) })"
        :title="t('designations.remove.confirm')"
        @click="emit('remove', holder)"
      >
        <UIcon name="heroicons:trash" class="w-5 h-5" />
      </button>
    </span>
    <button
      v-if="props.canAdd"
      type="button"
      class="self-start inline-flex items-center gap-1 px-2 py-0.5 text-xs font-medium rounded border border-current hover:bg-white/30 dark:hover:bg-black/20"
      :aria-label="props.cell.status === 'red' ? t('designations.missing_add') : t('designations.add.button')"
      @click="emit('add', nextHolderOrder(props.cell, props.kind))"
    >
      <UIcon name="heroicons:plus" class="w-3.5 h-3.5" />
      {{ t('designations.add.button') }}
    </button>
    <!-- Saison précédente : reprise en un clic, une personne à la fois (REP-01) -->
    <DesignationsPreviousList v-if="props.canAdd && !props.previousApart && props.cell.previous?.length" :previous="props.cell.previous" @take="emit('take', $event)" />
  </div>
</template>
