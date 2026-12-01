<template>
  <div v-if="matchData" class="max-w-4xl mx-auto">
    <!-- Match Header -->
    <div class="bg-bar text-white rounded-t-lg p-4">
      <div class="text-center">
        <div class="text-sm text-on-bar-muted">{{ matchData.game.c_label }} - {{ matchData.game.d_phase }}</div>
        <div class="text-xs text-gray-400 mt-1">
          {{ t('MatchSheet.Match') }} #{{ matchData.game.g_number }} |
          {{ matchData.game.d_place }} |
          {{ t('MatchSheet.Pitch') }} {{ matchData.game.g_pitch }}
        </div>
        <div class="text-xs text-gray-400 mt-1">
          <NuxtTime :datetime="matchData.game.g_date" day="numeric" month="long" year="numeric" :locale="locale" />
          - {{ matchData.game.g_time?.substring(0, 5) }}
          <span v-if="matchData.game.g_time_end && matchData.game.g_time_end !== '00:00:00'">
            {{ t('MatchSheet.To') }} {{ matchData.game.g_time_end?.substring(0, 5) }}
          </span>
        </div>
      </div>
    </div>

    <!-- Score Section -->
    <div class="bg-gray-100 p-2 sm:p-4 border-x border-b border-line">
      <div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] gap-2 sm:gap-4 items-center">
        <!-- Team A -->
        <div class="text-center">
          <img v-if="matchData.team_a.logo" :src="getLogoUrl(matchData.team_a.logo)" class="h-12 w-12 sm:h-16 sm:w-16 object-contain mx-auto mb-2" alt="" />
          <NuxtLink
            :to="`/team/${matchData.team_a.id}`"
            class="inline-block max-w-full break-words font-bold text-sm sm:text-lg bg-gray-200 text-gray-900 px-2 sm:px-3 py-1 rounded hover:opacity-80 cursor-pointer"
          >
            {{ matchData.team_a.label }}
          </NuxtLink>
        </div>

        <!-- Score -->
        <div class="text-center">
          <div v-if="!isPending" class="flex items-center justify-center gap-1 sm:gap-2">
            <span class="lcd text-3xl sm:text-4xl font-bold px-2 sm:px-4 py-2 bg-bar text-white rounded">{{ matchData.game.g_score_a ?? '-' }}</span>
            <span class="text-xl sm:text-2xl text-gray-400">-</span>
            <span class="lcd text-3xl sm:text-4xl font-bold px-2 sm:px-4 py-2 bg-bar text-white rounded">{{ matchData.game.g_score_b ?? '-' }}</span>
          </div>
          <!-- Halftime score -->
          <div v-if="!isPending && matchData.halftime_score" class="text-sm text-gray-500 mt-2">
            ({{ matchData.halftime_score.team_a }} - {{ matchData.halftime_score.team_b }})
          </div>
          <!-- Status badge -->
          <div :class="statusClass" class="inline-block text-white text-xs px-2 py-1 rounded mt-2">
            {{ statusLabel }}
          </div>
        </div>

        <!-- Team B -->
        <div class="text-center">
          <img v-if="matchData.team_b.logo" :src="getLogoUrl(matchData.team_b.logo)" class="h-12 w-12 sm:h-16 sm:w-16 object-contain mx-auto mb-2" alt="" />
          <NuxtLink
            :to="`/team/${matchData.team_b.id}`"
            class="inline-block max-w-full break-words font-bold text-sm sm:text-lg bg-gray-200 text-gray-900 px-2 sm:px-3 py-1 rounded hover:opacity-80 cursor-pointer"
          >
            {{ matchData.team_b.label }}
          </NuxtLink>
        </div>
      </div>
    </div>

    <!-- Referees -->
    <div v-if="matchData.game.g_referee_1 || matchData.game.g_referee_2" class="bg-gray-50 px-4 py-2 border-x border-b border-line rounded-b-lg text-center text-sm text-gray-600">
      <span class="font-medium">{{ t('MatchSheet.Referees') }}:</span>
      {{ formatReferee(matchData.game.g_referee_1) }}
      <span v-if="matchData.game.g_referee_2"> / {{ formatReferee(matchData.game.g_referee_2) }}</span>
      <!-- Referee medals, common to both referees of the game (FEATURE_MATCH_MEDALS.md § 9.1) -->
      <div v-if="refereeMedals.length" class="mt-1.5 flex flex-wrap items-center justify-center gap-1.5">
        <small class="text-gray-500">{{ t('Medals.Referees') }}</small>
        <MedalPill v-for="item in refereeMedals" :key="item.code" :item="item" />
      </div>
    </div>

    <GameMedals
      v-if="matchData.medals && medalCatalog.size"
      :game="matchData.medals"
      :catalog="medalCatalog"
      :team-a-label="matchData.team_a.label"
      :team-b-label="matchData.team_b.label"
    />

    <!-- Team Compositions -->
    <div class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-0 overflow-hidden rounded-lg border border-line bg-surface">
      <!-- Team A Players -->
      <div class="border-b md:border-b-0 md:border-r border-line">
        <div class="bg-gray-200 px-3 py-2 font-bold text-sm">
          {{ matchData.team_a.label }}
        </div>
        <table class="w-full text-sm">
          <thead class="bg-gray-100 text-xs">
            <tr>
              <th class="px-2 py-1 text-left">#</th>
              <th class="px-2 py-1 text-left">{{ t('MatchSheet.Player') }}</th>
              <template v-if="!isPending">
                <th class="px-2 py-1 text-center">{{ t('MatchSheet.Goals') }}</th>
                <th class="px-2 py-1 text-center">
                  <GameEventIcon type="V" size="sm" />
                </th>
                <th class="px-2 py-1 text-center">
                  <GameEventIcon type="J" size="sm" />
                </th>
                <th class="px-2 py-1 text-center">
                  <GameEventIcon type="R" size="sm" />
                </th>
                <th class="px-2 py-1 text-center">
                  <GameEventIcon type="D" size="sm" />
                </th>
              </template>
            </tr>
          </thead>
          <tbody>
            <tr v-for="player in matchData.team_a.players" :key="player.licence" class="border-t border-gray-200 hover:bg-gray-50">
              <td class="px-2 py-1 text-gray-500">
                <span v-if="player.captain !== 'E'">#{{ player.number }}</span>
              </td>
              <td class="px-2 py-1">
                {{ player.firstname }} {{ player.name }}
                <span v-if="player.captain === 'C'" class="ml-1 bg-black text-white text-xs font-bold w-4 h-4 inline-flex items-center justify-center rounded-sm">C</span>
                <span v-if="player.captain === 'E'" class="ml-1 text-xs text-gray-500">({{ t('MatchSheet.Coach') }})</span>
              </td>
              <template v-if="!isPending">
                <td class="px-2 py-1 text-center font-bold">{{ player.stats.goals || '' }}</td>
                <td class="px-2 py-1 text-center">{{ player.stats.green_cards || '' }}</td>
                <td class="px-2 py-1 text-center">{{ player.stats.yellow_cards || '' }}</td>
                <td class="px-2 py-1 text-center">{{ player.stats.red_cards || '' }}</td>
                <td class="px-2 py-1 text-center">{{ player.stats.exclusions || '' }}</td>
              </template>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Team B Players -->
      <div>
        <div class="bg-gray-200 px-3 py-2 font-bold text-sm">
          {{ matchData.team_b.label }}
        </div>
        <table class="w-full text-sm">
          <thead class="bg-gray-100 text-xs">
            <tr>
              <th class="px-2 py-1 text-left">#</th>
              <th class="px-2 py-1 text-left">{{ t('MatchSheet.Player') }}</th>
              <template v-if="!isPending">
                <th class="px-2 py-1 text-center">{{ t('MatchSheet.Goals') }}</th>
                <th class="px-2 py-1 text-center">
                  <GameEventIcon type="V" size="sm" />
                </th>
                <th class="px-2 py-1 text-center">
                  <GameEventIcon type="J" size="sm" />
                </th>
                <th class="px-2 py-1 text-center">
                  <GameEventIcon type="R" size="sm" />
                </th>
                <th class="px-2 py-1 text-center">
                  <GameEventIcon type="D" size="sm" />
                </th>
              </template>
            </tr>
          </thead>
          <tbody>
            <tr v-for="player in matchData.team_b.players" :key="player.licence" class="border-t border-gray-200 hover:bg-gray-50">
              <td class="px-2 py-1 text-gray-500">
                <span v-if="player.captain !== 'E'">#{{ player.number }}</span>
              </td>
              <td class="px-2 py-1">
                {{ player.firstname }} {{ player.name }}
                <span v-if="player.captain === 'C'" class="ml-1 bg-black text-white text-xs font-bold w-4 h-4 inline-flex items-center justify-center rounded-sm">C</span>
                <span v-if="player.captain === 'E'" class="ml-1 text-xs text-gray-500">({{ t('MatchSheet.Coach') }})</span>
              </td>
              <template v-if="!isPending">
                <td class="px-2 py-1 text-center font-bold">{{ player.stats.goals || '' }}</td>
                <td class="px-2 py-1 text-center">{{ player.stats.green_cards || '' }}</td>
                <td class="px-2 py-1 text-center">{{ player.stats.yellow_cards || '' }}</td>
                <td class="px-2 py-1 text-center">{{ player.stats.red_cards || '' }}</td>
                <td class="px-2 py-1 text-center">{{ player.stats.exclusions || '' }}</td>
              </template>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Events Timeline -->
    <div v-if="!isPending && matchData.events && matchData.events.length > 0" class="mt-4 border border-line rounded-lg overflow-hidden bg-surface">
      <div class="bg-bar text-white px-3 py-2 font-bold text-sm">
        {{ t('MatchSheet.Timeline') }}
      </div>
      <GameTimelineBar
        v-if="hasRecordedTimes(matchData.events)"
        class="border-b-4 border-gray-300 dark:border-gray-600"
        :events="matchData.events"
        :current-period="matchData.game.g_period"
        :team-a-label="matchData.team_a.label"
        :team-b-label="matchData.team_b.label"
      />
      <div class="divide-y divide-gray-200">
        <div v-for="(periodEvents, period) in groupedEvents" :key="period">
          <div class="bg-gray-100 px-3 py-1 text-xs font-medium text-gray-600">
            {{ getPeriodLabel(period) }}
          </div>
          <div v-for="event in periodEvents" :key="event.e_id" class="px-3 py-2 flex items-center gap-3 hover:bg-gray-50">
            <!-- Time always on left -->
            <div class="w-12 text-center text-xs text-gray-500 font-mono">{{ formatEventTime(event.e_time) }}</div>

            <!-- Team A: icon + details on left -->
            <template v-if="event.e_team === 'A'">
              <GameEventIcon :type="event.e_type" :team="event.e_team" />
              <!-- Event details -->
              <div class="flex-1 text-left">
                <span class="text-blue-700 dark:text-blue-300 font-medium">{{ event.e_firstname }} {{ event.e_name }}</span>
                <span class="text-gray-500 text-sm ml-2">#{{ event.e_number }}</span>
                <span class="text-gray-400 text-xs ml-2">({{ matchData.team_a.label }})</span>
                <span v-if="cardReason(event.e_motif)" class="text-gray-500 text-xs ml-2">- {{ cardReason(event.e_motif) }}</span>
              </div>
            </template>

            <!-- Team B: details + icon on right -->
            <template v-else>
              <!-- Event details -->
              <div class="flex-1 text-right">
                <span v-if="cardReason(event.e_motif)" class="text-gray-500 text-xs mr-2">{{ cardReason(event.e_motif) }} -</span>
                <span class="text-gray-400 text-xs mr-2">({{ matchData.team_b.label }})</span>
                <span class="text-gray-500 text-sm mr-2">#{{ event.e_number }}</span>
                <span class="text-red-700 dark:text-red-400 font-medium">{{ event.e_firstname }} {{ event.e_name }}</span>
              </div>
              <GameEventIcon :type="event.e_type" :team="event.e_team" />
            </template>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Loading state -->
  <div v-else-if="loading" class="text-center py-8">
    <div class="animate-spin inline-block w-8 h-8 border-4 border-gray-300 border-t-blue-600 rounded-full"></div>
    <p class="mt-2 text-gray-500">{{ t('MatchSheet.Loading') }}</p>
  </div>

  <!-- Error state -->
  <div v-else-if="error" class="text-center py-8">
    <UIcon name="i-heroicons-exclamation-circle" class="h-12 w-12 text-red-500 mx-auto" />
    <p class="mt-2 text-red-600">{{ error }}</p>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { formatEventTime, hasRecordedTimes, parseEventTime } from '~/utils/gameTimeline'
