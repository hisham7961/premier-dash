<script setup>
/*
 * Up to three lines of one unit over days, weeks or months, with what was expected behind them and a mark on each step
 * something happened in, drawn by `charts/Course.vue`.
 *
 * Straight from point to point, and broken where a value is not known: a line drawn across a gap says that somebody
 * measured it. Lines differ by dash and mark besides their colour. An estimated point is hollow. The block around it has
 * the names of the lines and every figure as a table.
 */
import { computed } from 'vue';
import Course from '../charts/Course.vue';
import { formatBucket } from '../../lib/format.js';
import { isEstimate } from '../../lib/metric.js';
import { placeOf, valueIn, written } from '../../lib/enterprise/figures.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** The first day of each step, and what a step is: `day`, `week`, `month`, `quarter`, `year`. */
    steps: { type: Array, required: true },
    every: { type: String, required: true },
    /** `[{ key, name, values: [metric] }]` */
    lines: { type: Array, required: true },
    /** `[{ at, number }]`: the place of its step, and the number it has in the list beneath. */
    marks: { type: Array, default: () => [] },
    /** `[{ low, high }]` for every step, either of them null where nothing was expected. */
    band: { type: Array, default: null },
    label: { type: String, required: true },
    height: { type: Number, default: 260 },
});
const { t, tn, locale } = useI18n();
const reader = computed(() => ({ t, tn, locale: locale.value }));
/** Any figure of them says the unit of the band. */
const unit = computed(() => props.lines.flatMap(({ values }) => values).find((value) => placeOf(value) !== null) ?? null);
const steps = computed(() => props.steps.map((step) => ({ key: step, short: formatBucket(step, props.every, locale.value), name: formatBucket(step, props.every, locale.value, { long: true }) })));
const lines = computed(() => props.lines.map(({ key, name, values }) => ({ key, name, metrics: values, values: values.map(placeOf), unsure: values.flatMap((value, at) => (isEstimate(value) ? [at] : [])) })));
const expected = (at) => { const { low, high } = props.band[at]; return t('metric.rangeSpan', { low: valueIn(low, unit.value, reader.value), high: valueIn(high, unit.value, reader.value) }); };
</script>

<template>
  <Course
    :steps="steps" :lines="lines" :marks="marks" :band="unit ? band : null" :band-name="t('enterprise.ground.expected')" :label="label" :height="height" shape="straight" bare
    :tell="(line, at) => written(line.metrics[at], reader)" :tell-band="expected"
  />
</template>
