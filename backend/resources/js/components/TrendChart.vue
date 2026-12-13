<script setup>
/*
 * The spline area chart: gradient fill, dashed crosshair, floating tooltip.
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
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';

echarts.use([LineChart, GridComponent, TooltipComponent, CanvasRenderer]);

const props = defineProps({
    points: { type: Array, default: () => [] }, // [{ bucket, value, count }]
    currency: { type: String, default: null },
    decimals: { type: Number, default: 2 },
    height: { type: Number, default: 240 },
    label: { type: String, default: '' },
});

const { locale } = useI18n();
const ui = useUiStore();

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

function buildOption() {
    const dark = ui.resolvedTheme === 'dark';
    const axis = dark ? '#334155' : '#e2e8f0';
    const text = dark ? '#94a3b8' : '#64748b';

    return {
        animation: !window.matchMedia('(prefers-reduced-motion: reduce)').matches,
        animationDuration: 320,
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
                const index = params[0]?.dataIndex ?? 0;
                const point = props.points[index];
                const amount = formatDecimal(point?.value, { decimals: props.decimals, locale: locale.value });
                const code = props.currency ? ` ${props.currency}` : '';
                return `<strong>${labels.value[index]}</strong><br>${amount}${code}`;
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
                formatter: (value) => formatDecimal(String(value), { decimals: 0, locale: locale.value, compact: true }),
            },
        },
        series: [
            {
                name: props.label,
                type: 'line',
                smooth: 0.35,
                symbol: 'circle',
                symbolSize: 6,
                showSymbol: false,
                lineStyle: { width: 2.5, color: '#6366f1' },
                itemStyle: { color: '#6366f1' },
                areaStyle: {
                    color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [
                        { offset: 0, color: 'rgba(99,102,241,0.28)' },
                        { offset: 1, color: 'rgba(99,102,241,0.02)' },
                    ]),
                },
                data: props.points.map((p) => Number(p.value ?? 0)),
            },
        ],
    };
}

function render() {
    if (!host.value) return;
    if (!chart.value) chart.value = echarts.init(host.value, null, { renderer: 'canvas' });
    chart.value.setOption(buildOption(), true);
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

watch(() => [props.points, locale.value, ui.resolvedTheme], render, { deep: true });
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
                    <td>{{ point.value }} {{ currency }}</td>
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
