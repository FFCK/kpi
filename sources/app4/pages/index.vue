<script setup lang="ts">
definePageMeta({
  layout: 'admin',
  middleware: 'auth'
})

const { t } = useI18n()
const authStore = useAuthStore()
// Note: workContext is initialized by WorkContextSelector component

// Tutoriel guidé — lance le tour à la 1re visite, ou propose les nouveautés au retour.
// Voir DOC/specs/TUTORIEL_ADMIN2.md
const { maybeAutoStart } = useGuidedTour('welcome')
onMounted(() => {
  // Léger délai pour laisser le contexte de travail se monter avant le surlignage.
  setTimeout(() => { maybeAutoStart() }, 600)
})
</script>

<template>
  <div>
    <!-- Site title -->
    <p class="mb-4 text-sm text-center text-xl font-bold text-header-800 dark:text-header-100">
      {{ t('app.home_title') }}
    </p>

    <!-- Page header -->
    <div class="mb-6">
      <h1 class="text-2xl font-bold text-header-900 dark:text-header-50">
        {{ t('dashboard.title') }}
      </h1>
      <p class="mt-1 text-sm text-header-600 dark:text-header-300">
        {{ t('dashboard.welcome', { name: authStore.user?.firstname }) }}
      </p>
    </div>

    <!-- Work Context Selector -->
    <div class="mb-6">
      <AdminWorkContextSelector />
    </div>

    <!-- Quick stats / navigation cards -->
    <div data-tour="home-shortcuts" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
      <!-- Competitions card -->
      <div v-if="authStore.can('competitions.view')" class="relative">
        <NuxtLink
          to="/competitions"
          class="block h-full p-6 bg-white dark:bg-header-900 rounded-lg shadow hover:shadow-md transition-shadow"
        >
          <div class="flex items-center gap-4">
            <div class="p-3 bg-primary-100 dark:bg-primary-950 rounded-lg">
              <UIcon name="i-heroicons-trophy" class="w-6 h-6 text-primary-600 dark:text-primary-300" />
            </div>
            <div>
              <h3 class="font-semibold text-header-900 dark:text-header-50">{{ t('menu.competition') }}</h3>
              <p class="text-sm text-header-600 dark:text-header-300">{{ t('dashboard.manage_competitions') }}</p>
            </div>
          </div>
        </NuxtLink>
        <RightsBadge perm="competitions.view" class="absolute top-2 right-2" />
      </div>

      <!-- Teams card -->
      <div v-if="authStore.can('teams.view')" class="relative">
        <NuxtLink
          to="/teams"
          class="block h-full p-6 bg-white dark:bg-header-900 rounded-lg shadow hover:shadow-md transition-shadow"
        >
          <div class="flex items-center gap-4">
            <div class="p-3 bg-primary-100 dark:bg-primary-950 rounded-lg">
              <UIcon name="i-heroicons-user-group" class="w-6 h-6 text-primary-600 dark:text-primary-300" />
            </div>
            <div>
              <h3 class="font-semibold text-header-900 dark:text-header-50">{{ t('menu.teams') }}</h3>
              <p class="text-sm text-header-600 dark:text-header-300">{{ t('dashboard.manage_teams') }}</p>
            </div>
          </div>
        </NuxtLink>
        <RightsBadge perm="teams.view" class="absolute top-2 right-2" />
      </div>

      <!-- Gamedays/Phases card -->
      <div v-if="authStore.can('gamedays.view')" class="relative">
        <NuxtLink
          to="/gamedays"
          class="block h-full p-6 bg-white dark:bg-header-900 rounded-lg shadow hover:shadow-md transition-shadow"
        >
          <div class="flex items-center gap-4">
            <div class="p-3 bg-primary-100 dark:bg-primary-950 rounded-lg">
              <UIcon name="i-heroicons-calendar-days" class="w-6 h-6 text-primary-600 dark:text-primary-300" />
            </div>
            <div>
              <h3 class="font-semibold text-header-900 dark:text-header-50">{{ t('menu.gamedays') }}</h3>
              <p class="text-sm text-header-600 dark:text-header-300">{{ t('dashboard.manage_gamedays') }}</p>
            </div>
          </div>
        </NuxtLink>
        <RightsBadge perm="gamedays.view" class="absolute top-2 right-2" />
      </div>

      <!-- Rankings card -->
      <div v-if="authStore.can('rankings.view')" class="relative">
        <NuxtLink
          to="/rankings"
          class="block h-full p-6 bg-white dark:bg-header-900 rounded-lg shadow hover:shadow-md transition-shadow"
        >
          <div class="flex items-center gap-4">
            <div class="p-3 bg-primary-100 dark:bg-primary-950 rounded-lg">
              <UIcon name="i-heroicons-chart-bar-square" class="w-6 h-6 text-primary-600 dark:text-primary-300" />
            </div>
            <div>
              <h3 class="font-semibold text-header-900 dark:text-header-50">{{ t('menu.rankings') }}</h3>
              <p class="text-sm text-header-600 dark:text-header-300">{{ t('dashboard.manage_rankings') }}</p>
            </div>
          </div>
        </NuxtLink>
        <RightsBadge perm="rankings.view" class="absolute top-2 right-2" />
      </div>

      <!-- Documents card -->
      <div v-if="authStore.can('documents.view')" class="relative">
        <NuxtLink
          to="/documents"
          class="block h-full p-6 bg-white dark:bg-header-900 rounded-lg shadow hover:shadow-md transition-shadow"
        >
          <div class="flex items-center gap-4">
            <div class="p-3 bg-primary-100 dark:bg-primary-950 rounded-lg">
              <UIcon name="i-heroicons-document-text" class="w-6 h-6 text-primary-600 dark:text-primary-300" />
            </div>
            <div>
              <h3 class="font-semibold text-header-900 dark:text-header-50">{{ t('menu.documents') }}</h3>
              <p class="text-sm text-header-600 dark:text-header-300">{{ t('dashboard.manage_documents') }}</p>
            </div>
          </div>
        </NuxtLink>
        <RightsBadge perm="documents.view" class="absolute top-2 right-2" />
      </div>

      <!-- Games card -->
      <div v-if="authStore.can('games.view')" class="relative">
        <NuxtLink
          to="/games"
          class="block h-full p-6 bg-white dark:bg-header-900 rounded-lg shadow hover:shadow-md transition-shadow"
        >
          <div class="flex items-center gap-4">
            <div class="p-3 bg-primary-100 dark:bg-primary-950 rounded-lg">
              <UIcon name="i-heroicons-play-circle" class="w-6 h-6 text-primary-600 dark:text-primary-300" />
            </div>
            <div>
              <h3 class="font-semibold text-header-900 dark:text-header-50">{{ t('menu.matches') }}</h3>
              <p class="text-sm text-header-600 dark:text-header-300">{{ t('dashboard.manage_games') }}</p>
            </div>
          </div>
        </NuxtLink>
        <RightsBadge perm="games.view" class="absolute top-2 right-2" />
      </div>

      <!-- Statistics card -->
      <div v-if="authStore.can('stats.view')" class="relative">
        <NuxtLink
          to="/stats"
          class="block h-full p-6 bg-white dark:bg-header-900 rounded-lg shadow hover:shadow-md transition-shadow"
        >
          <div class="flex items-center gap-4">
            <div class="p-3 bg-primary-100 dark:bg-primary-950 rounded-lg">
              <UIcon name="i-heroicons-chart-bar" class="w-6 h-6 text-primary-600 dark:text-primary-300" />
            </div>
            <div>
              <h3 class="font-semibold text-header-900 dark:text-header-50">{{ t('menu.statistics') }}</h3>
              <p class="text-sm text-header-600 dark:text-header-300">{{ t('dashboard.view_statistics') }}</p>
            </div>
          </div>
        </NuxtLink>
        <RightsBadge perm="stats.view" class="absolute top-2 right-2" />
      </div>
    </div>
  </div>
</template>
