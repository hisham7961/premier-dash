<script setup>
/*
 * One answer, rendered.
 *
 * Every analytical surface uses this: a Statistics Centre panel, the Data Explorer, a saved
 * analysis. It takes the engine's answer exactly as it arrives and does not recompute
 * anything — a total shown here is the total the server produced, not the sum of the page.
 *
 * Two jobs beyond drawing. It says what the figures do not cover: a column whose total was
 * recounted rather than added says so, an estimate is marked where it stands and prints the
 * basis it was estimated on beneath, with the figure and the rows it is about, and an
 * unavailable figure prints its reason instead of a zero. And it states the conditions
 * under each answer — the period, the currency, the tax presentation and the records the
 * figures came from — because a figure without its conditions is a figure somebody will
 * misquote.
 */
import { computed, defineAsyncComponent } from 'vue';
import DataTable from './DataTable.vue';
import EstimateMark from './EstimateMark.vue';
import Hundred from './marks/Hundred.vue';
import FigureText from './ui/FigureText.vue';
import MoneyText from './MoneyText.vue';
import RowNotes from './RowNotes.vue';
import StateBlock from './StateBlock.vue';
import { formatDate, formatFacts, formatList, formatNumber } from '../lib/format.js';
import { formatPercent } from '../lib/money.js';
import { isAvailable, isEstimate, unavailableText } from '../lib/metric.js';
import { decimalsFor, metricColumns, rowKey, rowLabel, totalIsASum } from '../lib/analysis.js';
import { useI18n } from '../i18n/index.js';

/* ECharts is only pulled in when a chart is actually asked for; a table view never loads it. */
const AnalysisChart = defineAsyncComponent(() => import('./AnalysisChart.vue'));

const props = defineProps({
    /** The engine's `data` envelope: { rows, totals, metrics, total_groups }. */
    result: { type: Object, default: null },
    /** The engine's `meta`: companies, range, currency, tax, grain, sources, definitions. */
    meta: { type: Object, default: null },
    /** 'table' | 'bar' | 'line' | 'area' | 'donut' */
    view: { type: String, default: 'table' },
    sort: { type: String, default: null },
    direction: { type: String, default: 'desc' },
    loading: { type: Boolean, default: false },
    error: { type: Boolean, default: false },
    /** What became of the request, as `useResource` names it. A panel that was refused said nothing at all. */
    state: { type: String, default: null },
    /** Hide the conditions footer where the surrounding page already states them. */
    conditions: { type: Boolean, default: true },
    chartHeight: { type: Number, default: 260 },
    /** An answer of one row is written as figures with their names instead of a table of one line. */
    figures: Boolean,
    /** What the piece it stands in is called. A name that says which figure is drawn is not said again over the drawing, only its currency. */
    under: { type: String, default: '' },
});

/*
 * `drill` is gone, and it is worth saying why rather than leaving a gap.
 *
 * It was declared, emitted from a button rendered on every grouped row label, and bound
 * by none of the four screens that mount this component — the Explorer, the Statistics
 * Centre, the Reports Centre and a dashboard widget. So every one of those rows drew a
 * dash-underlined label with a hover colour, and clicking it did nothing at all: an
 * affordance the reader is offered and the product does not honour, which is worse than
 * the invisible kind of dead event. `RankingPanel` has a drilldown that works and is
 * where that behaviour lives today.
 *
 * Reinstating one here means adding the handler and the affordance in the same change.
 */
const emit = defineEmits(['sort', 'retry']);

const { t, locale } = useI18n();

const refused = computed(() => {
    if (['error', 'forbidden', 'off', 'offline'].includes(props.state)) return props.state;

    return props.error ? 'error' : null;
});

