<script setup lang="ts">
import type { PlayerAutocomplete } from '~/types'
import type { SurclassementListResponse, SurclassementListRow } from '~/types/athletes'
import { canCreateSurclassement, SURCLASSEMENT_STATUSES, surclassementAccess } from '~/utils/surclassementAccess'
import type { SurclassementStatus } from '~/utils/surclassementAccess'
import { offeredCategories } from '~/utils/surclassementCategories'
import type { SurclassementCategory } from '~/utils/surclassementCategories'
import { surclassementListParams, surclassementRowActions } from '~/utils/surclassementList'
import type { SurclassementFilters, SurclassementRowAction } from '~/utils/surclassementList'

/**
 * Surclassements of the working season (DOC/specs/PAGE_SURCLASSEMENTS.md): list, state of the requests to the CNA,
 * exports; creation, approval, refusal and deletion for profiles 1 and 2 (api2 remains the judge).
 */
definePageMeta({
  layout: 'admin',
  middleware: ['auth'],
})

const SEARCH_DELAY_MS = 300
const SOURCES = ['PCE', 'KPI'] as const
const NEW_STATUSES = ['DEM', 'VAL'] as const
const COLUMNS = ['player', 'club', 'category', 'date', 'source', 'status'] as const
const FIELD_CLASS = 'rounded border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 px-2 py-1 text-sm'

const { t, locale } = useI18n()
const api = useApi()
const toast = useToast()
const authStore = useAuthStore()
const workContext = useWorkContextStore()

const season = computed(() => workContext.season)
const canCreate = computed(() => canCreateSurclassement(authStore.profile))

const rows = ref<SurclassementListRow[]>([])
const counts = ref<SurclassementListResponse['counts']>({ DEM: 0, VAL: 0, REF: 0 })
const filters = reactive<SurclassementFilters>({ statut: '', source: '', search: '' })
const loading = ref(false)
const busy = ref(false)
const exporting = ref(false)

const player = ref<PlayerAutocomplete | null>(null)
const newStatus = ref<SurclassementStatus>('DEM')
const newDate = ref('')
const newCategory = ref<number | null>(null)

const categories = ref<SurclassementCategory[]>([])
const categoryRequired = computed(() => offeredCategories(categories.value, season.value).length > 0)
const loadCategories = async () => {
  categories.value = (await api.get<{ categories: SurclassementCategory[] }>('/admin/surclassements/categories')).categories
}

// Action waiting for a confirmation: any deletion, and any change of a PCE row (overwrite risk)
const pending = ref<
  | { row: SurclassementListRow, action: SurclassementRowAction }
  | { row: SurclassementListRow, action: 'category', categorieId: number }
  | null
>(null)
const pendingIsPce = computed(() => pending.value?.row.source === 'PCE')

const load = async () => {
  if (!season.value) return
  loading.value = true
  try {
    const response = await api.get<SurclassementListResponse>('/admin/surclassements', surclassementListParams(season.value, filters))
    rows.value = response.surclassements
    counts.value = response.counts
  }
  finally {
    loading.value = false
  }
}

let searchTimer: ReturnType<typeof setTimeout> | undefined
watch(() => filters.search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(load, SEARCH_DELAY_MS)
})
watch([season, () => filters.statut, () => filters.source], load)
onMounted(() => Promise.all([load(), loadCategories()]))
onBeforeUnmount(() => clearTimeout(searchTimer))

const toggleStatus = (status: SurclassementStatus) => {
  filters.statut = filters.statut === status ? '' : status
}

/** useApi already reports the API's message (e.g. ALREADY_EXISTS) to the user. */
async function run(fn: () => Promise<unknown>) {
  busy.value = true
  try {
    await fn()
    await load()
  }
  finally {
    busy.value = false
    pending.value = null
  }
}

const create = () => run(async () => {
  if (!player.value) return
  await api.post(`/admin/athletes/${player.value.matric}/surclassement`, {
    saison: season.value,
    statut: newStatus.value,
    ...(newDate.value ? { date: newDate.value } : {}),
    ...(newCategory.value ? { categorieId: newCategory.value } : {}),
  })
  player.value = null
  newDate.value = ''
  newCategory.value = null
})

function apply(row: SurclassementListRow, action: SurclassementRowAction, confirmed = false) {
  const needsConfirmation = action === 'delete' || surclassementAccess(authStore.profile, row.source) === 'edit-with-alert'
  if (needsConfirmation && !confirmed) {
    pending.value = { row, action }
    return
  }
  const endpoint = `/admin/athletes/${row.licence}/surclassement`
  const overwrite = row.source === 'PCE'
  if (action === 'delete') {
    const query = `?saison=${encodeURIComponent(season.value)}${overwrite ? '&confirmOverwriteRisk=1' : ''}`
    return run(() => api.del(`${endpoint}${query}`))
  }
  const statut = action === 'validate' ? 'VAL' : 'REF'
  return run(() => api.put(endpoint, { saison: season.value, statut, confirmOverwriteRisk: overwrite }))
}