import GameEventIcon from '~/components/GameEventIcon.vue'
import GameTimelineBar from '~/components/GameTimelineBar.vue'
import GameMedals from '~/components/GameMedals.vue'
import MedalPill from '~/components/MedalPill.vue'

const { t, te, locale } = useI18n()

// Card reason: its label, nothing when the code is empty, 'unknown' or not in the list (same codes as the app4 scoring)
const cardReason = code => (code && te(`MatchSheet.Reason.${code}`) ? t(`MatchSheet.Reason.${code}`) : null)
const runtimeConfig = useRuntimeConfig()
const baseUrl = runtimeConfig.public.backendBaseUrl

const props = defineProps({
  matchData: { type: Object, default: null },
  loading: { type: Boolean, default: false },
  error: { type: String, default: null },
  gameId: { type: [Number, String], required: true },
  // Medals, labels and statistics published on app2, by code (FEATURE_MATCH_MEDALS.md § 6.4)
  medalCatalog: { type: Map, default: () => new Map() }
})

const refereeMedals = computed(() => (props.matchData?.medals?.referee ?? []).flatMap(medal => props.medalCatalog.get(medal.code) ?? []))

defineEmits(['refresh'])

// Match pending: hide score, goals/cards and timeline
const isPending = computed(() => props.matchData?.game?.g_status === 'ATT')

