<script setup>
/* What happened at the sources of a company, the newest first, with who heard of it and what came of that. */
import { computed, ref, watch } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import HubHealth from '../../../components/enterprise/hub/HubHealth.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StatusChip from '../../../components/StatusChip.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiInput from '../../../components/UiInput.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { SEVERITY, STATE, aboutOf, factOf, say, worstOf } from '../../../lib/enterprise/hub.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { listOver } from '../../../composables/centerList.js';
import { useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { enterprise } from '../../../api/enterprise.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { usePlayAgain } from '../../../composables/usePlayAgain.js';
import { useResource } from '../../../composables/useResource.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.hub.${key}`, values);
const { scope } = useEnterpriseView();
const list = listOver(useEnterpriseView, useEnterpriseResource)((ask, own) => ask('/events', own), ['type', 'severity', 'source', 'turn', 'from', 'to']);
const { rows, meta, filters, set } = list;
/** How all of it stands, for whoever runs the center. A line beside the list and never in its way. */
const everywhere = useResource((signal) => enterprise.get({ kind: 'center' }, '/hub-health', {}, signal), { immediate: useAuthStore().can('enterprise.administer') });

const choices = (all, every) => computed(() => [{ value: '', label: word(every) }, ...(meta.value?.[all] ?? []).map((one) => ({ value: String(one.code ?? one.id), label: one.name ?? say(one, locale.value) }))]);
const [types, severities, sources, turns] = [choices('types', 'everyType'), choices('severities', 'anySeverity'), choices('sources', 'everySource'), choices('turns', 'anyTurn')];
const mayAgain = computed(() => meta.value?.may.includes('again') ?? false);

const ticked = ref([]);
watch(rows, () => { ticked.value = []; });
const chosen = computed(() => rows.value.filter(({ id }) => ticked.value.includes(id)));
const tick = (id, on) => { ticked.value = on ? [...ticked.value, id] : ticked.value.filter((one) => one !== id); };
const { dialog, play } = usePlayAgain(list.resource.load);

const to = (row) => ({ path: `/enterprise/events/${row.id}`, query: { entity: scope.value?.id } });
const columns = computed(() => [
    ...(mayAgain.value ? [{ key: 'pick', label: '', pick: true, width: '44px' }] : []),
    { key: 'what', label: word('type'), primary: true }, { key: 'says', label: word('facts'), nothing: (row) => row.facts.length === 0 && !row.is_withheld }, { key: 'severity', label: word('severity') },
    { key: 'source', label: word('source'), nothing: (row) => row.source === null }, { key: 'turn', label: word('turn') }, { key: 'when', label: word('when'), nowrap: true },
]);
</script>

<template>
  <EnterprisePage :title="word('pages.events')" :subtitle="word('subtitle')">
    <template #actions><UiButton :to="{ path: '/enterprise/events/follows', query: { entity: scope?.id } }" variant="secondary">{{ word('follows') }}</UiButton></template>
    <HubHealth v-if="meta" :health="meta.health" />
    <HubHealth v-if="everywhere.data.value" :health="everywhere.data.value.data" :of="word('health.everywhere')" />
    <FilterBar>
      <UiField :label="word('type')" for-id="events-type"><UiSelect id="events-type" :model-value="filters.type" :options="types" @update:model-value="set({ type: $event })" /></UiField>
      <UiField :label="word('severity')" for-id="events-severity"><UiSelect id="events-severity" :model-value="filters.severity" :options="severities" @update:model-value="set({ severity: $event })" /></UiField>
      <UiField :label="word('source')" for-id="events-source"><UiSelect id="events-source" :model-value="filters.source" :options="sources" @update:model-value="set({ source: $event })" /></UiField>
      <UiField :label="word('turn')" for-id="events-turn"><UiSelect id="events-turn" :model-value="filters.turn" :options="turns" @update:model-value="set({ turn: $event })" /></UiField>
      <UiField :label="word('from')" for-id="events-from"><UiInput id="events-from" type="date" :model-value="filters.from" :max="filters.to || null" @change="set({ from: $event.target.value })" /></UiField>
      <UiField :label="word('to')" for-id="events-to"><UiInput id="events-to" type="date" :model-value="filters.to" :min="filters.from || null" @change="set({ to: $event.target.value })" /></UiField>
    </FilterBar>
    <ResourceState :resource="list.resource" :rows="8">
      <NothingYet v-if="rows.length === 0" :text="word(list.isNarrowed.value ? 'noneFits' : 'none')"><UiButton v-if="list.isNarrowed.value" size="sm" @click="list.clear()">{{ word('showAll') }}</UiButton></NothingYet>
      <template v-else>
        <div v-if="chosen.length > 0" class="several" role="status">
          <span>{{ isolateFigures(tn('enterprise.hub.chosen', chosen.length)) }}</span>
          <UiButton size="sm" :loading="dialog.opening.value === 'again'" @click="play(chosen, meta.hearers)">{{ word('again') }}</UiButton>
          <UiButton size="sm" variant="ghost" @click="ticked = []">{{ word('chooseNone') }}</UiButton>
        </div>
        <DataTable :columns="columns" :rows="rows" :row-to="to" framed>
          <template #cell-pick="{ row }"><input type="checkbox" class="pick" :checked="ticked.includes(row.id)" :aria-label="word('pick', { what: `${say(row.type, locale)} ${row.about_key ?? ''}`.trim() })" @click.stop @change="tick(row.id, $event.target.checked)" /></template>
          <template #cell-what="{ row }"><router-link class="name" :to="to(row)" @click.stop>{{ say(row.type, locale) }}</router-link><span v-if="row.about" class="quiet">{{ aboutOf(row, locale) }}</span></template>
          <template #cell-says="{ row }"><span v-if="row.is_withheld" class="quiet">{{ word('withheld') }}</span><template v-else><span v-for="fact in row.facts.slice(0, 2)" :key="fact.key" class="fact">{{ say(fact.name, locale) }}: <bdi>{{ isolateFigures(factOf(fact, locale)) }}</bdi></span></template></template>
          <template #cell-severity="{ row }"><StatusChip :tone="SEVERITY[row.severity.code]" :label="say(row.severity, locale)" /></template>
          <template #cell-source="{ row }"><bdi>{{ row.source?.name }}</bdi></template>
          <template #cell-turn="{ row }"><StatusChip v-if="worstOf(row.turns)" :tone="STATE[worstOf(row.turns).state.code]" :label="say(worstOf(row.turns).state, locale)" /><span v-else class="quiet">{{ word('nobody') }}</span></template>
          <template #cell-when="{ row }">{{ formatDateTime(row.occurred_at, locale) }}</template>
        </DataTable>
        <TablePager v-if="meta && meta.last_page > 1" :meta="meta" :per-page-options="[]" @page="(page) => set({ page })" />
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.name { font-weight: 500; color: var(--text); }
.quiet { display: block; color: var(--text-muted); font-size: var(--type-1); line-height: var(--leading-body); }
.fact { display: block; font-variant-numeric: tabular-nums; }
.pick { inline-size: 18px; block-size: 18px; accent-color: var(--brand-500); }
.several { position: sticky; top: 64px; z-index: 2; display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-bottom: var(--space-3); padding: var(--space-3) var(--space-4); background: var(--surface); border: 1px solid var(--brand-500); border-radius: var(--radius-lg); font-weight: 500; }
.several span { margin-inline-end: auto; }
</style>