/** Changes the category only: the state is sent as it is. A PCE row needs the overwrite confirmation (profile 1). */
function changeCategory(row: SurclassementListRow, categorieId: number) {
  const overwrite = row.source === 'PCE'
  if (overwrite) {
    pending.value = { row, action: 'category', categorieId }
    return
  }
  return run(() => api.put(`/admin/athletes/${row.licence}/surclassement`, { saison: season.value, statut: row.statut, categorieId, confirmOverwriteRisk: overwrite }))
}

const confirmPending = () => {
  const current = pending.value
  if (!current) return
  if (current.action !== 'category') return apply(current.row, current.action, true)
  return run(() => api.put(`/admin/athletes/${current.row.licence}/surclassement`, {
    saison: season.value, statut: current.row.statut, categorieId: current.categorieId, confirmOverwriteRisk: true,
  }))
}

const exportList = async (format: 'xlsx' | 'pdf') => {
  exporting.value = true
  try {
    const params = new URLSearchParams({
      ...surclassementListParams(season.value, filters),
      locale: locale.value,
      timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
    })
    const blob = await api.getBlob(`/admin/surclassements/export/${format}?${params.toString()}`)
    const link = document.createElement('a')
    link.href = URL.createObjectURL(blob)
    link.download = `surclassements_${season.value}.${format}`
    link.click()
    URL.revokeObjectURL(link.href)
  }
  catch {
    toast.add({ title: t('common.error'), description: t('surclassements.error_export'), color: 'error' })
  }
  finally {
    exporting.value = false
  }
}

const statusClass = (statut: SurclassementStatus) => ({
  VAL: 'text-success-700 dark:text-success-300',
  DEM: 'text-amber-700 dark:text-amber-300',
  REF: 'text-danger-600 dark:text-danger-300',
}[statut])
</script>

