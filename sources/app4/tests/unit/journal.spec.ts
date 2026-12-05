import { describe, expect, it } from 'vitest'
import { actionGroups, categoriesParam, defaultCategoryKeys, JOURNAL_USER_FILTER_FIELDS, journalUserItems, type JournalCategory } from '../../utils/journal'

const categories: JournalCategory[] = [
  { key: 'connexion', defaultSelected: true, actions: ['Connexion', 'Connexion Admin'] },
  { key: 'operation', defaultSelected: true, actions: ['Ajout match'] },
  { key: 'scoring', defaultSelected: false, actions: ['Scoring score'] },
  { key: 'pdf', defaultSelected: true, actions: [] },
]

describe('journal categories', () => {
  it('JRN-CAT-03: every category but scoring is checked by default', () => {
    expect(defaultCategoryKeys(categories)).toEqual(['connexion', 'operation', 'pdf'])
  })

  it('JRN-CAT-05: the checked categories are sent in display order', () => {
    expect(categoriesParam(['pdf', 'connexion'], categories)).toBe('connexion,pdf')
  })

  it('JRN-CAT-05: no filter is sent when none or every category is checked', () => {
    expect(categoriesParam([], categories)).toBeUndefined()
    expect(categoriesParam(['connexion', 'operation', 'scoring', 'pdf'], categories)).toBeUndefined()
  })

  it('JRN-CAT-07: the action select groups the actions of the checked categories, skipping empty ones', () => {
    expect(actionGroups(categories, ['connexion', 'pdf']).map(c => c.key)).toEqual(['connexion'])
    expect(actionGroups(categories, []).map(c => c.key)).toEqual(['connexion', 'operation', 'scoring'])
  })
})

describe('journal user filter', () => {
  const users = [
    { code: 'TADMIN', identite: 'Admin Test', fonction: 'Président', isDeleted: false },
    { code: 'TGHOST', identite: null, fonction: null, isDeleted: true },
  ]
  const items = journalUserItems(users, 'compte supprimé')
  // Same rule as the UInputMenu filter: case-insensitive « contains » on the filter fields.
  const search = (query: string) => items
    .filter(item => JOURNAL_USER_FILTER_FIELDS.some(field => String(item[field] ?? '').toLowerCase().includes(query.toLowerCase())))
    .map(item => item.value)

  it('JRN-USR-01: each suggestion carries the code as value and the identity (or « code (deleted) ») as label', () => {
    expect(items.map(({ value, label }) => ({ value, label }))).toEqual([
      { value: 'TADMIN', label: 'Admin Test' },
      { value: 'TGHOST', label: 'TGHOST (compte supprimé)' },
    ])
    expect(items[0]!.description).toBe('TADMIN · Président')
  })

  it('JRN-USR-01: a suggestion is found by identity, code or function, ignoring case', () => {
    expect(search('admin t')).toEqual(['TADMIN'])
    expect(search('tghost')).toEqual(['TGHOST'])
    expect(search('présid')).toEqual(['TADMIN'])
  })
})
