<script setup lang="ts">
/** Compétition terminée : pourquoi les Désignations et le club organisateur ne se modifient pas (DES-17). */
const { t } = useI18n()
</script>

<template>
  <UAlert
    role="status"
    icon="i-heroicons-lock-closed"
    color="warning"
    variant="soft"
    :title="t('competition.ended_title')"
    :description="t('designations.block.ended')"
  />
</template>
