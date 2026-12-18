<script setup>
/*
 * One chart for every answer the intelligence engine gives.
 *
 * The form follows the question, not the variety: a time series is a line, a comparison
 * between named things is horizontal bars sorted by size. There is no smoothing — a spline
 * between two weekly points draws a value that was never measured — and no second axis.
 *
 * Only the first metric is plotted. A chart with two units on one axis is a trick, so the
 * rest of the figures stay in the table beside it, which is where exact values belong.
 */
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import * as echarts from 'echarts/core';
import { BarChart, LineChart, PieChart } from 'echarts/charts';
import { GridComponent, TooltipComponent } from 'echarts/components';
import { CanvasRenderer } from 'echarts/renderers';
import { formatDecimal, formatPercent } from '../lib/money.js';
import { formatBucket, formatDate } from '../lib/format.js';
import { decimalsFor, metricKind, rowLabel } from '../lib/analysis.js';
import { figure, isolate } from './figureText.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';

echarts.use([BarChart, LineChart, PieChart, GridComponent, TooltipComponent, CanvasRenderer]);

const props = defineProps({
    /** 'bar' | 'line' | 'area' | 'donut' */
    kind: { type: String, default: 'bar' },
    rows: { type: Array, default: () => [] },
    /** The metric to plot. */
    metric: { type: String, required: true },
    definition: { type: Object, default: null },
    currency: { type: String, default: null },
    currencyDecimals: { type: Number, default: 2 },
    label: { type: String, default: '' },
    height: { type: Number, default: 260 },
    grain: { type: String, default: null },
    /** The answer's meta, read only for the words it carries for coded groupings. */
    meta: { type: Object, default: null },
});

const { locale, t } = useI18n();
const ui = useUiStore();

const host = ref(null);
const chart = shallowRef(null);
let resizeObserver = null;

/** A time bucket reads as a date at its own grain; a dimension row reads as its own label. */
const bucketLabel = (bucket) => formatBucket(bucket, props.grain, locale.value);

/*
 * Time always reads oldest to newest on a chart, whatever order the table is sorted in. A
 * line that runs backwards is read backwards: a rise looks like a fall.
 */
const ordered = computed(() => {
    const rows = [...props.rows];
    if (rows.length > 1 && rows[0]?.bucket) {
        rows.sort((a, b) => String(a.bucket).localeCompare(String(b.bucket)));
    }
    return rows;
});

const points = computed(() =>
    ordered.value.map((row, index) => {
        const metric = row?.metrics?.[props.metric] ?? null;
        return {
            key: index,
            label: row?.bucket ? bucketLabel(row.bucket) : rowLabel(row, { meta: props.meta, locale: locale.value }),
            full: row?.bucket ? formatDate(row.bucket, locale.value) : rowLabel(row, { meta: props.meta, locale: locale.value }),
            // An unavailable figure plots as a gap, never as a zero.
            value: metric?.state === 'ok' || metric?.state === 'estimated' ? Number(metric.value ?? 0) : null,
            raw: metric,
        };
    }),
);

const hasAnyValue = computed(() => points.value.some((point) => point.value !== null));

const kindOfMetric = computed(() => metricKind(props.definition));
const decimals = computed(() => decimalsFor(points.value[0]?.raw, props.definition, props.currencyDecimals));

/*
 * One figure for the tooltip and for the table below it, isolated so neither the per-cent
 * sign nor the currency code can cross to the other side of the digits in Arabic.
 */
function printed(point) {
    if (point.value === null) return '—';
    if (kindOfMetric.value === 'percent') {
        return isolate(formatPercent(point.raw?.value, { locale: locale.value }));
    }
    const amount = formatDecimal(point.raw?.value, { decimals: decimals.value, locale: locale.value });
    return figure(amount, kindOfMetric.value === 'money' ? props.currency : null);
}

