import { permissionRule, PROFILE_LEVELS, type PermissionKey } from '~/utils/permissions'

/** Texts of a permission, shared by the badges and the rights matrix. */
export function useRightsDetail() {
  const { t } = useI18n()

  const permissionLabel = (key: PermissionKey) => t(`rights.perm.${key}`)
  const conditionLabel = (key: PermissionKey) => {
    const { condition } = permissionRule(key)
    return condition ? t(`rights.condition.${condition}`) : ''
  }
  const profileNames = (key: PermissionKey): string[] => {
    const { profiles, capability, mainProfile } = permissionRule(key)
    const names = PROFILE_LEVELS.filter(level => profiles.includes(level))
      .map(level => t(`users.profiles.${level}`))
    if (capability) names.push(t('rights.editor'))
    if (mainProfile) names.push(t('rights.main_profile'))
    return names
  }

  return { permissionLabel, conditionLabel, profileNames }
}
