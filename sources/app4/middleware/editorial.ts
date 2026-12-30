/**
 * Editorial section guard (PAGE_CMS.md, ADM-CMS-01): Editor capability or profile 1–2; pages declaring
 * `meta.editorialSuperAdmin` (menu, home, redirections, categories) need profile 1.
 */
export default defineNuxtRouteMiddleware((to) => {
  const authStore = useAuthStore()
  const allowed = authStore.can(to.meta.editorialSuperAdmin ? 'cms.site' : 'cms.view')
  if (!allowed) {
    return navigateTo('/')
  }
})
