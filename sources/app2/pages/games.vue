<template>
  <div class="container-fluid pb-16">
    <AppSecondaryNav show-event-info>
      <template #left>
        <button
          class="ml-2 sm:ml-4 px-2 sm:px-3 py-1 border-2 rounded-md transition-colors flex items-center space-x-1 text-sm sm:text-base hover:bg-gray-100 cursor-pointer"
          :style="hasActiveFilters ? 'background-color: #dbeafe; border: 2px solid #60a5fa; color: #1e40af;' : 'border: 2px solid #d1d5db;'"
          @click="showFilters = !showFilters"
        >
          <UIcon name="i-heroicons-funnel" class="h-4 w-4" />
          <span class="hidden sm:inline">{{ t('nav.Filters') }}</span>
          <UIcon
            :name="showFilters ? 'i-heroicons-chevron-up' : 'i-heroicons-chevron-down'"
            class="h-4 w-4"
          />
        </button>
        <select
          v-model="fav_dates"
          class="ml-2 block w-auto px-2 sm:px-3 py-1 sm:py-2 border-2 text-sm sm:text-base focus:outline-none focus:ring-indigo-500 focus:border-indigo-500 rounded-md transition-colors hover:bg-gray-100 cursor-pointer"
          :style="hasActiveDateFilter ? 'background-color: #dbeafe; border: 2px solid #60a5fa; color: #1e40af;' : 'border: 2px solid #d1d5db;'"
          @change="changeFav"
        >
          <option value="">{{ t('Games.AllDates') }}</option>
          <option v-for="(game_date, index) in game_dates" :key="index" :value="game_date">
            {{ formatDate(game_date) }}
          </option>
          <option disabled>──────</option>
          <option value="Today">{{ t('Games.Today') }}</option>
          <option value="Tomorow">{{ t('Games.Tomorow') }}</option>
          <option value="Prev">{{ t('Games.Prev') }}</option>
          <option value="Next">{{ t('Games.Next') }}</option>
        </select>
      </template>
      <template #right>
        <button v-if="visibleButton" class="p-2 rounded-md hover:bg-gray-100 cursor-pointer" @click="handleRefresh">
          <UIcon name="i-heroicons-arrow-path" class="h-6 w-6" />
        </button>
      </template>
    </AppSecondaryNav>

    <div v-if="showFilters" class="p-4 bg-gray-50">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
          <div class="flex items-center justify-between mb-2">
            <label class="block text-sm font-medium text-gray-700">{{ t('Games.Categories') }}</label>
            <button
              v-if="fav_categories.length > 0"
              class="flex items-center px-2 py-1 text-xs text-red-600 hover:text-red-800 dark:hover:text-red-400 hover:bg-red-50 rounded-md border border-red-200 hover:border-red-300 transition-colors cursor-pointer"
              :title="t('Games.Reset')"
              @click="resetCategories"
            >
              <UIcon name="i-heroicons-x-mark" class="h-3 w-3 mr-1" />
              {{ t('Games.Reset') }}
            </button>
          </div>
          <div class="max-h-48 overflow-y-auto border rounded-md p-3 bg-surface space-y-2">
            <div v-for="category in categories" :key="category" class="flex items-center">
              <UCheckbox
                :id="`cat-${category}`"
                :model-value="fav_categories.includes(category)"
                @update:model-value="(checked) => toggleCategory(category, checked)"
              />
              <label :for="`cat-${category}`" class="ml-2 text-sm text-gray-700 cursor-pointer">
                {{ category }}
              </label>
            </div>
          </div>
        </div>
        <div>
          <div class="flex items-center justify-between mb-2">
            <label class="block text-sm font-medium text-gray-700">{{ t('Games.Teams') }} & {{ t('Games.Refs') }}</label>
            <div class="flex items-center space-x-2">
              <div class="relative">
                <input
                  v-model="teamSearchQuery"
                  type="text"
                  :placeholder="t('Games.Search')"
                  class="text-xs px-2 py-1 border border-gray-300 rounded-md pr-6 w-32"
                >
                <button
                  v-if="teamSearchQuery"
                  class="absolute right-1 top-1/2 transform -translate-y-1/2 text-gray-400 hover:text-gray-600 cursor-pointer"
                  @click="teamSearchQuery = ''"
                >
                  <UIcon name="i-heroicons-x-mark" class="h-3 w-3" />
                </button>
              </div>
              <button
                v-if="fav_teams.length > 0"
                class="flex items-center px-2 py-1 text-xs text-red-600 hover:text-red-800 dark:hover:text-red-400 hover:bg-red-50 rounded-md border border-red-200 hover:border-red-300 transition-colors cursor-pointer"
                :title="t('Games.Reset')"
                @click="resetTeams"
              >
                <UIcon name="i-heroicons-x-mark" class="h-3 w-3 mr-1" />
                {{ t('Games.Reset') }}
              </button>
            </div>
          </div>
          <div class="max-h-48 overflow-y-auto border rounded-md p-3 bg-surface space-y-2">
            <!-- Teams group -->
            <template v-if="filteredTeams.length > 0">
              <div class="text-xs font-semibold text-blue-500 uppercase tracking-wide border-b border-blue-200 pb-1 mb-2">
                {{ t('Games.Teams') }}
              </div>
              <div v-for="item in filteredTeams" :key="`team-${item}`" class="flex items-center">
                <UCheckbox
                  :id="`team-${item}`"
                  :model-value="fav_teams.includes(item)"
                  @update:model-value="(checked) => toggleTeam(item, checked)"
                />
                <label :for="`team-${item}`" class="ml-2 text-sm text-gray-700 cursor-pointer">
                  {{ item }}
                </label>
              </div>
            </template>
            <!-- Refs group -->
            <template v-if="filteredRefs.length > 0">
              <div class="text-xs font-semibold text-blue-500 uppercase tracking-wide border-b border-blue-200 pb-1 mb-2" :class="{ 'mt-3': filteredTeams.length > 0 }">
                {{ t('Games.Refs') }}
              </div>
              <div v-for="item in filteredRefs" :key="`ref-${item}`" class="flex items-center">
                <UCheckbox
                  :id="`ref-${item}`"
                  :model-value="fav_teams.includes(item)"
                  @update:model-value="(checked) => toggleTeam(item, checked)"
                />
                <label :for="`ref-${item}`" class="ml-2 text-sm text-gray-700 cursor-pointer">
                  {{ item }}
                </label>
              </div>
            </template>
          </div>
        </div>
        <div class="flex items-center">
          <label class="relative inline-flex items-center cursor-pointer">
            <input
              v-model="showRefs"
              type="checkbox"
              class="sr-only peer"
              @change="changeFav"
            >
            <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-blue-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-blue-600" />
          </label>
          <label class="ml-2 block text-sm font-medium text-gray-700">{{ t('Games.ShowRefs') }}</label>
        </div>
        <div class="flex items-center">
          <label class="relative inline-flex items-center cursor-pointer">
            <input
              v-model="showShotclock"
              type="checkbox"
              class="sr-only peer"
              @change="changeFav"
            >
            <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-blue-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-blue-600" />
          </label>
          <label class="ml-2 block text-sm font-medium text-gray-700">{{ t('Games.ShowShotclock') }}</label>
        </div>
        <div class="hidden md:flex items-center">
          <label class="relative inline-flex items-center cursor-pointer">
            <input
              v-model="showFlags"
              type="checkbox"
              class="sr-only peer"
              @change="changeFav"
            >
            <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-blue-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-blue-600" />
          </label>
          <label class="ml-2 block text-sm font-medium text-gray-700">{{ t('Games.ShowFlags') }}</label>
        </div>
      </div>
    </div>

    <div v-if="isEmpty" class="flex items-center justify-center py-12 text-gray-400 italic text-sm">
      {{ t('Games.NoGames') }}
    </div>
    <GameList v-else :key="locale" :games="filteredGames" :show-refs="showRefs" :show-shotclock="showShotclock" :show-flags="showFlags" :games-count="gamesCount" :filtered-games-count="filteredGamesCount" :is-group-mode="isGroupMode" />

    <AppScrollButtons />
    <AppFooter />
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useGames } from '~/composables/useGames'
import { useAutoRefresh } from '~/composables/useAutoRefresh'
import { useGameStore } from '~/stores/gameStore'
import GameList from '~/components/GameList.vue'

