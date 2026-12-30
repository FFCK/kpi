/**
 * Droits sur les surclassements (DOC/specs/FEATURE_SURCLASSEMENTS_CNA.md § 4). api2 reste juge : ces droits ne servent
 * qu'à afficher ou masquer les boutons et l'alerte, l'API refuse de toute façon (403 / 409).
 */

import { allowsProfile } from './permissions'

export type SurclassementSource = 'PCE' | 'KPI'
export type SurclassementAccess = 'edit' | 'edit-with-alert' | 'read'

export const SURCLASSEMENT_STATUSES = ['DEM', 'VAL', 'REF'] as const
export type SurclassementStatus = typeof SURCLASSEMENT_STATUSES[number]

export function canCreateSurclassement(profile: number): boolean {
  return allowsProfile('surclassements.manage', profile)
}

export function surclassementAccess(profile: number, source: SurclassementSource): SurclassementAccess {
  if (!allowsProfile('surclassements.manage', profile)) return 'read'
  if (source === 'KPI') return 'edit'

  return allowsProfile('surclassements.editPce', profile) ? 'edit-with-alert' : 'read'
}
