<script setup>
/*
 * The line area chart: gradient fill, dashed crosshair, floating tooltip.
 *
 * Straight segments, never a spline. A smoothed curve between monthly points draws values
 * that were never measured — it dipped below zero between a strong December and a weak
 * January — and a chart in a finance tool may not invent a figure to look graceful.
 *
 * ECharts is imported module-by-module rather than whole, so the bundle carries the line
 * chart and nothing else. Values are passed through as the API's decimal strings and only
 * converted to Number at the plotting boundary — a pixel position does not need three
 * decimals of fils, but the tooltip reads the original string so the figure a reader sees
 * is the figure the server computed.
 */
import { ref, onMounted, onBeforeUnmount, watch, computed, shallowRef } from 'vue';
import * as echarts from 'echarts/core';
import { LineChart } from 'echarts/charts';
import { GridComponent, TooltipComponent } from 'echarts/components';
import { CanvasRenderer } from 'echarts/renderers';
import { formatDecimal } from '../lib/money.js';
import { formatDate } from '../lib/format.js';
import { figure, isolate } from './figureText.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';
import { chartMotion } from '../lib/motion.js';

echarts.use([LineChart, GridComponent, TooltipComponent, CanvasRenderer]);

const props = defineProps({
    points: { type: Array, default: () => [] }, // [{ bucket, value, count }]
    currency: { type: String, default: null },
    decimals: { type: Number, default: 2 },
    height: { type: Number, default: 240 },
    label: { type: String, default: '' },
    /*
     * Index of the first bucket the period does not cover in full — today's month, this
     * week. Its segment is drawn dashed and hollow so a half-month is not read as a
     * collapse in trade. Null when every bucket is complete.
     */
    partialFrom: { type: Number, default: null },
});

const { locale } = useI18n();
const ui = useUiStore();

/*
 * The first paint reveals; every later one lands at once. A chart that re-animates whenever a
 * filter moves draws a run of intermediate figures the business never had, and teaches the
 * reader to wait for the picture to stop rather than to read it. See `lib/motion.js`.
 */
let painted = false;

const host = ref(null);
const chart = shallowRef(null);
let resizeObserver = null;

/*
 * Axis labels drop the year: a 30-day range is all one year and the full date pushes the
 * labels into each other. The tooltip still shows the full date.
 */
const axisLabels = computed(() =>
    props.points.map((p) =>
        new Intl.DateTimeFormat(locale.value, {
            timeZone: window.__PREMIER__?.timezone ?? 'Asia/Kuwait',
            day: 'numeric',
            month: 'short',
        }).format(new Date(p.bucket)),
    ),
);

const labels = computed(() => props.points.map((p) => formatDate(p.bucket, locale.value)));

/*
 * One series when the whole period is settled; two when its last bucket is not, so the
 * incomplete tail can be told apart at a glance. The dashed series starts one point early
 * so the two meet rather than leaving a gap.
 */
function series() {
    /*
     * A point with no figure is a GAP, never a nought. A bucket the server could not value —
     * an observation holding a contract in a currency with no rate, a period nobody measured
     * — plotted at zero draws a collapse to nothing that did not happen, which is the one
     * reading of a line chart that cannot be argued with. ECharts leaves a break instead,
     * because `connectNulls` stays off below.
     */
    const values = props.points.map((p) => {
        const amount = Number(p.value);
        return p.value === null || p.value === undefined || p.value === '' || Number.isNaN(amount)
            ? null
            : amount;
    });
    const cut = Number.isInteger(props.partialFrom) && props.partialFrom > 0 && props.partialFrom < values.length
        ? props.partialFrom
        : null;

    const base = {
        name: props.label,
        type: 'line',
        smooth: false,
        symbol: 'circle',
        symbolSize: 6,
        showSymbol: false,
        // A gap stays a gap: joining across it would redraw the missing figure as a straight line.
        connectNulls: false,
        itemStyle: { color: '#6366f1' },
        areaStyle: {
            color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [
                { offset: 0, color: 'rgba(99,102,241,0.28)' },
                { offset: 1, color: 'rgba(99,102,241,0.02)' },
            ]),
        },
    };

    if (cut === null) {
        return [{ ...base, lineStyle: { width: 2.5, color: '#6366f1' }, data: values }];
    }

    return [
        {
            ...base,
            lineStyle: { width: 2.5, color: '#6366f1' },
            data: values.map((v, i) => (i < cut ? v : null)),
        },
        {
            ...base,
            name: `${props.label} (${cut})`,
            lineStyle: { width: 2.5, color: '#6366f1', type: 'dashed' },
            areaStyle: {
                color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [
                    { offset: 0, color: 'rgba(99,102,241,0.12)' },
                    { offset: 1, color: 'rgba(99,102,241,0.01)' },
                ]),
            },
            data: values.map((v, i) => (i >= cut - 1 ? v : null)),
        },
    ];
}

