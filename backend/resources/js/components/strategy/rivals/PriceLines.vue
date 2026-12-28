<script setup>
/*
 * Prices over time, the last reading of each month. A month in which nobody looked is a gap in the line:
 * nothing is drawn that was not read. Under it stands every reading in a table, on the page that uses this.
 */
import { computed } from 'vue';
import AnalysisChart from '../../AnalysisChart.vue';
import ChartFigure from '../ChartFigure.vue';
import TrendChart from '../../TrendChart.vue';
import { byMonth } from '../../../lib/strategy/rivals.js';
import { decimalsOf } from '../../../lib/money.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    title: { type: String, required: true },
    /** `[{ key, name, points: [{ day, money }] }]`, days ascending, all in `currency`. */
    lines: { type: Array, required: true },
    currency: { type: String, required: true },
    says: { type: [Object, String], default: null },
    /** Sentences on how the values were made comparable. */
    method: { type: Array, default: () => [] },
});
const { t } = useI18n();
const word = (key) => t(`strategy.rivals.chart.${key}`);
const drawn = computed(() => byMonth(props.lines.filter(({ points }) => points.some(({ money }) => money))));
/** One month is a reading and no line. */
const isLine = computed(() => (drawn.value[0]?.points.length ?? 0) > 1);
const days = computed(() => {
    const all = props.lines.flatMap(({ points }) => points.filter(({ money }) => money).map(({ day }) => day)).sort();

    return all.length > 0 ? { start: all[0], end: all.at(-1) } : null;
});
const decimals = computed(() => Math.max(2, ...drawn.value.flatMap(({ points }) => points.filter(({ value }) => value !== null).map(({ value }) => decimalsOf(value)))));
const label = computed(() => word('label'));
const rows = computed(() => drawn.value.flatMap(({ key, name, points }) => points.map(({ bucket, value }) => ({
    bucket, keys: { rival: key }, labels: { rival: name }, metrics: { price: value === null ? null : { state: 'ok', value, currency: props.currency, decimals: decimals.value } },
}))));
</script>

<template>
  <ChartFigure v-if="isLine" :title="title" :says="says" :days="days" :unit="currency" :method="[word('byMonth'), ...method]">
    <TrendChart v-if="drawn.length === 1" :points="drawn[0].points" :currency="currency" :decimals="decimals" :label="label" grain="month" />
    <AnalysisChart v-else kind="line" :rows="rows" metric="price" :definition="{ value_type: 'money', aggregation: 'average' }" dimension="rival" :currency="currency" :currency-decimals="decimals" :label="label" grain="month" />
  </ChartFigure>
  <p v-else class="none">{{ word('tooShort') }}</p>
</template>

<style scoped>
.none { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
