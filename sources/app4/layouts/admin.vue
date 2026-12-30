<script setup lang="ts">
import { useAuthStore } from '~/stores/authStore'
import { version } from '~/package.json'

const { t } = useI18n()
const authStore = useAuthStore()
// Legacy admin PDF pages need a signed link (PDF_GOTENBERG.md, phase 0)
useLegacyPdfLinks()
const mobileMenuOpen = ref(false)

// Close mobile menu on route change
const route = useRoute()
watch(() => route.path, () => {
  mobileMenuOpen.value = false
})
</script>

<template>
  <div class="flex flex-col min-h-screen bg-header-50 dark:bg-header-950">
    <!-- Mobile menu backdrop -->
    <div
      v-if="mobileMenuOpen"
      class="fixed inset-0 z-30 bg-black/50 lg:hidden"
      @click="mobileMenuOpen = false"
    />

    <!-- Header with horizontal menu -->
    <AdminHeader
      :user="authStore.user"
      :mobile-menu-open="mobileMenuOpen"
      @toggle-mobile-menu="mobileMenuOpen = !mobileMenuOpen"
    />

    <!-- Page content -->
    <main class="flex-1 px-4 py-2 md:px-6">
      <RightsPageAccess />
      <slot />
    </main>

    <!-- Footer -->
    <footer class="bg-header-200 dark:bg-header-900 border-t border-header-200 dark:border-header-800 py-3 px-4 text-center text-sm text-header-600 dark:text-header-300">
      {{ t('app.title') }} - {{ t('footer.version') }} {{ version }}
    </footer>
  </div>
</template>
