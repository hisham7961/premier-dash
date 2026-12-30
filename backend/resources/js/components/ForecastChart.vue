<script setup>
/*
 * What was measured and what is expected after it, told apart at a glance and drawn by `charts/Course.vue`: the record is
 * a line, the forecast hatched pills from the lowest to the highest it may be, behind a line that says where today is.
 *
 * Where the engine withheld the lowest and the highest none are drawn: a pill without a height would read as certainty.
 */
import { computed } from 'vue';
import Course from './charts/Course.vue';
import { formatBucket, formatDate } from '../lib/format.js';
import { formatDecimal } from '../lib/money.js';
import { figure } from './figureText.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /**
     * `[{ bucket, value, state? }]`: what was measured, or what is an estimate where `state` says so. A
     * `value` of null is a period with nothing recorded.
     */
    history: { type: Array, default: () => [] },
    /** `[{ bucket, value, lower, upper }]`: what is projected. */
    points: { type: Array, default: () => [] },
    label: { type: String, default: '' },
    currency: { type: String, default: null },
    currencyDecimals: { type: Number, default: 2 },
    grain: { type: String, default: 'month' },
    height: { type: Number, default: 300 },
    /** The end of the forecast is written at its last period; a page that leads with that figure leaves it out. */
    saysEnd: { type: Boolean, default: true },
    /** Buckets the detector marked, drawn as a ring on the measured line. */
    anomalies: { type: Array, default: () => [] },
});

const { t, locale } = useI18n();
const isEstimate = (point) => point?.state === 'estimated';
const basisOf = (point) => t(isEstimate(point) ? 'outlook.estimate' : 'outlook.measured');
const step = ({ bucket }) => ({ key: bucket, name: formatDate(bucket, locale.value), short: formatBucket(bucket, props.grain, locale.value) });

const steps = computed(() => props.history.map(step));
const lines = computed(() => [{ key: 'measured', name: t('outlook.measured'), values: props.history.map(({ value }) => value ?? null), unsure: props.history.flatMap((point, index) => (isEstimate(point) ? [index] : [])) }]);
const ahead = computed(() => props.points.map((point) => ({ ...step(point), low: point.lower ?? null, middle: point.value, high: point.upper ?? null })));
const flags = computed(() => { const marked = new Set(props.anomalies.map(({ bucket }) => bucket)); return props.history.flatMap(({ bucket }, index) => (marked.has(bucket) ? [index] : [])); });

function printed(value) {
    if (value === null || value === undefined || Number.isNaN(Number(value))) return '—';

    return figure(formatDecimal(String(value), { decimals: props.currencyDecimals, locale: locale.value }), props.currency);
}
const table = computed(() => ({
    head: [t('explorer.rowLabel'), props.label, t('outlook.basis')],
    rows: [
        ...props.history.map((point) => ({ key: `h-${point.bucket}`, cells: [formatDate(point.bucket, locale.value), printed(point.value), basisOf(point)] })),
        ...props.points.map((point) => ({ key: `p-${point.bucket}`, cells: [formatDate(point.bucket, locale.value), printed(point.value), t('outlook.projected')] })),
    ],
}));
</script>

<template>
  <Course
    :steps="steps" :lines="lines" :ahead="ahead" :flags="flags" :flag-name="t('outlook.flagged')" :past-name="t('outlook.measured')" :unsure-name="t('outlook.estimate')" :ahead-name="t('outlook.projected')" :range-name="t('outlook.range')"
    :currency="currency" :decimals="currencyDecimals" :height="height" :label="label" :table="table" :words="t('table.noResults')" :says-end="saysEnd"
  />
</template>
