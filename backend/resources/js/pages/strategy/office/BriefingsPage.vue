<script setup>
/* Every brief that was written, by kind and days, having one written, and what this reader was sent of them. */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DataTable from '../../../components/DataTable.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import SentToMe from '../../../components/strategy/office/SentToMe.vue';
import SeverityChip from '../../../components/strategy/SeverityChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiInput from '../../../components/UiInput.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WriteBrief from '../../../components/strategy/office/WriteBrief.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { briefAt, RHYTHMS } from '../../../lib/strategy/office.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.office.briefings.${key}`, values);
const { resource, rows: briefs, meta, filters, set, clear, isNarrowed } = useStrategyList((ask, params) => ask('/office/briefs', params), ['kind', 'from', 'to', 'answered']);

const every = (choices) => [{ value: '', label: word('every') }, ...choices];
const kinds = computed(() => every([...RHYTHMS, 'event'].map((value) => ({ value, label: t(`strategy.office.kinds.${value}`) }))));
const answers = computed(() => every([{ value: 'no', label: word('notAnswered') }]));
const columns = computed(() => ['what', 'severity', 'written', 'taken'].map((key) => ({ key, label: word(key), primary: key === 'what', prose: key === 'what' })));
const rows = computed(() => briefs.value.map((one) => ({
    id: one.id, severity: one.severity, what: sentenceOf(one.title, locale.value), written: formatDateTime(one.made_at, locale.value),
    about: sentenceOf(one.about, locale.value),
    edition: one.edition > 1 ? t('strategy.office.brief.edition', { n: formatNumber(one.edition, { locale: locale.value }) }) : null,
    taken: one.marks.acknowledged_at ? asWritten(one.marks.acknowledged_by ?? '') : word('nobody'),
})));
</script>

<template>
  <StrategyPage :title="t('strategy.office.pages.briefings')" :subtitle="word('subtitle')">
    <WriteBrief @written="resource.load()" />
    <CenterRegion framed :title="word('list')" :resource="resource" :rows="6">
      <FilterBar class="narrow" :hidden="[filters.from, filters.to].filter(Boolean).length">
        <UiField :label="word('kind')" for-id="briefs-kind"><UiSelect id="briefs-kind" :options="kinds" :model-value="filters.kind" @update:model-value="set({ kind: $event })" /></UiField>
        <UiField :label="word('answered')" for-id="briefs-answered"><UiSelect id="briefs-answered" :options="answers" :model-value="filters.answered" @update:model-value="set({ answered: $event })" /></UiField>
        <template #more>
          <UiField :label="word('from')" for-id="briefs-from"><UiInput id="briefs-from" type="date" :model-value="filters.from" @change="set({ from: $event.target.value })" /></UiField>
          <UiField :label="word('to')" for-id="briefs-to"><UiInput id="briefs-to" type="date" :model-value="filters.to" @change="set({ to: $event.target.value })" /></UiField>
        </template>
      </FilterBar>
      <NothingYet v-if="rows.length === 0" :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')">
        <UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ word('showAll') }}</UiButton>
      </NothingYet>
      <DataTable v-else :columns="columns" :rows="rows" :row-to="(row) => briefAt(row.id)">
        <template #cell-what="{ row }"><span class="what"><strong>{{ row.what }}</strong><span v-if="row.about">{{ row.about }}</span><span v-if="row.edition">{{ row.edition }}</span></span></template>
        <template #cell-severity="{ row }"><SeverityChip v-if="row.severity" :severity="row.severity" /></template>
      </DataTable>
      <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
    </CenterRegion>
    <SentToMe />
  </StrategyPage>
</template>

<style scoped>
.narrow { padding: var(--space-4) var(--space-4); }
.what { display: flex; flex-direction: column; gap: var(--space-1); }
.what span { font-size: var(--type-1); color: var(--text-muted); }
</style>
