<script setup>
/* What the guardians found, the gravest first, narrowed by its state, its guardian, how grave it is and who has it. */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DataTable from '../../../components/DataTable.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import SeverityChip from '../../../components/strategy/SeverityChip.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { choicesOf, GUARDIANS, INCIDENT_STATES, INCIDENT_TONES, incidentAt, SEVERITIES } from '../../../lib/strategy/guard.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.incidents.${key}`, values);
const { resource, rows: found, meta, filters, set, clear, isNarrowed } = useStrategyList((ask, params) => ask('/guard/incidents', params), ['state', 'guardian', 'severity', 'whose']);

const every = (choices) => [{ value: '', label: t('strategy.guard.all') }, ...choices];
const states = computed(() => [{ value: '', label: word('live') }, { value: 'all', label: word('everything') }, ...choicesOf(INCIDENT_STATES, (one) => word(`states.${one}`))]);
const guardians = computed(() => every(choicesOf(GUARDIANS, (one) => t(`strategy.guard.names.${one}`))));
const severities = computed(() => every(choicesOf(SEVERITIES, (one) => t(`strategy.parts.severity.${one}`))));
const whose = computed(() => every(choicesOf(['mine', 'nobody'], word)));

const columns = computed(() => ['title', 'severity', 'urgency', 'state', 'holder', 'since'].map((key) => ({ key, label: word(key), primary: key === 'title', prose: key === 'title' })));
const rows = computed(() => found.value.map((one) => ({
    id: one.id, one, title: sentenceOf(one.title, locale.value), said: sentenceOf(one.said, locale.value), guardian: sentenceOf(one.guardian_name, locale.value),
    urgency: sentenceOf(one.urgency_said, locale.value), state: sentenceOf(one.state_said, locale.value), holder: one.holder?.name ?? word('nobody'), since: formatDate(one.opened_at, locale.value),
})));
</script>

<template>
  <StrategyPage :title="t('strategy.guard.pages.incidents')" :subtitle="word('subtitle')">
    <CenterRegion framed :title="word('list')" :resource="resource" :rows="6">
      <FilterBar class="narrow">
        <UiField :label="word('state')" for-id="incidents-state"><UiSelect id="incidents-state" :options="states" :model-value="filters.state" @update:model-value="set({ state: $event })" /></UiField>
        <UiField :label="word('guardian')" for-id="incidents-guardian"><UiSelect id="incidents-guardian" :options="guardians" :model-value="filters.guardian" @update:model-value="set({ guardian: $event })" /></UiField>
        <UiField :label="word('severity')" for-id="incidents-severity"><UiSelect id="incidents-severity" :options="severities" :model-value="filters.severity" @update:model-value="set({ severity: $event })" /></UiField>
        <UiField :label="word('whose')" for-id="incidents-whose"><UiSelect id="incidents-whose" :options="whose" :model-value="filters.whose" @update:model-value="set({ whose: $event })" /></UiField>
      </FilterBar>
      <NothingYet v-if="rows.length === 0" :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')">
        <UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.guard.showAll') }}</UiButton>
        <OpenableLink v-else class="way" to="/strategy/guardians">{{ word('toGuardians') }}</OpenableLink>
      </NothingYet>
      <DataTable v-else :columns="columns" :rows="rows" :row-to="(row) => incidentAt(row.id)">
        <template #cell-title="{ row }"><span class="what"><strong>{{ isolateFigures(row.title) }}</strong><span>{{ isolateFigures(row.said) }}</span><span>{{ row.guardian }}</span></span></template>
        <template #cell-severity="{ row }"><SeverityChip :severity="row.one.severity" /></template>
        <template #cell-state="{ row }"><StatusChip :tone="INCIDENT_TONES[row.one.state]" :label="row.state" /></template>
      </DataTable>
      <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
      <p v-if="meta?.withheld > 0" class="withheld">{{ tn('strategy.guard.incidents.withheld', meta.withheld) }}</p>
    </CenterRegion>
  </StrategyPage>
</template>

<style scoped>
.narrow { padding: 14px 16px; }
.what { display: flex; flex-direction: column; gap: 2px; }
.what span { font-size: 13px; line-height: 1.6; color: var(--text-muted); }
.withheld { margin: 0; padding: 12px 16px; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: 14px; font-weight: 600; color: var(--brand-ink); }
</style>
