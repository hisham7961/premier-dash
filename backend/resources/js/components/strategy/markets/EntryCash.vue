<script setup>
/*
 * How deep a paper goes before it carries itself: the lowest its cash falls to, large, and under it its cash month by month, as planned
 * and between its worse and its better case. All of it is a plan, so the line is an estimate and the ground between the cases is a range.
 */
import { computed } from 'vue';
import Course from '../../charts/Course.vue';
import ExplainNotes from '../../ExplainNotes.vue';
import FigureText from '../../ui/FigureText.vue';
import { formatBucket } from '../../../lib/format.js';
import { decimalsOf } from '../../../lib/money.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** What the engine made of the paper: `{ currency, cases }`. */
    figures: { type: Object, required: true },
    /** What leads in place of the lowest cash, where the page asks for something else of the same plan: a sum with its basis. */
    takes: { type: Object, default: null },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.entry.${key}`, values);
const line = (key) => t(`strategy.parts.project.figures.${key}`);
const base = computed(() => props.figures.cases.base);
/** Month nought is the start itself and has no month of its own; what is spent then is in the first month's sum. */
const monthsOf = (key) => props.figures.cases[key]?.months?.filter(({ month }) => month !== null) ?? null;
const months = computed(() => monthsOf('base') ?? []);
const steps = computed(() => months.value.map(({ month }) => ({ key: month, name: formatBucket(month, 'month', locale.value, { long: true }), short: formatBucket(month, 'month', locale.value) })));
const lines = computed(() => [{ key: 'plan', name: word('cashTitle'), values: months.value.map((one) => one.cash_so_far), unsure: months.value.map((one, at) => at) }]);
/** Between the worse and the better case, where both were worked out for the same months. */
const band = computed(() => {
    const [worst, best] = [monthsOf('worst'), monthsOf('best')];
    if (!worst || !best || worst.length !== months.value.length || best.length !== months.value.length) return null;

    return worst.map((one, at) => ({ low: one.cash_so_far, high: best[at].cash_so_far }));
});
const depth = computed(() => base.value.figures.lowest_cash);
const facts = computed(() => [['net_cash', 'money'], ['payback_months', 'decimal']].filter(([key]) => base.value.figures[key]).map(([key, kind]) => ({ key, kind, label: line(key), metric: base.value.figures[key] })));
</script>

<template>
  <div class="cash">
    <p class="cash__figure"><FigureText :metric="takes ?? depth" tone="neutral" /></p>
    <p v-if="takes" class="cash__note"><slot name="takes" /></p>
    <p v-else class="cash__note"><span>{{ line('lowest_cashNote') }}</span><bdi v-if="depth?.meta?.month">{{ formatBucket(depth.meta.month, 'month', locale, { long: true }) }}</bdi></p>
    <dl class="cash__facts"><div v-for="fact in facts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><FigureText :metric="fact.metric" :kind="fact.kind" tone="neutral" /></dd></div></dl>
    <Course v-if="steps.length > 1" class="cash__course" :steps="steps" :lines="lines" :band="band" :band-name="band ? word('cashBand') : null" :currency="figures.currency" :decimals="decimalsOf(depth?.value)" :height="250" :label="word('cashTitle')" :unsure-name="t('outlook.estimate')" />
    <ExplainNotes :title="t('strategy.parts.chart.method')" :notes="[word('cashHow'), word(band ? 'cashEstimateBand' : 'cashEstimate')]" />
  </div>
</template>

<style scoped>
.cash { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.cash p { margin: 0; line-height: var(--leading-body); }
.cash .cash__figure { font-size: var(--type-7); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.cash .cash__note { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); font-size: var(--type-2); color: var(--text-2); }
.cash__facts { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin: var(--space-1) 0 0; }
.cash__facts dt { font-size: var(--type-1); color: var(--text-3); }
.cash__facts dd { margin: 0; font-size: var(--type-3); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.cash__course { margin-block-start: var(--space-3); }
@media (max-width: 640px) { .cash .cash__figure { font-size: var(--type-5); } }
</style>
