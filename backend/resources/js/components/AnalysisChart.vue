<script setup>
/*
 * One chart for every answer the intelligence engine gives, drawn by the parts of `charts/`.
 *
 * The form follows the question, not the variety: time is columns or a line, a comparison between named things is bars
 * in their order, parts of one whole are one strip and a list, or tiles where they are many. A line is not smoothed — a
 * spline between two weekly points draws a value that was never measured — and there is no second axis. Only the area of
 * several groups goes from one period to the next in a curve, level at each of them and never beyond the two it joins.
 *
 * An answer may carry a grain AND a grouping — revenue, by month, by category — and those rows are bucket × member
 * pairs. Drawn flat they are four bars all labelled "December", which conceals that they are four different things. So
 * such an answer becomes one series per member: STACKED where the measure's parts genuinely add to the bucket's total,
 * GROUPED where they do not, because a stacked margin is a total margin nobody measured. `lib/series.js` decides which,
 * and its tests hold the arithmetic.
 *
 * Only one metric is plotted. A chart with two units on one axis is a trick, so the rest of the figures stay in the
 * table beside it, which is where exact values belong.
 *
 * An estimate is drawn hatched and named as one wherever its figure is read. Drawn like the measured figures beside it,
 * the difference between the two looks like something the business did.
 */
import { computed, ref } from 'vue';
import Bars from './charts/Bars.vue';
import ChartFrame from './charts/ChartFrame.vue';
import Columns from './charts/Columns.vue';
import Course from './charts/Course.vue';
import SmallMultiples from './charts/SmallMultiples.vue';
import Stacks from './charts/Stacks.vue';
import Treemap from './charts/Treemap.vue';
import Streams from './current/Streams.vue';
import { REST, hueOf } from './charts/looks.js';
import { useWidth } from './charts/width.js';
import { formatDecimal, formatPercent } from '../lib/money.js';
import { formatBucket, formatDate, quantityDecimals } from '../lib/format.js';
import { decimalsFor, metricKind, rowLabel } from '../lib/analysis.js';
import { hueOfMetric } from '../lib/metricHues.js';
import { isAvailable, isEstimate } from '../lib/metric.js';
import { OTHER, isAdditive, shapeSeries } from '../lib/series.js';
import EstimateMark from './EstimateMark.vue';
import { figure, isolate } from './figureText.js';
import { useI18n } from '../i18n/index.js';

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

/** Whether the categories are time, which decides the drawing. */
const onTime = computed(() => ordered.value.some((row) => row?.bucket));

const hasAnyValue = computed(() =>
    shaped.value.series.some((series) => series.data.some((value) => value !== null)),
);

/*
 * The parts of a whole that have no figure.
 *
 * A strip asserts that each part is a share of one whole, so a category this engine could not value has none to draw:
 * it is not nought of the total. Such parts are left off and counted here, so the note under the chart says how many.
 */
const donutUnmeasured = computed(() => {
    if (props.kind !== 'donut' || multi.value) return 0;

    return (shaped.value.series[0]?.data ?? []).filter((value) => value === null).length;
});

const kindOfMetric = computed(() => metricKind(props.definition));
const decimals = computed(() =>
    decimalsFor(shaped.value.series[0]?.raw?.[0] ?? null, props.definition, props.currencyDecimals),
);

/** The figure of a small picture, abbreviated: its name needs the room, and the table has the exact one. */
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

/** One figure for the finger and for the table, isolated so that neither the per-cent sign nor the code crosses the digits in Arabic. */
function printed(amount) {
    if (amount === null || amount === undefined) return '—';
    if (kindOfMetric.value === 'percent') {
        return isolate(formatPercent(String(amount), { locale: locale.value }));
    }
    // A quantity has decimals of its own. To three places first, because a sum of several is a float by now.
    const places = kindOfMetric.value === 'quantity' ? quantityDecimals(Number(amount).toFixed(3)) : decimals.value;
    const decimal = formatDecimal(String(amount), { decimals: places, locale: locale.value });
    return figure(decimal, kindOfMetric.value === 'money' ? props.currency : null);
}

const withMark = (words, estimate) => (estimate ? `${words} (${t('metric.estimate')})` : words);

/** One drawn figure in words: what it is, that it is an estimate, or that there is none. */
function said(one, index) {
    const metric = one.raw[index];
    if (metric && !isAvailable(metric)) return t('metric.unavailable');

    return withMark(printed(one.data[index]), isEstimate(metric));
}