const rows = computed(() => props.result?.rows ?? []);
const currency = computed(() => props.meta?.currency ?? null);
const currencyDecimals = computed(() => props.meta?.currency_decimals ?? 2);
const grain = computed(() => props.meta?.grain ?? null);
const orderNote = computed(() => props.meta?.order_note?.[locale.value === 'ar' ? 'ar' : 'en'] ?? null);
const grouped = computed(() => (props.meta?.dimensions ?? []).length > 0);

/** The first column names what each row is: the grouping, or the period for a series. */
const labelColumn = computed(() => ({
    key: '__label',
    label: grouped.value
        ? formatFacts([grain.value && t('explorer.period'), ...(props.meta?.dimensions ?? []).map((id) => t(`dimension.${id}`))], locale.value)
        : t('explorer.period'),
    sortable: true,
    align: 'start',
}));

/*
 * The first column orders the rows by what they are, and the engine has two words for that: the days of a
 * series, and the names of anything else. Every page that shows an answer asks in those words.
 */
const ownOrder = computed(() => (grain.value ? 'time' : 'label'));
const sortedColumn = computed(() => (['time', 'label'].includes(props.sort) ? labelColumn.value.key : props.sort));

/*
 * The currency, said once.
 *
 * Every money figure in an answer is converted to one reporting currency, so repeating the
 * code on each of a hundred cells is ink that carries no information — and it costs enough
 * width to push the last column out of view. The code moves into the column heading instead,
 * where it is read once and still read before any figure under it. Where an answer somehow
 * mixes currencies the per-cell code comes back, because then it is information again.
 */
const uniformCurrency = computed(() => {
    const codes = new Set();
    const collect = (metrics) => Object.values(metrics ?? {}).forEach((metric) => {
        if (metric?.currency) codes.add(metric.currency);
    });
    rows.value.forEach((row) => collect(row.metrics));
    collect(props.result?.totals);

    if (codes.size > 1) return null;

    return codes.values().next().value ?? currency.value ?? null;
});

const columns = computed(() =>
    [labelColumn.value, ...metricColumns(props.result, props.meta, locale.value)].map((column) =>
        column.kind === 'money' && uniformCurrency.value
            ? { ...column, name: column.label, label: `${column.label} (${uniformCurrency.value})` }
            : { ...column, name: column.label },
    ),
);

/** What a row is called: its period, its group, or both where the answer has both. */
const nameOf = (row) => formatFacts([
    row.bucket && formatDate(row.bucket, locale.value),
    (!row.bucket || Object.keys(row.labels ?? {}).length > 0) && rowLabel(row, { meta: props.meta, locale: locale.value }),
], locale.value);

/*
 * DataTable takes flat rows keyed by column, so the engine's rows are adapted here rather
 * than a second table being written. The metric envelope is passed through untouched: the
 * cell renders its state, not a number pulled out of it.
 */
const tableRows = computed(() =>
    rows.value.map((row, index) => {
        const flat = {
            id: rowKey(row, index),
            __label: nameOf(row),
            __keys: row.keys && Object.keys(row.keys).length ? row.keys : null,
        };
        Object.entries(row.metrics ?? {}).forEach(([id, metric]) => {
            flat[id] = metric;
        });
        return flat;
    }),
);

/*
 * A total under a single row repeats it word for word, which teaches a reader to skip the
 * total row everywhere else. It only appears once there is something to add up.
 */
const totalsRow = computed(() => {
    const totals = props.result?.totals;
    if (!totals || Object.keys(totals).length === 0 || rows.value.length < 2) return null;
    return { id: '__totals', __label: t('explorer.total'), ...totals };
});

/*
 * The grouping a chart splits into series, when the answer is bucketed by time as well.
 *
 * The engine lists its groupings outermost first, and that outermost one is the split the
 * reader asked for; any inner grouping stays in the table, because a chart that nested two
 * of them would need a legend nobody could read.
 */
const splitDimension = computed(() => props.meta?.dimensions?.[0] ?? null);

