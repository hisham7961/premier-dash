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
import { chrome, seriesArea, seriesColour, seriesDash, seriesMarker } from '../lib/chartPalette.js';
import Sparkline from './Sparkline.vue';
import { figure, isolate } from './figureText.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';
import { chartMotion } from '../lib/motion.js';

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
    /**
     * Whether these rows are ALL the rows, or one page of them.
     *
     * It decides whether the parts may be stacked. A stack's height reads as the period's
     * total, and on page one of two that figure is short by whatever is on page two — a bar
     * silently understating a month's revenue. Where the answer is paged the series are drawn
     * side by side instead, which claims no total at all.
     */
    complete: { type: Boolean, default: true },
});

const { locale, t } = useI18n();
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

const additive = computed(() => isAdditive(props.definition) && props.complete);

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

/*
 * The buckets the period covers only in part, as positions in the drawn categories.
 *
 * The engine names them by key because a client sorts its own rows. A month-grained answer
 * asked for up to the eighteenth has a December worth eighteen days, and drawn at full
 * strength beside whole months it reads as a collapse in trade that did not happen.
 */
const partial = computed(() => {
    const keys = props.meta?.partial_buckets ?? [];

    if (!keys.length) return new Set();

    const wanted = new Set(keys.map((key) => String(key).slice(0, 10)));
    const positions = new Set();

    shaped.value.categories.forEach((category, index) => {
        if (wanted.has(String(category.key_raw ?? '').slice(0, 10))) positions.add(index);
    });

    return positions;
});

const hasPartial = computed(() => partial.value.size > 0);

/** Whether the category axis is time, which decides the chart's orientation. */
const onTime = computed(() => ordered.value.some((row) => row?.bucket));

const hasAnyValue = computed(() =>
    shaped.value.series.some((series) => series.data.some((value) => value !== null)),
);

/*
 * The slices a donut has no figure for.
 *
 * A ring asserts that each slice is a share of one whole, so a category this engine could not
 * value has no slice to draw: it is not nought of the total. The donut used to coerce an
 * unavailable figure with `?? 0` — alone among the branches here, every one of which passes
 * `null` through for ECharts to leave as a gap — and painted a named, zero-length segment
 * labelled "0" for a figure nobody measured. The segments are dropped instead and counted
 * here, so the note under the chart says how many categories the ring leaves out.
 */
const donutUnmeasured = computed(() => {
    if (props.kind !== 'donut' || multi.value) return 0;

    return (shaped.value.series[0]?.data ?? []).filter((value) => value === null).length;
});

const kindOfMetric = computed(() => metricKind(props.definition));
const decimals = computed(() =>
    decimalsFor(shaped.value.series[0]?.raw?.[0] ?? null, props.definition, props.currencyDecimals),
);

/*
 * One figure for the tooltip and for the table below it, isolated so neither the per-cent
 * sign nor the currency code can cross to the other side of the digits in Arabic.
 */
/** The same figure, abbreviated, for the small multiples strip. */
function compacted(amount) {
    if (amount === null || amount === undefined) return '—';
    if (kindOfMetric.value === 'percent') {
        return isolate(formatPercent(String(amount), { locale: locale.value }));
    }

    return figure(
        formatDecimal(String(amount), { decimals: 1, locale: locale.value, compact: true }),
        kindOfMetric.value === 'money' ? props.currency : null,
    );
}

function printed(amount) {
    if (amount === null || amount === undefined) return '—';
    if (kindOfMetric.value === 'percent') {
        return isolate(formatPercent(String(amount), { locale: locale.value }));
    }
    const decimal = formatDecimal(String(amount), { decimals: decimals.value, locale: locale.value });
    return figure(decimal, kindOfMetric.value === 'money' ? props.currency : null);
}

/*
 * Each series on its own, beside the stack — the pairing a mix chart needs.
 *
 * A stack answers "what is the mix"; it cannot answer "what is each one doing", because a
 * segment floating on a changing pedestal is nearly impossible to compare across bars. The
 * small multiples answer that, from the same rows, at no further cost. Below three series
 * there is nothing a strip adds that the chart has not already said.
 */
const multiples = computed(() => {
    const { series, categories } = shaped.value;

    // Three buckets at least. A sparkline is normalised to its own series, so across two
    // points every line runs corner to corner whether the figure moved one per cent or three
    // hundred — a shape needs a third point before it is a shape rather than a slope.
    if (!multi.value || series.length < 3 || categories.length < 3) return [];

    return series.map((one, position) => {
        const measured = one.data.filter((value) => value !== null);

        return {
            id: one.id,
            label: one.label,
            colour: seriesColour(position, ui.resolvedTheme === 'dark', one.id === OTHER),
            values: one.data,
            latest: measured.length ? measured[measured.length - 1] : null,
            // Abbreviated on purpose: the strip is constrained space and the exact figure is
            // in the table under it. A full "290,623.839 KWD" here squeezes the name to
            // "Cons…", which is the one part of the row a reader cannot do without.
            compact: measured.length ? compacted(measured[measured.length - 1]) : '—',
        };
    });
});

