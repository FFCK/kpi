<script setup lang="ts">
import type { TeamAutocomplete, ClubAutocomplete, TeamDuplicateGroup, TeamDuplicate, UnengagedTeam } from '~/types/operations'

const { t } = useI18n()
const api = useApi()
const toast = useToast()

// Internal tab navigation
const activeSubTab = ref('rename')

// State
const loading = ref(false)

// Rename state
const renameSearch = ref('')
const renameResults = ref<TeamAutocomplete[]>([])
const selectedRenameTeam = ref<TeamAutocomplete | null>(null)
const showRenameDropdown = ref(false)
const newTeamName = ref('')

// Merge state
const mergeSourceSearch = ref('')
const mergeTargetSearch = ref('')
const mergeSourceResults = ref<TeamAutocomplete[]>([])
const mergeTargetResults = ref<TeamAutocomplete[]>([])
const selectedMergeSource = ref<TeamAutocomplete | null>(null)
const selectedMergeTarget = ref<TeamAutocomplete | null>(null)
const showMergeSourceDropdown = ref(false)
const showMergeTargetDropdown = ref(false)

// Move state
const duplicateKind = ref<'all' | 'same_club' | 'other_club'>('all')
const duplicateGroups = ref<TeamDuplicateGroup[]>([])
const duplicatesSearched = ref(false)
const duplicatesLoading = ref(false)

const searchDuplicates = async () => {
  duplicatesLoading.value = true
  try {
    duplicateGroups.value = await api.get<TeamDuplicateGroup[]>(
      '/admin/operations/teams/duplicates',
      duplicateKind.value === 'all' ? {} : { kind: duplicateKind.value }
    )
    duplicatesSearched.value = true
  } catch {
    toast.add({ title: t('common.error'), description: t('operations.teams.duplicates_error'), color: 'error', duration: 3000 })
  } finally {
    duplicatesLoading.value = false
  }
}

const toAutocomplete = (team: TeamDuplicate): TeamAutocomplete => ({
  numero: team.numero,
  libelle: team.libelle,
  codeClub: team.codeClub,
  club: team.club,
  label: `${team.libelle} (${team.numero}) - ${team.club ?? ''}`
})

// Pre-fills the merge form: `target` is kept, `source` is deleted.
const prepareMerge = (source: TeamDuplicate, target: TeamDuplicate) => {
  selectedMergeSource.value = toAutocomplete(source)
  selectedMergeTarget.value = toAutocomplete(target)
  mergeSourceSearch.value = selectedMergeSource.value.label
  mergeTargetSearch.value = selectedMergeTarget.value.label
  showMergeSourceDropdown.value = false
  showMergeTargetDropdown.value = false
  openMergeModal()
}

const unengagedTeams = ref<UnengagedTeam[]>([])
const unengagedLoaded = ref(false)
const unengagedLoading = ref(false)
const unengagedFilter = ref<'all' | 'placeholder' | 'clubCode'>('placeholder')
const selectedUnengaged = ref<number[]>([])
const confirmDeleteModal = ref(false)

const visibleUnengaged = computed(() => {
  if (unengagedFilter.value === 'placeholder') return unengagedTeams.value.filter(team => team.placeholder)
  if (unengagedFilter.value === 'clubCode') return unengagedTeams.value.filter(team => team.clubCodeInName)
  return unengagedTeams.value
})

const loadUnengaged = async () => {
  unengagedLoading.value = true
  try {
    unengagedTeams.value = await api.get<UnengagedTeam[]>('/admin/operations/teams/unengaged')
    selectedUnengaged.value = []
    unengagedLoaded.value = true
  } catch {
    toast.add({ title: t('common.error'), description: t('operations.teams.unengaged_load_error'), color: 'error', duration: 3000 })
  } finally {
    unengagedLoading.value = false
  }
}

watch(unengagedFilter, () => { selectedUnengaged.value = [] })

const toggleAllUnengaged = () => {
  selectedUnengaged.value = selectedUnengaged.value.length === visibleUnengaged.value.length
    ? []
    : visibleUnengaged.value.map(team => team.numero)
}

