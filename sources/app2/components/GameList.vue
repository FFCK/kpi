<template>
  <div class="mt-1">
    <!-- Desktop view -->
    <div class="hidden md:block">
      <table class="w-full text-sm text-left text-gray-500">
        <caption v-if="showCount" class="p-5 text-lg font-semibold text-left text-gray-900 bg-surface">
          {{ filteredGamesCount }}/{{ gamesCount }} {{ t('Games.games') }}
        </caption>
        <thead class="text-xs text-gray-700 uppercase bg-gray-200">
          <tr>
            <th scope="col" class="px-2 py-3">#</th>
            <th scope="col" class="px-2 py-3">{{ t('Games.Cat') }} | {{ t('Games.Group') }}</th>
            <th scope="col" class="px-1 py-3 text-center">{{ t('Games.Time') }} | {{ t('Games.Pitch') }}</th>
            <th scope="col" class="px-2 py-3 text-right">{{ t('Games.Team') }} A</th>
            <th scope="col" class="px-2 py-3 text-center">{{ t('Games.Score') }}</th>
            <th scope="col" class="px-2 py-3">{{ t('Games.Team') }} B</th>
            <th v-if="showRefs || showShotclock" scope="col" class="px-2 py-3">
              <span v-if="showRefs">{{ t('Games.Referee') }}</span>
              <span v-if="showRefs && showShotclock"> | </span>
              <span v-if="showShotclock">{{ t('Games.Shotclock') }}</span>
            </th>
          </tr>
        </thead>

        <!-- Event mode: simple date grouping -->
        <template v-if="!hasGroupStructure">
          <tbody v-for="(game_group, group_index) in games" :key="game_group.goupDate">
            <tr class="bg-bar text-white">
              <th :colspan="(showRefs || showShotclock) ? 7 : 6" scope="row" class="px-2 py-2 font-medium whitespace-nowrap">
                <NuxtTime :datetime="game_group.goupDate" day="numeric" month="long" year="numeric" :locale="locale" />
                <span v-if="game_group.groupPlace" class="ml-2 text-on-bar-muted">
                  <UIcon name="i-heroicons-map-pin" class="h-4 w-4 inline-block mr-1" />{{ game_group.groupPlace }}
                </span>
              </th>
            </tr>
            <tr v-for="(game, game_index) in game_group.filtered" :key="game.g_id" :class="(group_index + game_index) % 2 === 0 ? 'bg-gray-100' : 'bg-surface'">
              <td class="px-2 py-2 text-gray-900">
                <NuxtLink v-if="isMatchSheetAvailable(game)" :to="getMatchSheetUrl(game)" class="hover:opacity-80 transition-opacity" :title="t('Games.MatchSheet')"><i>#{{ game.g_number }}</i></NuxtLink>
                <i v-else>#{{ game.g_number }}</i>
              </td>
              <td class="px-2 py-2 text-gray-900">{{ game.c_label }}<span v-if="game.d_phase"> | {{ game.d_phase }}</span></td>
              <td class="px-1 py-2 text-center text-gray-900">
                <span class="bg-gray-200 px-2 py-1 rounded">{{ game.g_time }}</span>
                <span class="bg-gray-500 text-white px-2 py-1 rounded ml-1">{{ game.g_pitch }}</span>
              </td>
              <td class="px-2 py-2 text-right">
                <div class="inline-block">
                  <TeamName
                    :team-label="showCode(game.t_a_label)"
                    :team-id="game.t_a_id"
                    :is-winner="isWinner(game, 'A')"
                    :is-highlighted="game.t_a_highlighted"
                  />
                  <img v-if="showFlags" :src="`${baseUrl}/img/${game.t_a_logo}`" class="h-8 inline-block ml-1" alt="" >
                </div>
              </td>
              <td class="px-2 py-2 text-center">
                <div class="flex flex-col items-center">
                  <NuxtLink
                    v-if="isMatchSheetAvailable(game) && game.g_status !== 'ATT'"
                    :to="getMatchSheetUrl(game)"
                    class="text-nowrap inline-block cursor-pointer hover:opacity-80 transition-opacity"
                    :title="t('Games.MatchSheet')"
                  >
                    <span :class="scoreClass(game, 'A')">{{ game.g_score_a }}</span>
                    <span :class="scoreClass(game, 'B')">{{ game.g_score_b }}</span>
                  </NuxtLink>
                  <div v-else class="text-nowrap inline-block">
                    <span v-if="game.g_status !== 'ATT'" :class="scoreClass(game, 'A')">{{ game.g_score_a }}</span>
                    <span v-if="game.g_status !== 'ATT'" :class="scoreClass(game, 'B')">{{ game.g_score_b }}</span>
                  </div>
                  <NuxtLink
                    v-if="isMatchSheetAvailable(game)"
                    :to="getMatchSheetUrl(game)"
                    :class="statusClass(game)"
                    :title="t('Games.MatchSheet')"
                  >{{ getStatusLabel(game) }}</NuxtLink>
                  <div v-else :class="statusClass(game)">{{ getStatusLabel(game) }}</div>
                </div>
              </td>
              <td class="px-2 py-2">
                <div class="inline-block">
                  <img v-if="showFlags" :src="`${baseUrl}/img/${game.t_b_logo}`" class="h-8 inline-block mr-1" alt="" >
                  <TeamName
                    :team-label="showCode(game.t_b_label)"
                    :team-id="game.t_b_id"
                    :is-winner="isWinner(game, 'B')"
                    :is-highlighted="game.t_b_highlighted"
                  />
                </div>
              </td>
              <td v-if="showRefs || showShotclock" class="px-2 py-2 text-xs text-gray-900">
                <template v-if="showRefs">
                  <div v-html="highlightReferee(game.r_1, game.r_1_highlighted)" />
                  <div v-html="highlightReferee(game.r_2, game.r_2_highlighted)" />
                </template>
                <div v-if="showShotclock && game.s_name" class="flex items-center text-gray-600">
                  <UIcon name="i-heroicons-clock" class="h-3 w-3 inline-block mr-1 shrink-0" />
                  <span v-html="formatShotclock(game.s_name, game.s_highlighted)" />
                </div>
              </td>
            </tr>
          </tbody>
        </template>

        <!-- Group mode: competition -> location -> date grouping -->
        <template v-else>
          <tbody v-for="(compGroup, compIndex) in games" :key="compGroup.competition.code">
            <!-- Competition header -->
            <tr class="bg-blue-900 text-white">
              <th :colspan="(showRefs || showShotclock) ? 7 : 6" scope="row" class="px-4 py-3 font-bold text-base">
                {{ compGroup.competition.label }}
              </th>
            </tr>

            <template v-for="(locGroup, locIndex) in compGroup.locations" :key="`${compGroup.competition.code}-${locGroup.place}`">
              <!-- Location sub-header -->
              <tr class="bg-blue-700 text-white">
                <th :colspan="(showRefs || showShotclock) ? 7 : 6" scope="row" class="px-3 py-2 font-medium">
                  <UIcon name="i-heroicons-map-pin" class="h-4 w-4 inline-block mr-1" />
                  {{ locGroup.place || t('Games.UnknownLocation') }}
                </th>
              </tr>

              <template v-for="(dateGroup, dateIndex) in locGroup.dates" :key="`${compGroup.competition.code}-${locGroup.place}-${dateGroup.goupDate}`">
                <!-- Date sub-header -->
                <tr class="bg-bar text-white">
                  <th :colspan="(showRefs || showShotclock) ? 7 : 6" scope="row" class="px-2 py-2 font-medium whitespace-nowrap">
                    <NuxtTime :datetime="dateGroup.goupDate" day="numeric" month="long" year="numeric" :locale="locale" />
                  </th>
                </tr>

                <!-- Game rows -->
                <tr v-for="(game, game_index) in dateGroup.filtered" :key="game.g_id" :class="(compIndex + locIndex + dateIndex + game_index) % 2 === 0 ? 'bg-gray-100' : 'bg-surface'">
                  <td class="px-2 py-2 text-gray-900">
                    <NuxtLink v-if="isMatchSheetAvailable(game)" :to="getMatchSheetUrl(game)" class="hover:opacity-80 transition-opacity" :title="t('Games.MatchSheet')"><i>#{{ game.g_number }}</i></NuxtLink>
                    <i v-else>#{{ game.g_number }}</i>
                  </td>
                  <td class="px-2 py-2 text-gray-900"><span v-if="game.d_phase">{{ game.d_phase }}</span></td>
                  <td class="px-1 py-2 text-center text-gray-900">
                    <span class="bg-gray-200 px-2 py-1 rounded">{{ game.g_time }}</span>
                    <span class="bg-gray-500 text-white px-2 py-1 rounded ml-1">{{ game.g_pitch }}</span>
                  </td>
                  <td class="px-2 py-2 text-right">
                    <div class="inline-block">
                      <TeamName
                        :team-label="showCode(game.t_a_label)"
                        :team-id="game.t_a_id"
                        :is-winner="isWinner(game, 'A')"
                        :is-highlighted="game.t_a_highlighted"
                      />
                      <img v-if="showFlags" :src="`${baseUrl}/img/${game.t_a_logo}`" class="h-8 inline-block ml-1" alt="" >
                    </div>
                  </td>
                  <td class="px-2 py-2 text-center">
                    <div class="flex flex-col items-center">
                      <NuxtLink
                        v-if="isMatchSheetAvailable(game) && game.g_status !== 'ATT'"
                        :to="getMatchSheetUrl(game)"
                        class="text-nowrap inline-block cursor-pointer hover:opacity-80 transition-opacity"
                        :title="t('Games.MatchSheet')"
                      >
                        <span :class="scoreClass(game, 'A')">{{ game.g_score_a }}</span>
                        <span :class="scoreClass(game, 'B')">{{ game.g_score_b }}</span>
                      </NuxtLink>
                      <div v-else class="text-nowrap inline-block">
                        <span v-if="game.g_status !== 'ATT'" :class="scoreClass(game, 'A')">{{ game.g_score_a }}</span>
                        <span v-if="game.g_status !== 'ATT'" :class="scoreClass(game, 'B')">{{ game.g_score_b }}</span>
                      </div>
                      <NuxtLink
                        v-if="isMatchSheetAvailable(game)"
                        :to="getMatchSheetUrl(game)"
                        :class="statusClass(game)"
                        :title="t('Games.MatchSheet')"
                      >{{ getStatusLabel(game) }}</NuxtLink>
                      <div v-else :class="statusClass(game)">{{ getStatusLabel(game) }}</div>
                    </div>
                  </td>
                  <td class="px-2 py-2">
                    <div class="inline-block">
                      <img v-if="showFlags" :src="`${baseUrl}/img/${game.t_b_logo}`" class="h-8 inline-block mr-1" alt="" >
                      <TeamName
                        :team-label="showCode(game.t_b_label)"
                        :team-id="game.t_b_id"
                        :is-winner="isWinner(game, 'B')"
                        :is-highlighted="game.t_b_highlighted"
                      />
                    </div>
                  </td>
                  <td v-if="showRefs || showShotclock" class="px-2 py-2 text-xs text-gray-900">
                    <template v-if="showRefs">
                      <div v-html="highlightReferee(game.r_1, game.r_1_highlighted)" />
                      <div v-html="highlightReferee(game.r_2, game.r_2_highlighted)" />
                    </template>
                    <div v-if="showShotclock && game.s_name" class="flex items-center text-gray-600">
                      <UIcon name="i-heroicons-clock" class="h-3 w-3 inline-block mr-1 shrink-0" />
                      <span v-html="formatShotclock(game.s_name, game.s_highlighted)" />
                    </div>
                  </td>
                </tr>
              </template>
            </template>
          </tbody>
        </template>
      </table>
    </div>

    <!-- Mobile view -->
    <div class="md:hidden">
      <!-- Event mode: simple date grouping -->
      <template v-if="!hasGroupStructure">
        <div v-for="game_group in games" :key="game_group.goupDate">
          <div class="bg-bar text-white p-2">
            <NuxtTime :datetime="game_group.goupDate" day="numeric" month="long" year="numeric" :locale="locale" />
            <span v-if="game_group.groupPlace" class="ml-2 text-on-bar-muted">
              <UIcon name="i-heroicons-map-pin" class="h-4 w-4 inline-block mr-1" />{{ game_group.groupPlace }}
            </span>
          </div>
          <div v-for="game in game_group.filtered" :key="game.g_id" class="p-2 border-b">
            <div class="grid grid-cols-[1fr_auto_1fr] gap-1 items-center">
              <div class="text-left text-xs text-gray-900 justify-self-start">
                {{ game.c_label }}<span v-if="game.d_phase"> | {{ game.d_phase }}</span>
              </div>
              <div class="text-center text-xs text-gray-900 justify-self-center">
                <NuxtLink v-if="isMatchSheetAvailable(game)" :to="getMatchSheetUrl(game)" class="hover:opacity-80 transition-opacity" :title="t('Games.MatchSheet')">#{{ game.g_number }}</NuxtLink>
                <span v-else>#{{ game.g_number }}</span>
              </div>
              <div class="text-right text-xs text-gray-900 justify-self-end">
                <span class="bg-gray-200 px-2 py-1 rounded">{{ game.g_time }}</span>
                <span class="bg-gray-500 text-white px-2 py-1 rounded ml-1">{{ game.g_pitch }}</span>
              </div>
              <div class="text-right justify-self-end">
                <TeamName
                  :team-label="showCode(game.t_a_label)"
                  :team-id="game.t_a_id"
                  :is-winner="isWinner(game, 'A')"
                  :is-highlighted="game.t_a_highlighted"
                />
              </div>
              <div class="text-center justify-self-center">
                <NuxtLink
                  v-if="isMatchSheetAvailable(game) && game.g_status !== 'ATT'"
                  :to="getMatchSheetUrl(game)"
                  class="text-nowrap inline-block text-sm cursor-pointer hover:opacity-80 transition-opacity"
                  :title="t('Games.MatchSheet')"
                >
                  <span :class="scoreClass(game, 'A')">{{ game.g_score_a }}</span>
                  <span :class="scoreClass(game, 'B')">{{ game.g_score_b }}</span>
                </NuxtLink>
                <div v-else class="text-nowrap inline-block text-sm">
                  <span v-if="game.g_status !== 'ATT'" :class="scoreClass(game, 'A')">{{ game.g_score_a }}</span>
                  <span v-if="game.g_status !== 'ATT'" :class="scoreClass(game, 'B')">{{ game.g_score_b }}</span>
                </div>
              </div>
              <div class="text-left justify-self-start">
                <TeamName
                  :team-label="showCode(game.t_b_label)"
                  :team-id="game.t_b_id"
                  :is-winner="isWinner(game, 'B')"
                  :is-highlighted="game.t_b_highlighted"
                />
              </div>
              <div :class="['text-left text-xs text-gray-900 justify-self-start', { 'invisible': !showRefs }]" v-html="highlightReferee(game.r_1, game.r_1_highlighted)" />
              <div class="text-center justify-self-center">
                  <NuxtLink
                    v-if="isMatchSheetAvailable(game)"
                    :to="getMatchSheetUrl(game)"
                    :class="statusClass(game)"
                    class="text-xs"
                    :title="t('Games.MatchSheet')"
                  >{{ getStatusLabel(game) }}</NuxtLink>
                  <div v-else :class="statusClass(game)" class="text-xs">{{ getStatusLabel(game) }}</div>
              </div>
              <div :class="['text-right text-xs text-gray-900 justify-self-end', { 'invisible': !showRefs }]" v-html="highlightReferee(game.r_2, game.r_2_highlighted)" />
              <div v-if="showShotclock && game.s_name" class="col-start-1 flex items-center text-left text-xs text-gray-600 justify-self-start">
                <UIcon name="i-heroicons-clock" class="h-3 w-3 inline-block mr-1 shrink-0" />
                <span v-html="formatShotclock(game.s_name, game.s_highlighted)" />
              </div>
            </div>
          </div>
        </div>
      </template>

      <!-- Group mode: competition -> location -> date grouping -->
      <template v-else>
        <div v-for="compGroup in games" :key="compGroup.competition.code">
          <!-- Competition header -->
          <div class="bg-blue-900 text-white p-3 font-bold">
            {{ compGroup.competition.label }}
          </div>

          <template v-for="locGroup in compGroup.locations" :key="`${compGroup.competition.code}-${locGroup.place}`">
            <!-- Location sub-header -->
            <div class="bg-blue-700 text-white p-2">
              <UIcon name="i-heroicons-map-pin" class="h-4 w-4 inline-block mr-1" />
              {{ locGroup.place || t('Games.UnknownLocation') }}
            </div>

            <template v-for="dateGroup in locGroup.dates" :key="`${compGroup.competition.code}-${locGroup.place}-${dateGroup.goupDate}`">
              <!-- Date sub-header -->
              <div class="bg-bar text-white p-2">
                <NuxtTime :datetime="dateGroup.goupDate" day="numeric" month="long" year="numeric" :locale="locale" />
              </div>

              <!-- Game rows -->
              <div v-for="game in dateGroup.filtered" :key="game.g_id" class="p-2 border-b">
                <div class="grid grid-cols-[1fr_auto_1fr] gap-1 items-center">
                  <div class="text-left text-xs text-gray-900 justify-self-start">
                    <span v-if="game.d_phase">{{ game.d_phase }}</span>
                  </div>
                  <div class="text-center text-xs text-gray-900 justify-self-center">
                    <NuxtLink v-if="isMatchSheetAvailable(game)" :to="getMatchSheetUrl(game)" class="hover:opacity-80 transition-opacity" :title="t('Games.MatchSheet')">#{{ game.g_number }}</NuxtLink>
                    <span v-else>#{{ game.g_number }}</span>
                  </div>
                  <div class="text-right text-xs text-gray-900 justify-self-end">
                    <span class="bg-gray-200 px-2 py-1 rounded">{{ game.g_time }}</span>
                    <span class="bg-gray-500 text-white px-2 py-1 rounded ml-1">{{ game.g_pitch }}</span>
                  </div>
                  <div class="text-right justify-self-end">
                    <TeamName
                      :team-label="showCode(game.t_a_label)"
                      :team-id="game.t_a_id"
                      :is-winner="isWinner(game, 'A')"
                      :is-highlighted="game.t_a_highlighted"
                    />
                  </div>
                  <div class="text-center justify-self-center">
                    <NuxtLink
                      v-if="isMatchSheetAvailable(game) && game.g_status !== 'ATT'"
                      :to="getMatchSheetUrl(game)"
                      class="text-nowrap inline-block text-sm cursor-pointer hover:opacity-80 transition-opacity"
                      :title="t('Games.MatchSheet')"
                    >
                      <span :class="scoreClass(game, 'A')">{{ game.g_score_a }}</span>
                      <span :class="scoreClass(game, 'B')">{{ game.g_score_b }}</span>
                    </NuxtLink>
                    <div v-else class="text-nowrap inline-block text-sm">
                      <span v-if="game.g_status !== 'ATT'" :class="scoreClass(game, 'A')">{{ game.g_score_a }}</span>
                      <span v-if="game.g_status !== 'ATT'" :class="scoreClass(game, 'B')">{{ game.g_score_b }}</span>
                    </div>
                  </div>
                  <div class="text-left justify-self-start">
                    <TeamName
                      :team-label="showCode(game.t_b_label)"
                      :team-id="game.t_b_id"
                      :is-winner="isWinner(game, 'B')"
                      :is-highlighted="game.t_b_highlighted"
                    />
                  </div>
                  <div :class="['text-left text-xs text-gray-900 justify-self-start', { 'invisible': !showRefs }]" v-html="highlightReferee(game.r_1, game.r_1_highlighted)" />
                  <div class="text-center justify-self-center">
                      <NuxtLink
                        v-if="isMatchSheetAvailable(game)"
                        :to="getMatchSheetUrl(game)"
                        :class="statusClass(game)"
                        class="text-xs"
                        :title="t('Games.MatchSheet')"
                      >{{ getStatusLabel(game) }}</NuxtLink>
                      <div v-else :class="statusClass(game)" class="text-xs">{{ getStatusLabel(game) }}</div>
                  </div>
                  <div :class="['text-right text-xs text-gray-900 justify-self-end', { 'invisible': !showRefs }]" v-html="highlightReferee(game.r_2, game.r_2_highlighted)" />
                  <div v-if="showShotclock && game.s_name" class="col-start-1 flex items-center text-left text-xs text-gray-600 justify-self-start">
                    <UIcon name="i-heroicons-clock" class="h-3 w-3 inline-block mr-1 shrink-0" />
                    <span v-html="formatShotclock(game.s_name, game.s_highlighted)" />
                  </div>
                </div>
              </div>
            </template>
          </template>
        </div>
      </template>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useGameDisplay } from '~/composables/useGameDisplay'
