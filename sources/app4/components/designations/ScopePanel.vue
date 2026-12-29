<script setup lang="ts">
import { canAddHolder, designationOfPrevious, holderLabel, roleLabel, rowKindOf, scopeCells, statusClasses, type CoverageCell, type CoverageHolder, type DesignationTarget, type PreviousHolder, type RoleDefinition, type ScopeType } from '~/utils/designations'

/**
 * Bloc « Désignations » d'un périmètre (FEATURE_DESIGNATIONS.md § 8.4, ticket designations/08) : compétition,
 * événement, journée ou équipe. Sur une journée, les titulaires hérités (compétition, événement) sont visibles et
 * l'état de chaque rôle est celui du suivi ; ailleurs, le bloc liste les Désignations propres du périmètre.
 * Désigner et retirer passent par l'API, qui applique les droits (profils 1–2, délégué CNA pour le jury).
 */
const props = defineProps<{ season: string, scopeType: ScopeType, scopeId: string | number, label: string,
  /** La fenêtre appelante annonce déjà que la compétition est terminée. */
  hideEndedNotice?: boolean }>()
const emit = defineEmits<{ changed: [] }>()
const { t, locale } = useI18n()
const api = useApi()
const toast = useToast()

const roles = ref<Record<string, RoleDefinition>>({})
const cells = ref<Record<string, CoverageCell>>({})
const loading = ref(false)
const target = ref<DesignationTarget | null>(null)
/** Niveau de la compétition de la journée (libellés DES-12) ; inconnu pour un événement, qui peut en mêler plusieurs. */
const national = ref<boolean | undefined>(undefined)
const removing = ref<CoverageHolder | null>(null)
const kind = computed(() => rowKindOf(props.scopeType))
const helpKey = computed(() => (props.scopeType === 'NIVEAU' ? 'designations.cna.help' : 'designations.block.help'))
/** Rôles que l'utilisateur peut désigner ou retirer sur ce périmètre (DES-15), calculés par api2. */
const designable = ref<string[]>([])
/** Compétition terminée : lecture seule, quel que soit le profil (DES-16). */
const ended = ref(false)
/** Niveau national (onglet CNA) : les reprises vont dans une troisième colonne et le RC n'y figure pas. */
const isNational = computed(() => props.scopeType === 'NIVEAU')
const NATIONAL_EXCLUDED_ROLE = 'RC'

const load = async () => {
  loading.value = true
  try {
    if (Object.keys(roles.value).length === 0) {
      roles.value = await api.get<Record<string, RoleDefinition>>('/admin/designations/roles')
    }
    const rights = await api.get<{ roles: string[], ended: boolean }>('/admin/designations/designable', { season: props.season, scopeType: props.scopeType, scopeId: String(props.scopeId) })
    designable.value = rights.roles
    ended.value = rights.ended
    if (props.scopeType === 'JOURNEE') {
      const effective = await api.get<{ gameday?: { national: boolean }, roles: Record<string, CoverageCell> }>('/admin/designations/effective', { gameday: String(props.scopeId) })
      cells.value = effective.roles
      national.value = effective.gameday?.national
    } else {
      const list = await api.get<{ items: Parameters<typeof scopeCells>[2] }>('/admin/designations', { season: props.season, scopeType: props.scopeType, scopeId: String(props.scopeId) })
      const scoped = Object.values(roles.value).filter(role => !(isNational.value && role.code === NATIONAL_EXCLUDED_ROLE))
      cells.value = scopeCells(props.scopeType, scoped, list.items)
      await loadPrevious()
    }
  } finally {
    loading.value = false
  }
}

/** Périmètres qui existent d'une saison à l'autre (D33) : ni les événements ni les journées. */
const PREVIOUS_SCOPES: ScopeType[] = ['NIVEAU', 'COMPETITION', 'EQUIPE']
const loadPrevious = async () => {
  if (!PREVIOUS_SCOPES.includes(props.scopeType)) return
  const { items } = await api.get<{ items: PreviousHolder[] }>('/admin/designations/previous', { season: props.season, scopeType: props.scopeType, scopeId: String(props.scopeId) })
  for (const [role, cell] of Object.entries(cells.value)) {
    cell.previous = items.filter(item => item.role === role)
  }
}

/** Reprend des titulaires de la saison précédente ; le premier refus arrête la série (useApi l'affiche). */
const take = async (holders: PreviousHolder[]) => {
  try {
    for (const holder of holders) {
      await api.post('/admin/designations', designationOfPrevious(props.season, { scopeType: props.scopeType, scopeId: String(props.scopeId) }, holder))
    }
    toast.add({ title: t('designations.previous.done', { n: holders.length }), color: 'success' })
  } catch {
    // useApi affiche déjà l'erreur
  } finally {
    await load()
    emit('changed')
  }
}

