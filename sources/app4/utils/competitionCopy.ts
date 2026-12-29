import type { CopyCompetitionDetail } from '~/types/operations'

/** Codes of the competitions the season copy did not create (already in the target, or not found). */
export const skippedCompetitionCodes = (details: CopyCompetitionDetail[]): string[] =>
  details.filter(detail => detail.status === 'skipped').map(detail => detail.code)
