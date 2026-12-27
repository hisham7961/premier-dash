<script setup>
/*
 * Measured history and what is projected beyond it, on one axis and told apart at a glance.
 *
 * Three decisions carry the whole chart:
 *
 * - The measured line is solid and the projection is dashed, and they are *different series*
 *   rather than one line that changes style halfway. A reader scrolling past must be able to
 *   see where the record stops without reading a legend.
 * - The band is drawn as a transparent ribbon under the projection, never as error bars. It
 *   widens with distance, which is the one honest thing a forecast chart can say about how
 *   much less it knows about next quarter than next month.
 * - Where the engine withheld a band — no measured errors to build one from — none is drawn.
 *   A zero-width ribbon reads as certainty.
 *
 * No smoothing anywhere, for the same reason as every other chart here: a spline draws
 * values nobody measured and nothing projected.
 */
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import * as echarts from 'echarts/core';
import { LineChart } from 'echarts/charts';
import { GridComponent, TooltipComponent, MarkLineComponent } from 'echarts/components';
import { CanvasRenderer } from 'echarts/renderers';
import { decimalsOfTick, formatDecimal } from '../lib/money.js';
import { formatBucket, formatDate } from '../lib/format.js';
import { figure, isolate } from './figureText.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';
import { chartMotion } from '../lib/motion.js';
import { chrome, LETTERS, seriesColour, seriesWash } from '../lib/chartPalette.js';

echarts.use([LineChart, GridComponent, TooltipComponent, MarkLineComponent, CanvasRenderer]);