<template>
  <div>
    <AdminPageHeader :title="t('surclassements.title')" :show-filters="false" />

    <p class="text-sm text-header-600 dark:text-header-300 mb-4">{{ t('surclassements.intro', { season }) }}</p>

    <div class="flex flex-wrap gap-2 mb-4">
      <button
        v-for="status in SURCLASSEMENT_STATUSES"
        :key="status"
        type="button"
        :aria-pressed="filters.statut === status"
        class="rounded border px-3 py-1 text-sm"
        :class="filters.statut === status ? 'border-primary-600 bg-primary-50 dark:bg-primary-900' : 'border-header-300 dark:border-header-700'"
        @click="toggleStatus(status)"
      >
        <span class="font-semibold" :class="statusClass(status)">{{ counts[status] }}</span>
        {{ t(`athletes.surclassements.status_${status}`) }}
      </button>
    </div>

    <div class="flex flex-wrap items-center gap-4 mb-4">
      <label class="text-sm">
        {{ t('athletes.surclassements.status') }}
        <select v-model="filters.statut" class="ml-2" :class="FIELD_CLASS">
          <option value="">{{ t('surclassements.all') }}</option>
          <option v-for="status in SURCLASSEMENT_STATUSES" :key="status" :value="status">{{ t(`athletes.surclassements.status_${status}`) }}</option>
        </select>
      </label>
      <label class="text-sm">
        {{ t('surclassements.column.source') }}
        <select v-model="filters.source" class="ml-2" :class="FIELD_CLASS">
          <option value="">{{ t('surclassements.all') }}</option>
          <option v-for="source in SOURCES" :key="source" :value="source">{{ t(`athletes.surclassements.source_${source}`) }}</option>
        </select>
      </label>
      <label class="text-sm">
        {{ t('surclassements.search') }}
        <input v-model="filters.search" type="search" class="ml-2" :class="FIELD_CLASS">
      </label>
      <span class="ml-auto flex gap-2">
        <button type="button" :disabled="exporting || rows.length === 0" :class="FIELD_CLASS" @click="exportList('xlsx')">XLSX</button>
        <button type="button" :disabled="exporting || rows.length === 0" :class="FIELD_CLASS" @click="exportList('pdf')">PDF</button>
      </span>
    </div>

    <RightsBadge v-if="canCreate" perm="surclassements.manage" />
    <form v-if="canCreate" class="flex flex-wrap items-center gap-2 mb-4 text-sm" @submit.prevent="create">
      <AdminPlayerAutocomplete v-model="player" :placeholder="t('surclassements.player_placeholder')" class="w-72" />
      <select v-model="newStatus" :aria-label="t('athletes.surclassements.status')" :class="FIELD_CLASS">
        <option v-for="status in NEW_STATUSES" :key="status" :value="status">{{ t(`athletes.surclassements.status_${status}`) }}</option>
      </select>
      <AdminSurclassementCategorySelect v-if="categoryRequired" v-model="newCategory" :categories="categories" :season="season" />
      <input v-model="newDate" type="date" :aria-label="t('surclassements.column.date')" :class="FIELD_CLASS">
      <button type="submit" :disabled="busy || !player || (categoryRequired && !newCategory)" class="rounded bg-primary-600 px-3 py-1 text-white hover:bg-primary-700 disabled:opacity-50">
        {{ t('athletes.surclassements.add') }}
      </button>
    </form>

    <p v-if="loading && rows.length === 0" class="text-sm text-header-500">{{ t('common.loading') }}</p>
    <p v-else-if="rows.length === 0" class="text-sm text-header-500">{{ t('surclassements.empty') }}</p>
    <div v-else class="overflow-x-auto">
      <table class="min-w-full text-sm border border-header-200 dark:border-header-700">
        <thead>
          <tr class="bg-header-50 dark:bg-header-800">
            <th v-for="column in COLUMNS" :key="column" scope="col" class="px-2 py-1 text-left">{{ t(`surclassements.column.${column}`) }}</th>
            <th v-if="canCreate" scope="col" class="px-2 py-1 text-left">{{ t('surclassements.column.actions') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in rows" :key="row.licence" class="border-t border-header-200 dark:border-header-700 align-top">
            <th scope="row" class="px-2 py-1 text-left font-normal">
              <NuxtLink :to="`/athletes?matric=${row.licence}`" class="font-medium underline">{{ row.nom }} {{ row.prenom }}</NuxtLink>
              <span class="block text-xs text-header-500">{{ row.licence }} · {{ row.sexe }}</span>
            </th>
            <td class="px-2 py-1">
              {{ row.club ?? '—' }}
              <span class="block text-xs text-header-500">{{ row.codeClub }}</span>
            </td>
            <td class="px-2 py-1">
              <AdminSurclassementCategorySelect
                v-if="surclassementAccess(authStore.profile, row.source) !== 'read' && offeredCategories(categories, season, row.categorieId).length"
                :model-value="row.categorieId"
                :categories="categories"
                :season="season"
                :disabled="busy"
                @update:model-value="changeCategory(row, $event)"
              />
              <span v-else>{{ row.categorieSurclassement ?? '—' }}</span>
              <span class="block text-xs text-header-500">{{ row.categorieSaison }}</span>
            </td>
            <td class="px-2 py-1">
              {{ row.date }}
              <span v-if="row.dateDecision" class="block text-xs text-header-500">{{ t('surclassements.decided', { date: row.dateDecision }) }}</span>
            </td>
            <td class="px-2 py-1">{{ t(`athletes.surclassements.source_${row.source}`) }}</td>
            <td class="px-2 py-1 font-medium" :class="statusClass(row.statut)">{{ t(`athletes.surclassements.status_${row.statut}`) }}</td>
            <td v-if="canCreate" class="px-2 py-1 whitespace-nowrap">
              <button
                v-for="action in surclassementRowActions(authStore.profile, row)"
                :key="action"
                type="button"
                :disabled="busy"
                class="mr-2 hover:underline"
                :class="action === 'validate' ? 'text-success-700 dark:text-success-300' : 'text-danger-600 dark:text-danger-300'"
                @click="apply(row, action)"
              >
                {{ t(`surclassements.action.${action}`) }}
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <AdminSurclassementCategoriesManager v-if="authStore.can('surclassements.categories')" :categories="categories" @changed="Promise.all([load(), loadCategories()])" />

    <AdminConfirmModal
      :open="pending !== null"
      variant="warning"
      :title="pendingIsPce ? t('athletes.surclassements.pce_alert_title') : t('surclassements.delete_title')"
      :message="pendingIsPce ? t('athletes.surclassements.pce_alert') : t('surclassements.delete_message', { name: `${pending?.row.nom} ${pending?.row.prenom}` })"
      :confirm-text="pendingIsPce ? t('athletes.surclassements.pce_alert_confirm') : t('surclassements.action.delete')"
      :cancel-text="t('common.cancel')"
      :loading="busy"
      @close="pending = null"
      @confirm="confirmPending"
    />
  </div>
</template>
