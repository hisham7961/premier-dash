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
import { formatDecimal } from '../lib/money.js';
import { formatDate } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';

echarts.use([LineChart, GridComponent, TooltipComponent, MarkLineComponent, CanvasRenderer]);

const props = defineProps({
    /** `[{ bucket, value }]` — what was measured. */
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

const host = ref(null);
const chart = shallowRef(null);
let resizeObserver = null;

function bucketLabel(bucket) {
    if (!bucket) return '';
    const zone = window.__PREMIER__?.timezone ?? 'Asia/Kuwait';
    if (props.grain === 'year') return String(bucket).slice(0, 4);
    if (props.grain === 'month' || props.grain === 'quarter') {
        return new Intl.DateTimeFormat(locale.value, { timeZone: zone, month: 'short', year: '2-digit' })
            .format(new Date(bucket));
    }
    return new Intl.DateTimeFormat(locale.value, { timeZone: zone, day: 'numeric', month: 'short' })
        .format(new Date(bucket));
}

const flagged = computed(() => new Set(props.anomalies.map((anomaly) => anomaly.bucket)));

/*
 * One axis for both. The projection's first point repeats the last measured one so the two
 * lines meet rather than leaving a gap the eye reads as missing data.
 */
const axis = computed(() => [...props.history, ...props.points].map((point) => point.bucket));

const measured = computed(() => [
    ...props.history.map((point) => Number(point.value)),
    ...props.points.map(() => null),
]);

const projected = computed(() => {
    const last = props.history.length ? Number(props.history[props.history.length - 1].value) : null;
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

function printed(value) {
    if (value === null || value === undefined || Number.isNaN(value)) return '—';
    const amount = formatDecimal(String(value), { decimals: props.currencyDecimals, locale: locale.value });
    return props.currency ? `${amount} ${props.currency}` : amount;
}

function buildOption() {
    const dark = ui.resolvedTheme === 'dark';
    const line = dark ? '#334155' : '#e2e8f0';
    const text = dark ? '#94a3b8' : '#64748b';
    const solid = '#6366f1';
    const ahead = dark ? '#a5b4fc' : '#818cf8';
    const animate = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const cut = props.history.length - 1;

    return {
        animation: animate,
        animationDuration: 320,
        grid: { top: 16, right: 16, bottom: 20, left: 8, containLabel: true },
        tooltip: {
            trigger: 'axis',
            backgroundColor: dark ? '#16203a' : '#ffffff',
            borderColor: line,
            borderWidth: 1,
            padding: [8, 12],
            textStyle: { color: dark ? '#f1f5f9' : '#111827', fontSize: 13 },
            formatter: (params) => {
                const index = params[0]?.dataIndex ?? 0;
                const bucket = axis.value[index];
                const ahead_ = index > cut;
                const point = ahead_ ? props.points[index - props.history.length] : props.history[index];
                const rows = [`<strong>${formatDate(bucket, locale.value)}</strong>`];
                rows.push(`${ahead_ ? t('outlook.projected') : t('outlook.measured')}: ${printed(Number(point?.value))}`);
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
                formatter: (value) => formatDecimal(String(value), { decimals: 0, locale: locale.value }),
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
                          areaStyle: { color: dark ? 'rgba(129,140,248,0.18)' : 'rgba(99,102,241,0.14)' },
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
                itemStyle: { color: solid, borderColor: dark ? '#0b1120' : '#ffffff', borderWidth: 2 },
                lineStyle: { width: 2, color: solid },
                connectNulls: false,
                data: measured.value,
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
        <table v-if="hasAnything" class="sr-only">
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
                    <td>{{ printed(Number(point.value)) }}</td>
                    <td>{{ t('outlook.measured') }}</td>
                </tr>
                <tr v-for="point in points" :key="`p-${point.bucket}`">
                    <th scope="row">{{ formatDate(point.bucket, locale) }}</th>
                    <td>{{ printed(Number(point.value)) }}</td>
                    <td>{{ t('outlook.projected') }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
