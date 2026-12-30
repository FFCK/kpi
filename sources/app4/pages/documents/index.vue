<script setup lang="ts">
import type { FilterEvent } from '~/types'
import { canGetAdminPdf } from '~/utils/pdf'

definePageMeta({
  layout: 'admin',
  middleware: 'auth'
})

const { t } = useI18n()
const pdf = usePdf()
const config = useRuntimeConfig()
const api = useApi()
const authStore = useAuthStore()
const workContext = useWorkContextStore()


// Legacy backend base URL (e.g. https://kpi.localhost)
const legacyBase = config.public.legacyBaseUrl as string

// State
const loading = ref(true)
const events = ref<FilterEvent[]>([])
const selectedEventId = ref<number | null>(null)
const matchIds = ref<number[]>([])
const loadingMatchIds = ref(false)

// Computed: effective profile (active mandate, else base profile)
const profile = computed(() => authStore.profile)

// Computed: competition type for ranking documents
const competitionType = computed(() => workContext.pageCompetition?.codeTypeclt ?? null)

// Load events filtered by the current work context competitions
const loadEvents = async () => {
  try {
    const params: Record<string, string> = {}
    if (workContext.season) params.season = workContext.season
    if (workContext.competitionCodes.length > 0) {
      params.competitions = workContext.competitionCodes.join('|')
    }
    const response = await api.get<{ events: FilterEvent[] }>('/admin/filters/events', params)
    events.value = response.events
    // Auto-select first event; clear selection if no longer in list
    const firstEvent = events.value[0] as FilterEvent | undefined
    if (!events.value.some(e => e.id === selectedEventId.value)) {
      selectedEventId.value = firstEvent?.id ?? null
    }
  } catch {
    // Silently fail - events are only needed for profile <= 2
  }
}

// Load match IDs for selected competition
const loadMatchIds = async () => {
  if (!workContext.season || !workContext.pageCompetitionCode) {
    matchIds.value = []
    return
  }
  loadingMatchIds.value = true
  try {
    const response = await api.get<{ matchIds: number[] }>('/admin/filters/match-ids', {
      season: workContext.season,
      competition: workContext.pageCompetitionCode
    })
    matchIds.value = response.matchIds
  } catch {
    matchIds.value = []
  } finally {
    loadingMatchIds.value = false
  }
}

// Competition change handler from selector component
function onCompetitionChange() {
  loadMatchIds()
}

// Watch page competition changes to reload match IDs
watch(
  () => workContext.pageCompetitionCode,
  (code) => {
    if (code) {
      loadMatchIds()
    }
    else {
      matchIds.value = []
    }
  },
)

// Browser IANA timezone name (e.g. "Europe/Paris")
const browserTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone

// Build legacy PDF URL with season + competition params
// Uses full legacy base URL (different host from app4)
const pdfUrl = (file: string, extra?: Record<string, string | number>): string => {
  const params = new URLSearchParams()
  params.set('S', workContext.season)
  params.set('Compet', workContext.pageCompetitionCode)
  params.set('tz', browserTimezone)
  if (extra) {
    Object.entries(extra).forEach(([k, v]) => params.set(k, String(v)))
  }
  return `${legacyBase}/admin/${file}?${params.toString()}`
}

// Build public PDF URL (PdfXxx.php at root, not /admin/)
const publicPdfUrl = (file: string): string => {
  const params = new URLSearchParams()
  params.set('S', workContext.season)
  params.set('Compet', workContext.pageCompetitionCode)
  params.set('tz', browserTimezone)
  return pdf.publicHref(`${legacyBase}/${file}?${params.toString()}`)
}

// General ranking, published: public PDF of api2, reference document of the public charter (PDF_GOTENBERG.md § 8.6)
const publicRankingUrl = computed(() => pdf.publicUrl('ranking', {
  season: workContext.season,
  competition: workContext.pageCompetitionCode,
}))

