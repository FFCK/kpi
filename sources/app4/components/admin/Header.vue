<script setup lang="ts">
import { EVENT_ICON } from '~/utils/eventPictogram'
import type { User } from '~/types'
import { useAuthStore } from '~/stores/authStore'
import { canViewTeams } from '~/utils/scrutineering'

interface MenuItem {
  to?: string
  icon: string
  label: string
  children?: MenuItem[]
  /** Other route prefixes that also highlight the entry */
  activePaths?: string[]
}

interface MenuGroup {
  key: string
  label: string
  icon: string
  items: MenuItem[]
}

defineProps<{
  user: User | null
  mobileMenuOpen: boolean
}>()

const emit = defineEmits<{
  'toggle-mobile-menu': []
}>()

const { t, locale, setLocale } = useI18n()
const { logout } = useAuth()
const router = useRouter()
const authStore = useAuthStore()
const route = useRoute()

// Tutoriel guidé (onboarding admin2) — voir DOC/specs/TUTORIEL_ADMIN2.md
// Seul le badge « Nouveautés » subsiste ici : la relance se fait depuis /help.
const { hasNewSteps } = useGuidedTour('welcome')

const activeMandateSummary = computed(() =>
  authStore.activeMandate
    ? authStore.mandates.find(m => m.id === authStore.activeMandate!.id) ?? null
    : null
)
const { isOnline } = useOnlineStatus()
const runtimeConfig = useRuntimeConfig()
// Same image as the admin favicon (white logo on a black tile), see DOC/developer/guides/FAVICONS.md
const logoSrc = `${runtimeConfig.app.baseURL.replace(/\/$/, '')}/favicon.png`

const languages = [
  { code: 'fr', label: 'FR', flag: '🇫🇷' },
  { code: 'en', label: 'EN', flag: '🇬🇧' }
]

// Theme selector: light / dark / system (persisted by @nuxtjs/color-mode in localStorage,
// see nuxt.config.ts). `preference` holds the chosen mode ('system' follows the OS).
const colorMode = useColorMode()
const themeOptions = [
  { value: 'light', icon: 'heroicons:sun', labelKey: 'theme.light' },
  { value: 'dark', icon: 'heroicons:moon', labelKey: 'theme.dark' },
  { value: 'system', icon: 'heroicons:computer-desktop', labelKey: 'theme.system' },
] as const

// Competition management menu items (linked to work context)
const competitionMenuItems = computed<MenuItem[]>(() => {
  const profile = authStore.profile
  const items: MenuItem[] = []

  // Compétitions - profile <= 8 (hidden for profile 9)
  if (profile <= 8) {
    items.push({
      to: '/competitions',
      icon: 'heroicons:trophy',
      label: t('menu.competition')
    })
  }

  // Documents - hidden for profile 7 and 9
  if (profile !== 7 && profile <= 8) {
    items.push({
      to: '/documents',
      icon: 'heroicons:document-text',
      label: t('menu.documents_short')
    })
  }

  // Équipes - profile <= 8 and 10, the only entry of the profile 10 (hidden for profile 9)
  if (canViewTeams(profile)) {
    items.push({
      to: '/teams',
      icon: 'heroicons:user-group',
      label: t('menu.teams'),
      // The team presence sheet and the scrutineering are reached from the teams page
      activePaths: ['/presence/team', '/scrutineering']
    })
  }

  // Journées/Phases - profile <= 8 (hidden for profile 9)
  if (profile <= 8) {
    items.push({
      to: '/gamedays',
      icon: 'heroicons:calendar',
      label: t('menu.gamedays_short')
    })
  }

  // Matchs - profile <= 9
  if (profile <= 9) {
    items.push({
      to: '/games',
      icon: 'heroicons:play-circle',
      label: t('menu.matches')
    })
  }

  // Classements - profile <= 8 (hidden for profile 9)
  if (profile <= 8) {
    items.push({
      to: '/rankings',
      icon: 'heroicons:chart-bar',
      label: t('menu.rankings')
    })
  }

  // Statistiques - profile <= 8 (hidden for profile 9)
  if (profile <= 8) {
    items.push({
      to: '/stats',
      icon: 'heroicons:chart-pie',
      label: t('menu.statistics_short')
    })
  }

  return items
})