/*
 * Whether this page holds every group the answer has.
 *
 * `total_groups` counts the groups the engine found; `rows` is the page it returned. The
 * chart needs to know, because a stacked bar on page one of two shows a month short by
 * whatever is on page two.
 */
const wholeAnswer = computed(() => {
    const groups = props.result?.total_groups;
    return typeof groups !== 'number' || rows.value.length >= groups;
});

/** The metric a chart plots: the sort column when it is one, else the first figure. */
const plotted = computed(() => {
    const metrics = props.result?.metrics ?? [];
    if (props.sort && metrics.includes(props.sort)) return props.sort;
    return metrics[0] ?? null;
});

const plottedDefinition = computed(() =>
    (props.meta?.definitions ?? []).find((definition) => definition.id === plotted.value) ?? null,
);

/*
 * What the chart is a chart of.
 *
 * A line with no caption is a shape, not a figure: the axis prints 1.8M and leaves the
 * reader to guess whether that is dinars, orders or units. The measure is named above the
 * plot, with its currency where it has one, so the chart can be read on its own — and
 * screenshotted, printed or quoted on its own.
 */
const plottedLabel = computed(() => {
    if (!plottedDefinition.value) return '';
    const label = locale.value === 'ar' ? plottedDefinition.value.label_ar : plottedDefinition.value.label;
    const money = plottedDefinition.value.value_type === 'money';

    if (label && props.under.includes(label)) return money ? uniformCurrency.value ?? '' : '';

    return money && uniformCurrency.value ? t('app.inCurrency', { label, currency: uniformCurrency.value }) : label;
});

/** The figures on show, for the notes beneath: every column of a table, and the one that a chart draws. */
const shown = computed(() =>
    columns.value
        .slice(1)
        .filter((column) => props.view === 'table' || column.key === plotted.value)
        .map((column) => ({
            label: column.name,
            total: props.result?.totals?.[column.key] ?? null,
            of: (row) => row.metrics?.[column.key] ?? null,
        })),
);

/** Columns whose total was recounted over the whole set rather than added up. */
const recounted = computed(() =>
    columns.value
        .filter((column) => column.definition && !totalIsASum(column.definition))
        .map((column) => column.label),
);

const truncated = computed(() => {
    const total = props.result?.total_groups ?? 0;
    return grouped.value && total > rows.value.length ? total : 0;
});

/** The one share among the figures of a single row that lies between nought and a hundred. */
const shareColumn = computed(() => columns.value.slice(1).find(({ key, kind }) => { const one = tableRows.value[0]?.[key]; return kind === 'percent' && isAvailable(one) && Number(one.value) >= 0 && Number(one.value) <= 100; })?.key ?? null);

const sources = computed(() => {
    const described = props.meta?.sources ?? {};
    return Object.values(described).map((source) => (locale.value === 'ar' ? source.ar : source.en));
});

/** Whether some gap of this table has more to say than its cell. */
const hasReasons = computed(() => shown.value.some(({ of }) => rows.value.some((row) => { const metric = of(row); return metric && !isAvailable(metric) && metric.detail; })));

function cellText(metric, column) {
    // The whole reason stands once under the table, with the names of the rows it is true of.
    if (!isAvailable(metric)) return metric?.detail ? t(`metric.reason.${metric.reason}`, {}, t('metric.unavailable')) : unavailableText(metric, t, locale.value);
    if (column.kind === 'percent') return formatPercent(metric.value, { locale: locale.value });
    return formatNumber(metric.value, {
        locale: locale.value,
        decimals: decimalsFor(metric, column.definition, currencyDecimals.value),
    });
}

function onSort(event) {
    emit('sort', event.sort === labelColumn.value.key ? { ...event, sort: ownOrder.value } : event);
}
</script>