const confirmDeleteUnengaged = async () => {
  loading.value = true
  try {
    const { deleted } = await api.post<{ deleted: number }>('/admin/operations/teams/bulk-delete', {
      teamIds: selectedUnengaged.value
    })
    toast.add({ title: t('common.success'), description: t('operations.teams.unengaged_success', { count: deleted }), color: 'success', duration: 3000 })
    unengagedTeams.value = unengagedTeams.value.filter(team => !selectedUnengaged.value.includes(team.numero))
    selectedUnengaged.value = []
    confirmDeleteModal.value = false
  } catch {
    toast.add({ title: t('common.error'), description: t('operations.teams.unengaged_error'), color: 'error', duration: 3000 })
  } finally {
    loading.value = false
  }
}

const moveTeamSearch = ref('')
const moveClubSearch = ref('')
const moveTeamResults = ref<TeamAutocomplete[]>([])
const moveClubResults = ref<ClubAutocomplete[]>([])
const selectedMoveTeam = ref<TeamAutocomplete | null>(null)
const selectedMoveClub = ref<ClubAutocomplete | null>(null)
const showMoveTeamDropdown = ref(false)
const showMoveClubDropdown = ref(false)

// Modal state
const confirmRenameModal = ref(false)
const confirmMergeModal = ref(false)
const confirmMoveModal = ref(false)
const confirmLocksModal = ref(false)

// Locks
const locksLoading = ref(false)

const confirmLocksUpdate = async () => {
  locksLoading.value = true
  try {
    const result = await api.post<{
      locked: string[]
      unlocked: string[]
    }>('/admin/operations/competitions/update-locks')

    const messages: string[] = []
    if (result.locked.length > 0) {
      messages.push(t('operations.import_export.locks_locked', { list: result.locked.join(', ') }))
    }
    if (result.unlocked.length > 0) {
      messages.push(t('operations.import_export.locks_unlocked', { list: result.unlocked.join(', ') }))
    }
    if (messages.length === 0) {
      messages.push(t('operations.import_export.locks_no_change'))
    }
    toast.add({
      title: t('operations.import_export.locks_success'),
      description: messages.join(' | '),
      color: 'success',
      duration: 5000
    })
    confirmLocksModal.value = false
  } catch {
    toast.add({
      title: t('common.error'),
      description: t('operations.import_export.locks_error'),
      color: 'error',
      duration: 5000
    })
  } finally {
    locksLoading.value = false
  }
}

// Debounce timeouts
let renameTimeout: ReturnType<typeof setTimeout> | null = null
let mergeSourceTimeout: ReturnType<typeof setTimeout> | null = null
let mergeTargetTimeout: ReturnType<typeof setTimeout> | null = null
let moveTeamTimeout: ReturnType<typeof setTimeout> | null = null
let moveClubTimeout: ReturnType<typeof setTimeout> | null = null

// Search teams
const searchTeams = async (query: string): Promise<TeamAutocomplete[]> => {
  if (query.length < 2) return []
  try {
    return await api.get<TeamAutocomplete[]>('/admin/operations/autocomplete/teams', { q: query, limit: 10 })
  } catch {
    return []
  }
}

// Search clubs
const searchClubs = async (query: string): Promise<ClubAutocomplete[]> => {
  if (query.length < 2) return []
  try {
    return await api.get<ClubAutocomplete[]>('/admin/operations/autocomplete/clubs', { q: query, limit: 10 })
  } catch {
    return []
  }
}

// Watch rename search
watch(renameSearch, (value) => {
  if (renameTimeout) clearTimeout(renameTimeout)
  if (selectedRenameTeam.value && selectedRenameTeam.value.label !== value) {
    selectedRenameTeam.value = null
  }
  renameTimeout = setTimeout(async () => {
    renameResults.value = await searchTeams(value)
    showRenameDropdown.value = renameResults.value.length > 0
  }, 300)
})

// Watch merge source search
watch(mergeSourceSearch, (value) => {
  if (mergeSourceTimeout) clearTimeout(mergeSourceTimeout)
  if (selectedMergeSource.value && selectedMergeSource.value.label !== value) {
    selectedMergeSource.value = null
  }
  mergeSourceTimeout = setTimeout(async () => {
    mergeSourceResults.value = await searchTeams(value)
    showMergeSourceDropdown.value = mergeSourceResults.value.length > 0
  }, 300)
})