import TeamName from '~/components/TeamName.vue'

const { showCode } = useGameDisplay()
const { t, locale } = useI18n()

const props = defineProps({
  games: { type: Array, default: () => [] },
  showRefs: { type: Boolean, default: true },
  showShotclock: { type: Boolean, default: false },
  showFlags: { type: Boolean, default: true },
  filteredGamesCount: { type: Number, default: 0 },
  gamesCount: { type: Number, default: 0 },
  showCount: { type: Boolean, default: true },
  isGroupMode: { type: Boolean, default: false }
})

// Check actual data structure rather than relying only on isGroupMode prop
// This prevents errors when data structure doesn't match the expected mode
const hasGroupStructure = computed(() => {
  if (!props.games || props.games.length === 0) return false
  const firstItem = props.games[0]
  return firstItem?.competition !== undefined
})

const runtimeConfig = useRuntimeConfig()
const baseUrl = runtimeConfig.public.backendBaseUrl

const isWinner = (game, team) => {
  if (game.g_status !== 'END' || game.g_validation !== 'O') return false
  if (team === 'A') {
    return game.g_score_b === 'F' || parseInt(game.g_score_a) > parseInt(game.g_score_b)
  } else {
    return game.g_score_a === 'F' || parseInt(game.g_score_b) > parseInt(game.g_score_a)
  }
}

