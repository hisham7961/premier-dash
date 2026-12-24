<script setup>
/* What was chosen against the incidents, the next day first: who does it, by when, and what came of it. */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DataTable from '../../../components/DataTable.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { choicesOf, incidentAt, OUTCOME_TONES, REMEDY_STATES, REMEDY_TONES } from '../../../lib/strategy/guard.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.remedies.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);
const { resource, rows: found, meta, filters, set, clear, isNarrowed } = useStrategyList((ask, params) => ask('/guard/remedies', params), ['state', 'whose']);

const states = computed(() => [{ value: '', label: word('going') }, ...choicesOf(REMEDY_STATES, (one) => word(`states.${one}`))]);
const whose = computed(() => [{ value: '', label: word('everybody') }, { value: 'mine', label: word('mine') }]);
const columns = computed(() => ['name', 'state', 'holder', 'next'].map((key) => ({ key, label: word(key), primary: key === 'name', prose: key === 'name' })));

function nextOf(one) {
    const day = (value) => formatDate(value, locale.value);
    if (one.result?.measured_at) return word('measured', { day: day(one.result.measured_at) });
    if (one.done_on) return one.measure_on ? word('measureOn', { day: day(one.measure_on) }) : t('strategy.guard.work.notMeasured');
    if (!one.due_on) return word('noDay');

    return word(one.is_late ? 'lateSince' : 'due', { day: day(one.due_on) });
}
const rows = computed(() => found.value.map((one) => ({
    id: one.id, one, name: said(one.name), against: said(one.incident.title), state: said(one.result?.outcome_said ?? one.state_said),
    tone: one.result ? OUTCOME_TONES[one.result.outcome] : REMEDY_TONES[one.state], holder: one.holder?.name ?? t('strategy.guard.incidents.nobody'), next: nextOf(one),
})));
</script>

<template>
  <StrategyPage :title="t('strategy.guard.pages.remediation')" :subtitle="word('subtitle')">
    <CenterRegion framed :title="word('list')" :resource="resource" :rows="6">
      <FilterBar class="narrow">
        <UiField :label="word('state')" for-id="remedies-state"><UiSelect id="remedies-state" :options="states" :model-value="filters.state" @update:model-value="set({ state: $event })" /></UiField>
        <UiField :label="word('whose')" for-id="remedies-whose"><UiSelect id="remedies-whose" :options="whose" :model-value="filters.whose" @update:model-value="set({ whose: $event })" /></UiField>
      </FilterBar>
      <NothingYet v-if="rows.length === 0" :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')">
        <UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.guard.showAll') }}</UiButton>
        <OpenableLink v-else class="way" to="/strategy/incidents">{{ word('toIncidents') }}</OpenableLink>
      </NothingYet>
      <DataTable v-else :columns="columns" :rows="rows" :row-to="(row) => incidentAt(row.one.incident_id)">
        <template #cell-name="{ row }"><span class="what"><strong>{{ row.name }}</strong><span>{{ word('against') }}: {{ isolateFigures(row.against) }}</span></span></template>
        <template #cell-state="{ row }"><StatusChip :tone="row.tone" :label="row.state" /></template>
        <template #cell-next="{ row }"><span :class="{ late: row.one.is_late }">{{ isolateFigures(row.next) }}</span></template>
      </DataTable>
      <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
    </CenterRegion>
  </StrategyPage>
</template>

<style scoped>
.narrow { padding: 14px 16px; }
.what { display: flex; flex-direction: column; gap: 2px; }
.what span { font-size: 13px; line-height: 1.6; color: var(--text-muted); }
.late { font-weight: 600; color: var(--danger-text, var(--text)); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: 14px; font-weight: 600; color: var(--brand-ink); }
</style>