/** The bucket the figure beside each sparkline belongs to. */
const latestBucket = computed(() => {
    const { categories } = shaped.value;

    return categories.length ? categories[categories.length - 1].full : '';
});

function buildOption() {
    const dark = ui.resolvedTheme === 'dark';
    const { axis, label: text, tooltipBg, tooltipText, markerRing } = chrome(dark);
    const accent = seriesColour(0, dark);
    const { categories, series, mode } = shaped.value;

    const tooltip = {
        backgroundColor: tooltipBg,
        borderColor: axis,
        borderWidth: 1,
        padding: [8, 12],
        textStyle: { color: tooltipText, fontSize: 13 },
    };

    const colourOf = (position, id) => seriesColour(position, dark, id === OTHER);

    // A donut divides one whole, so it can only draw a single run of parts. A split answer
    // has a time axis as well, which a ring cannot show at all; it falls through to bars.
    if (props.kind === 'donut' && !multi.value) {
        const only = series[0];

        return {
            ...chartMotion(!painted),
            tooltip: {
                ...tooltip,
                trigger: 'item',
                // The slice's own value, not `only.data[dataIndex]`: the ring's data is
                // the measured subset, so the two indices no longer line up.
                formatter: (params) => `<strong>${params.name}</strong><br>${printed(params.value)}`,
            },
            series: [
                {
                    type: 'pie',
                    radius: ['58%', '82%'],
                    itemStyle: { borderColor: markerRing, borderWidth: 2 },
                    label: { color: text, fontSize: 12 },
                    // Only the categories with a figure. A missing one is not a slice of
                    // nought, so it is left off the ring and counted in the note below it.
                    data: categories
                        .map((category, index) => ({
                            name: category.label,
                            value: only.data[index],
                        }))
                        .filter((slice) => slice.value !== null && slice.value !== undefined),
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
        ...chartMotion(!painted),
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
                        ? { color: seriesArea(position, dark, 0.24, 0.02) }
                        : undefined,
                data: one.data.map((value, index) =>
                    // A short bucket is drawn weaker and outlined, so it is visibly not
                    // comparable with the whole ones beside it. The note under the chart says
                    // which, because opacity alone is not a statement.
                    partial.value.has(index)
                        ? {
                              value,
                              itemStyle: {
                                  color: colour,
                                  opacity: 0.5,
                                  borderColor: colour,
                                  borderWidth: 1,
                                  borderType: 'dashed',
                              },
                          }
                        : value,
                ),
            };
        }),
    };
}

function render() {
    if (!host.value || !hasAnyValue.value) return;
    if (!chart.value) chart.value = echarts.init(host.value, null, { renderer: 'canvas' });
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

        <!-- A page of groups is not the whole answer, and a reader must not add these bars up
             to a period total that the page cannot produce. -->
        <p v-if="!complete && multi" class="chart__note">{{ t('chart.pagedGroups') }}</p>

        <!-- A bucket the period only partly covers is not comparable with the whole ones
             beside it, and a reader must be told so in words rather than by a shade. -->
        <p v-if="hasPartial && hasAnyValue" class="chart__note">{{ t('chart.partialBucket') }}</p>

        <!-- A ring divides one whole. A category with no figure is not a share of it, so it is
             not drawn — and the reader is told how many, rather than left to read a circle
             that is missing parts it does not mention. -->
        <p v-if="donutUnmeasured" class="chart__note">
            {{ t('chart.donutUnmeasured', { n: donutUnmeasured }) }}
        </p>

        <!-- One line each, from the same rows: a stack shows the mix, these show the paths. -->
        <ul v-if="multiples.length" class="multiples" :aria-label="t('chart.eachSeries', { bucket: latestBucket })">
            <li v-for="one in multiples" :key="one.id" class="multiples__item">
                <span class="multiples__name">
                    <span class="multiples__swatch" :style="{ background: one.colour }" aria-hidden="true" />
                    <bdi>{{ one.label }}</bdi>
                </span>
                <Sparkline
                    :values="one.values"
                    :colour="one.colour"
                    :width="96"
                    :height="22"
                    :label="t('chart.eachSeries', { bucket: latestBucket })"
                />
                <span class="multiples__figure">{{ one.compact }}</span>
            </li>
        </ul>

        <!-- The same figures as a table, so a screen reader and a printed export both get
             the values rather than a picture of them. -->
        <div v-if="hasAnyValue" class="sr-only">
            <table>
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
.multiples {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
    gap: 2px 18px;
    margin: 10px 0 0;
    padding: 10px 0 0;
    border-block-start: 1px solid var(--border);
    list-style: none;
}
.multiples__item {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 96px auto;
    align-items: center;
    gap: 10px;
    padding-block: 3px;
}
.multiples__name {
    display: flex;
    align-items: center;
    gap: 6px;
    min-width: 0;
    color: var(--text-muted);
    font-size: 12px;
}
.multiples__name bdi {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.multiples__swatch {
    flex: none;
    width: 8px;
    height: 8px;
    border-radius: 2px;
}
.multiples__figure {
    color: var(--text);
    font-size: 12px;
    font-variant-numeric: tabular-nums;
    text-align: end;
    white-space: nowrap;
}
</style>
