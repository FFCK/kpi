// composables/useGameDisplay.js — labels of the placeholder teams (« 1st Group A », « Winner #3 ») and long names.
import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { useNuxtApp } from '#imports'
import { useGameDisplay } from '../../composables/useGameDisplay'
import { withSetup } from './helpers'

const display = async () => (await withSetup(useGameDisplay)).result

beforeEach(async () => { await useNuxtApp().$i18n.setLocale('en') })
afterEach(async () => { await useNuxtApp().$i18n.setLocale('fr') })

describe('useGameDisplay.showCode', () => {
  it('leaves a real team name as it is', async () => {
    expect((await display()).showCode('Acigné')).toBe('Acigné')
    expect((await display()).showCode(null)).toBeNull()
  })

  it.each([
    ['¤|1|Group|A', '1st Group A'],
    ['¤|2|Group|B', '2nd Group B'],
    ['¤|3|Group|C', '3rd Group C'],
    ['¤|4|Group|D', '4th Group D'],
    ['¤|11|Group|A', '11th Group A'],
    ['¤|12|Group|A', '12th Group A'],
    ['¤|13|Group|A', '13th Group A'],
    ['¤|21|Group|A', '21st Group A'],
    ['¤|22|Group|A', '22nd Group A'],
    ['¤|23|Group|A', '23rd Group A'],
    ['¤||Winner|3', 'Winner #3'],
    ['¤||Looser|4', 'Looser #4'],
    ['¤||Team|5', 'Team 5'],
  ])('spells the placeholder %s « %s »', async (code, label) => {
    expect((await display()).showCode(code)).toBe(label)
  })

  it('uses the French ordinals', async () => {
    await useNuxtApp().$i18n.setLocale('fr')
    expect((await display()).showCode('¤|1|Group|A')).toBe('1er Groupe A')
  })
})

describe('useGameDisplay.teamNameResize', () => {
  it('breaks a name of 25 characters or more after the 15th, at the first separator', async () => {
    expect((await display()).teamNameResize('Club Nautique de Haute Garonne'))
      .toBe('Club Nautique de<br>Haute Garonne')
  })

  it('leaves a shorter name alone', async () => {
    expect((await display()).teamNameResize('Acigné')).toBe('Acigné')
    expect((await display()).teamNameResize(undefined)).toBeUndefined()
  })
})
