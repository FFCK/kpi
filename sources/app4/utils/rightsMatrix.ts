/** Filters of the rights matrix (FEATURE_ACCESS_RIGHTS_DISPLAY.md § 5). No Nuxt import: unit-tested with Vitest. */
import { permissionRule, type PermissionKey } from './permissions'

export const groupOf = (key: PermissionKey): string => key.slice(0, key.indexOf('.'))

const normalize = (text: string): string => text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase()

export function filterPermissions(
  keys: readonly PermissionKey[],
  filters: { search: string, profile: number | null },
  label: (key: PermissionKey) => string,
): PermissionKey[] {
  const search = normalize(filters.search.trim())
  return keys.filter(key =>
    (filters.profile === null || permissionRule(key).profiles.includes(filters.profile))
    && normalize(label(key)).includes(search))
}
