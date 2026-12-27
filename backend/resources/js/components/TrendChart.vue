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
import { formatBucket, formatDate } from '../lib/format.js';
import { figure, isolate } from './figureText.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';
import { chartMotion } from '../lib/motion.js';
import { chrome, LETTERS, seriesArea, seriesColour } from '../lib/chartPalette.js';

echarts.use([LineChart, GridComponent, TooltipComponent, CanvasRenderer]);

const props = defineProps({
    points: { type: Array, default: () => [] }, // [{ bucket, value, count }]
    currency: { type: String, default: null },
    decimals: { type: Number, default: 2 },
    height: { type: Number, default: 240 },
    label: { type: String, default: '' },
    /** The bucket the points were aggregated to: hour | day | week | month | quarter | year. */
    grain: { type: String, default: null },
    /*
     * Index of the first bucket the period does not cover in full — today's month, this
     * week. Its segment is drawn dashed and hollow so a half-month is not read as a
     * collapse in trade. Null when every bucket is complete.
     */
    partialFrom: { type: Number, default: null },
});

const { t, locale } = useI18n();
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
 * A bucket coarser than a week is not a date, and labelling it with one misleads.
 *
 * These labels used to be a fixed `{ day: 'numeric', month: 'short' }`, written when a trend
 * was only ever daily or weekly inside a short window. Once a year-long range started
 * bucketing by month, the axis read "Dec 1, Jan 1, Feb 1" — which invites the reader to think
 * a whole month's revenue landed on the first — and a multi-year range at quarter or year
 * grain would have printed "1 Jan" for every single year with nothing to tell them apart.
 * `formatBucket` already knew all six grains and says so in its own comment; this chart simply
 * never asked it.
 *
 * With no grain given the day-and-month form is kept, which is what every short-range caller
 * was already getting. `formatBucket` is also where a bucket stops being mistaken for an
 * instant: these strings are business-local wall clock and converting them into the business
 * zone a second time drew an hourly axis three hours late for any reader outside Kuwait.
 */
const COARSE = new Set(['month', 'quarter', 'year']);

/** A tick below one says as many places as it has: three of a hundredth of a dollar are not nought. */
function tickDecimals(value) {
    if (Number.isInteger(value) || Math.abs(value) >= 10) return 0;
    if (Math.abs(value) >= 1) return 1;

    return [1, 2, 3, 4, 5].find((places) => Math.abs(Number(value.toFixed(places)) - value) < 1e-9) ?? 6;
}

const axisLabels = computed(() =>
    props.points.map((p) => formatBucket(p.bucket, props.grain ?? 'day', locale.value)),
);

/* The tooltip and the accessible table carry the year; at a coarse grain they carry the month. */
const labels = computed(() =>
    props.points.map((p) =>
        COARSE.has(props.grain)
            ? formatBucket(p.bucket, props.grain, locale.value, { long: true })
            : formatDate(p.bucket, locale.value),
    ),
);

/*
 * One series when the whole period is settled; two when its last bucket is not, so the
 * incomplete tail can be told apart at a glance. The dashed series starts one point early
 * so the two meet rather than leaving a gap.
 */
function series(dark) {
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
        itemStyle: { color: seriesColour(0, dark) },
        areaStyle: { color: seriesArea(0, dark, 0.28, 0.02) },
    };

    if (cut === null) {
        return [{ ...base, lineStyle: { width: 2.5, color: seriesColour(0, dark) }, data: values }];
    }

    return [
        {
            ...base,
            lineStyle: { width: 2.5, color: seriesColour(0, dark) },
            data: values.map((v, i) => (i < cut ? v : null)),
        },
        {
            ...base,
            name: `${props.label} (${cut})`,
            lineStyle: { width: 2.5, color: seriesColour(0, dark), type: 'dashed' },
            areaStyle: { color: seriesArea(0, dark, 0.12, 0.01) },
            data: values.map((v, i) => (i >= cut - 1 ? v : null)),
        },
    ];
}

function buildOption() {
    const dark = ui.resolvedTheme === 'dark';
    const { axis, label: text, tooltipBg, tooltipText } = chrome(dark);

    return {
        ...chartMotion(!painted),
        grid: { top: 16, right: 12, bottom: 24, left: 8, containLabel: true },
        tooltip: {
            trigger: 'axis',
            backgroundColor: tooltipBg,
            borderColor: axis,
            borderWidth: 1,
            padding: [8, 12],
            textStyle: { color: tooltipText, fontSize: 13 },
            axisPointer: { type: 'line', lineStyle: { type: 'dashed', color: seriesColour(0, dark) } },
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
                    isolate(formatDecimal(String(value), { decimals: tickDecimals(value), locale: locale.value, compact: true })),
            },
        },
        series: series(dark),
    };
}

function render() {
    if (!host.value) return;
    if (!chart.value) chart.value = echarts.init(host.value, LETTERS, { renderer: 'canvas' });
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

/**
 * One cell of the table beneath the chart.
 *
 * The same `formatDecimal` the tooltip and the axis use, so the accessible rendering reads
 * the same figures as the canvas: grouped, to the series' own decimals, with the currency
 * code inside the same isolate as the amount.
 *
 * A point with no measurement is not nought and is not "null": it is read out as the words
 * the rest of the product uses for an unavailable figure, so a gap cannot be mistaken for a
 * zero by the one reader who cannot see the gap in the line.
 */
function cell(value) {
    if (value === null || value === undefined || value === '' || !Number.isFinite(Number(value))) {
        return t('metric.unavailable');
    }

    return figure(
        formatDecimal(value, { decimals: props.decimals, locale: locale.value }),
        props.currency,
    );
}
</script>

<template>
    <div class="trend">
        <div ref="host" class="trend__canvas" :style="{ height: `${height}px` }" role="img" :aria-label="label" />

        <!--
            Every chart carries its own data as a table, so the figures are reachable without
            reading pixels — and the table has to agree with the canvas it mirrors.

            Two things it did not. The two column headings were English literals in a
            component whose caption and row headings are translated, so a screen-reader user
            on the Arabic build heard "Date" and "Value" in the middle of an Arabic chart
            description, on all five screens that draw this chart. And the cell printed the
            raw payload value through the isolation helper rather than through the formatter
            the tooltip and the axis both use: an unmeasured point read "null KWD" — a gap
            indistinguishable from a genuine nought, which is this platform's cardinal rule
            inverted on the one rendering that exists so a non-visual reader gets the figures.
        -->
        <div class="sr-only">
            <table>
                <caption>{{ label }}</caption>
                <thead>
                    <tr>
                        <th scope="col">{{ t('chart.table.period') }}</th>
                        <th scope="col">{{ t('chart.table.value') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(point, index) in points" :key="point.bucket">
                        <th scope="row">{{ labels[index] }}</th>
                        <td>{{ cell(point.value) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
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
