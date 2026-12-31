const STORAGE_KEY = 'kpi_admin_rights_mode'

/**
 * « Afficher les droits » (FEATURE_ACCESS_RIGHTS_DISPLAY.md § 4): off by default, remembered on the device, offered
 * to the profile 1 only: a mandate of another level hides it.
 */
export function useRightsMode() {
  const authStore = useAuthStore()
  const stored = useState('rights-mode', () => import.meta.client && localStorage.getItem(STORAGE_KEY) === '1')
  const available = computed(() => authStore.can('rights.view'))
  const active = computed(() => available.value && stored.value)

  const toggle = () => {
    stored.value = !stored.value
    localStorage.setItem(STORAGE_KEY, stored.value ? '1' : '0')
  }

  return { available, active, toggle }
}