// Registered teams by pool: admin PDF of api2, signed link
const openTeamsGroups = () => {
  void pdf.openDocument('teams-groups', {
    season: workContext.season,
    competition: workContext.pageCompetitionCode,
  })
}

// Build event PDF URL
const eventPdfUrl = (file: string, paramName: string): string => {
  if (!selectedEventId.value) return '#'
  const params = new URLSearchParams()
  params.set(paramName, String(selectedEventId.value))
  params.set('S', workContext.season)
  params.set('tz', browserTimezone)
  // Public PDFs (PdfXxx.php) are at root, admin PDFs at /admin/
  if (file.startsWith('Pdf')) {
    return pdf.publicHref(`${legacyBase}/${file}?${params.toString()}`)
  }
  return `${legacyBase}/admin/${file}?${params.toString()}`
}

// Build app4 stats route
const statsRoute = (type: string): string => {
  return `/stats/${type}/${workContext.season}/${workContext.pageCompetitionCode}`
}

// Match sheets URL (using match IDs)
const matchSheetsUrl = computed(() => {
  if (matchIds.value.length === 0) return null
  const listMatch = matchIds.value.join(',')
  return pdfUrl('FeuilleMatchMulti.php', { listMatch })
})

// Cumulated cards URL
const cardsUrl = computed(() => {
  return pdfUrl('FeuilleCards.php')
})

// Has valid competition selected
const hasCompetition = computed(() => !!workContext.pageCompetitionCode && !!workContext.season)

// Has valid event selected
const hasEvent = computed(() => !!selectedEventId.value)

// Init
onMounted(async () => {
  loading.value = true
  await workContext.initContext()
  if (authStore.can('documents.events')) {
    await loadEvents()
  }
  // Load match IDs for the current competition (even if initContext() was a no-op on return navigation)
  if (workContext.pageCompetitionCode) {
    await loadMatchIds()
  }
  loading.value = false
})
</script>