// Watch merge target search
watch(mergeTargetSearch, (value) => {
  if (mergeTargetTimeout) clearTimeout(mergeTargetTimeout)
  if (selectedMergeTarget.value && selectedMergeTarget.value.label !== value) {
    selectedMergeTarget.value = null
  }
  mergeTargetTimeout = setTimeout(async () => {
    mergeTargetResults.value = await searchTeams(value)
    showMergeTargetDropdown.value = mergeTargetResults.value.length > 0
  }, 300)
})

// Watch move team search
watch(moveTeamSearch, (value) => {
  if (moveTeamTimeout) clearTimeout(moveTeamTimeout)
  if (selectedMoveTeam.value && selectedMoveTeam.value.label !== value) {
    selectedMoveTeam.value = null
  }
  moveTeamTimeout = setTimeout(async () => {
    moveTeamResults.value = await searchTeams(value)
    showMoveTeamDropdown.value = moveTeamResults.value.length > 0
  }, 300)
})

// Watch move club search
watch(moveClubSearch, (value) => {
  if (moveClubTimeout) clearTimeout(moveClubTimeout)
  if (selectedMoveClub.value && selectedMoveClub.value.label !== value) {
    selectedMoveClub.value = null
  }
  moveClubTimeout = setTimeout(async () => {
    moveClubResults.value = await searchClubs(value)
    showMoveClubDropdown.value = moveClubResults.value.length > 0
  }, 300)
})

// Select handlers
const selectRenameTeam = (team: TeamAutocomplete) => {
  selectedRenameTeam.value = team
  renameSearch.value = team.label
  newTeamName.value = team.libelle
  showRenameDropdown.value = false
}

const selectMergeSource = (team: TeamAutocomplete) => {
  selectedMergeSource.value = team
  mergeSourceSearch.value = team.label
  showMergeSourceDropdown.value = false
}

const selectMergeTarget = (team: TeamAutocomplete) => {
  selectedMergeTarget.value = team
  mergeTargetSearch.value = team.label
  showMergeTargetDropdown.value = false
}

const selectMoveTeam = (team: TeamAutocomplete) => {
  selectedMoveTeam.value = team
  moveTeamSearch.value = team.label
  showMoveTeamDropdown.value = false
}

const selectMoveClub = (club: ClubAutocomplete) => {
  selectedMoveClub.value = club
  moveClubSearch.value = club.label
  showMoveClubDropdown.value = false
}

// Operations
const openRenameModal = () => {
  if (!selectedRenameTeam.value || !newTeamName.value.trim()) return
  confirmRenameModal.value = true
}

const confirmRename = async () => {
  if (!selectedRenameTeam.value || !newTeamName.value.trim()) return
  loading.value = true
  try {
    await api.post('/admin/operations/teams/rename', {
      teamId: selectedRenameTeam.value.numero,
      newName: newTeamName.value.trim()
    })
    toast.add({
      title: t('common.success'),
      description: t('operations.teams.success_rename'),
      color: 'success',
      duration: 3000
    })
    confirmRenameModal.value = false
    renameSearch.value = ''
    selectedRenameTeam.value = null
    newTeamName.value = ''
  } catch {
    toast.add({
      title: t('common.error'),
      description: t('operations.teams.error_rename'),
      color: 'error',
      duration: 3000
    })
  } finally {
    loading.value = false
  }
}

const openMergeModal = () => {
  if (!selectedMergeSource.value || !selectedMergeTarget.value) return
  if (selectedMergeSource.value.numero === selectedMergeTarget.value.numero) {
    toast.add({
      title: t('common.error'),
      description: 'Source et cible ne peuvent pas être identiques',
      color: 'error',
      duration: 3000
    })
    return
  }
  confirmMergeModal.value = true
}

