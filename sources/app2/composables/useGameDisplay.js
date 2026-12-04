import { useI18n } from 'vue-i18n'

// Suffix of a rank (« 1st », « 12th », « 22nd »): the exact numbers first, then the last digit, else « th ».
const ORDINAL_SUFFIX_KEYS = { 1: 'first', 2: 'second', 3: 'third', 11: 'eleven', 12: 'twelve', 13: 'thirteen' }
const LAST_DIGIT_SUFFIX_KEYS = { 1: 'twentyone', 2: 'twentytwo', 3: 'twentythree' }

export const useGameDisplay = () => {
  const { t } = useI18n()

  const showCode = (val) => {
    if (val && val[0] === '¤') {
      const resultArray = val.split('|')
      const result = ordinalNumber(resultArray[1]) + t('Games.Code.' + resultArray[2]) + resultArray[3]
      return result
    }
    return val
  }

  const ordinalNumber = (val) => {
    const lastDigit = ('' + val).slice(-1)
    if (lastDigit === '') {
      return val
    }
    const suffixKey = ORDINAL_SUFFIX_KEYS[val] ?? LAST_DIGIT_SUFFIX_KEYS[lastDigit] ?? 'th'
    return val + t('Games.Numbers.' + suffixKey)
  }

  const teamNameResize = (name) => {
    if (name && name.length >= 25) {
      return (
        name.substring(0, 15) + name.substring(15).replace(/\s|-|_/, '<br>')
      )
    }
    return name
  }

  return { showCode, teamNameResize }
}
