<script setup lang="ts">
import type { AdminCompetition } from '~/types/competitions'
import type { SchemaResponse, SchemaPhase } from '~/types/schema'

const props = defineProps<{
  competitionCode: string
  season: string
}>()

const { t } = useI18n()
const api = useApi()
const authStore = useAuthStore()
const config = useRuntimeConfig()
const legacyBase = config.public.legacyBaseUrl as string

// Only profiles <= 2 have ROLE_ADMIN and can access /admin/schema
const canViewSchema = computed(() => authStore.can('documents.schema'))

// State
const competition = ref<AdminCompetition | null>(null)
const schemaData = ref<SchemaResponse | null>(null)
const loading = ref(false)

// Image visibility (hidden on 404)
const showBandeau = ref(true)
const showLogo = ref(true)
const showSponsor = ref(true)

// Computed: stage columns for CP layout (same pattern as schema.vue)
const stageColumns = computed(() => {
  if (!schemaData.value) return []
  const stageMap = new Map<number, SchemaPhase[]>()
  for (const phase of schemaData.value.phases) {
    const arr = stageMap.get(phase.etape) || []
    arr.push(phase)
    stageMap.set(phase.etape, arr)
  }
  return Array.from(stageMap.entries())
    .sort((a, b) => a[0] - b[0])
    .map(([etape, phases]) => ({ etape, phases }))
})

// Computed: is CP type
const isCp = computed(() => competition.value?.codeTypeclt === 'CP')
const isChpt = computed(() => competition.value?.codeTypeclt === 'CHPT')
const isMulti = computed(() => competition.value?.codeTypeclt === 'MULTI')

// Computed: CHPT phases sorted by dateDebut (chronological) then gameday name
const chptPhases = computed(() => {
  if (!schemaData.value) return []
  return [...schemaData.value.phases].sort((a, b) => {
    const da = a.dateDebut ?? ''
    const db = b.dateDebut ?? ''
    if (da !== db) return da.localeCompare(db)
    const na = a.nom || a.phase || ''
    const nb = b.nom || b.phase || ''
    return na.localeCompare(nb)
  })
})

// Count distinct teams from matches in a phase
const countTeamsFromMatches = (phase: SchemaPhase): number => {
  const teamIds = new Set<number>()
  for (const m of phase.matches) {
    if (m.idEquipeA) teamIds.add(m.idEquipeA)
    if (m.idEquipeB) teamIds.add(m.idEquipeB)
  }
  return teamIds.size
}

// Computed: image visibility
const hasKpiFfck = computed(() => competition.value?.kpiFfckActif)
const kpiFfckUrl = computed(() => `${legacyBase}/img/CNAKPI_small.jpg`)
const hasLogo = computed(() => !hasKpiFfck.value && competition.value?.logoActif && competition.value?.logoLink && showLogo.value)
const hasBandeau = computed(() => competition.value?.bandeauActif && competition.value?.bandeauLink && showBandeau.value)
const hasSponsor = computed(() => competition.value?.sponsorActif && competition.value?.sponsorLink && showSponsor.value)

// Badge helpers
const getLevelColor = (level: string) => {
  switch (level) {
    case 'INT': return 'bg-purple-100 dark:bg-purple-900 text-purple-800 dark:text-purple-100'
    case 'NAT': return 'bg-primary-100 dark:bg-primary-900 text-primary-800 dark:text-primary-100'
    case 'REG': return 'bg-orange-100 dark:bg-orange-900 text-orange-800 dark:text-orange-100'
    default: return 'bg-header-200 dark:bg-header-700 text-header-900 dark:text-header-50'
  }
}

const getTypeColor = (type: string) => {
  switch (type) {
    case 'CP': return 'bg-success-100 dark:bg-success-900 text-success-800 dark:text-success-100'
    case 'CHPT': return 'bg-primary-100 dark:bg-primary-900 text-primary-800 dark:text-primary-100'
    case 'MULTI': return 'bg-amber-100 dark:bg-amber-900 text-amber-800 dark:text-amber-100'
    default: return 'bg-header-200 dark:bg-header-700 text-header-900 dark:text-header-50'
  }
}

// Image URL builder
const imageUrl = (link: string | null) => {
  if (!link) return ''
  return `${legacyBase}${link}`
}

// Format date for display (YYYY-MM-DD → DD/MM/YYYY or locale format)
const formatDate = (date: string | null): string => {
  if (!date) return ''
  const d = new Date(date)
  if (isNaN(d.getTime())) return ''
  return d.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' })
}

// Format date range
const formatDateRange = (debut: string | null, fin: string | null): string => {
  const d = formatDate(debut)
  const f = formatDate(fin)
  if (!d && !f) return ''
  if (d === f) return d
  if (!f) return d
  if (!d) return f
  return `${d} → ${f}`
}