/** Parts of one whole are a strip. A split answer has time as well, which a strip cannot show; it falls through to columns. */
const isWhole = computed(() => props.kind === 'donut' && !multi.value);
/** In a list the word stands beside the name, so no note has to say what the hatching means. */
const hasHollow = computed(() => !isWhole.value && shaped.value.series.some((one) => one.raw.some((metric) => isEstimate(metric))));
const parts = computed(() => {
    const { categories, series: [only] } = shaped.value;

    return [
            {
                    // Only the categories with a figure. A missing one is not a part of
                    // nought, so it is left off the strip and counted in the note below it.
                    data: categories
                        .map((category, index) => ({
                            name: withMark(category.label, isEstimate(only.raw[index])),
                            value: only.data[index],
                        }))
                        .filter((slice) => slice.value !== null && slice.value !== undefined),
                },
    ][0].data;
});
/** Which of the parts that are drawn are estimates: those are hatched. */
const unsureParts = computed(() => {
    const { categories, series: [only] } = shaped.value;

    return categories.map((_, index) => index).filter((index) => (only.data[index] ?? null) !== null).map((index) => isEstimate(only.raw[index]));
});
/** What each part is of the whole, where the whole is there to be divided. */
const hasShares = computed(() => additive.value && donutUnmeasured.value === 0 && parts.value.every(({ value }) => Number(value) >= 0));

const host = ref(null);
const width = useWidth(host, 720);
/** More parts than have a hue each are a field of tiles as large as they are: a strip of thirty is threads. A narrow place has no room for their names, and there the list stays. */
const isMany = computed(() => isWhole.value && width.value > 560 && parts.value.length > 7 && parts.value.every(({ value }) => Number(value) >= 0) && !unsureParts.value.includes(true));

/** What stands in the drawing for the finger: time in full, and its records in the table beside it. */
const steps = computed(() => shaped.value.categories.map((category, index) => ({ key: category.key ?? index, name: category.full, short: category.label, ...(partial.value.has(index) ? { kind: 'part' } : {}) })));
const unsureOf = (one) => one.raw.flatMap((metric, index) => (isEstimate(metric) ? [index] : []));
const columns = computed(() => steps.value.map((step, index) => ({ kind: isEstimate(shaped.value.series[0].raw[index]) ? 'estimate' : undefined, ...step, value: shaped.value.series[0].data[index] })));
const lines = computed(() => shaped.value.series.map((one, position) => ({ key: one.id, name: one.label ?? props.label, values: one.data, unsure: unsureOf(one), isRest: one.id === OTHER, ...(one.id === OTHER ? { colour: REST } : multi.value ? { colour: hueOf(position) } : {}), one })));
const bars = computed(() => shaped.value.categories.map((category, index) => ({ key: category.key ?? index, name: category.label, value: shaped.value.series[0].data[index], isUnsure: isEstimate(shaped.value.series[0].raw[index]), index })));
/** So many bars stand in the height the page has for the chart; the others are behind a button and in the table. */
const first = computed(() => Math.max(6, Math.floor(props.height / 34)));
const asLines = computed(() => (props.kind === 'line' || props.kind === 'area') && onTime.value);
const partFrom = computed(() => { const last = shaped.value.categories.length - 1; return partial.value.has(last) && last > 0 ? last : null; });
/*
 * An area of several groups that add up is one body of currents: each on its own nought, they would lie over each other and hide one another.
 * A group that is not there traded nothing and is nought thick; where one is withheld, an estimate or under nought, the lines stay, which can say so.
 */
const asStreams = computed(() => props.kind === 'area' && onTime.value && multi.value && shaped.value.mode === 'stacked' && steps.value.length > 2
    && shaped.value.series.every((one) => one.raw.every((metric, index) => !metric || (isAvailable(metric) && !isEstimate(metric) && Number(one.data[index]) >= 0))));
const streams = computed(() => lines.value.map((line) => ({ ...line, values: line.values.map((value) => value ?? 0) })));
/** A group that is not there traded nothing and is not named. One that is withheld is named, with that. */
const tell = (line, index) => (line.one.raw[index] || !multi.value ? said(line.one, index) : null);

/*
 * Only a stack has a total: the height of the pile is a figure that exists. A group of ratios has none, and printing one
 * would be inventing it. Nor has a stack one of whose parts is withheld: its height is what is known, and that is less.
 */