<template>
  <div>
    <!-- Page header -->
    <AdminPageHeader
      :title="t('documents.title')"
      :competition-filtered-codes="workContext.pageFilteredCompetitionCodes"
      @competition-change="onCompetitionChange"
    >
      <template #badges>
        <div v-if="workContext.pageCompetition" class="flex items-center gap-2">
          <span
            v-if="workContext.pageCompetition.enActif"
            class="inline-flex items-center px-2 py-1 rounded text-sm font-medium bg-primary-100 dark:bg-primary-900 text-primary-800 dark:text-primary-100"
          >
            EN
          </span>
          <span
            v-if="workContext.pageCompetition.codeTypeclt"
            class="inline-flex items-center px-2 py-1 rounded text-sm font-medium bg-header-200 dark:bg-header-700 text-header-900 dark:text-header-50"
          >
            {{ workContext.pageCompetition.codeTypeclt }}
          </span>
        </div>
      </template>
    </AdminPageHeader>

    <!-- Competition summary -->
    <DocumentsCompetitionSummary
      v-if="!loading && hasCompetition"
      :competition-code="workContext.pageCompetitionCode"
      :season="workContext.season"
      class="mb-6"
    />

    <!-- Loading state -->
    <div v-if="loading" class="text-center py-12 text-header-600 dark:text-header-300">
      <UIcon name="heroicons:arrow-path" class="w-8 h-8 animate-spin mx-auto mb-3" />
      {{ t('common.loading') }}
    </div>

    <!-- Document categories grid -->
    <div v-else class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">

      <!-- ÉQUIPES -->
      <div class="bg-white dark:bg-header-900 rounded-lg shadow overflow-hidden">
        <div class="bg-primary-600 px-4 py-3 flex items-center gap-2">
          <UIcon name="heroicons:user-group" class="w-7 h-7 text-white" />
          <h2 class="text-white font-semibold">{{ t('documents.categories.teams') }}</h2>
        </div>
        <div class="p-4 space-y-2">
          <a
            href="#"
            class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
            :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
            @click.prevent="openTeamsGroups"
          >
            <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
            {{ t('documents.teams.registered') }}
          </a>
          <a
            :href="pdfUrl('FeuillePresence.php')"
            target="_blank"
            class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
            :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
          >
            <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
            {{ t('documents.teams.presence') }}
          </a>
          <a
            v-if="canGetAdminPdf(profile, 'presence', 'visa')"
            :href="pdfUrl('FeuillePresenceVisa.php')"
            target="_blank"
            class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
            :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
          >
            <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
            {{ t('documents.teams.presence_visa') }}
          </a>
          <a
            :href="pdfUrl('FeuillePresencePhoto.php')"
            target="_blank"
            class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
            :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
          >
            <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
            {{ t('documents.teams.presence_photo') }}
          </a>
          <a
            :href="pdfUrl('FeuillePresenceCat.php')"
            target="_blank"
            class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
            :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
          >
            <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
            {{ t('documents.control.presence_category') }}
          </a>
        </div>
      </div>

      <!-- MATCHS -->
      <div class="bg-white dark:bg-header-900 rounded-lg shadow overflow-hidden">
        <div class="bg-primary-600 px-4 py-3 flex items-center gap-2">
          <UIcon name="heroicons:trophy" class="w-7 h-7 text-white" />
          <h2 class="text-white font-semibold">{{ t('documents.categories.matches') }}</h2>
        </div>
        <div class="p-4 space-y-2">
          <a
            :href="pdfUrl('FeuilleListeMatchs.php')"
            target="_blank"
            class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
            :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
          >
            <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
            {{ t('documents.matches.list') }}
          </a>
          <a
            :href="pdfUrl('tableau_openspout.php')"
            target="_blank"
            class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
            :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
          >
            <UIcon name="heroicons:table-cells" class="w-6 h-6 text-header-900 dark:text-header-50" />
            {{ t('documents.matches.export_spreadsheet') }}
          </a>
          <a
            v-if="matchSheetsUrl"
            :href="matchSheetsUrl"
            target="_blank"
            class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
          >
            <UIcon name="heroicons:document-duplicate" class="w-6 h-6 text-header-900 dark:text-header-50" />
            {{ t('documents.matches.match_sheets') }}
            <span class="text-sm text-header-900 dark:text-header-50 italic ml-auto">{{ matchIds.length }} {{ t('documents.matches.matches_count') }}</span>
          </a>
          <div
            v-else-if="loadingMatchIds"
            class="flex items-center gap-2 px-3 py-2 text-header-900 dark:text-header-50"
          >
            <UIcon name="heroicons:arrow-path" class="w-6 h-6 animate-spin" />
            {{ t('common.loading') }}
          </div>
          <div
            v-else
            class="flex items-center gap-2 px-3 py-2 text-header-900 dark:text-header-50"
          >
            <UIcon name="heroicons:document-duplicate" class="w-6 h-6" />
            {{ t('documents.matches.match_sheets') }}
            <span class="text-sm ml-auto">{{ t('documents.matches.no_matches') }}</span>
          </div>
        </div>
      </div>

      <!-- CLASSEMENTS -->
      <div class="bg-white dark:bg-header-900 rounded-lg shadow overflow-hidden">
        <div class="bg-primary-600 px-4 py-3 flex items-center gap-2">
          <UIcon name="heroicons:chart-bar" class="w-7 h-7 text-white" />
          <h2 class="text-white font-semibold">{{ t('documents.categories.rankings') }}</h2>
        </div>
        <div class="p-4 space-y-4">
          <!-- No type / no competition selected -->
          <template v-if="!competitionType">
            <p class="px-3 py-2 text-sm text-header-900 dark:text-header-50 italic">
              {{ hasCompetition ? t('documents.rankings.no_type') : t('documents.select_competition') }}
            </p>
          </template>

          <template v-else>
            <!-- Sub-section: Classement calculé (profiles 1–6, PDF_GOTENBERG.md I5) -->
            <div v-if="canGetAdminPdf(profile, 'ranking')">
              <p class="px-3 text-sm font-semibold text-header-900 dark:text-header-50 uppercase tracking-wide mb-1">
                {{ t('documents.rankings.computed') }}
              </p>
              <div class="space-y-1">
                <!-- CHPT -->
                <template v-if="competitionType === 'CHPT'">
                  <a
                    :href="pdfUrl('FeuilleCltChpt.php')"
                    target="_blank"
                    class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
                    :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
                  >
                    <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
                    {{ t('documents.rankings.provisional') }}
                  </a>
                  <a
                    :href="pdfUrl('FeuilleCltChptDetail.php')"
                    target="_blank"
                    class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
                    :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
                  >
                    <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
                    {{ t('documents.rankings.detail_team') }}
                  </a>
                  <a
                    :href="pdfUrl('FeuilleCltNiveauJournee.php')"
                    target="_blank"
                    class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
                    :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
                  >
                    <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
                    {{ t('documents.rankings.detail_gameday') }}
                  </a>
                </template>
                <!-- CP -->
                <template v-else-if="competitionType === 'CP'">
                  <a
                    :href="pdfUrl('FeuilleCltNiveau.php')"
                    target="_blank"
                    class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
                    :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
                  >
                    <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
                    {{ t('documents.rankings.provisional') }}
                  </a>
                  <a
                    :href="pdfUrl('FeuilleCltNiveauPhase.php')"
                    target="_blank"
                    class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
                    :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
                  >
                    <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
                    {{ t('documents.rankings.detail_phase') }}
                  </a>
                  <a
                    :href="pdfUrl('FeuilleCltNiveauDetail.php')"
                    target="_blank"
                    class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
                    :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
                  >
                    <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
                    {{ t('documents.rankings.detail_team') }}
                  </a>
                </template>
                <!-- MULTI -->
                <template v-else-if="competitionType === 'MULTI'">
                  <a
                    :href="pdfUrl('FeuilleCltMulti.php')"
                    target="_blank"
                    class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
                    :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
                  >
                    <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
                    {{ t('documents.rankings.multi') }}
                  </a>
                </template>
              </div>
            </div>

            <!-- Sub-section: Classement publié -->
            <div>
              <p class="px-3 text-sm font-semibold text-header-900 dark:text-header-50 uppercase tracking-wide mb-1">
                {{ t('documents.rankings.published') }}
              </p>
              <div class="space-y-1">
                <!-- CHPT -->
                <template v-if="competitionType === 'CHPT'">
                  <a
                    :href="publicRankingUrl"
                    target="_blank"
                    class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
                    :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
                  >
                    <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
                    {{ t('documents.rankings.general') }}
                  </a>
                  <a
                    :href="publicPdfUrl('PdfCltChptDetail.php')"
                    target="_blank"
                    class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
                    :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
                  >
                    <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
                    {{ t('documents.rankings.detail_team') }}
                  </a>
                  <a
                    :href="publicPdfUrl('PdfCltNiveauJournee.php')"
                    target="_blank"
                    class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
                    :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
                  >
                    <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
                    {{ t('documents.rankings.detail_gameday') }}
                  </a>
                </template>
                <!-- CP -->
                <template v-else-if="competitionType === 'CP'">
                  <a
                    :href="publicRankingUrl"
                    target="_blank"
                    class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
                    :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
                  >
                    <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
                    {{ t('documents.rankings.general') }}
                  </a>
                  <a
                    :href="publicPdfUrl('PdfCltNiveauPhase.php')"
                    target="_blank"
                    class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
                    :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
                  >
                    <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
                    {{ t('documents.rankings.detail_phase') }}
                  </a>
                  <a
                    :href="publicPdfUrl('PdfCltNiveauDetail.php')"
                    target="_blank"
                    class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
                    :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
                  >
                    <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
                    {{ t('documents.rankings.detail_team') }}
                  </a>
                </template>
                <!-- MULTI -->
                <template v-else-if="competitionType === 'MULTI'">
                  <a
                    :href="publicRankingUrl"
                    target="_blank"
                    class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
                    :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
                  >
                    <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
                    {{ t('documents.rankings.multi') }}
                  </a>
                </template>
              </div>
            </div>
          </template>
        </div>
      </div>

      <!-- STATISTIQUES -->
      <div class="bg-white dark:bg-header-900 rounded-lg shadow overflow-hidden">
        <div class="bg-primary-600 px-4 py-3 flex items-center gap-2">
          <UIcon name="heroicons:chart-bar-square" class="w-7 h-7 text-white" />
          <h2 class="text-white font-semibold">{{ t('documents.categories.statistics') }}</h2>
        </div>
        <div class="p-4 space-y-2">
          <NuxtLink
            v-for="stat in [
              { type: 'Buteurs', label: t('documents.stats.scorers') },
              { type: 'Attaque', label: t('documents.stats.attack') },
              { type: 'Defense', label: t('documents.stats.defense') },
              { type: 'Cartons', label: t('documents.stats.cards_players') },
              { type: 'CartonsEquipe', label: t('documents.stats.cards_teams') },
              { type: 'Fairplay', label: t('documents.stats.fairplay_players') },
              { type: 'FairplayEquipe', label: t('documents.stats.fairplay_teams') },
              { type: 'Arbitrage', label: t('documents.stats.refereeing_refs') },
              { type: 'ArbitrageEquipe', label: t('documents.stats.refereeing_teams') }
            ]"
            :key="stat.type"
            :to="hasCompetition ? statsRoute(stat.type) : undefined"
            class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
            :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
          >
            <UIcon name="heroicons:arrow-top-right-on-square" class="w-6 h-6 text-purple-900 dark:text-purple-300" />
            {{ stat.label }}
          </NuxtLink>
        </div>
      </div>

      <!-- ÉVÉNEMENT (profile <= 2 only) -->
      <div v-if="authStore.can('documents.events')" class="bg-white dark:bg-header-900 rounded-lg shadow overflow-hidden">
        <div class="bg-primary-600 px-4 py-3 flex items-center gap-2">
          <UIcon name="heroicons:calendar" class="w-7 h-7 text-white" />
          <h2 class="text-white font-semibold">{{ t('documents.categories.event') }}</h2>
          <RightsBadge perm="documents.events" />
        </div>
        <div class="p-4 space-y-3">
          <!-- Event selector -->
          <div>
            <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
              {{ t('documents.event.select') }}
            </label>
            <select
              v-model="selectedEventId"
              class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg bg-white dark:bg-header-900 text-header-900 dark:text-header-50 text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
            >
              <option v-for="evt in events" :key="evt.id" :value="evt.id">
                {{ evt.libelle }}
              </option>
            </select>
          </div>

          <div class="space-y-2">
            <a
              :href="eventPdfUrl('FeuilleListeMatchs.php', 'idEvenement')"
              target="_blank"
              class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
              :class="{ 'opacity-40 pointer-events-none': !hasEvent }"
            >
              <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
              {{ t('documents.event.matches') }}
            </a>
            <a
              :href="eventPdfUrl('PdfQrCodes.php', 'Evt')"
              target="_blank"
              class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
              :class="{ 'opacity-40 pointer-events-none': !hasEvent }"
            >
              <UIcon name="heroicons:qr-code" class="w-6 h-6 text-header-900 dark:text-header-50" />
              {{ t('documents.event.qr_codes') }}
            </a>
            <a
              :href="eventPdfUrl('PdfQrCodeApp.php', 'Evt')"
              target="_blank"
              class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
              :class="{ 'opacity-40 pointer-events-none': !hasEvent }"
            >
              <UIcon name="heroicons:qr-code" class="w-6 h-6 text-header-900 dark:text-header-50" />
              {{ t('documents.event.qr_code_app') }}
            </a>
          </div>
        </div>
      </div>

      <!-- CONTRÔLE (profile <= 6 only) -->
      <div v-if="authStore.can('documents.control')" class="bg-white dark:bg-header-900 rounded-lg shadow overflow-hidden">
        <div class="bg-warning-600 px-4 py-3 flex items-center gap-2">
          <UIcon name="heroicons:shield-check" class="w-7 h-7 text-white" />
          <h2 class="text-white font-semibold">{{ t('documents.categories.control') }}</h2>
          <RightsBadge perm="documents.control" />
        </div>
        <div class="p-4 space-y-2">
          <NuxtLink
            :to="hasCompetition ? statsRoute('CJouees3b') : undefined"
            class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
            :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
          >
            <UIcon name="heroicons:arrow-top-right-on-square" class="w-6 h-6 text-danger-900 dark:text-danger-400" />
            {{ t('documents.control.team_roster_check') }}
          </NuxtLink>
          <NuxtLink
            :to="hasCompetition ? statsRoute('CJouees3') : undefined"
            class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
            :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
          >
            <UIcon name="heroicons:arrow-top-right-on-square" class="w-6 h-6 text-danger-900 dark:text-danger-400" />
            {{ t('documents.control.irregularities') }}
          </NuxtLink>
          <a
            :href="pdfUrl('FeuillePresenceU21.php')"
            target="_blank"
            class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
            :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
          >
            <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
            {{ t('documents.control.presence_u21') }}
          </a>
          <RightsBadge v-if="authStore.can('documents.birthdateSheet')" perm="documents.birthdateSheet" />
          <a
            v-if="authStore.can('documents.birthdateSheet')"
            :href="pdfUrl('FeuillePresenceNaissance.php')"
            target="_blank"
            class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
            :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
          >
            <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
            {{ t('documents.control.presence_naissance') }}
          </a>
          <NuxtLink
            :to="hasCompetition ? statsRoute('CJouees') : undefined"
            class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
            :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
          >
            <UIcon name="heroicons:arrow-top-right-on-square" class="w-6 h-6 text-danger-900 dark:text-danger-400" />
            {{ t('documents.control.competitions_played_club') }}
          </NuxtLink>
          <NuxtLink
            :to="hasCompetition ? statsRoute('CJouees2') : undefined"
            class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
            :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
          >
            <UIcon name="heroicons:arrow-top-right-on-square" class="w-6 h-6 text-danger-900 dark:text-danger-400" />
            {{ t('documents.control.competitions_played_team') }}
          </NuxtLink>
          <NuxtLink
            :to="hasCompetition ? statsRoute('LicenciesNationaux') : undefined"
            class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
            :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
          >
            <UIcon name="heroicons:arrow-top-right-on-square" class="w-6 h-6 text-danger-900 dark:text-danger-400" />
            {{ t('documents.control.national_licensees') }}
          </NuxtLink>
          <NuxtLink
            :to="hasCompetition ? statsRoute('CoherenceMatchs') : undefined"
            class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
            :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
          >
            <UIcon name="heroicons:arrow-top-right-on-square" class="w-6 h-6 text-danger-900 dark:text-danger-400" />
            {{ t('documents.control.match_consistency') }}
          </NuxtLink>
          <a
            :href="cardsUrl"
            target="_blank"
            class="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-header-50 dark:hover:bg-header-800 text-header-900 dark:text-header-50 transition-colors"
            :class="{ 'opacity-40 pointer-events-none': !hasCompetition }"
          >
            <UIcon name="heroicons:document-text" class="w-6 h-6 text-header-900 dark:text-header-50" />
            {{ t('documents.control.cumulated_cards') }}
          </a>
        </div>
      </div>
    </div>

    <!-- Scroll to top button -->
    <AdminScrollToTop :title="t('common.scroll_to_top')" />
  </div>
</template>
