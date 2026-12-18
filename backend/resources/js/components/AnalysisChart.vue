<script setup>
/*
 * One chart for every answer the intelligence engine gives.
 *
 * The form follows the question, not the variety: a time series is a line, a comparison
 * between named things is horizontal bars sorted by size. There is no smoothing — a spline
 * between two weekly points draws a value that was never measured — and no second axis.
 *
 * An answer may carry a grain AND a grouping — revenue, by month, by category — and those
 * rows are bucket × member pairs. Drawn flat they are four bars all labelled "December",
 * which is unreadable and, worse, conceals that they are four different things. So such an
 * answer becomes one series per member: STACKED where the measure's parts genuinely add to
 * the bucket's total, GROUPED where they do not, because a stacked margin is a total margin
 * nobody measured. `lib/series.js` decides which, and its tests hold the arithmetic.
 *
 * Only one metric is plotted. A chart with two units on one axis is a trick, so the rest of
 * the figures stay in the table beside it, which is where exact values belong.
 */
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import * as echarts from 'echarts/core';
import { BarChart, LineChart, PieChart } from 'echarts/charts';
import { GridComponent, LegendComponent, TooltipComponent } from 'echarts/components';
import { CanvasRenderer } from 'echarts/renderers';
import { formatDecimal, formatPercent } from '../lib/money.js';
import { formatBucket, formatDate } from '../lib/format.js';
import { decimalsFor, metricKind, rowLabel } from '../lib/analysis.js';
import { OTHER, isAdditive, shapeSeries } from '../lib/series.js';
import { seriesColour, seriesDash, seriesMarker } from '../lib/chartPalette.js';
import { figure, isolate } from './figureText.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';

echarts.use([BarChart, LineChart, PieChart, GridComponent, LegendComponent, TooltipComponent, CanvasRenderer]);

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
    /**
     * The grouping that becomes one series per member when the answer is also bucketed by
     * time. The engine lists its groupings outermost first and that outermost one is the
     * split a reader asked for; the rest stay in the table.
     */
    dimension: { type: String, default: null },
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

const additive = computed(() => isAdditive(props.definition));

/** Which grouping, if any, splits this answer into series. */
const splitBy = computed(() => {
    if (!props.dimension) return null;
    // Only a bucketed answer needs splitting: without time, the grouping IS the axis.
    return ordered.value.some((row) => row?.bucket) ? props.dimension : null;
});

const shaped = computed(() =>
    shapeSeries(ordered.value, {
        metric: props.metric,
        dimension: splitBy.value,
        additive: additive.value,
        labelOf: (row) => rowLabel(row, { meta: props.meta, locale: locale.value }),
        bucketLabel,
        bucketFull: (bucket) => formatDate(bucket, locale.value),
        otherLabel: t('chart.remainder'),
    }),
);

/** True where the answer is split into named series rather than one run of figures. */
const multi = computed(() => shaped.value.series.length > 1);

/** Whether the category axis is time, which decides the chart's orientation. */
const onTime = computed(() => ordered.value.some((row) => row?.bucket));

const hasAnyValue = computed(() =>
    shaped.value.series.some((series) => series.data.some((value) => value !== null)),
);

const kindOfMetric = computed(() => metricKind(props.definition));
const decimals = computed(() =>
    decimalsFor(shaped.value.series[0]?.raw?.[0] ?? null, props.definition, props.currencyDecimals),
);

/*
 * One figure for the tooltip and for the table below it, isolated so neither the per-cent
 * sign nor the currency code can cross to the other side of the digits in Arabic.
 */
function printed(amount) {
    if (amount === null || amount === undefined) return '—';
    if (kindOfMetric.value === 'percent') {
        return isolate(formatPercent(String(amount), { locale: locale.value }));
    }
    const decimal = formatDecimal(String(amount), { decimals: decimals.value, locale: locale.value });
    return figure(decimal, kindOfMetric.value === 'money' ? props.currency : null);
}