/** « Tout reprendre » : réservé au bureau et aux chargés de mission ; RC et responsables d'équipe un par un. */
const takeable = computed(() => (isNational.value
  ? Object.entries(cells.value).filter(([role]) => designable.value.includes(role)).flatMap(([, cell]) => cell.previous ?? [])
  : []))
const TAKE_ALL_CLASSES = 'inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium rounded-lg border border-header-300 dark:border-header-700 bg-white dark:bg-header-900 text-header-900 dark:text-header-50'
const confirmingAll = ref(false)
const takeAll = async () => {
  confirmingAll.value = false
  await take(takeable.value)
}

const openAdd = (role: string, nextOrder: number) => {
  target.value = { role, label: props.label, scopeType: props.scopeType, scopeIds: [String(props.scopeId)], national: national.value, nextOrder }
}

const saved = async () => {
  target.value = null
  await load()
  emit('changed')
}

const confirmRemove = async () => {
  if (!removing.value) return
  try {
    for (const id of removing.value.designationIds ?? [removing.value.designationId]) {
      await api.del(`/admin/designations/${id}`)
    }
    toast.add({ title: t('designations.removed'), color: 'success' })
    await load()
    emit('changed')
  } finally {
    removing.value = null
  }
}

watch(() => [props.scopeType, props.scopeId, props.season], load, { immediate: true })
</script>

<template>
  <div>
    <p v-if="loading" class="text-sm text-header-500">{{ t('common.loading') }}</p>
    <!-- Pourquoi rien n'est modifiable (DES-17) -->
    <DesignationsEndedNotice v-if="!loading && ended && !hideEndedNotice" class="mb-2" />
    <p v-else-if="!loading && !ended && designable.length === 0" role="status" class="mb-2 text-sm text-header-600 dark:text-header-300">{{ t('designations.block.no_right') }}</p>
    <table v-if="!loading" class="min-w-full text-sm border border-header-200 dark:border-header-700">
      <caption class="sr-only">{{ t('designations.block.caption', { line: label }) }}</caption>
      <tbody>
        <tr v-for="(cell, role) in cells" :key="role">
          <th scope="row" class="px-2 py-1 text-left font-medium w-1/3 align-middle">{{ roleLabel(roles[role], locale, national, String(role)) }}</th>
          <td class="px-2 py-1" :class="statusClasses(cell.status)">
            <DesignationsCellHolders
              :cell="cell"
              :kind="kind"
              :can-add="designable.includes(String(role)) && canAddHolder(cell, kind, roles[role])"
              :readonly="!designable.includes(String(role))"
              :previous-apart="isNational"
              @add="openAdd(String(role), $event)"
              @remove="removing = $event"
              @take="take([$event])"
            />
          </td>
          <td v-if="isNational" class="px-2 py-1 align-top">
            <DesignationsPreviousList v-if="designable.includes(String(role)) && cell.previous?.length" :previous="cell.previous" @take="take([$event])" />
          </td>
        </tr>
      </tbody>
      <tfoot v-if="isNational && takeable.length > 1">
        <tr>
          <td colspan="2" />
          <td class="px-2 py-1">
            <button type="button" :class="TAKE_ALL_CLASSES" @click="confirmingAll = true">
              <UIcon name="heroicons:document-duplicate" class="w-5 h-5" />
              {{ t('designations.previous.take_all', { n: takeable.length }) }}
            </button>
          </td>
        </tr>
      </tfoot>
    </table>
    <button
      v-if="!loading && !isNational && takeable.length > 1"
      type="button"
      :class="`mt-2 ${TAKE_ALL_CLASSES}`"
      @click="confirmingAll = true"
    >
      <UIcon name="heroicons:document-duplicate" class="w-5 h-5" />
      {{ t('designations.previous.take_all', { n: takeable.length }) }}
    </button>
    <AdminConfirmModal
      :open="confirmingAll"
      variant="warning"
      :title="t('designations.previous.take_all', { n: takeable.length })"
      :message="t('designations.previous.take_all_message', { names: takeable.map(holderLabel).join(', ') })"
      :confirm-text="t('designations.previous.take_all_confirm')"
      :cancel-text="t('common.cancel')"
      @confirm="takeAll"
      @close="confirmingAll = false"
    />
    <p class="text-xs text-header-500 mt-2">{{ t(helpKey) }}</p>

    <DesignationsAddModal :target="target" :season="season" :roles="roles" @close="target = null" @saved="saved" />
    <AdminConfirmModal
      :open="removing !== null"
      :title="t('designations.remove.title')"
      :message="removing ? t('designations.remove.message', { name: holderLabel(removing) }) : ''"
      :confirm-text="t('designations.remove.confirm')"
      :cancel-text="t('common.cancel')"
      @confirm="confirmRemove"
      @close="removing = null"
    />
  </div>
</template>
