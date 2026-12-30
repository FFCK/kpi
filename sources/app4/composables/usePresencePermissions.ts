import type { Ref, ComputedRef } from 'vue'
import type { PresenceMode } from '~/types/presence'
import { canWriteTeamPresence } from '~/utils/scrutineering'
import { canCopyMatchToCompetition, canCopyMatchToDay, canCopyTeamComposition, canWriteMatchPresence } from '~/utils/presencePermissions'

/**
 * Permission management for Presence Sheet
 * Different rules for Team Mode vs Match Mode
 */
export function usePresencePermissions(mode: PresenceMode, isLocked: Ref<boolean> | ComputedRef<boolean>) {
  const authStore = useAuthStore()
  const presenceStore = usePresenceStore()

  // View permission (all modes)
  const canView = computed(() => authStore.can(mode === 'match' ? 'presence.matchView' : 'presence.teamView'))

  // Edit permission (inline edit, add, delete)
  // Niveau 8 "Consultation" is read-only in both modes; editing starts at niveau 7 (club/team manager), plus the
  // profile 10 on the team sheets and the profile 9 "Table de marque" on the match sheets.
  const canEdit = computed(() => {
    if (isLocked.value) return false
    if (mode === 'team') {
      // Also enforce server-side club access check returned in the response
      if (!presenceStore.canEdit) return false
      return canWriteTeamPresence(authStore.profile)
    }
    if (mode === 'match') return canWriteMatchPresence(authStore.profile)
    return false
  })

  // Delete permission (same as edit)
  const canDelete = computed(() => canEdit.value)

  // Copy permission
  const canCopy = computed(() => {
    if (isLocked.value) return false
    if (mode === 'team') {
      // Copy from another competition: profiles ≤ 7 and the profile 10, perimeter checked by the server (#399)
      return canCopyTeamComposition(authStore.profile, { locked: isLocked.value, inPerimeter: presenceStore.canEdit })
    }
    if (mode === 'match') return canCopyMatchToDay(authStore.profile)
    return false
  })

  // Copy to competition (Match Mode only, requires profile ≤ 4)
  const canCopyToCompetition = computed(() => {
    if (isLocked.value) return false
    if (mode === 'match') return canCopyMatchToCompetition(authStore.profile)
    return false
  })

  // Create player (Team Mode only, requires profile ≤ 4 or the scrutineer)
  const canCreatePlayer = computed(() => {
    if (mode !== 'team') return false
    if (isLocked.value) return false
    return authStore.can('presence.createPlayer')
  })

  // Search license (Team Mode only, requires profile ≤ 2 or the scrutineer)
  const canSearchLicense = computed(() => {
    if (mode !== 'team') return false
    return authStore.can('presence.searchLicense')
  })

  // Initialize from team (Match Mode only)
  const canInitializeFromTeam = computed(() => {
    if (mode !== 'match') return false
    if (isLocked.value) return false
    return canWriteMatchPresence(authStore.profile)
  })

  // Clear all players (Match Mode only)
  const canClearAll = computed(() => {
    if (mode !== 'match') return false
    if (isLocked.value) return false
    return canWriteMatchPresence(authStore.profile)
  })

  return {
    canView,
    canEdit,
    canDelete,
    canCopy,
    canCopyToCompetition,
    canCreatePlayer,
    canSearchLicense,
    canInitializeFromTeam,
    canClearAll
  }
}
