/** Scrutineering screens (PAGE_SCRUTINEERING.md, ADM-SCR-02): profiles 1–2, 5 and the profile 10. */
export default defineNuxtRouteMiddleware(() => {
  if (!useAuthStore().can('scrutineering.manage')) {
    return navigateTo('/')
  }
})