const scoreClass = (game, team) => {
  return {
    'lcd text-lg px-2 py-1 border border-gray-400 rounded': true,
    'bg-bar text-white dark:bg-white dark:text-black dark:border-white font-bold': isWinner(game, team),
    'bg-gray-200 text-gray-900': !isWinner(game, team),
  }
}

const statusClass = (game) => {
  return {
    'inline-block text-xs px-1 py-0 rounded-sm': true,
    'bg-green-500 text-white': game.g_status === 'END' && game.g_validation === 'O',
    'bg-orange-500 text-white': game.g_status === 'END' && game.g_validation !== 'O',
    'bg-blue-500 text-white': game.g_status === 'ON',
    'bg-gray-500 text-white': game.g_status === 'ATT',
  }
}

// Get the status label based on game state
const getStatusLabel = (game) => {
  if (game.g_status === 'ON') {
    return t('Games.Period.' + game.g_period)
  }
  if (game.g_status === 'END') {
    return game.g_validation === 'O' ? t('Games.Status.END') : t('Games.Status.Provisional')
  }
  return t('Games.Status.' + game.g_status)
}

// Check if match sheet is available (pending, in progress or finished)
const isMatchSheetAvailable = (game) => {
  return game.g_status === 'ATT' || game.g_status === 'ON' || game.g_status === 'END'
}

// Get the URL for the match sheet (internal page instead of PDF)
const getMatchSheetUrl = (game) => {
  return `/game/${game.g_id}`
}

// Function to highlight referee text if needed
const highlightReferee = (refereeText, isHighlighted) => {
  if (!refereeText || !isHighlighted) {
    return showCode(refereeText)
  }
  // Apply yellow highlight to the referee text
  return `<span class="bg-yellow-200 text-black py-1">${showCode(refereeText)}</span>`
}

// Function to render the shotclock operator with optional highlight
const formatShotclock = (shotclockName, isHighlighted) => {
  if (!shotclockName) {
    return ''
  }
  const name = showCode(shotclockName)
  if (isHighlighted) {
    return `<span class="bg-yellow-200 text-black py-1">${name}</span>`
  }
  return name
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