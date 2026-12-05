<template>
  <article class="mb-5">
    <div v-for="category in chartData" :key="category[0]">
      <div class="bg-bar text-white px-3 py-2">
        {{ category.libelle || category.code }}
      </div>
      <div
        v-if="category.type === 'CHPT' && category.status !== 'ATT'"
        class="container-fluid"
      >
        <ChartChptRanking
          :chart-ranking="category.ranking"
          :chart-status="category.status"
          :show-flags="showFlags"
          :qualified="category.qualified"
          :eliminated="category.eliminated"
        />
      </div>
      <div v-else-if="category.status === 'ATT'" class="flex items-center justify-center py-8 text-gray-400 italic text-sm">
        {{ t('Games.Status.ATT_chart') }}
      </div>
      <div v-else>
        <!-- Final Ranking - Centered with optimal width -->
        <div
          v-if="category.type === 'CP' && category.status === 'END'"
          class="flex justify-center p-4"
        >
          <div class="w-full max-w-2xl">
            <ChartCpRanking
              :chart-ranking="category.ranking"
              :chart-status="category.status"
              :show-flags="showFlags"
              :qualified="category.qualified"
              :eliminated="category.eliminated"
              :competition-type="category.type"
            />
          </div>
        </div>

        <!-- Rounds and Phases -->
        <div :class="getContainerClasses()" class="py-2">
          <article
            v-for="(round, index) in category.rounds"
            :key="index"
            class="w-80 flex flex-col justify-center items-stretch bg-gray-50 p-4 rounded-lg border"
          >
            <div
              v-for="(phase, index2) in objectReorder(round.phases)"
              :key="index2"
              class="mb-4"
            >
              <h6 class="font-semibold text-gray-700 mb-1 text-center">{{ phase.libelle }}</h6>
              <ChartGroup
                v-if="category.type === 'CP' && phase.type === 'C'"
                :chart-round="+index"
                :chart-team-list="category.ranking"
                :chart-teams="phase.teams"
                :chart-team-count="+phase.t_count"
                :chart-games="phase.games"
                :chart-group="phase.libelle"
                :competition-type="category.type"
                :phase-type="phase.type"
              />
              <ChartGame
                v-if="category.type === 'CP' && phase.type === 'E'"
                :chart-games="phase.games"
              />
            </div>
          </article>
        </div>
      </div>
    </div>
  </article>
</template>

<script setup>
import ChartGroup from './ChartGroup.vue'
import ChartGame from './ChartGame.vue'
import ChartChptRanking from './ChartChptRanking.vue'
import ChartCpRanking from './ChartCpRanking.vue'

const { t } = useI18n()

defineProps({
  chartData: {
    type: Object,
    default: null
  },
  showFlags: {
    type: Boolean,
    default: true
  }
})

const objectReorder = (object) => {
  const ordered = []
  let key = ''
  for (key in object) {
    ordered[ordered.length] = object[key]
  }
  return ordered
}

const getContainerClasses = () => {
  return 'flex flex-wrap justify-center gap-4'
}
</script>

<style scoped>
.content-table {
  margin-top: 52px;
}
</style>