function sum(index) {
    const { series, mode } = shaped.value;
    const metrics = series.map((one) => one.raw[index]).filter(Boolean);
    if (mode !== 'stacked' || metrics.length === 0 || !metrics.every(isAvailable)) return null;
    const total = series.reduce((all, one) => (one.data[index] === null ? all : all + one.data[index]), null);

    return total === null ? null : withMark(printed(total), metrics.some(isEstimate));
}

/** The words every one of the drawings is told. */
const told = computed(() => ({
    label: props.label, height: props.height, write: printed,
    currency: kindOfMetric.value === 'money' ? props.currency : null, decimals: decimals.value, kind: kindOfMetric.value === 'percent' ? 'percent' : null,
    table: { head: [t('explorer.rowLabel'), ...shaped.value.series.map((one) => one.label ?? props.label)], rows: shaped.value.categories.map((category, index) => ({ key: category.key ?? index, cells: [category.full, ...shaped.value.series.map((one) => said(one, index))] })) },
}));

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

    // A shape needs a third point before it is a shape rather than a slope. Currents have the same figures under them already.
    return multi.value && !asStreams.value && series.length >= 3 && categories.length >= 3 ? lines.value : [];
});
/** Abbreviated on purpose: a full "290,623.839 KWD" squeezes the name to "Cons…", the one part a reader cannot do without. */
const compact = ({ one }, index) => (one.raw[index] && !isAvailable(one.raw[index]) ? t('metric.unavailable') : compacted(one.data[index]));

/** The bucket the figure beside each small picture belongs to until a finger chooses another. */
const latestBucket = computed(() => shaped.value.categories.at(-1)?.full ?? '');
</script>

<template>
    <div ref="host" class="chart">
        <p v-if="!hasAnyValue" class="chart__empty">{{ t('table.noResults') }}</p>

        <Treemap v-else-if="isMany" v-bind="told" :height="Math.max(height, 320)" :hue="hueOfMetric(definition)" :shares="hasShares" :items="parts.map((part, index) => ({ ...part, key: index }))" />
        <Bars v-else-if="isWhole" v-bind="told" :items="parts.map((part, index) => ({ ...part, key: index, isUnsure: unsureParts[index] }))" whole :shares="hasShares" />
        <Bars v-else-if="!onTime && !multi" v-bind="told" :hue="hueOfMetric(definition)" :items="bars" :first="first"><template #figure="{ item }">{{ said(shaped.series[0], item.index) }}</template></Bars>
        <ChartFrame v-else-if="asStreams" :label="label" :table="told.table" :height="height"><Streams :label="label" :height="height" :steps="steps" :parts="streams" :open="partFrom === null ? 0 : 1" :currency="told.currency" :decimals="decimals" /></ChartFrame>
        <Course v-else-if="asLines" v-bind="told" :hue="multi ? null : hueOfMetric(definition)" :steps="steps" :lines="lines" :area="kind === 'area'" :shape="multi ? 'straight' : null" :part-from="partFrom" :tell="tell" />
        <Stacks v-else-if="multi" v-bind="told" :steps="steps" :parts="lines" :add="shaped.mode === 'stacked'" :sum="sum" :tell="tell" :is-time="onTime" />
        <Columns v-else v-bind="told" :hue="hueOfMetric(definition)" :items="columns" />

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

        <!-- What a hatched mark means; the figures and their reasons are named by the view around it. -->
        <p v-if="hasHollow && hasAnyValue" class="chart__note">{{ t('chart.hollow') }}</p>

        <!-- A strip divides one whole. A category with no figure is not a share of it, so it is
             not drawn, and the reader is told how many are left off. -->
        <p v-if="donutUnmeasured" class="chart__note">
            {{ t('chart.donutUnmeasured', { n: donutUnmeasured }) }}
        </p>

        <!-- One line each, from the same rows: a stack shows the mix, these show the paths. -->
        <SmallMultiples v-if="multiples.length" class="chart__each" bare :label="t('chart.eachSeries', { bucket: latestBucket })" :steps="steps" :items="multiples" :height="44" :from-nought="false" :tell="compact">
            <template #note="{ item, index }">{{ ' ' }}<EstimateMark :metric="item.one.raw[index]" /></template>
        </SmallMultiples>
    </div>
</template>

<style scoped>
.chart { inline-size: 100%; }
.chart__empty { margin: 0; padding: var(--space-6) 0; text-align: center; color: var(--text-2); }
.chart__note { margin: var(--space-2) 0 0; color: var(--text-3); font-size: var(--type-0); }
.chart__each { margin-block-start: var(--space-4); }
</style>