const confirmMerge = async () => {
  if (!selectedMergeSource.value || !selectedMergeTarget.value) return
  loading.value = true
  try {
    await api.post('/admin/operations/teams/merge', {
      sourceId: selectedMergeSource.value.numero,
      targetId: selectedMergeTarget.value.numero
    })
    toast.add({
      title: t('common.success'),
      description: t('operations.teams.success_merge'),
      color: 'success',
      duration: 3000
    })
    const mergedSourceId = selectedMergeSource.value.numero
    duplicateGroups.value = duplicateGroups.value
      .map(g => ({ ...g, teams: g.teams.filter(team => team.numero !== mergedSourceId) }))
      .filter(g => g.teams.length > 1)
    confirmMergeModal.value = false
    mergeSourceSearch.value = ''
    mergeTargetSearch.value = ''
    selectedMergeSource.value = null
    selectedMergeTarget.value = null
  } catch {
    toast.add({
      title: t('common.error'),
      description: t('operations.teams.error_merge'),
      color: 'error',
      duration: 3000
    })
  } finally {
    loading.value = false
  }
}

const openMoveModal = () => {
  if (!selectedMoveTeam.value || !selectedMoveClub.value) return
  confirmMoveModal.value = true
}

const confirmMove = async () => {
  if (!selectedMoveTeam.value || !selectedMoveClub.value) return
  loading.value = true
  try {
    await api.post('/admin/operations/teams/move', {
      teamId: selectedMoveTeam.value.numero,
      clubCode: selectedMoveClub.value.numero
    })
    toast.add({
      title: t('common.success'),
      description: t('operations.teams.success_move'),
      color: 'success',
      duration: 3000
    })
    confirmMoveModal.value = false
    moveTeamSearch.value = ''
    moveClubSearch.value = ''
    selectedMoveTeam.value = null
    selectedMoveClub.value = null
  } catch {
    toast.add({
      title: t('common.error'),
      description: t('operations.teams.error_move'),
      color: 'error',
      duration: 3000
    })
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="space-y-6">
    <!-- Internal sub-tab navigation -->
    <div class="border-b border-header-200 dark:border-header-700">
      <nav class="-mb-px flex space-x-1 overflow-x-auto" aria-label="Teams tabs">
        <button
          v-for="tab in [
            { id: 'rename', label: t('operations.teams.rename'), icon: 'i-heroicons-pencil' },
            { id: 'merge', label: t('operations.teams.merge'), icon: 'i-heroicons-arrows-right-left' },
            { id: 'move', label: t('operations.teams.move'), icon: 'i-heroicons-arrow-right-circle' },
            { id: 'unengaged', label: t('operations.teams.unengaged'), icon: 'i-heroicons-trash' },
            { id: 'locks', label: t('operations.import_export.locks_title'), icon: 'i-heroicons-lock-closed' },
          ]"
          :key="tab.id"
          :class="[
            activeSubTab === tab.id
              ? 'border-primary-500 text-primary-600 dark:text-primary-300 bg-primary-50 dark:bg-primary-950'
              : 'border-transparent text-header-600 dark:text-header-300 hover:text-header-900 dark:hover:text-header-50 hover:border-header-300',
            'whitespace-nowrap py-2 px-4 border-b-2 font-medium text-sm flex items-center gap-2 transition-colors rounded-t'
          ]"
          @click="activeSubTab = tab.id"
        >
          <UIcon :name="tab.icon" class="w-4 h-4" />
          {{ tab.label }}
        </button>
      </nav>
    </div>

    <!-- Rename team -->
    <section v-if="activeSubTab === 'rename'">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <!-- Team search -->
        <div class="relative">
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
            {{ t('operations.teams.team') }}
          </label>
          <input
            v-model="renameSearch"
            type="text"
            :placeholder="t('operations.teams.search_team')"
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg focus:ring-2 focus:ring-primary-500"
            @focus="showRenameDropdown = renameResults.length > 0"
            @blur="setTimeout(() => showRenameDropdown = false, 200)"
          >
          <div
            v-if="showRenameDropdown && renameResults.length > 0"
            class="absolute z-10 w-full mt-1 bg-white dark:bg-header-900 border border-header-200 dark:border-header-700 rounded-lg shadow-lg max-h-60 overflow-auto"
          >
            <button
              v-for="team in renameResults"
              :key="team.numero"
              type="button"
              class="w-full px-4 py-2 text-left hover:bg-header-50 dark:hover:bg-header-800 text-sm"
              @click="selectRenameTeam(team)"
            >
              <div class="font-medium">{{ team.libelle }}</div>
              <div class="text-sm text-header-600 dark:text-header-300">{{ team.numero }} - {{ team.club }}</div>
            </button>
          </div>
        </div>

        <!-- New name -->
        <div>
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
            {{ t('operations.teams.new_name') }}
          </label>
          <input
            v-model="newTeamName"
            type="text"
            :disabled="!selectedRenameTeam"
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg focus:ring-2 focus:ring-primary-500 disabled:bg-header-200"
          >
        </div>
      </div>

      <button
        :disabled="!selectedRenameTeam || !newTeamName.trim() || loading"
        class="mt-4 px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 disabled:opacity-50 disabled:cursor-not-allowed"
        @click="openRenameModal"
      >
        {{ t('operations.teams.rename_button') }}
      </button>
    </section>

    <!-- Merge teams -->
    <section v-if="activeSubTab === 'merge'">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <!-- Source team -->
        <div class="relative">
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
            {{ t('operations.teams.source_team') }}
          </label>
          <input
            v-model="mergeSourceSearch"
            type="text"
            :placeholder="t('operations.teams.search_team')"
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg focus:ring-2 focus:ring-primary-500"
            @focus="showMergeSourceDropdown = mergeSourceResults.length > 0"
            @blur="setTimeout(() => showMergeSourceDropdown = false, 200)"
          >
          <div
            v-if="showMergeSourceDropdown && mergeSourceResults.length > 0"
            class="absolute z-10 w-full mt-1 bg-white dark:bg-header-900 border border-header-200 dark:border-header-700 rounded-lg shadow-lg max-h-60 overflow-auto"
          >
            <button
              v-for="team in mergeSourceResults"
              :key="team.numero"
              type="button"
              class="w-full px-4 py-2 text-left hover:bg-header-50 dark:hover:bg-header-800 text-sm"
              @click="selectMergeSource(team)"
            >
              <div class="font-medium">{{ team.libelle }}</div>
              <div class="text-sm text-header-600 dark:text-header-300">{{ team.numero }} - {{ team.club }}</div>
            </button>
          </div>
        </div>

        <!-- Target team -->
        <div class="relative">
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
            {{ t('operations.teams.target_team') }}
          </label>
          <input
            v-model="mergeTargetSearch"
            type="text"
            :placeholder="t('operations.teams.search_team')"
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg focus:ring-2 focus:ring-primary-500"
            @focus="showMergeTargetDropdown = mergeTargetResults.length > 0"
            @blur="setTimeout(() => showMergeTargetDropdown = false, 200)"
          >
          <div
            v-if="showMergeTargetDropdown && mergeTargetResults.length > 0"
            class="absolute z-10 w-full mt-1 bg-white dark:bg-header-900 border border-header-200 dark:border-header-700 rounded-lg shadow-lg max-h-60 overflow-auto"
          >
            <button
              v-for="team in mergeTargetResults"
              :key="team.numero"
              type="button"
              class="w-full px-4 py-2 text-left hover:bg-header-50 dark:hover:bg-header-800 text-sm"
              @click="selectMergeTarget(team)"
            >
              <div class="font-medium">{{ team.libelle }}</div>
              <div class="text-sm text-header-600 dark:text-header-300">{{ team.numero }} - {{ team.club }}</div>
            </button>
          </div>
        </div>
      </div>

      <button
        :disabled="!selectedMergeSource || !selectedMergeTarget || loading"
        class="mt-4 px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 disabled:opacity-50 disabled:cursor-not-allowed"
        @click="openMergeModal"
      >
        {{ t('operations.teams.merge_button') }}
      </button>

      <!-- Probable duplicates -->
      <div class="mt-8 border-t border-header-200 dark:border-header-700 pt-6">
        <h3 class="text-base font-semibold text-header-900 dark:text-header-50 mb-3">
          {{ t('operations.teams.duplicates_title') }}
        </h3>
        <div class="flex flex-wrap items-center gap-3">
          <select
            v-model="duplicateKind"
            class="px-3 py-2 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg"
          >
            <option value="all">{{ t('operations.teams.duplicates_kind_all') }}</option>
            <option value="same_club">{{ t('operations.teams.duplicates_kind_same_club') }}</option>
            <option value="other_club">{{ t('operations.teams.duplicates_kind_other_club') }}</option>
          </select>
          <button
            :disabled="duplicatesLoading"
            class="px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 disabled:opacity-50 flex items-center gap-2"
            @click="searchDuplicates"
          >
            <UIcon :name="duplicatesLoading ? 'i-heroicons-arrow-path' : 'i-heroicons-magnifying-glass'" :class="['w-4 h-4', duplicatesLoading && 'animate-spin']" />
            {{ t('operations.teams.duplicates_search') }}
          </button>
        </div>

        <p v-if="duplicatesSearched && duplicateGroups.length === 0" class="mt-4 text-sm text-header-600 dark:text-header-300">
          {{ t('operations.teams.duplicates_none') }}
        </p>

        <ul v-if="duplicateGroups.length > 0" class="mt-4 space-y-3">
          <li
            v-for="group in duplicateGroups"
            :key="group.name + group.teams.map(team => team.numero).join('-')"
            class="border border-header-200 dark:border-header-700 rounded-lg p-3"
          >
            <div class="flex items-center gap-2 mb-2">
              <span class="font-medium text-header-900 dark:text-header-50">{{ group.name }}</span>
              <span class="text-xs px-2 py-0.5 rounded-full bg-header-100 dark:bg-header-800 text-header-700 dark:text-header-200">
                {{ t(`operations.teams.duplicates_kind_${group.kind}`) }} · {{ t('operations.teams.duplicates_group_count', { count: group.teams.length }) }}
              </span>
            </div>
            <ul class="divide-y divide-header-100 dark:divide-header-800">
              <li v-for="team in group.teams" :key="team.numero" class="py-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                <div class="text-header-900 dark:text-header-50">
                  <span class="font-mono text-header-600 dark:text-header-300">#{{ team.numero }}</span>
                  {{ team.libelle }}
                  <span class="text-header-600 dark:text-header-300">
                    — {{ team.club ?? t('operations.teams.duplicates_no_club') }} · {{ t('operations.teams.duplicates_competitions', { count: team.competitions }) }}
                  </span>
                </div>
                <div class="flex flex-wrap gap-2">
                  <template v-for="other in group.teams" :key="other.numero">
                    <button
                      v-if="other.numero !== team.numero"
                      class="px-2 py-1 text-xs border border-primary-500 text-primary-700 dark:text-primary-300 rounded hover:bg-primary-50 dark:hover:bg-primary-950"
                      :title="t('operations.teams.duplicates_merge_into')"
                      @click="prepareMerge(other, team)"
                    >
                      {{ t('operations.teams.duplicates_keep') }} #{{ team.numero }} ← #{{ other.numero }}
                    </button>
                  </template>
                </div>
              </li>
            </ul>
          </li>
        </ul>
      </div>
    </section>

    <!-- Move team -->
    <section v-if="activeSubTab === 'move'">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <!-- Team search -->
        <div class="relative">
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
            {{ t('operations.teams.team') }}
          </label>
          <input
            v-model="moveTeamSearch"
            type="text"
            :placeholder="t('operations.teams.search_team')"
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg focus:ring-2 focus:ring-primary-500"
            @focus="showMoveTeamDropdown = moveTeamResults.length > 0"
            @blur="setTimeout(() => showMoveTeamDropdown = false, 200)"
          >
          <div
            v-if="showMoveTeamDropdown && moveTeamResults.length > 0"
            class="absolute z-10 w-full mt-1 bg-white dark:bg-header-900 border border-header-200 dark:border-header-700 rounded-lg shadow-lg max-h-60 overflow-auto"
          >
            <button
              v-for="team in moveTeamResults"
              :key="team.numero"
              type="button"
              class="w-full px-4 py-2 text-left hover:bg-header-50 dark:hover:bg-header-800 text-sm"
              @click="selectMoveTeam(team)"
            >
              <div class="font-medium">{{ team.libelle }}</div>
              <div class="text-sm text-header-600 dark:text-header-300">{{ team.numero }} - {{ team.club }}</div>
            </button>
          </div>
        </div>

        <!-- Club search -->
        <div class="relative">
          <label class="block text-sm font-medium text-header-900 dark:text-header-50 mb-1">
            {{ t('operations.teams.target_club') }}
          </label>
          <input
            v-model="moveClubSearch"
            type="text"
            :placeholder="t('operations.teams.search_club')"
            class="w-full px-3 py-2 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg focus:ring-2 focus:ring-primary-500"
            @focus="showMoveClubDropdown = moveClubResults.length > 0"
            @blur="setTimeout(() => showMoveClubDropdown = false, 200)"
          >
          <div
            v-if="showMoveClubDropdown && moveClubResults.length > 0"
            class="absolute z-10 w-full mt-1 bg-white dark:bg-header-900 border border-header-200 dark:border-header-700 rounded-lg shadow-lg max-h-60 overflow-auto"
          >
            <button
              v-for="club in moveClubResults"
              :key="club.numero"
              type="button"
              class="w-full px-4 py-2 text-left hover:bg-header-50 dark:hover:bg-header-800 text-sm"
              @click="selectMoveClub(club)"
            >
              <div class="font-medium">{{ club.nom }}</div>
              <div class="text-sm text-header-600 dark:text-header-300">{{ club.numero }} - {{ club.departement }}</div>
            </button>
          </div>
        </div>
      </div>

      <button
        :disabled="!selectedMoveTeam || !selectedMoveClub || loading"
        class="mt-4 px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 disabled:opacity-50 disabled:cursor-not-allowed"
        @click="openMoveModal"
      >
        {{ t('operations.teams.move_button') }}
      </button>
    </section>

    <!-- Teams without entries -->
    <section v-if="activeSubTab === 'unengaged'">
      <p class="text-sm text-header-900 dark:text-header-50 mb-4">
        {{ t('operations.teams.unengaged_description') }}
      </p>
      <div class="flex flex-wrap items-center gap-4">
        <button
          :disabled="unengagedLoading"
          class="px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 disabled:opacity-50 flex items-center gap-2"
          @click="loadUnengaged"
        >
          <UIcon :name="unengagedLoading ? 'i-heroicons-arrow-path' : 'i-heroicons-magnifying-glass'" :class="['w-4 h-4', unengagedLoading && 'animate-spin']" />
          {{ t('operations.teams.unengaged_load') }}
        </button>
        <select
          v-model="unengagedFilter"
          class="px-3 py-2 border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50 rounded-lg"
        >
          <option value="placeholder">{{ t('operations.teams.unengaged_filter_placeholder') }}</option>
          <option value="clubCode">{{ t('operations.teams.unengaged_filter_club_code') }}</option>
          <option value="all">{{ t('operations.teams.unengaged_filter_all') }}</option>
        </select>
      </div>

      <p v-if="unengagedLoaded && visibleUnengaged.length === 0" class="mt-4 text-sm text-header-600 dark:text-header-300">
        {{ t('operations.teams.unengaged_none') }}
      </p>

      <div v-if="visibleUnengaged.length > 0" class="mt-4">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-2">
          <label class="flex items-center gap-2 text-sm font-medium text-header-900 dark:text-header-50">
            <input
              type="checkbox"
              class="rounded"
              :checked="selectedUnengaged.length === visibleUnengaged.length"
              @change="toggleAllUnengaged"
            >
            {{ t('operations.teams.unengaged_select_all', { count: visibleUnengaged.length }) }}
          </label>
          <button
            :disabled="selectedUnengaged.length === 0 || loading"
            class="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed"
            @click="confirmDeleteModal = true"
          >
            {{ t('operations.teams.unengaged_delete_button', { count: selectedUnengaged.length }) }}
          </button>
        </div>
        <ul class="divide-y divide-header-100 dark:divide-header-800 border border-header-200 dark:border-header-700 rounded-lg">
          <li v-for="team in visibleUnengaged" :key="team.numero" class="px-3 py-2 text-sm">
            <label class="flex flex-wrap items-center gap-2 cursor-pointer text-header-900 dark:text-header-50">
              <input v-model="selectedUnengaged" type="checkbox" :value="team.numero" class="rounded">
              <span class="font-mono text-header-600 dark:text-header-300">#{{ team.numero }}</span>
              {{ team.libelle }}
              <span class="text-header-600 dark:text-header-300">— {{ team.club ?? team.codeClub ?? t('operations.teams.duplicates_no_club') }}</span>
              <span
                v-if="team.placeholder"
                class="text-xs px-2 py-0.5 rounded-full bg-amber-100 dark:bg-amber-900 text-amber-800 dark:text-amber-200"
              >{{ t('operations.teams.unengaged_placeholder_badge') }}</span>
              <span
                v-if="team.clubCodeInName"
                class="text-xs px-2 py-0.5 rounded-full bg-sky-100 dark:bg-sky-900 text-sky-800 dark:text-sky-200"
              >{{ t('operations.teams.unengaged_club_code_badge') }}</span>
            </label>
          </li>
        </ul>
      </div>
    </section>

    <!-- Competition locks -->
    <section v-if="activeSubTab === 'locks'">
      <p class="text-sm text-header-900 dark:text-header-50 mb-4">
        {{ t('operations.import_export.locks_description') }}
      </p>
      <button
        :disabled="locksLoading"
        class="px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-2"
        @click="confirmLocksModal = true"
      >
        <UIcon v-if="locksLoading" name="i-heroicons-arrow-path" class="w-4 h-4 animate-spin" />
        <UIcon v-else name="i-heroicons-lock-closed" class="w-4 h-4" />
        {{ t('operations.import_export.locks_button') }}
      </button>
    </section>

    <!-- Confirm modals -->
    <AdminConfirmModal
      :open="confirmRenameModal"
      :title="t('operations.teams.confirm_rename')"
      :item-name="`${selectedRenameTeam?.libelle} => ${newTeamName}`"
      :confirm-text="t('operations.teams.rename_button')"
      :cancel-text="t('common.cancel')"
      :loading="loading"
      @close="confirmRenameModal = false"
      @confirm="confirmRename"
    />

    <AdminConfirmModal
      :open="confirmMergeModal"
      :title="t('operations.teams.confirm_merge')"
      :item-name="`${selectedMergeSource?.libelle} => ${selectedMergeTarget?.libelle}`"
      :confirm-text="t('operations.teams.merge_button')"
      :cancel-text="t('common.cancel')"
      :loading="loading"
      @close="confirmMergeModal = false"
      @confirm="confirmMerge"
    />

    <AdminConfirmModal
      :open="confirmMoveModal"
      :title="t('operations.teams.confirm_move')"
      :item-name="`${selectedMoveTeam?.libelle} => ${selectedMoveClub?.nom}`"
      :confirm-text="t('operations.teams.move_button')"
      :cancel-text="t('common.cancel')"
      :loading="loading"
      @close="confirmMoveModal = false"
      @confirm="confirmMove"
    />

    <AdminConfirmModal
      :open="confirmDeleteModal"
      :title="t('operations.teams.unengaged_confirm', { count: selectedUnengaged.length })"
      :message="t('operations.teams.unengaged_confirm_message')"
      :confirm-text="t('common.delete')"
      :cancel-text="t('common.cancel')"
      :loading="loading"
      @close="confirmDeleteModal = false"
      @confirm="confirmDeleteUnengaged"
    />

    <AdminConfirmModal
      :open="confirmLocksModal"
      :title="t('operations.import_export.locks_confirm')"
      :message="t('operations.import_export.locks_confirm_message')"
      :confirm-text="t('operations.import_export.locks_button')"
      :cancel-text="t('common.cancel')"
      :loading="locksLoading"
      @close="confirmLocksModal = false"
      @confirm="confirmLocksUpdate"
    />
  </div>
</template>