function buildOption() {
    const dark = ui.resolvedTheme === 'dark';
    const axis = dark ? '#334155' : '#e2e8f0';
    const text = dark ? '#94a3b8' : '#64748b';
    const series = '#6366f1';
    const animate = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const tooltip = {
        backgroundColor: dark ? '#16203a' : '#ffffff',
        borderColor: axis,
        borderWidth: 1,
        padding: [8, 12],
        textStyle: { color: dark ? '#f1f5f9' : '#111827', fontSize: 13 },
    };

    if (props.kind === 'donut') {
        return {
            animation: animate,
            animationDuration: 320,
            tooltip: {
                ...tooltip,
                trigger: 'item',
                formatter: (params) => `<strong>${params.name}</strong><br>${printed(points.value[params.dataIndex])}`,
            },
            series: [
                {
                    type: 'pie',
                    radius: ['58%', '82%'],
                    itemStyle: { borderColor: dark ? '#0b1120' : '#ffffff', borderWidth: 2 },
                    label: { color: text, fontSize: 12 },
                    data: points.value.map((point) => ({ name: point.label, value: point.value ?? 0 })),
                },
            ],
        };
    }

    const isTimeSeries = props.kind === 'line' || props.kind === 'area';
    const categories = points.value.map((point) => point.label);

    const valueAxis = {
        type: 'value',
        splitLine: { lineStyle: { color: axis, type: 'dashed' } },
        axisLabel: {
            color: text,
            fontSize: 11,
            // On a narrow chart — a ranking inside a dashboard widget on a phone — the value
            // ticks run into each other and paint "50.0K100.0K150.0K". Dropping the ones that
            // collide is what the category axis already does.
            hideOverlap: true,
            // Canvas text: CSS cannot reach a tick, so the isolate characters go in the
            // string. Without them "−40%" is painted "40%−" in an Arabic layout.
            formatter: (value) =>
                isolate(
                    kindOfMetric.value === 'percent'
                        ? `${value}%`
                        : formatDecimal(String(value), { decimals: 0, locale: locale.value, compact: true }),
                ),
        },
    };

    const categoryAxis = {
        type: 'category',
        data: categories,
        boundaryGap: !isTimeSeries,
        axisLine: { lineStyle: { color: axis } },
        axisTick: { show: false },
        axisLabel: { color: text, fontSize: 11, hideOverlap: true },
    };

    return {
        animation: animate,
        animationDuration: 320,
        grid: { top: 16, right: 16, bottom: 20, left: 8, containLabel: true },
        tooltip: {
            ...tooltip,
            trigger: 'axis',
            axisPointer: { type: isTimeSeries ? 'line' : 'shadow', lineStyle: { type: 'dashed', color: series } },
            formatter: (params) => {
                const index = params[0]?.dataIndex ?? 0;
                const point = points.value[index];
                return `<strong>${point.full}</strong><br>${printed(point)}`;
            },
        },
        // A ranking reads top-to-bottom, so the categories go on the value-less axis.
        xAxis: isTimeSeries ? categoryAxis : valueAxis,
        yAxis: isTimeSeries ? valueAxis : { ...categoryAxis, inverse: true },
        series: [
            {
                name: props.label,
                type: isTimeSeries ? 'line' : 'bar',
                // No smoothing: a curve between two measured points draws values nobody recorded.
                smooth: false,
                symbol: 'circle',
                symbolSize: 5,
                showSymbol: points.value.length <= 40,
                connectNulls: false,
                barMaxWidth: 22,
                itemStyle: { color: series, borderRadius: isTimeSeries ? 0 : [0, 3, 3, 0] },
                lineStyle: { width: 2, color: series },
                areaStyle:
                    props.kind === 'area'
                        ? {
                              color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [
                                  { offset: 0, color: 'rgba(99,102,241,0.24)' },
                                  { offset: 1, color: 'rgba(99,102,241,0.02)' },
                              ]),
                          }
                        : undefined,
                data: points.value.map((point) => point.value),
            },
        ],
    };
}

function render() {
    if (!host.value || !hasAnyValue.value) return;
    if (!chart.value) chart.value = echarts.init(host.value, null, { renderer: 'canvas' });
    chart.value.setOption(buildOption(), true);
}

onMounted(() => {
    render();
    if (host.value) {
        resizeObserver = new ResizeObserver(() => chart.value?.resize());
        resizeObserver.observe(host.value);
    }
});

onBeforeUnmount(() => {
    resizeObserver?.disconnect();
    chart.value?.dispose();
    chart.value = null;
});

watch(() => [props.rows, props.kind, props.metric, locale.value, ui.resolvedTheme], render, { deep: true });
</script>

<template>
    <div class="chart">
        <p v-if="!hasAnyValue" class="chart__empty">{{ t('table.noResults') }}</p>

        <div
            v-else
            ref="host"
            class="chart__canvas"
            :style="{ height: `${height}px` }"
            role="img"
            :aria-label="label"
        />

        <!-- The same figures as a table, so a screen reader and a printed export both get
             the values rather than a picture of them. -->
        <table v-if="hasAnyValue" class="sr-only">
            <caption>{{ label }}</caption>
            <thead>
                <tr><th scope="col">{{ t('explorer.rowLabel') }}</th><th scope="col">{{ label }}</th></tr>
            </thead>
            <tbody>
                <tr v-for="point in points" :key="point.key">
                    <th scope="row">{{ point.full }}</th>
                    <td>{{ printed(point) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

<style scoped>
.chart {
    width: 100%;
}
.chart__canvas {
    width: 100%;
}
.chart__empty {
    margin: 0;
    padding: 28px 0;
    text-align: center;
    color: var(--text-muted);
    font-size: 14px;
}
</style>