<template>
    <div class="analysis">
        <StateBlock v-if="refused" :state="refused" @retry="emit('retry')" />
        <StateBlock v-else-if="loading && !result" state="loading" :rows="5" />

        <template v-else-if="result">
            <p v-if="view !== 'table' && plotted && plottedLabel" class="t-label plotted">{{ plottedLabel }}</p>

            <AnalysisChart
                v-if="view !== 'table' && plotted"
                :kind="view"
                :rows="rows"
                :metric="plotted"
                :definition="plottedDefinition"
                :currency="currency"
                :currency-decimals="currencyDecimals"
                :grain="grain"
                :dimension="splitDimension"
                :complete="wholeAnswer"
                :meta="meta"
                :label="plottedDefinition ? (locale === 'ar' ? plottedDefinition.label_ar : plottedDefinition.label) : ''"
                :height="chartHeight"
            />

            <!-- One row under a head of columns is figures with their names: they are written so, each as large as it deserves. -->
            <div v-else-if="figures && tableRows.length === 1" class="figures-of">
                <p v-if="grouped" class="figures-of__whose"><bdi>{{ tableRows[0].__label }}</bdi></p>
                <dl>
                    <div v-for="column in columns.slice(1)" :key="column.key" :class="{ 'figures-of__none': !isAvailable(tableRows[0][column.key]), 'figures-of__share': column.key === shareColumn }">
                        <dt>{{ column.name }}</dt>
                        <dd class="big"><FigureText :metric="tableRows[0][column.key]" :kind="column.kind" /></dd>
                        <!-- A share of a hundred is drawn as one, in rings where it is an estimate. -->
                        <dd v-if="column.key === shareColumn" class="figures-of__drawn"><Hundred :value="tableRows[0][column.key].value" :label="column.name" :open="isEstimate(tableRows[0][column.key])" :across="25" /></dd>
                    </div>
                </dl>
            </div>

            <DataTable
                v-else
                :columns="columns"
                :rows="tableRows"
                :totals="totalsRow"
                :totals-label="t('explorer.total')"
                :sort="sortedColumn"
                :direction="direction"
                :empty-text="t('explorer.noRows')"
                @sort="onSort"
            >
                <template #cell-__label="{ row }">
                    <bdi>{{ row.__label }}</bdi>
                </template>

                <template v-for="column in columns.slice(1)" #[`cell-${column.key}`]="{ row }" :key="column.key">
                    <MoneyText
                        v-if="column.kind === 'money'"
                        :metric="row[column.key]"
                        :currency="row[column.key]?.currency ?? currency"
                        :decimals="decimalsFor(row[column.key], column.definition, currencyDecimals)"
                        :show-currency="!uniformCurrency"
                    />
                    <span v-else class="cell">
                        <span class="figure" :class="{ 'figure--missing': !isAvailable(row[column.key]) }">{{ cellText(row[column.key], column) }}</span>
                        <EstimateMark :metric="row[column.key]" />
                    </span>
                </template>
            </DataTable>

            <p v-if="truncated" class="analysis__note">
                {{ t('explorer.showingOf', { shown: rows.length, total: truncated }) }}
            </p>

            <p v-if="recounted.length && grouped && view === 'table' && !(figures && tableRows.length === 1)" class="analysis__note">
                {{ t('explorer.recounted', { columns: formatList(recounted, locale) }) }}
            </p>

            <!-- Boxes and kilograms listed by their number: the order says nothing between the two. -->
            <p v-if="orderNote" class="analysis__note">{{ orderNote }}</p>

            <!-- A cell says why it is empty and a chart only leaves a gap, so there the note says it. -->
            <RowNotes :figures="shown" :rows="rows" :name-of="nameOf" :missing="view !== 'table' || hasReasons || (figures && tableRows.length === 1)" />

            <dl v-if="conditions" class="conditions">
                <div>
                    <dt>{{ t('explorer.period') }}</dt>
                    <dd>
                        <bdi>{{ formatDate(meta?.range?.start, locale) }} – {{ formatDate(meta?.range?.end, locale) }}</bdi>
                    </dd>
                </div>
                <div v-if="currency">
                    <dt>{{ t('explorer.currency') }}</dt>
                    <dd><bdi>{{ currency }}</bdi></dd>
                </div>
                <div v-if="meta?.tax">
                    <dt>{{ t('explorer.tax') }}</dt>
                    <dd>{{ t(`taxPresentation.${meta.tax}`) }}</dd>
                </div>
                <div v-if="sources.length">
                    <dt>{{ t('explorer.source') }}</dt>
                    <dd>{{ sources.join('؛ ') }}</dd>
                </div>
            </dl>
        </template>
    </div>
