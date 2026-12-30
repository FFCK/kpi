<script setup lang="ts">
import { permissionRule, PERMISSION_KEYS, PROFILE_LEVELS, type PermissionKey } from '~/utils/permissions'
import { filterPermissions, groupOf } from '~/utils/rightsMatrix'

// Rights matrix, read only (FEATURE_ACCESS_RIGHTS_DISPLAY.md § 5), for the accounts whose main profile is 1.
definePageMeta({
  layout: 'admin',
  middleware: 'auth'
})

const { t } = useI18n()
if (!useAuthStore().can('rights.view')) {
  navigateTo('/')
}
const { permissionLabel, conditionLabel } = useRightsDetail()

const search = ref('')
const profile = ref(0)

const groups = computed(() => {
  const keys = filterPermissions(PERMISSION_KEYS, { search: search.value, profile: profile.value || null }, permissionLabel)
  const byGroup = new Map<string, PermissionKey[]>()
  for (const key of keys) {
    byGroup.set(groupOf(key), [...byGroup.get(groupOf(key)) ?? [], key])
  }
  return [...byGroup]
})

const has = (key: PermissionKey, level: number) => permissionRule(key).profiles.includes(level)
const conditionText = (key: PermissionKey) =>
  [conditionLabel(key), permissionRule(key).mainProfile ? t('rights.main_profile') : ''].filter(Boolean).join(' — ')
</script>

<template>
  <div>
    <h1 class="text-2xl font-bold text-header-900 dark:text-header-50">{{ t('rights.matrix_title') }}</h1>
    <p class="mt-1 mb-4 text-sm text-header-600 dark:text-header-300">{{ t('rights.matrix_notice') }}</p>

    <div class="mb-3 flex flex-wrap gap-3 items-end">
      <label class="text-sm">
        <span class="block font-medium">{{ t('rights.search') }}</span>
        <input v-model="search" type="search" class="w-64 px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg bg-white dark:bg-header-900">
      </label>
      <label class="text-sm">
        <span class="block font-medium">{{ t('rights.profile') }}</span>
        <select v-model.number="profile" class="px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg bg-white dark:bg-header-900">
          <option :value="0">{{ t('rights.all_profiles') }}</option>
          <option v-for="level in PROFILE_LEVELS" :key="level" :value="level">{{ t(`users.profiles.${level}`) }}</option>
        </select>
      </label>
    </div>

    <div class="max-h-[70vh] overflow-auto bg-white dark:bg-header-900 rounded-lg shadow">
      <table class="min-w-full text-sm">
        <thead class="sticky top-0 z-20 bg-header-100 dark:bg-header-800">
          <tr>
            <th class="sticky left-0 bg-header-100 dark:bg-header-800 px-3 py-2 text-left">{{ t('rights.right') }}</th>
            <th v-for="level in PROFILE_LEVELS" :key="level" class="px-2 py-2 text-center" :title="t(`users.profiles.${level}`)">{{ level }}</th>
            <th class="px-2 py-2 text-center">{{ t('rights.editor') }}</th>
            <th class="px-3 py-2 text-left">{{ t('rights.condition_title') }}</th>
          </tr>
        </thead>
        <tbody v-for="[group, keys] in groups" :key="group">
          <tr class="bg-header-50 dark:bg-header-950">
            <th :colspan="PROFILE_LEVELS.length + 3" class="px-3 py-1.5 text-left font-bold uppercase text-xs tracking-wider">
              <span class="sticky left-3">{{ t(`rights.group.${group}`) }}</span>
            </th>
          </tr>
          <tr v-for="key in keys" :key="key" :data-perm="key" class="border-t border-header-200 dark:border-header-800">
            <th class="sticky left-0 bg-white dark:bg-header-900 px-3 py-1.5 text-left font-normal">{{ permissionLabel(key) }}</th>
            <td v-for="level in PROFILE_LEVELS" :key="level" class="px-2 py-1.5 text-center">
              <span v-if="has(key, level)" :aria-label="t('rights.allowed')">✅</span>
            </td>
            <td class="px-2 py-1.5 text-center">
              <span v-if="permissionRule(key).capability" :aria-label="t('rights.allowed')">✅</span>
            </td>
            <td class="px-3 py-1.5">{{ conditionText(key) }}</td>
          </tr>
        </tbody>
      </table>
      <p v-if="groups.length === 0" class="p-4">{{ t('rights.no_result') }}</p>
    </div>
  </div>
</template>