// Administration menu groups (global, not linked to a specific competition)
const adminMenuGroups = computed<MenuGroup[]>(() => {
  const profile = authStore.profile
  const groups: MenuGroup[] = []

  // Référentiels: groupes, événements, clubs, athlètes, resp. compétitions
  const referentials: MenuItem[] = []
  if (profile <= 2) {
    referentials.push({
      to: '/groups',
      icon: 'heroicons:rectangle-group',
      label: t('menu.groups')
    })
    referentials.push({
      to: '/events',
      icon: EVENT_ICON,
      label: t('menu.events')
    })
  }
  if (profile <= 8) {
    referentials.push({
      to: '/clubs',
      icon: 'heroicons:building-office-2',
      label: t('menu.clubs')
    })
  }
  if (profile <= 8) {
    referentials.push({
      to: '/athletes',
      icon: 'heroicons:user',
      label: t('menu.athletes')
    })
  }
  // Surclassements (PAGE_SURCLASSEMENTS.md) : consultation profils 1 à 8, gestion 1 et 2
  if (profile <= 8) {
    referentials.push({
      to: '/surclassements',
      icon: 'heroicons:arrow-trending-up',
      label: t('menu.surclassements')
    })
  }
  if (profile <= 2) {
    referentials.push({
      to: '/referees-pool',
      icon: 'heroicons:flag',
      label: t('menu.referees_pool')
    })
  }
  // Désignations : profils 1 à 3
  if (profile <= 3) {
    referentials.push({
      to: '/designations',
      icon: 'heroicons:user-group',
      label: t('menu.designations')
    })
  }
  // Rapports officiels : chacun voit ceux qu'il peut lire (rédacteur, auteur, destinataire, profils 1–2)
  if (profile <= 8) {
    referentials.push({
      to: '/reports',
      icon: 'heroicons:document-text',
      label: t('menu.reports')
    })
  }
  // Suspensions (cumuls de cartons, PAGE_SUSPENSIONS.md) : profils 1 et 2
  if (profile <= 2) {
    referentials.push({
      to: '/card-suspensions',
      icon: 'heroicons:no-symbol',
      label: t('menu.card_suspensions')
    })
  }
  if (referentials.length > 0) {
    groups.push({
      key: 'referentials',
      label: t('menu.referentials'),
      icon: 'heroicons:book-open',
      items: referentials
    })
  }

  // Opérations: copie système de jeu, opérations
  const operations: MenuItem[] = []
  if (profile <= 2) {
    operations.push({
      to: '/competitions/copy',
      icon: 'heroicons:document-duplicate',
      label: t('menu.copy')
    })
  }
  if (profile <= 2) {
    operations.push({
      to: '/operations',
      icon: 'heroicons:wrench-screwdriver',
      label: t('menu.operations')
    })
  }
  // Médailles de match (FEATURE_MATCH_MEDALS.md § 9.3, § 13.13): profile 1 only
  if (profile <= 1) {
    operations.push({
      to: '/medals',
      icon: 'heroicons:trophy',
      label: t('menu.medals')
    })
  }
  // Classement national des clubs (PAGE_CLASSEMENT_NATIONAL_CLUBS.md Q-1): profile 1 only
  if (profile <= 1) {
    operations.push({
      to: '/club-ranking',
      icon: 'heroicons:chart-bar-square',
      label: t('menu.club_ranking')
    })
  }
  if (operations.length > 0) {
    groups.push({
      key: 'operations',
      label: t('menu.operations_group'),
      icon: 'heroicons:cog-6-tooth',
      items: operations
    })
  }

  // Live: TV
  const live: MenuItem[] = []
  if (profile <= 2) {
    live.push({
      to: '/tv',
      icon: 'heroicons:tv',
      label: t('menu.tv')
    })
    live.push({
      to: '/live/cache-manager',
      icon: 'heroicons:server-stack',
      label: t('menu.event_cache_manager')
    })
  }
  if (live.length > 0) {
    groups.push({
      key: 'live',
      label: t('menu.live'),
      icon: 'heroicons:signal',
      items: live
    })
  }

  // Droits: utilisateurs, journal
  const rights: MenuItem[] = []
  if (profile <= 4) {
    rights.push({
      to: '/users',
      icon: 'heroicons:users',
      label: t('menu.users')
    })
  }
  if (profile <= 2) {
    rights.push({
      to: '/journal',
      icon: 'heroicons:document-text',
      label: t('menu.journal')
    })
  }
  // Éditorial (site public): Editor capability or profile 1–2 (PAGE_CMS.md, ADM-CMS-01)
  if (authStore.canEditContent) {
    const editorial: MenuItem[] = [
      { to: '/cms/articles', icon: 'heroicons:newspaper', label: t('menu.cms_articles') },
      { to: '/cms/pages', icon: 'heroicons:document-duplicate', label: t('menu.cms_pages') },
      { to: '/cms/media', icon: 'heroicons:photo', label: t('menu.cms_media') },
      { to: '/cms/albums', icon: 'heroicons:rectangle-stack', label: t('menu.cms_albums') },
      { to: '/cms/forms', icon: 'heroicons:clipboard-document-list', label: t('menu.cms_forms') },
    ]
    // Structure of the public website: profile 1 only (ADM-CMS-01, ADM-CMS-33).
    if (authStore.isSuperAdmin) {
      editorial.push(
        { to: '/cms/menu', icon: 'heroicons:bars-3', label: t('menu.cms_menu') },
        { to: '/cms/home', icon: 'heroicons:home', label: t('menu.cms_home') },
        { to: '/cms/redirects', icon: 'heroicons:arrow-uturn-right', label: t('menu.cms_redirects') },
        { to: '/cms/categories', icon: 'heroicons:tag', label: t('menu.cms_categories') },
      )
    }
    groups.push({
      key: 'editorial',
      label: t('menu.editorial'),
      icon: 'heroicons:pencil-square',
      items: editorial
    })
  }

  if (rights.length > 0) {
    groups.push({
      key: 'rights',
      label: t('menu.rights'),
      icon: 'heroicons:shield-check',
      items: rights
    })
  }

  return groups
})

