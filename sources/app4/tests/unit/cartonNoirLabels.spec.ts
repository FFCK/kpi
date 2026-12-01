// FEATURE_CARTON_NOIR.md § 4.3 — the code D is the black card in the admin labels (CN-04, CN-10).
import { describe, expect, it } from 'vitest'
import fr from '../../i18n/locales/fr.json'
import en from '../../i18n/locales/en.json'

const RETIRED_LABELS = ['Rouge déf.', 'Rouge D.', 'rouge définitif', 'Excl. Red', 'Red D.', 'exclusion red']

describe('black card labels', () => {
  it('CN-04: the statistics and athletes columns of the code D read « Noir » / « Black »', () => {
    expect(fr.stats.columns.noir).toBe('Noir')
    expect(en.stats.columns.noir).toBe('Black')
    expect(fr.athletes.participations.matchs.noir).toBe('Noir')
    expect(en.athletes.participations.matchs.noir).toBe('Black')
  })

  it.each([['fr', fr], ['en', en]] as const)('CN-10: no %s label names the code D a definitive red card any more', (_, locale) => {
    const text = JSON.stringify(locale)
    for (const label of RETIRED_LABELS) expect(text).not.toContain(label)
  })
})
