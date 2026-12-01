<template>
  <!-- A goal is the canoe polo ball (FEATURE_MATCH_MEDALS.md § 7.2), in the colour of its team -->
  <!-- eslint-disable-next-line vue/no-v-html -- static pictogram (utils/goalIcon.ts), not user content -->
  <svg v-if="type === 'B'" class="w-6 h-6" :class="goalColor" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" role="img" :aria-label="t('MatchSheet.Goal')" v-html="GOAL_ICON_SVG" />
  <!-- A card is a plain rectangle of its colour; D is the black card, ringed to stay visible on dark backgrounds
       (FEATURE_CARTON_NOIR.md § 3) -->
  <span
    v-else-if="cardClass"
    class="inline-block rounded-sm transform -rotate-12"
    :class="[cardClass, CARD_SIZE[size]]"
    role="img"
    :aria-label="t(`MatchSheet.Card.${type}`)"
    :data-card="type"
  />
  <div v-else class="w-6 h-6 bg-gray-400 rounded-full flex items-center justify-center text-white text-xs">?</div>
</template>

<script setup>
import { computed } from 'vue'
import { GOAL_ICON_SVG } from '~/utils/goalIcon'

/** Card colours by fact code (kp_match_detail.Id_evt_match): R is a plain red card, D the black card. */
const CARD_CLASS = {
  V: 'bg-green-500',
  J: 'bg-yellow-400',
  R: 'bg-red-500',
  D: 'bg-black ring-1 ring-white/70'
}
const CARD_SIZE = { sm: 'w-3 h-4', md: 'w-5 h-7', lg: 'w-6 h-8' }

const props = defineProps({
  // B = goal, V = green card, J = yellow card, R = red card, D = black card
  type: { type: String, required: true },
  // 'A' | 'B': colours the ball like the team's names; neutral otherwise
  team: { type: String, default: null },
  // Card size: sm (table headers of the game sheet), md (timeline), lg (team statistics headers)
  size: { type: String, default: 'md', validator: value => ['sm', 'md', 'lg'].includes(value) }
})
const { t } = useI18n()
const cardClass = computed(() => CARD_CLASS[props.type] ?? null)
const goalColor = computed(() => ({
  A: 'text-blue-700 dark:text-blue-300',
  B: 'text-red-700 dark:text-red-400'
}[props.team] ?? 'text-bar dark:text-gray-200'))
</script>