const handleLogout = async () => {
  userMenuOpen.value = false
  await logout()
  router.push('/login')
}

const switchLanguage = (code: string) => {
  setLocale(code as 'en' | 'fr')
}

const isActive = (item: MenuItem) => [item.to!, ...(item.activePaths ?? [])].some(path => route.path.startsWith(path))

// User dropdown
const userMenuOpen = ref(false)
const userMenuRef = ref<HTMLElement | null>(null)

// Nav dropdowns
const openDropdown = ref<string | null>(null)
const navRef = ref<HTMLElement | null>(null)

const toggleDropdown = (label: string) => {
  openDropdown.value = openDropdown.value === label ? null : label
}

// Public links dropdown (right side)
const publicMenuOpen = ref(false)
const publicMenuRef = ref<HTMLElement | null>(null)

// Mobile accordion
const mobileExpanded = ref<string | null>(null)
const toggleMobileExpanded = (label: string) => {
  mobileExpanded.value = mobileExpanded.value === label ? null : label
}

// Close dropdowns when clicking outside
onMounted(() => {
  const handleClickOutside = (event: MouseEvent) => {
    if (userMenuRef.value && !userMenuRef.value.contains(event.target as Node)) {
      userMenuOpen.value = false
    }
    if (navRef.value && !navRef.value.contains(event.target as Node)) {
      openDropdown.value = null
    }
    if (publicMenuRef.value && !publicMenuRef.value.contains(event.target as Node)) {
      publicMenuOpen.value = false
    }
  }
  document.addEventListener('click', handleClickOutside)
  onUnmounted(() => {
    document.removeEventListener('click', handleClickOutside)
  })
})
</script>

