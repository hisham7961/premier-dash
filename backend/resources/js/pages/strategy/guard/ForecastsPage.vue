<script setup>
/* What is expected for the months ahead as it was first said, what came in where they are over, and how good the forecasts were. */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DataTable from '../../../components/DataTable.vue';
import ExplainNotes from '../../../components/ExplainNotes.vue';
import FigureValue from '../../../components/FigureValue.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { saidIn } from '../../../lib/bilingual.js';
import { nameOf, percentOf, spanOf } from '../../../lib/strategy/guard.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.forecasts.${key}`, values);
const asked = useStrategyResource((ask) => ask('/guard/forecasts'));
const all = computed(() => asked.data.value?.data ?? null);
const count = (value) => formatNumber(value, { locale: locale.value });
const columnsOf = (...keys) => keys.map((key) => ({ key, label: word(key), primary: key === 'figure', numeric: ['checked', 'within', 'off', 'expected', 'range', 'actual', 'offBy'].includes(key), sentence: ['off', 'range'].includes(key) }));

const names = computed(() => Object.fromEntries((all.value?.forecasts ?? []).map((one) => [one.metric, nameOf(one, locale.value)])));
const good = computed(() => (all.value?.figures ?? []).map((one) => ({
    id: one.metric, figure: names.value[one.metric], checked: count(one.checked), within: one.checked > 0 ? count(one.within) : '—',
    off: one.off_on_average === null ? word('tooFew') : percentOf(one.off_on_average, locale.value),
})));
const told = computed(() => (all.value?.forecasts ?? []).map((one) => ({
    id: one.id, one, figure: nameOf(one, locale.value), method: saidIn(one.method_label, locale.value), days: spanOf(one.days, locale.value), waits: one.waits_for ? sentenceOf(one.waits_for, locale.value) : null, isOver: one.state !== 'waiting', madeOn: formatDate(one.made_on, locale.value),
    basis: tn('strategy.guard.forecasts.basisOf', one.months_known), offBy: one.off_percent === null ? t('strategy.parts.notKnown') : percentOf(one.off_percent, locale.value),
    state: one.was_within === null ? sentenceOf(one.state_said, locale.value) : word(one.was_within ? 'inside' : 'outside'), tone: { true: 'positive', false: 'warning', null: 'neutral' }[one.was_within],
})));
/** What was said last comes first, and what was said before that is behind "show all". */
const ahead = computed(() => told.value.filter(({ isOver }) => !isOver).reverse().sort((a, b) => b.one.made_on.localeCompare(a.one.made_on)));
const saidLast = computed(() => ahead.value.filter(({ madeOn }) => madeOn === ahead.value[0].madeOn).length);
const over = computed(() => told.value.filter(({ isOver }) => isOver));
/** Before the answer is there, and where nothing was ever forecast, one region says so for both. */
const parts = computed(() => [
    { key: 'ahead', rows: ahead.value, empty: word('aheadNone'), most: Math.max(3, saidLast.value), columns: columnsOf('figure', 'days', 'expected', 'range', 'madeOn') },
    { key: 'over', rows: over.value, empty: word('overNone'), most: 12, columns: columnsOf('figure', 'days', 'expected', 'actual', 'offBy', 'state') },
].slice(0, told.value.length > 0 ? 2 : 1));
</script>

<template>
  <StrategyPage :title="t('strategy.guard.pages.forecasts')" :subtitle="word('subtitle')">
    <CenterRegion v-for="part in parts" :key="part.key" framed :title="word(part.key)" :resource="part.key === 'ahead' ? asked : null" :is-empty="() => all?.forecasts.length === 0" :empty="word('none')" :rows="6">
      <DataTable :columns="part.columns" :rows="part.rows" :state="part.rows.length === 0 ? 'empty' : 'ready'" :empty-text="part.empty" :most="part.most">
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
    <CenterRegion v-if="good.length > 0" framed :title="word('reliability')" :subtitle="word('reliabilityNote')"><DataTable :columns="columnsOf('figure', 'checked', 'within', 'off')" :rows="good" /></CenterRegion>
    <ExplainNotes v-if="good.length > 0" :notes="['kept', 'range', 'basis'].map((key) => word(`method.${key}`))" />
  </StrategyPage>
</template>

<style scoped>
.range { display: inline-flex; flex-wrap: wrap; justify-content: flex-end; gap: 0 var(--space-2); }
.days { display: flex; flex-direction: column; align-items: flex-start; gap: var(--space-1); }
.quiet { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