// Protect this page - require event selection
definePageMeta({
  middleware: 'event-guard'
})

const { t, locale } = useI18n()
const showFilters = ref(false)
const teamSearchQuery = ref('')
const visibleButton = ref(true)

// Page-specific SEO
useSeoMeta({
  title: 'Games - KPI Application',
  description: 'Browse all kayak polo matches, filter by categories, teams, and dates. Real-time scores and schedules.',
  ogTitle: 'Games - KPI Application',
  ogDescription: 'Browse all kayak polo matches with real-time scores'
})

const {
  gamesCount,
  filteredGames,
  filteredGamesCount,
  isGroupMode,
  categories,
  game_dates,
  teamsFilteredByCategories,
  showRefs,
  showShotclock,
  showFlags,
  fav_categories,
  fav_teams,
  fav_dates,
  loadGames,
  getFav,
  changeFav
} = useGames()

const gameStore = useGameStore()
const isEmpty = computed(() => gamesCount.value === 0 && !gameStore.loading)

const handleRefresh = () => {
  visibleButton.value = false
  loadGames(true)
  setTimeout(() => {
    visibleButton.value = true
  }, 5000)
}

useAutoRefresh(() => loadGames(true), 'games_last_api_load')

onMounted(async () => {
  await getFav()
  await loadGames()
})