<template>
  <header
    class="sticky top-0 z-30 bg-header-950 text-header-50 shadow-lg"
    :class="runtimeConfig.public.appEnv === 'production'
      ? 'border-b border-header-800'
      : runtimeConfig.public.appEnv === 'preprod'
        ? 'border-t-4 border-orange-500'
        : 'border-t-4 border-yellow-400'"
  >
    <!-- Top bar -->
    <div class="px-4 lg:px-6">
      <div class="flex items-center justify-between h-16">
        <!-- Left: Logo -->
        <div class="flex items-center gap-4">
          <NuxtLink to="/" class="relative flex items-center gap-2 pb-4">
            <img :src="logoSrc" width="30" height="30" alt="logo" class="inline-block align-middle" >
            <span class="text-xl font-bold text-primary-500">KPI</span>
            <span class="text-sm text-header-300">Admin</span>
            <!-- Environment badge (hidden in production) -->
            <span
              v-if="runtimeConfig.public.appEnv !== 'production'"
              :class="[
                'absolute -bottom-0.5 right-0 -rotate-12 px-2 py-0.5 text-xs font-black uppercase tracking-widest rounded pointer-events-none select-none leading-none',
                runtimeConfig.public.appEnv === 'preprod'
                  ? 'bg-orange-500 text-white'
                  : 'bg-yellow-400 text-yellow-900'
              ]"
              style="box-shadow: 0 1px 4px 0 #0004"
            >
              {{ runtimeConfig.public.appEnv === 'preprod' ? 'Préprod' : 'Dev' }}
            </span>
          </NuxtLink>
          <!-- Online/Offline indicator -->
          <ClientOnly>
            <UTooltip :text="isOnline ? t('status.online') : t('status.offline')">
              <span :class="isOnline ? 'text-success-700' : 'text-danger-600 animate-pulse'">
                <UIcon :name="isOnline ? 'i-heroicons-wifi' : 'i-heroicons-signal-slash'" class="h-5 w-5" />
              </span>
            </UTooltip>
            <template #fallback>
              <span class="text-success-700">
                <UIcon name="i-heroicons-wifi" class="h-5 w-5" />
              </span>
            </template>
          </ClientOnly>
        </div>

        <!-- Center: Horizontal menu (desktop only) -->
        <nav ref="navRef" data-tour="menu" class="hidden lg:flex items-center space-x-1">
          <!-- Section: Competition Management -->
          <template v-for="item in competitionMenuItems" :key="item.label">
            <NuxtLink
              :to="item.to!"
              :class="[
                'flex items-center gap-1 px-3 py-2 rounded-md text-sm font-medium transition-colors',
                isActive(item)
                  ? 'text-light-50 bg-header-800'
                  : 'text-header-300 hover:text-light-50 hover:bg-header-800'
              ]"
            >
              <UIcon :name="item.icon" class="w-4 h-4" />
              <span>{{ item.label }}</span>
            </NuxtLink>
          </template>

          <!-- Separator between sections -->
          <div v-if="adminMenuGroups.length > 0" class="h-6 w-px bg-header-700 mx-2" />

          <!-- Section: Administration (dropdown) -->
          <div v-if="adminMenuGroups.length > 0" class="relative">
            <button
              :class="[
                'flex items-center gap-1 px-3 py-2 rounded-md text-sm font-medium transition-colors',
                openDropdown === 'admin'
                  ? 'text-light-50 bg-header-800'
                  : 'text-header-300 hover:text-light-50 hover:bg-header-800'
              ]"
              @click="toggleDropdown('admin')"
            >
              <UIcon name="heroicons:cog-6-tooth" class="w-4 h-4" />
              <span>{{ t('menu.administration_short') }}</span>
              <UIcon
                name="heroicons:chevron-down"
                class="w-3 h-3 transition-transform"
                :class="{ 'rotate-180': openDropdown === 'admin' }"
              />
            </button>

            <!-- Dropdown panel -->
            <Transition
              enter-active-class="transition ease-out duration-100"
              enter-from-class="transform opacity-0 scale-95"
              enter-to-class="transform opacity-100 scale-100"
              leave-active-class="transition ease-in duration-75"
              leave-from-class="transform opacity-100 scale-100"
              leave-to-class="transform opacity-0 scale-95"
            >
              <!-- Two columns (CSS columns, a group never split) once there are several groups; mobile keeps its accordion -->
              <div
                v-if="openDropdown === 'admin'"
                :class="[
                  'absolute mt-1 bg-header-950 rounded-lg shadow-lg border border-header-700 p-1 z-50',
                  adminMenuGroups.length > 1
                    ? 'w-[30rem] max-w-[calc(100vw-2rem)] columns-2 gap-1 right-0'
                    : 'w-56 left-0'
                ]"
              >
                <div
                  v-for="group in adminMenuGroups"
                  :key="group.key"
                  class="break-inside-avoid mb-1 last:mb-0 rounded-md overflow-hidden border border-header-800"
                >
                  <!-- Group title: non-clickable band, distinct from the links below -->
                  <div
                    class="px-3 py-1 bg-header-900 border-b border-header-800 text-xs font-bold text-header-300 uppercase tracking-widest flex items-center gap-1.5 cursor-default select-none"
                  >
                    <UIcon :name="group.icon" class="w-3 h-3" />
                    {{ group.label }}
                  </div>
                  <NuxtLink
                    v-for="item in group.items"
                    :key="item.to"
                    :to="item.to!"
                    class="flex items-center gap-2 pl-4 pr-3 py-2 text-sm text-header-300 hover:bg-header-800 hover:text-light-50 transition-colors"
                    @click="openDropdown = null"
                  >
                    <UIcon :name="item.icon" class="w-4 h-4 shrink-0" />
                    <span>{{ item.label }}</span>
                  </NuxtLink>
                </div>
              </div>
            </Transition>
          </div>

          <!-- Separator before public links -->
          <div class="h-6 w-px bg-header-700 mx-2" />

          <!-- Public links dropdown -->
          <div ref="publicMenuRef" class="relative">
            <button
              :class="[
                'flex items-center gap-1 px-3 py-2 rounded-md text-sm font-medium transition-colors',
                publicMenuOpen
                  ? 'text-success-200 bg-success-900'
                  : 'text-success-700 hover:text-light-50 hover:bg-success-900'
              ]"
              @click="publicMenuOpen = !publicMenuOpen"
            >
              <UIcon name="heroicons:arrow-top-right-on-square" class="w-4 h-4" />
              <span>KPI</span>
              <UIcon
                name="heroicons:chevron-down"
                class="w-3 h-3 transition-transform"
                :class="{ 'rotate-180': publicMenuOpen }"
              />
            </button>
            <Transition
              enter-active-class="transition ease-out duration-100"
              enter-from-class="transform opacity-0 scale-95"
              enter-to-class="transform opacity-100 scale-100"
              leave-active-class="transition ease-in duration-75"
              leave-from-class="transform opacity-100 scale-100"
              leave-to-class="transform opacity-0 scale-95"
            >
              <div
                v-if="publicMenuOpen"
                class="absolute right-0 mt-1 w-60 bg-header-950 rounded-lg shadow-lg border border-header-700 py-1 z-50"
              >
                <a
                  :href="runtimeConfig.public.publicSiteUrl"
                  target="_blank"
                  class="flex items-center gap-2 px-4 py-2 text-sm text-success-700 hover:bg-header-800 hover:text-success-100 transition-colors"
                  data-testid="public-site-link"
                  @click="publicMenuOpen = false"
                >
                  <UIcon name="heroicons:arrow-top-right-on-square" class="w-4 h-4" />
                  <span>{{ t('menu.public_site') }}</span>
                </a>
                <a
                  :href="runtimeConfig.public.app2BaseUrl"
                  target="_blank"
                  class="flex items-center gap-2 px-4 py-2 text-sm text-success-700 hover:bg-header-800 hover:text-success-100 transition-colors"
                  @click="publicMenuOpen = false"
                >
                  <UIcon name="heroicons:arrow-top-right-on-square" class="w-4 h-4" />
                  <span>{{ t('menu.live_app') }}</span>
                </a>
              </div>
            </Transition>
          </div>
        </nav>

        <!-- Right: Language + Theme + User + Mobile toggle -->
        <div class="flex items-center gap-2">
          <!-- Language switcher with flags -->
          <div class="flex gap-2">
            <button
              v-for="lang in languages"
              :key="lang.code"
              :class="[
                'text-2xl p-1 transition-all duration-200 cursor-pointer',
                locale === lang.code
                  ? 'opacity-100 scale-110 drop-shadow-lg'
                  : 'opacity-50 hover:opacity-75 hover:scale-105'
              ]"
              :title="lang.label"
              @click="switchLanguage(lang.code)"
            >
              {{ lang.flag }}
            </button>
          </div>

          <!-- User menu (desktop) -->
          <div ref="userMenuRef" data-tour="mandate" class="hidden lg:block relative">
            <button
              class="relative flex items-center gap-2 px-3 py-2 bg-header-800 hover:bg-header-700 rounded-lg transition-colors"
              @click="userMenuOpen = !userMenuOpen"
            >
              <div class="w-9 h-9 rounded-full bg-primary-600 flex items-center justify-center text-sm font-medium">
                {{ user?.firstname?.[0] ?? 'U' }}{{ user?.name?.[0] ?? '' }}
              </div>
              <!-- New tutorial features badge -->
              <span
                v-if="hasNewSteps"
                class="absolute -top-1 -right-1 flex h-2.5 w-2.5"
              >
                <span class="absolute inline-flex h-full w-full rounded-full bg-primary-400 opacity-75 animate-ping" />
                <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-primary-500" />
              </span>
              <UIcon
                name="heroicons:chevron-down"
                class="w-4 h-4 text-header-300 transition-transform"
                :class="{ 'rotate-180': userMenuOpen }"
              />
            </button>

            <!-- Dropdown menu -->
            <Transition
              enter-active-class="transition ease-out duration-100"
              enter-from-class="transform opacity-0 scale-95"
              enter-to-class="transform opacity-100 scale-100"
              leave-active-class="transition ease-in duration-75"
              leave-from-class="transform opacity-100 scale-100"
              leave-to-class="transform opacity-0 scale-95"
            >
              <div
                v-if="userMenuOpen"
                class="absolute right-0 mt-2 w-72 bg-white dark:bg-header-900 rounded-lg shadow-lg border border-header-200 dark:border-header-700 py-1 z-50"
              >
                <!-- User identity -->
                <div class="px-4 py-3 border-b border-header-200 dark:border-header-800">
                  <div class="text-base font-medium text-header-900 dark:text-header-50">
                    {{ user?.name }} {{ user?.firstname }}
                  </div>
                </div>

                <!-- Profile / active mandate -->
                <div class="px-4 py-2">
                  <div v-if="!authStore.activeMandate" class="text-sm text-header-600 dark:text-header-300">
                    {{ t('profile') }} {{ user?.profile }}
                  </div>
                  <!-- Active mandate display -->
                  <div v-if="authStore.activeMandate" class="px-2 py-1 bg-primary-50 dark:bg-primary-950 rounded text-sm text-primary-700 dark:text-primary-200">
                    <div class="font-medium">{{ t('users.header.current_mandate') }}</div>
                    <div>{{ authStore.activeMandate.libelle }}</div>
                    <div class="text-primary-500 dark:text-primary-300">{{ t(`users.profiles.${authStore.effectiveProfile}`) }}</div>
                    <div v-if="activeMandateSummary?.filters.clubs?.length || activeMandateSummary?.filters.journees?.length || activeMandateSummary?.filters.events?.length" class="text-orange-700 mt-0.5 space-y-0.5">
                      <div v-if="activeMandateSummary.filters.clubs?.length">{{ t('users.modal.filter_clubs') }}: {{ activeMandateSummary.filters.clubs.join(', ') }}</div>
                      <div v-if="activeMandateSummary.filters.journees?.length">{{ t('users.modal.filter_gamedays') }}: {{ activeMandateSummary.filters.journees.join(', ') }}</div>
                      <div v-if="activeMandateSummary.filters.events?.length">{{ t('users.modal.filter_events') }}: {{ activeMandateSummary.filters.events.join(', ') }}</div>
                    </div>
                  </div>
                </div>

                <!-- Switch mandate (if user has mandates) -->
                <NuxtLink
                  v-if="authStore.hasMandates"
                  to="/select-mandate"
                  class="w-full flex items-center gap-3 px-4 py-3 text-base text-header-900 dark:text-header-200 hover:bg-header-50 dark:hover:bg-header-800 border-b border-header-200 dark:border-header-800 transition-colors"
                  @click="userMenuOpen = false"
                >
                  <UIcon name="heroicons:arrows-right-left" class="w-6 h-6" />
                  <span>{{ t('users.header.switch_mandate') }}</span>
                </NuxtLink>

                <!-- Help & tutorials page (les tutoriels se relancent depuis /help) -->
                <NuxtLink
                  to="/help"
                  class="w-full flex items-center gap-3 px-4 py-3 text-base text-header-900 dark:text-header-200 hover:bg-header-50 dark:hover:bg-header-800 border-b border-header-200 dark:border-header-800 transition-colors"
                  @click="userMenuOpen = false"
                >
                  <UIcon name="heroicons:question-mark-circle" class="w-6 h-6" />
                  <span>{{ t('help.title') }}</span>
                  <span
                    v-if="hasNewSteps"
                    class="ml-auto text-xs font-semibold uppercase px-1.5 py-0.5 rounded bg-primary-100 text-primary-700 dark:bg-primary-900 dark:text-primary-200"
                  >{{ t('tour.new_badge') }}</span>
                </NuxtLink>

                <!-- Theme selector: light / dark / system -->
                <ClientOnly>
                  <div class="px-4 py-2 border-b border-header-200 dark:border-header-800">
                    <div class="text-sm font-medium text-header-600 dark:text-header-300 mb-1.5">{{ t('theme.label') }}</div>
                    <div class="flex gap-1 p-0.5 bg-header-200 dark:bg-header-800 rounded-lg">
                      <button
                        v-for="opt in themeOptions"
                        :key="opt.value"
                        type="button"
                        :class="[
                          'flex-1 min-w-0 flex flex-col items-center justify-center gap-1 px-1 py-2 min-h-12 text-sm font-medium rounded-md transition-colors cursor-pointer',
                          colorMode.preference === opt.value
                            ? 'bg-white dark:bg-header-950 text-header-900 dark:text-header-50 shadow-sm'
                            : 'text-header-900 dark:text-header-300 hover:text-header-900 dark:hover:text-header-50'
                        ]"
                        :title="t(opt.labelKey)"
                        @click="colorMode.preference = opt.value"
                      >
                        <UIcon :name="opt.icon" class="w-5 h-5 shrink-0" />
                        <span class="truncate max-w-full">{{ t(opt.labelKey) }}</span>
                      </button>
                    </div>
                  </div>
                </ClientOnly>

                <!-- Menu items -->
                <NuxtLink
                  to="/profile/security"
                  class="w-full flex items-center gap-3 px-4 py-3 text-base text-header-700 dark:text-header-200 hover:bg-header-100 dark:hover:bg-header-800 transition-colors"
                  @click="userMenuOpen = false"
                >
                  <UIcon name="heroicons:shield-check" class="w-6 h-6" />
                  <span>{{ t('security.title') }}</span>
                </NuxtLink>
                <button
                  class="w-full flex items-center gap-3 px-4 py-3 text-base text-danger-600 dark:text-danger-300 hover:bg-danger-50 dark:hover:bg-danger-950 transition-colors"
                  @click="handleLogout"
                >
                  <UIcon name="heroicons:arrow-right-on-rectangle" class="w-6 h-6" />
                  <span>{{ t('logout') }}</span>
                </button>
              </div>
            </Transition>
          </div>

          <!-- Mobile menu toggle -->
          <button
            class="lg:hidden p-2.5 text-header-300 hover:text-white hover:bg-header-800 rounded-lg"
            @click="emit('toggle-mobile-menu')"
          >
            <UIcon
              name="heroicons:bars-3"
              class="w-6 h-6"
            />
          </button>
        </div>
      </div>

      <!-- Mobile menu (vertical dropdown) -->
      <!-- max-h + overflow keeps the lower items (and the admin sub-menu) reachable
           when the expanded menu is taller than the viewport (smartphone portrait). -->
      <nav
        v-if="mobileMenuOpen"
        class="lg:hidden py-4 border-t border-header-800 relative z-50 max-h-[calc(100vh-4rem)] overflow-y-auto overscroll-contain"
      >
        <div class="px-4 pb-2 space-y-1">
          <!-- Section: Public -->
          <a
            :href="runtimeConfig.public.publicSiteUrl"
            target="_blank"
            class="flex items-center gap-2 py-2 text-sm font-medium transition-colors text-success-700 hover:text-success-100"
          >
            <UIcon name="heroicons:arrow-top-right-on-square" class="w-5 h-5" />
            <span>{{ t('menu.public_site') }}</span>
          </a>
          <a
            :href="runtimeConfig.public.app2BaseUrl"
            target="_blank"
            class="flex items-center gap-2 py-2 text-sm font-medium transition-colors text-success-700 hover:text-success-100"
          >
            <UIcon name="heroicons:arrow-top-right-on-square" class="w-5 h-5" />
            <span>{{ t('menu.live_app') }}</span>
          </a>
          <!-- Section: Competition Management -->
          <template v-for="item in competitionMenuItems" :key="item.label">
            <NuxtLink
              :to="item.to!"
              :class="[
                'flex items-center gap-2 py-2 text-sm font-medium transition-colors',
                isActive(item)
                  ? 'text-primary-500'
                  : 'text-header-200 hover:text-white'
              ]"
            >
              <UIcon :name="item.icon" class="w-5 h-5" />
              <span>{{ item.label }}</span>
            </NuxtLink>
          </template>

          <!-- Separator -->
          <div v-if="adminMenuGroups.length > 0" class="border-t border-header-700 my-3" />

          <!-- Section: Administration (accordion) -->
          <div v-if="adminMenuGroups.length > 0">
            <button
              type="button"
              :class="[
                'w-full flex items-center justify-between py-2 text-sm font-medium transition-colors',
                mobileExpanded === 'admin' ? 'text-primary-500' : 'text-header-200 hover:text-white'
              ]"
              @click.stop="toggleMobileExpanded('admin')"
            >
              <span class="flex items-center gap-2">
                <UIcon name="heroicons:cog-6-tooth" class="w-5 h-5" />
                {{ t('menu.administration') }}
              </span>
              <UIcon
                name="heroicons:chevron-down"
                class="w-4 h-4 transition-transform"
                :class="{ 'rotate-180': mobileExpanded === 'admin' }"
              />
            </button>
            <div v-if="mobileExpanded === 'admin'" class="ml-6 space-y-1 border-l border-header-700 pl-3">
              <template v-for="(group, gIndex) in adminMenuGroups" :key="group.key">
                <!-- Group title: non-clickable band, distinct from the links below -->
                <div
                  class="px-2 py-1 rounded bg-header-900 text-xs font-bold text-header-300 uppercase tracking-widest flex items-center gap-1.5 select-none"
                  :class="{ 'mt-3': gIndex > 0 }"
                >
                  <UIcon :name="group.icon" class="w-3 h-3" />
                  {{ group.label }}
                </div>
                <NuxtLink
                  v-for="item in group.items"
                  :key="item.to"
                  :to="item.to!"
                  class="flex items-center gap-2 pl-3 py-1.5 text-sm text-header-300 hover:text-white transition-colors"
                >
                  <UIcon :name="item.icon" class="w-4 h-4" />
                  {{ item.label }}
                </NuxtLink>
              </template>
            </div>
          </div>
        </div>

        <!-- User info mobile -->
        <div class="mt-4 pt-4 border-t border-header-800 px-4">
          <div class="flex items-center justify-between">
            <div>
              <div class="text-sm font-medium text-white">
                {{ user?.name }} {{ user?.firstname }}
              </div>
              <div v-if="!authStore.activeMandate" class="text-sm text-header-300">
                {{ t('profile') }} {{ user?.profile }}
              </div>
              <!-- Active mandate display (mobile) -->
              <div v-if="authStore.activeMandate" class="mt-1 px-2 py-0.5 bg-primary-900 rounded text-sm text-primary-200">
                <div>{{ authStore.activeMandate.libelle }}</div>
                <div class="text-primary-500">{{ t(`users.profiles.${authStore.effectiveProfile}`) }}</div>
                <div v-if="activeMandateSummary?.filters.clubs?.length || activeMandateSummary?.filters.journees?.length || activeMandateSummary?.filters.events?.length" class="text-orange-700 mt-0.5 space-y-0.5">
                  <div v-if="activeMandateSummary.filters.clubs?.length">{{ t('users.modal.filter_clubs') }}: {{ activeMandateSummary.filters.clubs.join(', ') }}</div>
                  <div v-if="activeMandateSummary.filters.journees?.length">{{ t('users.modal.filter_gamedays') }}: {{ activeMandateSummary.filters.journees.join(', ') }}</div>
                  <div v-if="activeMandateSummary.filters.events?.length">{{ t('users.modal.filter_events') }}: {{ activeMandateSummary.filters.events.join(', ') }}</div>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2">
              <!-- Switch mandate (mobile) -->
              <NuxtLink
                v-if="authStore.hasMandates"
                to="/select-mandate"
                class="p-2.5 text-header-300 hover:text-white hover:bg-header-700 rounded-lg transition-colors"
                @click="emit('toggle-mobile-menu')"
              >
                <UIcon name="heroicons:arrows-right-left" class="w-5 h-5" />
              </NuxtLink>
              <!-- Security / profile (mobile) -->
              <NuxtLink
                to="/profile/security"
                class="p-2.5 text-header-300 hover:text-white hover:bg-header-700 rounded-lg transition-colors"
                :title="t('security.title')"
                @click="emit('toggle-mobile-menu')"
              >
                <UIcon name="heroicons:shield-check" class="w-5 h-5" />
              </NuxtLink>
              <UButton
                icon="heroicons:arrow-right-on-rectangle"
                color="error"
                variant="soft"
                size="sm"
                class="pe-2"
                @click="handleLogout"
              >
                {{ t('logout') }}
              </UButton>
            </div>
          </div>

          <!-- Theme selector (mobile): light / dark / system -->
          <ClientOnly>
            <div class="mt-3">
              <div class="text-sm font-medium text-header-300 mb-1.5">{{ t('theme.label') }}</div>
              <div class="flex gap-1 p-0.5 bg-header-800 rounded-lg">
                <button
                  v-for="opt in themeOptions"
                  :key="opt.value"
                  type="button"
                  :class="[
                    'flex-1 min-w-0 flex flex-col items-center justify-center gap-1 px-1 py-2 min-h-12 text-sm font-medium rounded-md transition-colors cursor-pointer',
                    colorMode.preference === opt.value
                      ? 'bg-header-950 text-white shadow-sm'
                      : 'text-header-300 hover:text-white'
                  ]"
                  :title="t(opt.labelKey)"
                  @click="colorMode.preference = opt.value"
                >
                  <UIcon :name="opt.icon" class="w-4 h-4 shrink-0" />
                  <span class="truncate max-w-full">{{ t(opt.labelKey) }}</span>
                </button>
              </div>
            </div>
          </ClientOnly>
        </div>
      </nav>
    </div>
  </header>
</template>
