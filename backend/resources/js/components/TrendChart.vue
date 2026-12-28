<script setup>
/*
 * One figure over time, as its pages have always asked for it, drawn by `charts/Course.vue`: a stepped line with its
 * ground, a gap where nothing was measured, and a dashed end where the last period is not over.
 *
 * Values are the decimal strings of the server and become numbers only where a place in the picture is worked out.
 */
import { computed } from 'vue';
import Course from './charts/Course.vue';
import { formatDecimal } from '../lib/money.js';
import { formatBucket, formatDate } from '../lib/format.js';
import { figure } from './figureText.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    points: { type: Array, default: () => [] }, // [{ bucket, value, count }]
    currency: { type: String, default: null },
    decimals: { type: Number, default: 2 },
    height: { type: Number, default: 240 },
    label: { type: String, default: '' },
    /** The bucket the points were aggregated to: hour | day | week | month | quarter | year. */
    grain: { type: String, default: null },
    /** Index of the first bucket the period does not cover in full: today's month, this week. Null when all are whole. */
    partialFrom: { type: Number, default: null },
});

const { t, locale } = useI18n();

/** A bucket coarser than a week is no date. Naming it as one says that a whole month landed on its first day. */
const COARSE = new Set(['month', 'quarter', 'year']);
const steps = computed(() => props.points.map(({ bucket }) => ({
    key: bucket,
    short: formatBucket(bucket, props.grain ?? 'day', locale.value),
    name: COARSE.has(props.grain) ? formatBucket(bucket, props.grain, locale.value, { long: true }) : formatDate(bucket, locale.value),
})));
const lines = computed(() => [{ key: 'value', name: props.label, values: props.points.map(({ value }) => (Number.isFinite(Number(value)) ? value : null)) }]);

/** One figure, for the finger and for the table. A period nobody measured is neither nought nor the word null. */
function cell(value) {
    if (value === null || value === undefined || value === '' || !Number.isFinite(Number(value))) {
        return t('metric.unavailable');
    }

    return figure(
        formatDecimal(value, { decimals: props.decimals, locale: locale.value }),
        props.currency,
    );
}
const table = computed(() => ({ head: [t('chart.table.period'), t('chart.table.value')], rows: props.points.map((point, index) => ({ key: point.bucket, cells: [steps.value[index].name, cell(point.value)] })) }));
</script>

<template>
  <Course :steps="steps" :lines="lines" area :part-from="Number.isInteger(partialFrom) ? partialFrom : null" :currency="currency" :decimals="decimals" :height="height" :label="label" :tell="(line, index) => cell(points[index]?.value)" :table="table" />
</template>
