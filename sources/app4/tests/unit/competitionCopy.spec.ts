import { describe, it, expect } from 'vitest'
import { skippedCompetitionCodes } from '../../utils/competitionCopy'

describe('CPY-2 résultat de la copie de compétitions', () => {
  it('liste les codes ignorés, déjà présents ou introuvables', () => {
    expect(skippedCompetitionCodes([
      { code: 'N1H', status: 'copied', journees: 2, matches: 4 },
      { code: 'N1F', status: 'skipped', reason: 'already exists' },
      { code: 'N2H', status: 'skipped', reason: 'not found in source' },
    ])).toEqual(['N1F', 'N2H'])
  })

  it('ne liste rien quand tout est copié', () => {
    expect(skippedCompetitionCodes([{ code: 'N1H', status: 'copied' }])).toEqual([])
  })
})
