<script setup>
/*
 * Every brief that was written: how many, by the rhythm it was written in, and which of them nobody took on. Under it what
 * this reader was sent of them.
 */
import { computed } from 'vue';
import CenterRegister from '../../../components/strategy/CenterRegister.vue';
import DataTable from '../../../components/DataTable.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import SentToMe from '../../../components/strategy/office/SentToMe.vue';
import SeverityChip from '../../../components/strategy/SeverityChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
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
import { useTellApart } from '../../../composables/useTellApart.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.office.briefings.${key}`, values);
const list = useStrategyList((ask, params) => ask('/office/briefs', params), ['kind', 'from', 'to', 'answered']);
const { resource, rows: briefs, filters, set, clear, isNarrowed } = list;

/** Those nobody took on, under the same narrowing. Pressed, the list holds them and no others. */
const { data: left, load: countAgain } = useStrategyResource((ask) => ask('/office/briefs', { kind: filters.value.kind || undefined, from: filters.value.from || undefined, to: filters.value.to || undefined, answered: 'no', per_page: 1 }), { also: () => [filters.value.kind, filters.value.from, filters.value.to].join() });
const waiting = computed(() => (filters.value.answered === 'no' ? null : { label: word('notAnswered'), held: left.value?.meta?.total ?? null, lens: 'waiting' }));
const narrow = (lens) => set(lens === 'waiting' ? { answered: 'no' } : { kind: lens === 'all' ? '' : lens });

const every = (choices) => [{ value: '', label: word('every') }, ...choices];
const lenses = computed(() => [{ key: 'all', label: word('every') }, ...[...RHYTHMS, 'event'].map((key) => ({ key, label: t(`strategy.office.kinds.${key}`) }))]);
const answers = computed(() => every([{ value: 'no', label: word('notAnswered') }]));
const columns = computed(() => ['what', 'severity', 'written', 'taken'].map((key) => ({ key, label: word(key), primary: key === 'what', prose: key === 'what' })));
const rows = computed(() => briefs.value.map((one) => ({
    id: one.id, severity: one.severity, what: sentenceOf(one.about ?? one.title, locale.value), written: formatDateTime(one.made_at, locale.value),
    about: one.about ? sentenceOf(one.title, locale.value) : null,
    edition: one.edition > 1 ? t('strategy.office.brief.edition', { n: formatNumber(one.edition, { locale: locale.value }) }) : null,
    taken: one.marks.acknowledged_at ? asWritten(one.marks.acknowledged_by ?? '') : word('nobody'),

})));
const grid = useTellApart(columns, rows, { keep: ['what', 'severity'] });
</script>

<template>
  <StrategyPage :title="t('strategy.office.pages.briefings')" :subtitle="word('subtitle')">
    <template #actions><WriteBrief :leads="list.isFirst.value" @written="resource.load(); countAgain()" /></template>
    <CenterRegister :label="word('list')" :list="list" :notes="grid.notes" :lenses="lenses" :exception="waiting" :on="filters.kind || 'all'" @lens="narrow">
      <template #bar>
        <FilterBar :hidden="[filters.from, filters.to].filter(Boolean).length">
          <UiField :label="word('answered')" for-id="briefs-answered"><UiSelect id="briefs-answered" :options="answers" :model-value="filters.answered" @update:model-value="set({ answered: $event })" /></UiField>
          <template #more>
            <UiField :label="word('from')" for-id="briefs-from"><UiInput id="briefs-from" type="date" :model-value="filters.from" @change="set({ from: $event.target.value })" /></UiField>
            <UiField :label="word('to')" for-id="briefs-to"><UiInput id="briefs-to" type="date" :model-value="filters.to" @change="set({ to: $event.target.value })" /></UiField>
          </template>
        </FilterBar>
      </template>
      <NothingYet v-if="rows.length === 0"  shape="paper" :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')" :means="isNarrowed ? null : word('noneMeans')">
        <UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ word('showAll') }}</UiButton>
      </NothingYet>
      <DataTable v-else :columns="grid.columns" :rows="rows" :row-to="(row) => briefAt(row.id)">
        <template #cell-what="{ row }"><span class="what"><strong>{{ row.what }}</strong><span v-if="row.about">{{ row.about }}</span><span v-if="row.edition">{{ row.edition }}</span></span></template>
        <template #cell-severity="{ row }"><SeverityChip v-if="row.severity" :severity="row.severity" /></template>
        <template #cell-taken="{ row }"><bdi :class="{ 'sr-only': grid.isQuiet(row, 'taken') }">{{ row.taken }}</bdi></template>
      </DataTable>
    </CenterRegister>
    <SentToMe :if-any="list.isFirst.value" />
  </StrategyPage>
</template>

<style scoped>
.what { display: flex; flex-direction: column; gap: var(--space-1); }
.what strong { font-weight: 500; }
.what span { font-size: var(--type-1); color: var(--text-3); }
</style>