</template>

<style scoped>
.plotted {
    margin: 0 0 var(--space-2);
    padding-inline-start: var(--space-1);
    color: var(--text-muted);
}
.analysis {
    display: flex;
    flex-direction: column;
    gap: var(--space-2);
}
/* The first figure leads and the others stand under it, side by side where there is room. */
.figures-of__whose { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
.figures-of { display: flex; flex: 1 1 auto; flex-direction: column; }
.figures-of dl { display: flex; flex: 1 1 auto; flex-direction: column; margin: 0; }
.figures-of dl > div { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-3); padding-block: var(--space-2); }
.figures-of dl > :nth-child(n + 3) { border-block-start: 1px solid var(--line); }
.figures-of dt { color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.figures-of dd { margin: 0; font-size: var(--figure-small); }
.figures-of dl > :first-child { display: block; padding-block: 0 var(--space-4); }
.figures-of dl > :first-child dd { font-size: var(--type-5); }
/* Where the tile is taller than its figures the rows share what is left over, and the one drawn stands at the foot. */
.figures-of dl > :not(:first-child, .figures-of__share) { flex: 1 0 auto; align-content: center; }
.figures-of .figures-of__share { order: 1; margin-block-start: auto; }
.figures-of .figures-of__drawn { flex: 1 0 100%; margin-block-start: var(--space-2); }
/* What nobody knows is a quiet word, and not the largest thing in its piece. */
.figures-of .figures-of__none dd { color: var(--text-3); font-size: var(--type-1); font-weight: 400; }
/* The figure keeps its own direction; the mark beside it is a word of the page and follows the page's. */
.cell {
    display: inline-flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    align-items: baseline;
    gap: var(--space-1);
}
.figure {
    font-variant-numeric: tabular-nums;
    direction: ltr;
    unicode-bidi: isolate;
}
.figure--missing {
    color: var(--text-muted);
    font-size: var(--type-0);
    /* Why there is no figure is a sentence, and the cell it stands in never breaks a figure. */
    white-space: normal;
    font-variant-numeric: normal;
    direction: inherit;
}
.analysis__note {
    margin: 0;
    font-size: var(--type-0);
    color: var(--text-muted);
    line-height: var(--leading-body);
}
/*
 * The conditions a figure was computed under. Set small and quiet, but never hidden behind
 * a tooltip: somebody about to quote one of these numbers in a meeting needs to see the
 * period and the currency without hovering.
 */
.conditions {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-1) var(--space-4);
    margin: auto 0 0;
    padding-block-start: var(--space-3);
    font-size: var(--type-0);
    color: var(--text-muted);
}
.conditions > div {
    display: flex;
    gap: var(--space-2);
    align-items: baseline;
    /* On a phone the longest pair is a whole sentence; it takes its own line rather than
       squeezing the three short ones into columns. */
    max-width: 100%;
}
.conditions dt {
    font-weight: var(--weight-word);
    /* "Calculated on" is two words in Arabic, and at 390px the flex row squeezed the label
       until it broke between them — a lone "على" under "محسوب", reading as a stray word in
       the sentence beside it. The label never wraps; the value does. */
    white-space: nowrap;
}
.conditions dd {
    margin: 0;
    min-width: 0;
}
</style>