// Load data
const loadSummary = async () => {
  if (!props.competitionCode || !props.season) return

  loading.value = true
  showBandeau.value = true
  showLogo.value = true
  showSponsor.value = true

  try {
    const [compData, schema] = await Promise.all([
      api.get<AdminCompetition>(`/admin/competitions/${props.competitionCode}`, { season: props.season }),
      canViewSchema.value
        ? api.get<SchemaResponse>('/admin/schema', {
            season: props.season,
            competition: props.competitionCode,
            includeEmpty: 'true',
          }).catch(() => null)
        : Promise.resolve(null),
    ])
    competition.value = compData
    schemaData.value = schema
  }
  catch {
    competition.value = null
    schemaData.value = null
  }
  finally {
    loading.value = false
  }
}

// Watch competition changes
watch(
  () => props.competitionCode,
  (code) => {
    if (code) loadSummary()
    else {
      competition.value = null
      schemaData.value = null
    }
  },
)

// Load on mount
onMounted(() => {
  if (props.competitionCode) loadSummary()
})
</script>

<template>
  <div v-if="loading" class="bg-white dark:bg-header-900 rounded-lg shadow p-6 text-center">
    <UIcon name="heroicons:arrow-path" class="w-6 h-6 animate-spin text-header-900 dark:text-header-50 mx-auto" />
  </div>

  <div v-else-if="competition" class="bg-white dark:bg-header-900 rounded-lg shadow overflow-hidden">
    <!-- Zone B: Key Data -->
    <div class="flex flex-wrap items-center gap-3 px-6 py-4 border-b border-header-200 dark:border-header-700">
      <!-- Title -->
      <div class="mr-auto">
        <div class="flex items-center gap-3">
          <!-- KPI/FFCK logo (takes priority over competition logo) -->
          <img
            v-if="hasKpiFfck"
            :src="kpiFfckUrl"
            alt="KPI/FFCK"
            class="max-h-16 object-contain"
          >
          <!-- Competition logo (only when kpiFfckActif is false) -->
          <img
            v-else-if="hasLogo"
            :src="imageUrl(competition.logoLink)"
            :alt="competition.libelle"
            class="max-h-16 object-contain"
            @error="showLogo = false"
          >
          <div>
            <h2 class="text-lg font-semibold text-header-900 dark:text-header-50">
              {{ competition.libelle }}
              <!-- Season badge -->
              <span class="px-2 py-1 text-sm font-medium rounded bg-primary-50 dark:bg-primary-950 text-primary-700 dark:text-primary-200">
                {{ competition.codeSaison }}
              </span>
            </h2>
            <p v-if="competition.soustitre2" class="text-sm text-header-900 dark:text-header-50">
              {{ competition.soustitre2 }}
            </p>
          </div>
        </div>
      </div>

      <!-- Badges -->
      <div class="flex flex-wrap items-center gap-2 ml-auto">
        <span class="px-2 py-1 text-sm font-medium rounded" :class="getLevelColor(competition.codeNiveau)">
          {{ competition.codeNiveau }}
        </span>
        <span class="px-2 py-1 text-sm font-medium rounded" :class="getTypeColor(competition.codeTypeclt)">
          {{ competition.codeTypeclt }}
        </span>
        <NuxtLink
          to="/teams"
          class="px-2 py-1 text-sm font-medium rounded bg-header-200 dark:bg-header-700 text-header-900 dark:text-header-50 hover:bg-header-200 dark:hover:bg-header-600 transition-colors"
        >
          {{ t('documents.summary.teams_count', { count: competition.nbEquipes }, competition.nbEquipes) }}
        </NuxtLink>
        <NuxtLink
          to="/gamedays"
          class="px-2 py-1 text-sm font-medium rounded bg-header-200 dark:bg-header-700 text-header-900 dark:text-header-50 hover:bg-header-200 dark:hover:bg-header-600 transition-colors"
        >
          {{ t('documents.summary.phases_count', { count: competition.nbJournees }, competition.nbJournees) }}
        </NuxtLink>
        <NuxtLink
          to="/games"
          class="px-2 py-1 text-sm font-medium rounded bg-header-200 dark:bg-header-700 text-header-900 dark:text-header-50 hover:bg-header-200 dark:hover:bg-header-600 transition-colors"
        >
          {{ t('documents.summary.matches_count', { count: competition.nbMatchs }, competition.nbMatchs) }}
        </NuxtLink>
        <span
          v-if="competition.qualifies > 0"
          class="px-2 py-1 text-sm font-medium rounded bg-emerald-50 dark:bg-emerald-950 text-emerald-900 dark:text-emerald-200"
        >
          {{ t('documents.summary.qualified', { count: competition.qualifies }) }}
        </span>
        <span
          v-if="competition.elimines > 0"
          class="px-2 py-1 text-sm font-medium rounded bg-danger-50 dark:bg-danger-950 text-danger-900 dark:text-danger-200"
        >
          {{ t('documents.summary.eliminated', { count: competition.elimines }) }}
        </span>
      </div>
    </div>

    <!-- Bandeau (above phases) -->
    <div v-if="hasBandeau" class="flex justify-center px-6 pt-4">
      <img
        :src="imageUrl(competition.bandeauLink)"
        :alt="competition.libelle"
        class="max-h-20 object-contain"
        @error="showBandeau = false"
      >
    </div>

    <!-- Zone C: Phase Structure -->
    <div v-if="schemaData && schemaData.phases.length > 0" class="px-6 py-4">
      <!-- CP: columns by stage -->
      <div v-if="isCp" class="overflow-x-auto">
        <div class="flex gap-3 min-w-0">
          <div
            v-for="stage in stageColumns"
            :key="stage.etape"
            class="flex-1 min-w-36 rounded-lg p-3 border border-header-200 dark:border-header-700"
          >
            <NuxtLink
              v-for="phase in stage.phases"
              :key="phase.idJournee"
              :to="`/games?phase=${phase.idJournee}`"
              class="block mb-2 last:mb-0 hover:bg-header-200 dark:hover:bg-header-700 rounded px-1 py-0.5 transition-colors"
            >
                <div class="flex items-center justify-center gap-1.5">
                <span
                  class="inline-block w-5 h-5 text-center text-sm font-bold leading-5 rounded"
                  :class="phase.type === 'C' ? 'bg-primary-100 dark:bg-primary-900 text-primary-900 dark:text-primary-100' : 'bg-amber-100 dark:bg-amber-900 text-amber-900 dark:text-amber-100'"
                >
                  {{ phase.type }}
                </span>
                <span class="text-sm font-medium text-header-900 dark:text-header-50 truncate">{{ phase.phase }}</span>
                </div>
              <div class="flex items-center justify-center text-sm text-header-900 dark:text-header-50">
                <span v-if="phase.nbequipes">{{ phase.nbequipes }} {{ t('documents.summary.teams_short', { count: phase.nbequipes }, phase.nbequipes) }} - </span>{{ phase.nbMatchs }} {{ t('documents.summary.matches_short', { count: phase.nbMatchs }, phase.nbMatchs) }}
              </div>
            </NuxtLink>
          </div>
        </div>
      </div>

      <!-- CHPT: vertical list of gamedays with details, sorted by date then lieu -->
      <div v-else-if="isChpt" class="flex flex-wrap gap-2">
        <NuxtLink
          v-for="phase in chptPhases"
          :key="phase.idJournee"
          :to="`/games?phase=${phase.idJournee}`"
          class="px-3 py-2 bg-header-50 dark:bg-header-900 rounded-lg hover:bg-header-200 dark:hover:bg-header-700 transition-colors"
        >
          <div class="text-sm font-medium text-header-900 dark:text-header-50">{{ phase.nom || phase.phase }}</div>
          <div class="text-sm text-header-900 dark:text-header-50 mt-0.5 space-y-0.5">
            <div v-if="formatDateRange(phase.dateDebut, phase.dateFin)" class="flex items-center gap-1">
              <UIcon name="heroicons:calendar" class="w-3 h-3 text-header-900 dark:text-header-50" />
              {{ formatDateRange(phase.dateDebut, phase.dateFin) }}
            </div>
            <div v-if="phase.lieu || phase.departement" class="flex items-center gap-1">
              <UIcon name="heroicons:map-pin" class="w-3 h-3 text-header-900 dark:text-header-50" />
              <span v-if="phase.lieu">{{ phase.lieu }}</span>
              <span v-if="phase.lieu && phase.departement"> · </span>
              <span v-if="phase.departement">{{ phase.departement }}</span>
            </div>
            <div class="flex items-center gap-1">
              <UIcon name="heroicons:user-group" class="w-3 h-3 text-header-900 dark:text-header-50" />
              {{ countTeamsFromMatches(phase) }} {{ t('documents.summary.teams_short', { count: countTeamsFromMatches(phase) }, countTeamsFromMatches(phase)) }}
              -
              {{ phase.nbMatchs }} {{ t('documents.summary.matches_short', { count: phase.nbMatchs }, phase.nbMatchs) }}
            </div>
          </div>
        </NuxtLink>
      </div>

      <!-- MULTI -->
      <p v-else-if="isMulti" class="text-sm text-header-900 dark:text-header-50 italic">
        {{ t('documents.summary.multi_competition') }}
      </p>
    </div>

    <!-- No phases (only show if schema was loaded but returned empty) -->
    <div v-else-if="!loading && !isMulti && schemaData !== null" class="px-6 py-4">
      <p class="text-sm text-header-900 dark:text-header-50 italic">{{ t('documents.summary.no_phases') }}</p>
    </div>

    <!-- Sponsor (below phases) -->
    <div v-if="hasSponsor" class="flex justify-center px-6 pb-4">
      <img
        :src="imageUrl(competition.sponsorLink)"
        alt="Sponsor"
        class="max-h-16 object-contain"
        @error="showSponsor = false"
      >
    </div>
  </div>
</template>