const props = defineProps({
    /**
     * `[{ bucket, value, state? }]`: what was measured, or what is an estimate where `state` says so. A
     * `value` of null is a period with nothing recorded.
     */
    history: { type: Array, default: () => [] },
    /** `[{ bucket, value, lower, upper }]` — what is projected. */
    points: { type: Array, default: () => [] },
    label: { type: String, default: '' },
    currency: { type: String, default: null },
    currencyDecimals: { type: Number, default: 2 },
    grain: { type: String, default: 'month' },
    height: { type: Number, default: 300 },
    /** Buckets the detector marked, drawn as a ring on the measured line. */
    anomalies: { type: Array, default: () => [] },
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

const bucketLabel = (bucket) => formatBucket(bucket, props.grain, locale.value);

const flagged = computed(() => new Set(props.anomalies.map((anomaly) => anomaly.bucket)));

/** What a point of the history is. An estimate among measured months is named as one wherever it is read. */
const isEstimate = (point) => point?.state === 'estimated';
const basisOf = (point) => t(isEstimate(point) ? 'outlook.estimate' : 'outlook.measured');

/*
 * One axis for both. The projection's first point repeats the last measured one so the two
 * lines meet rather than leaving a gap the eye reads as missing data.
 */
const axis = computed(() => [...props.history, ...props.points].map((point) => point.bucket));

/** A month with nothing recorded in it is a break in the line, and not a nought. */
const read = (value) => (value === null || value === undefined ? null : Number(value));

const measured = computed(() => [
    ...props.history.map((point) => read(point.value)),
    ...props.points.map(() => null),
]);

const projected = computed(() => {
    const last = props.history.length ? read(props.history[props.history.length - 1].value) : null;
    return [
        ...props.history.map((_, index) => (index === props.history.length - 1 ? last : null)),
        ...props.points.map((point) => Number(point.value)),
    ];
});

const hasBand = computed(() => props.points.some((point) => point.lower !== null && point.lower !== undefined));

/** The ribbon is drawn as a transparent base plus a stacked height, so it needs both. */
const bandBase = computed(() => [
    ...props.history.map(() => null),
    ...props.points.map((point) => Number(point.lower)),
]);

const bandHeight = computed(() => [
    ...props.history.map(() => null),
    ...props.points.map((point) => Number(point.upper) - Number(point.lower)),
]);

const hasAnything = computed(() => props.history.length > 0 || props.points.length > 0);

/*
 * One figure, isolated: the axis, the tooltip and the table below all read the same string,
 * and in Arabic a bare one loses its minus sign to the far end of the digits.
 */
function printed(value) {
    if (value === null || value === undefined || Number.isNaN(value)) return '—';
    const amount = formatDecimal(String(value), { decimals: props.currencyDecimals, locale: locale.value });
    return figure(amount, props.currency);
}

function buildOption() {
    const dark = ui.resolvedTheme === 'dark';
    // `axis` is taken by the bucket labels, so the axis *colour* is `line` here.
    const { axis: line, label: text, tooltipBg, tooltipText, markerRing, ahead } = chrome(dark);
    const solid = seriesColour(0, dark);
    const cut = props.history.length - 1;

    return {
        ...chartMotion(!painted),
        grid: { top: 16, right: 16, bottom: 20, left: 8, containLabel: true },
        tooltip: {
            trigger: 'axis',
            backgroundColor: tooltipBg,
            borderColor: line,
            borderWidth: 1,
            padding: [8, 12],
            textStyle: { color: tooltipText, fontSize: 13 },
            formatter: (params) => {
                const index = params[0]?.dataIndex ?? 0;
                const bucket = axis.value[index];
                const ahead_ = index > cut;
                const point = ahead_ ? props.points[index - props.history.length] : props.history[index];
                const rows = [`<strong>${formatDate(bucket, locale.value)}</strong>`];
                rows.push(`${ahead_ ? t('outlook.projected') : basisOf(point)}: ${printed(read(point?.value))}`);
                if (ahead_ && point?.lower != null) {
                    rows.push(`${t('outlook.range')}: ${printed(Number(point.lower))} – ${printed(Number(point.upper))}`);
                }
                if (!ahead_ && flagged.value.has(bucket)) rows.push(t('outlook.flagged'));
                return rows.join('<br>');
            },
        },
        xAxis: {
            type: 'category',
            data: axis.value.map(bucketLabel),
            boundaryGap: false,
            axisLine: { lineStyle: { color: line } },
            axisTick: { show: false },
            axisLabel: { color: text, fontSize: 11, hideOverlap: true },
        },
        yAxis: {
            type: 'value',
            splitLine: { lineStyle: { color: line, type: 'dashed' } },
            axisLabel: {
                color: text,
                fontSize: 11,
                // Painted into a canvas, where no CSS reaches it: the isolate characters are
                // the only thing keeping "−300,000" from being drawn as "300,000−".
                formatter: (value) => isolate(formatDecimal(String(value), { decimals: decimalsOfTick(value), locale: locale.value })),
            },
        },
        series: [
            // The ribbon first, so both lines sit on top of it.
            ...(hasBand.value
                ? [
                      {
                          name: 'band-base',
                          type: 'line',
                          stack: 'band',
                          symbol: 'none',
                          lineStyle: { opacity: 0 },
                          itemStyle: { opacity: 0 },
                          areaStyle: { opacity: 0 },
                          silent: true,
                          data: bandBase.value,
                      },
                      {
                          name: 'band',
                          type: 'line',
                          stack: 'band',
                          symbol: 'none',
                          lineStyle: { opacity: 0 },
                          areaStyle: { color: seriesWash(0, dark, 0.16) },
                          silent: true,
                          data: bandHeight.value,
                      },
                  ]
                : []),
            {
                name: t('outlook.measured'),
                type: 'line',
                smooth: false,
                symbol: (value, params) => (flagged.value.has(axis.value[params.dataIndex]) ? 'circle' : 'none'),
                symbolSize: 9,
                itemStyle: { color: solid, borderColor: markerRing, borderWidth: 2 },
                lineStyle: { width: 2, color: solid },
                connectNulls: false,
                // A hollow point where a period is an estimate, so the line does not pass it off as measured.
                data: measured.value.map((value, index) => (isEstimate(props.history[index])
                    ? { value, symbol: 'circle', symbolSize: 7, itemStyle: { color: markerRing, borderColor: solid, borderWidth: 2 } }
                    : value)),
                markLine: props.points.length
                    ? {
                          silent: true,
                          symbol: 'none',
                          label: { show: false },
                          lineStyle: { color: text, type: 'dotted', width: 1 },
                          data: [{ xAxis: cut }],
                      }
                    : undefined,
            },
            {
                name: t('outlook.projected'),
                type: 'line',
                smooth: false,
                symbol: 'circle',
                symbolSize: 4,
                itemStyle: { color: ahead },
                // Dashed, because it is not a record of anything.
                lineStyle: { width: 2, color: ahead, type: 'dashed' },
                connectNulls: false,
                data: projected.value,
            },
        ],
    };
}

function render() {
    if (!host.value || !hasAnything.value) return;
    if (!chart.value) chart.value = echarts.init(host.value, LETTERS, { renderer: 'canvas' });
    chart.value.setOption(buildOption(), true);
    painted = true;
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

watch(
    () => [props.history, props.points, props.anomalies, locale.value, ui.resolvedTheme],
    render,
    { deep: true },
);
</script>

<template>
    <div class="chart">
        <p v-if="!hasAnything" class="chart__empty">{{ t('table.noResults') }}</p>

        <div
            v-else
            ref="host"
            class="chart__canvas"
            :style="{ height: `${height}px` }"
            role="img"
            :aria-label="label"
        />

        <!-- The same figures as a table: a screen reader, and a printed page, get the
             values rather than a picture of them, and the projection is labelled as one. -->
        <div v-if="hasAnything" class="sr-only">
            <table>
                <caption>{{ label }}</caption>
                <thead>
                    <tr>
                        <th scope="col">{{ t('explorer.rowLabel') }}</th>
                        <th scope="col">{{ label }}</th>
                        <th scope="col">{{ t('outlook.basis') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="point in history" :key="`h-${point.bucket}`">
                        <th scope="row">{{ formatDate(point.bucket, locale) }}</th>
                        <td>{{ printed(read(point.value)) }}</td>
                        <td>{{ basisOf(point) }}</td>
                    </tr>
                    <tr v-for="point in points" :key="`p-${point.bucket}`">
                        <th scope="row">{{ formatDate(point.bucket, locale) }}</th>
                        <td>{{ printed(Number(point.value)) }}</td>
                        <td>{{ t('outlook.projected') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