const hasActiveFilters = computed(() => {
  return fav_categories.value.length > 0 ||
         fav_teams.value.length > 0 ||
         showRefs.value !== true ||
         showShotclock.value !== false ||
         showFlags.value !== true
})

const hasActiveDateFilter = computed(() => {
  return fav_dates.value !== ''
})

const filteredTeams = computed(() => {
  const base = teamsFilteredByCategories.value.teams
  if (!teamSearchQuery.value) return base
  return base.filter(item =>
    item.toLowerCase().includes(teamSearchQuery.value.toLowerCase())
  )
})

const filteredRefs = computed(() => {
  const base = teamsFilteredByCategories.value.refs
  if (!teamSearchQuery.value) return base
  return base.filter(item =>
    item.toLowerCase().includes(teamSearchQuery.value.toLowerCase())
  )
})

const resetCategories = () => {
  fav_categories.value = []
  changeFav()
}

const resetTeams = () => {
  fav_teams.value = []
  changeFav()
}

const toggleCategory = (category, checked) => {
  if (checked) {
    if (!fav_categories.value.includes(category)) {
      fav_categories.value.push(category)
    }
  } else {
    const index = fav_categories.value.indexOf(category)
    if (index > -1) {
      fav_categories.value.splice(index, 1)
    }
  }
  changeFav()
}

const toggleTeam = (team, checked) => {
  if (checked) {
    if (!fav_teams.value.includes(team)) {
      fav_teams.value.push(team)
    }
  } else {
    const index = fav_teams.value.indexOf(team)
    if (index > -1) {
      fav_teams.value.splice(index, 1)
    }
  }
  changeFav()
}

const formatDate = (dateString) => {
  const date = new Date(dateString)
  return new Intl.DateTimeFormat(locale.value, {
    day: 'numeric',
    month: 'long',
    year: 'numeric'
  }).format(date)
}
</script>