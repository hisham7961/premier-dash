<script setup>
/*
 * What is expected next, and how far the forecasts may be trusted. One figure leads with what it is expected to be, over what was said for the periods
 * before and what came in; beside it each figure says how often it came in as said, and choosing one there brings it into the lead. All that was
 * said stands under them, the months ahead first and those that are over at a press.
 */
import { computed, ref } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DataTable from '../../../components/DataTable.vue';
import ForecastLead from '../../../components/strategy/guard/ForecastLead.vue';
import ForecastTrust from '../../../components/strategy/guard/ForecastTrust.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import ExplainNotes from '../../../components/ExplainNotes.vue';
import FigureValue from '../../../components/FigureValue.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import { formatDate } from '../../../lib/format.js';
import { saidIn } from '../../../lib/bilingual.js';
import { nameOf, percentOf, spanOf } from '../../../lib/strategy/guard.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.forecasts.${key}`, values);
const asked = useStrategyResource((ask) => ask('/guard/forecasts'));
const all = computed(() => asked.data.value?.data ?? null);
const columnsOf = (...keys) => keys.map((key) => ({ key, label: word(key), primary: key === 'figure', numeric: ['expected', 'range', 'actual', 'offBy'].includes(key), sentence: ['range'].includes(key), figure: key === 'actual' }));

/** The figure in the lead: the one somebody chose, else the first that something is expected for. */
const chosen = ref(null);
const figures = computed(() => [...new Map((all.value?.forecasts ?? []).map((one) => [one.metric, one])).values()].map((one) => ({
    key: one.metric, name: nameOf(one, locale.value), said: all.value.forecasts.filter(({ metric }) => metric === one.metric), good: (all.value.figures ?? []).find(({ metric }) => metric === one.metric) ?? null,
})));
const lead = computed(() => figures.value.find(({ key }) => key === chosen.value) ?? figures.value.find(({ key }) => key === 'revenue') ?? figures.value[0] ?? null);
const which = ref('ahead');
const told = computed(() => (all.value?.forecasts ?? []).map((one) => ({
    id: one.id, one, figure: nameOf(one, locale.value), method: saidIn(one.method_label, locale.value), days: spanOf(one.days, locale.value), waits: one.waits_for ? sentenceOf(one.waits_for, locale.value) : null, isOver: one.state !== 'waiting', madeOn: formatDate(one.made_on, locale.value),
    basis: tn('strategy.guard.forecasts.basisOf', one.months_known), offBy: one.off_percent === null ? t('strategy.parts.notKnown') : percentOf(one.off_percent, locale.value),
    state: one.was_within === null ? sentenceOf(one.state_said, locale.value) : word(one.was_within ? 'inside' : 'outside'), tone: { true: 'positive', false: 'warning', null: 'neutral' }[one.was_within],
})));
/** What was said last comes first, and what was said before that is behind "show all". */
const ahead = computed(() => told.value.filter(({ isOver }) => !isOver).reverse().sort((a, b) => b.one.made_on.localeCompare(a.one.made_on)));
const saidLast = computed(() => ahead.value.filter(({ madeOn }) => madeOn === ahead.value[0].madeOn).length);
const over = computed(() => told.value.filter(({ isOver }) => isOver));
const parts = computed(() => [
    { key: 'ahead', rows: ahead.value, empty: word('aheadNone'), most: Math.max(3, saidLast.value), columns: columnsOf('figure', 'days', 'expected', 'range', 'madeOn') },
    { key: 'over', rows: over.value, empty: word('overNone'), most: 12, columns: columnsOf('figure', 'days', 'expected', 'actual', 'offBy', 'state') },
]);
const part = computed(() => parts.value.find(({ key }) => key === which.value));
</script>

<template>
  <StrategyPage :title="t('strategy.guard.pages.forecasts')" :subtitle="word('subtitle')">
    <ResourceState :resource="asked" :rows="6">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed ?? {}" form="step" :wide="8" :rows="[420, 0]" @retry="again" /></template>
      <NothingYet v-if="lead === null" :text="word('none')" />
      <template v-else>
      <Gripping form="step" :wide="8" :rows="[380, 0]">
        <template #lead="{ grips }"><ForecastLead :figure="lead" :grips="grips" /></template>
        <template #beside="{ grips }"><ForecastTrust v-model="chosen" :figures="figures" :at="lead.key" :grips="grips" /></template>
      </Gripping>
      <CenterRegion framed :title="word('all')" :resource="null">
      <template #actions><SegmentedTabs v-model="which" :options="parts.map(({ key }) => ({ value: key, label: word(key) }))" :aria-label="word('all')" /></template>
      <DataTable :key="part.key" :columns="part.columns" :rows="part.rows" :state="part.rows.length === 0 ? 'empty' : 'ready'" :empty-text="part.empty" :most="part.most">
        <template #cell-figure="{ row }"><span class="days">{{ row.figure }}<span class="quiet">{{ row.method }}</span></span></template>
        <template #cell-days="{ row }"><span class="days">{{ row.days }}<span v-if="row.waits" class="quiet">{{ row.waits }}</span></span></template>
        <template #cell-expected="{ row }"><FigureValue :metric="row.one.expected" :kind="row.one.kind" /></template>
        <template #cell-range="{ row }">
          <span v-if="row.one.low && row.one.high" class="range"><FigureValue :metric="row.one.low" :kind="row.one.kind" /><span aria-hidden="true">–</span><FigureValue :metric="row.one.high" :kind="row.one.kind" /></span>
          <span v-else class="quiet">{{ word('noRange') }}</span>
        </template>
        <template #cell-madeOn="{ row }"><span class="days">{{ row.madeOn }}<span class="quiet">{{ word('basis') }} {{ row.basis }}</span></span></template>
        <template #cell-actual="{ row }"><FigureValue :metric="row.one.actual" :kind="row.one.kind" /></template>
        <template #cell-state="{ row }"><StatusChip :tone="row.tone" :label="row.state" /></template>
      </DataTable>
      </CenterRegion>
      <ExplainNotes v-if="over.length > 0" :notes="['kept', 'range', 'basis'].map((key) => word(`method.${key}`))" />
      </template>
    </ResourceState>
  </StrategyPage>
</template>

<style scoped>
.range { display: inline-flex; flex-wrap: wrap; justify-content: flex-end; gap: 0 var(--space-2); }
.days { display: flex; flex-direction: column; align-items: flex-start; gap: var(--space-1); }
.quiet { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