const statusClass = computed(() => {
  if (!props.matchData?.game) return 'bg-gray-500'
  if (props.matchData.game.g_status === 'END') {
    return props.matchData.game.g_validation === 'O' ? 'bg-green-500' : 'bg-orange-500'
  }
  return 'bg-blue-500'
})

const statusLabel = computed(() => {
  if (!props.matchData?.game) return ''
  if (props.matchData.game.g_status === 'ON') {
    return t('Games.Period.' + props.matchData.game.g_period)
  }
  if (props.matchData.game.g_status === 'END') {
    return props.matchData.game.g_validation === 'O' ? t('Games.Status.END') : t('Games.Status.Provisional')
  }
  return t('Games.Status.' + props.matchData.game.g_status)
})

const getLogoUrl = (logo) => {
  return `${baseUrl}/img/${logo}`
}

// Format referee name - remove level after parenthesis (e.g., "NAME (COUNTRY) INT-B" -> "NAME (COUNTRY)")
const formatReferee = (referee) => {
  if (!referee) return ''
  // Match everything up to and including the closing parenthesis, remove anything after
  return referee.replace(/(\([^)]+\)).*$/, '$1').trim()
}

const groupedEvents = computed(() => {
  if (!props.matchData?.events) return {}

  const groups = {}
  for (const event of props.matchData.events) {
    const period = event.e_period || 'M1'
    if (!groups[period]) groups[period] = []
    groups[period].push(event)
  }

  // Trier les events de chaque période par e_time en ordre décroissant
  for (const period in groups) {
    groups[period].sort((a, b) => {
      const timeA = parseEventTime(a.e_time)
      const timeB = parseEventTime(b.e_time)
      return timeB - timeA
    })
  }
  
  return groups
})

const getPeriodLabel = (period) => {
  const labels = {
    'M1': t('Games.Period.M1'),
    'M2': t('Games.Period.M2'),
    'P1': t('Games.Period.P1'),
    'P2': t('Games.Period.P2'),
    'TB': t('Games.Period.TB')
  }
  return labels[period] || period
}

</script>

<style scoped>
@font-face {
  font-family: "LCD";
  src: url('~/assets/fonts/7segments.ttf');
}

.lcd {
  font-family: "LCD", Helvetica, Arial;
}
</style>