function buildOption() {
    const dark = ui.resolvedTheme === 'dark';
    const axis = dark ? '#334155' : '#e2e8f0';
    const text = dark ? '#94a3b8' : '#64748b';
    const accent = seriesColour(0, dark);
    const animate = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const { categories, series, mode } = shaped.value;

    const tooltip = {
        backgroundColor: dark ? '#16203a' : '#ffffff',
        borderColor: axis,
        borderWidth: 1,
        padding: [8, 12],
        textStyle: { color: dark ? '#f1f5f9' : '#111827', fontSize: 13 },
    };

    const colourOf = (position, id) => seriesColour(position, dark, id === OTHER);

    // A donut divides one whole, so it can only draw a single run of parts. A split answer
    // has a time axis as well, which a ring cannot show at all; it falls through to bars.
    if (props.kind === 'donut' && !multi.value) {
        const only = series[0];

        return {
            animation: animate,
            animationDuration: 320,
            tooltip: {
                ...tooltip,
                trigger: 'item',
                formatter: (params) =>
                    `<strong>${params.name}</strong><br>${printed(only.data[params.dataIndex])}`,
            },
            series: [
                {
                    type: 'pie',
                    radius: ['58%', '82%'],
                    itemStyle: { borderColor: dark ? '#0b1120' : '#ffffff', borderWidth: 2 },
                    label: { color: text, fontSize: 12 },
                    data: categories.map((category, index) => ({
                        name: category.label,
                        value: only.data[index] ?? 0,
                    })),
                },
            ],
        };
    }

    const asLines = (props.kind === 'line' || props.kind === 'area') && onTime.value;
    // A split answer puts its categories along the bottom: the stack is read upwards, and a
    // horizontal ranking has no room for one series per member.
    const horizontal = !asLines && !onTime.value;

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
        data: categories.map((category) => category.label),
        boundaryGap: !asLines,
        axisLine: { lineStyle: { color: axis } },
        axisTick: { show: false },
        axisLabel: { color: text, fontSize: 11, hideOverlap: true },
    };

    return {
        animation: animate,
        animationDuration: 320,
        grid: {
            top: multi.value ? 42 : 16,
            right: 16,
            bottom: 20,
            left: 8,
            containLabel: true,
        },
        // The legend is the only thing naming a stack's segments, so a split answer always
        // has one. A single series is already named by the card it sits in.
        legend: multi.value
            ? {
                  top: 0,
                  type: 'scroll',
                  icon: 'roundRect',
                  itemWidth: 10,
                  itemHeight: 10,
                  textStyle: { color: text, fontSize: 11 },
                  pageTextStyle: { color: text },
                  pageIconColor: text,
                  pageIconInactiveColor: axis,
                  // RTL: the legend reads from the same side as the words around it.
                  left: locale.value === 'ar' ? 'right' : 'left',
                  data: series.map((one) => one.label),
              }
            : undefined,
        tooltip: {
            ...tooltip,
            trigger: 'axis',
            axisPointer: { type: asLines ? 'line' : 'shadow', lineStyle: { type: 'dashed', color: accent } },
            formatter: (params) => {
                const index = params[0]?.dataIndex ?? 0;
                const head = `<strong>${categories[index]?.full ?? ''}</strong>`;

                if (!multi.value) return `${head}<br>${printed(series[0].data[index])}`;

                const lines = series
                    .map((one, position) => {
                        const amount = one.data[index];
                        if (amount === null) return null;
                        const swatch = `<span style="display:inline-block;width:8px;height:8px;border-radius:2px;background:${colourOf(position, one.id)}"></span>`;
                        return `${swatch} ${one.label}: ${printed(amount)}`;
                    })
                    .filter(Boolean);

                // Only a stack has a total: the bar's height is a figure that exists. A group
                // of ratios has no total, and printing one would be inventing it.
                if (mode === 'stacked') {
                    const total = series.reduce(
                        (sum, one) => (one.data[index] === null ? sum : sum + one.data[index]),
                        null,
                    );
                    if (total !== null) {
                        lines.push(`<strong>${t('explorer.total')}: ${printed(total)}</strong>`);
                    }
                }

                return `${head}<br>${lines.join('<br>')}`;
            },
        },
        // A ranking reads top-to-bottom, so the categories go on the value-less axis.
        xAxis: horizontal ? valueAxis : categoryAxis,
        yAxis: horizontal ? { ...categoryAxis, inverse: true } : valueAxis,
        series: series.map((one, position) => {
            const colour = colourOf(position, one.id);

            return {
                name: one.label ?? props.label,
                type: asLines ? 'line' : 'bar',
                // Stacking is named only where the parts add up; a group leaves it unset.
                stack: mode === 'stacked' && !asLines ? 'parts' : undefined,
                // No smoothing: a curve between two measured points draws values nobody recorded.
                smooth: false,
                symbol: multi.value ? seriesMarker(position) : 'circle',
                symbolSize: 5,
                showSymbol: categories.length <= 40,
                connectNulls: false,
                // A couple of periods across a wide card leaves a pair of pencils floating in
                // whitespace; a column has to be wide enough to read its own segments.
                barMaxWidth: multi.value ? (categories.length <= 4 ? 88 : 36) : 22,
                itemStyle: {
                    color: colour,
                    borderRadius: asLines ? 0 : horizontal ? [0, 3, 3, 0] : [3, 3, 0, 0],
                },
                lineStyle: { width: 2, color: colour, type: multi.value ? seriesDash(position) : 'solid' },
                areaStyle:
                    props.kind === 'area' && !multi.value
                        ? {
                              color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [
                                  { offset: 0, color: 'rgba(99,102,241,0.24)' },
                                  { offset: 1, color: 'rgba(99,102,241,0.02)' },
                              ]),
                          }
                        : undefined,
                data: one.data,
            };
        }),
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

watch(
    () => [props.rows, props.kind, props.metric, props.dimension, locale.value, ui.resolvedTheme],
    render,
    { deep: true },
);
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

        <!-- Where a grouping has more members than a chart can carry and the measure cannot
             be added, the rest are left out rather than averaged into a figure nobody
             measured. The chart says how many, so nothing is quietly missing. -->
        <p v-if="shaped.omitted" class="chart__note">
            {{ t('chart.omittedSeries', { n: shaped.omitted }) }}
        </p>

        <!-- The same figures as a table, so a screen reader and a printed export both get
             the values rather than a picture of them. -->
        <table v-if="hasAnyValue" class="sr-only">
            <caption>{{ label }}</caption>
            <thead>
                <tr>
                    <th scope="col">{{ t('explorer.rowLabel') }}</th>
                    <th v-for="one in shaped.series" :key="one.id" scope="col">
                        {{ one.label ?? label }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(category, index) in shaped.categories" :key="category.key">
                    <th scope="row">{{ category.full }}</th>
                    <td v-for="one in shaped.series" :key="one.id">{{ printed(one.data[index]) }}</td>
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
.chart__note {
    margin: 6px 0 0;
    color: var(--text-muted);
    font-size: 12px;
}
</style>
