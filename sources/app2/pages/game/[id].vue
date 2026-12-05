<template>
  <div class="container-fluid pb-16">
    <AppSecondaryNav hide-left hide-right show-event-info>
      <template #left>
        <button
          class="flex items-center gap-2 px-3 py-1 text-sm border-2 border-gray-300 rounded-md hover:bg-gray-100 transition-colors cursor-pointer"
          @click="goBack"
        >
          <UIcon name="i-heroicons-arrow-left" class="h-4 w-4" />
          {{ t('MatchSheet.Back') }}
        </button>
      </template>
      <template #right>
        <div class="flex items-center gap-2">
          <button
            v-if="refreshButtonVisible"
            class="flex items-center gap-2 p-2 rounded-md hover:bg-gray-100 cursor-pointer"
            :title="t('MatchSheet.Refresh')"
            @click="handleRefresh"
          >
            <UIcon name="i-heroicons-arrow-path" class="h-6 w-6" />
            <span class="hidden sm:inline text-sm">{{ t('MatchSheet.Refresh') }}</span>
          </button>
        </div>
      </template>
    </AppSecondaryNav>

    <div class="p-4">
      <GameSheet
        :match-data="matchData"
        :loading="loading"
        :error="error"
        :game-id="gameId"
        :medal-catalog="medalCatalog"
        @refresh="handleRefresh"
      />
    </div>

    <AppFooter />
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useApi } from '~/composables/useApi'
import GameSheet from '~/components/GameSheet.vue'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const { getApi } = useApi()
const { selectForGame } = useContextSelection()

const gameId = computed(() => route.params.id)
const matchData = ref(null)
const loading = ref(true)
const error = ref(null)
const refreshButtonVisible = ref(true)

// Page-specific SEO
const pageTitle = computed(() =>
  matchData.value
    ? `${matchData.value.team_a.label} vs ${matchData.value.team_b.label} - ${t('MatchSheet.Title')}`
    : t('MatchSheet.Title')
)

useSeoMeta({
  title: pageTitle,
  description: 'View match sheet details including team compositions, events timeline, and player statistics.',
  ogTitle: pageTitle,
  ogDescription: 'Match sheet with complete game details'
})

const goBack = () => {
  // Use browser history if available, otherwise go to games page
  if (window.history.length > 1) {
    router.back()
  } else {
    router.push('/games')
  }
}

// Medals published on app2 (FEATURE_MATCH_MEDALS.md § 9.1): optional, never blocks the score sheet.
const { catalog: medalCatalog, load: loadMedalCatalog } = useMedalCatalog()

const loadMatchSheet = async () => {
  loading.value = true
  error.value = null

  try {
    const response = await getApi(`/game-sheet/${gameId.value}`)

    if (response.ok) {
      matchData.value = await response.json()
      await alignContext()
    } else if (response.status === 404) {
      error.value = t('MatchSheet.NotFound')
    } else {
      error.value = t('MatchSheet.NotFound')
    }
  } catch (e) {
    console.error('Error loading game sheet:', e)
    error.value = t('MatchSheet.NotFound')
  } finally {
    loading.value = false
  }
}

// Opened from elsewhere (the public website): the application moves to the event or group of the game, so that the
// other games and the teams the visitor goes to next belong to it. `?event=` is the event the link came from.
const alignContext = async () => {
  const wantedEvent = parseInt(route.query.event)
  await selectForGame(matchData.value.context ?? { season: '', group: null, events: [] }, Number.isNaN(wantedEvent) ? null : wantedEvent)
  if (route.query.event) {
    router.replace({ path: route.path })
  }
}

const handleRefresh = () => {
  refreshButtonVisible.value = false
  loadMatchSheet()
  setTimeout(() => {
    refreshButtonVisible.value = true
  }, 5000)
}

onMounted(() => {
  loadMatchSheet()
  loadMedalCatalog()
})
</script>