function buildOption() {
    const dark = ui.resolvedTheme === 'dark';
    const axis = dark ? '#334155' : '#e2e8f0';
    const text = dark ? '#94a3b8' : '#64748b';

    return {
        ...chartMotion(!painted),
        grid: { top: 16, right: 12, bottom: 24, left: 8, containLabel: true },
        tooltip: {
            trigger: 'axis',
            backgroundColor: dark ? '#16203a' : '#ffffff',
            borderColor: axis,
            borderWidth: 1,
            padding: [8, 12],
            textStyle: { color: dark ? '#f1f5f9' : '#111827', fontSize: 13 },
            axisPointer: { type: 'line', lineStyle: { type: 'dashed', color: '#6366f1' } },
            formatter: (params) => {
                const index = (params.find((p) => p.value !== null && p.value !== undefined) ?? params[0])?.dataIndex ?? 0;
                const point = props.points[index];
                const amount = formatDecimal(point?.value, { decimals: props.decimals, locale: locale.value });
                // Amount and code as one isolated run, so the code cannot cross to the
                // other side of the digits in an Arabic layout.
                return `<strong>${labels.value[index]}</strong><br>${figure(amount, props.currency)}`;
            },
        },
        xAxis: {
            type: 'category',
            data: axisLabels.value,
            boundaryGap: false,
            axisLine: { lineStyle: { color: axis } },
            axisTick: { show: false },
            axisLabel: { color: text, fontSize: 11, hideOverlap: true },
        },
        yAxis: {
            type: 'value',
            splitLine: { lineStyle: { color: axis, type: 'dashed' } },
            axisLabel: {
                color: text,
                fontSize: 11,
                // Canvas text, so no CSS reaches it: without the isolate a negative tick is
                // painted with its minus sign at the far end of the digits.
                formatter: (value) =>
                    isolate(formatDecimal(String(value), { decimals: 0, locale: locale.value, compact: true })),
            },
        },
        series: series(),
    };
}

function render() {
    if (!host.value) return;
    if (!chart.value) chart.value = echarts.init(host.value, null, { renderer: 'canvas' });
    chart.value.setOption(buildOption(), true);
    painted = true;
}

onMounted(() => {
    render();
    resizeObserver = new ResizeObserver(() => chart.value?.resize());
    resizeObserver.observe(host.value);
});

onBeforeUnmount(() => {
    resizeObserver?.disconnect();
    chart.value?.dispose();
    chart.value = null;
});

watch(() => [props.points, props.partialFrom, locale.value, ui.resolvedTheme], render, { deep: true });
</script>

<template>
    <div class="trend">
        <div ref="host" class="trend__canvas" :style="{ height: `${height}px` }" role="img" :aria-label="label" />

        <!-- Every chart carries its own data as a table, so the figures are reachable
             without reading pixels. -->
        <table class="sr-only">
            <caption>{{ label }}</caption>
            <thead>
                <tr><th scope="col">Date</th><th scope="col">Value</th></tr>
            </thead>
            <tbody>
                <tr v-for="(point, index) in points" :key="point.bucket">
                    <th scope="row">{{ labels[index] }}</th>
                    <td>{{ figure(point.value, currency) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

<style scoped>
.trend {
    width: 100%;
}
.trend__canvas {
    width: 100%;
}
</style>
