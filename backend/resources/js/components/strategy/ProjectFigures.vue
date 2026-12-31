<script setup>
/*
 * What the feasibility engine made of a project: the plan beside a better and a worse case, what the figures
 * rest on, and what each lever would change. The cases stand side by side and are never drawn into one figure.
 */
import { computed } from 'vue';
import CompareTable from './CompareTable.vue';
import DataTable from '../DataTable.vue';
import FigureValue from '../FigureValue.vue';
import FoldedPart from '../legal/FoldedPart.vue';
import ListNotes from '../legal/ListNotes.vue';
import { formatBucket, formatDate, formatList, formatNumber } from '../../lib/format.js';
import { formatPercent } from '../../lib/money.js';
import { inLocale } from '../../lib/bilingual.js';
import { isAvailable, isRange, unavailableText } from '../../lib/metric.js';
import { isolateFigures } from '../figureText.js';
import { figuresAreSupposed, sayFiguresAreSupposed } from '../../composables/useEstimates.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** What the engine answered: `{ currency, starts_on, months, cases, sensitivity?, discount_rate, rests_on, counts_as_nought, … }`. */
    figures: { type: Object, required: true },
    /** What the project is called, for whoever hears the table. */
    name: { type: String, required: true },
});

/** The months of a plan have not happened: every figure of it is an estimate. That is said once, by the page around it or beneath the grid. */
const saidAbove = figuresAreSupposed();
sayFiguresAreSupposed();

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.parts.project.${key}`, values);
const number = (value) => formatNumber(value, { locale: locale.value });
const LINES = [['net_cash', 'money'], ['lowest_cash', 'money'], ['payback_months', 'decimal'], ['npv', 'money'], ['irr', 'percent'], ['roi', 'percent'], ['profit', 'money'], ['break_even_revenue', 'money']];
const cases = computed(() => ['worst', 'base', 'best'].filter((key) => props.figures.cases?.[key]));
const figureOf = (key, line) => props.figures.cases[key].figures[line];
const month = (metric) => (metric?.meta?.month ? formatBucket(metric.meta.month, 'month', locale.value, { long: true }) : null);

const things = computed(() => cases.value.map((key) => ({ key, name: word(`cases.${key}`), note: props.figures.cases[key].case?.why ?? null })));
const hasFigure = (metric) => isAvailable(metric) || isRange(metric);
const asked = computed(() => LINES.filter(([key]) => cases.value.some((one) => figureOf(one, key))));
/** What tells the cases apart is the grid. A figure that no case has leaves it: its name is said once beneath, with the reason. */
const isKnown = ([key]) => cases.value.some((one) => hasFigure(figureOf(one, key)));
const lines = computed(() => asked.value.filter(isKnown).map(([key, kind]) => ({ key, kind, label: word(`figures.${key}`), note: ['net_cash', 'lowest_cash', 'npv'].includes(key) ? word(`figures.${key}Note`) : null })));
const unknown = computed(() => asked.value.filter((one) => !isKnown(one)).map(([key]) => word(`figures.${key}`)));

/** Said once beneath, whichever cases it is true of. */
const notes = computed(() => {
    const { rests_on: rests, discount_rate: rate, counts_as_nought: nought = [], starts_on: start, months, rates = [] } = props.figures;
    const why = new Set(cases.value.flatMap((key) => LINES.map(([line]) => figureOf(key, line)).filter((one) => one && !isAvailable(one)).map((one) => unavailableText(one, t, locale.value))));

    return [
        saidAbove ? null : word('supposed'),
        tn('strategy.parts.project.runs', months, { from: formatBucket(start, 'month', locale.value, { long: true }) }),
        rests ? word('rests', { of: formatList(Object.entries(rests).map(([basis, count]) => `${word(`bases.${basis}`)} ${number(count)}`), locale.value) }) : null,
        rate ? word('rate', { percent: formatPercent(rate.percent, { locale: locale.value, decimals: Number(rate.percent) % 1 === 0 ? 0 : 2 }), source: rate.source ?? word('noSource') }) : word('noRate'),
        rates.length > 0 ? word('ratesOf', { day: formatDate(rates[0].on ?? start, locale.value) }) : null,
        unknown.value.length > 0 ? `${t('strategy.parts.compare.unknown', { what: formatList(unknown.value, locale.value) })}.` : null,
        ...why,
        ...nought.map((one) => inLocale(one, 'said', locale.value)),
        props.figures.cases_in_order === false ? word('notInOrder') : null,
    ].filter(Boolean);
});

const levers = computed(() => props.figures.sensitivity ?? []);
const steps = computed(() => levers.value[0]?.steps.map(({ change_percent: change }) => change) ?? []);
const columns = computed(() => [
    { key: 'lever', label: word('lever'), primary: true },
    ...steps.value.map((change) => ({ key: `by${change}`, label: formatPercent(change, { locale: locale.value, signed: true, decimals: 0 }), numeric: true, change })),
    { key: 'nought', label: word('noughtAt'), numeric: true, figure: true },
]);
const rows = computed(() => levers.value.map((one) => ({
    id: one.lever, lever: word(`levers.${one.lever}`), nought: one.net_cash_is_nought_at,
    ...Object.fromEntries(one.steps.map((step) => [`by${step.change_percent}`, step.net_cash])),
})));
</script>

<template>
  <div class="project">
    <CompareTable figures :things="things" :lines="lines" :caption="word('caption', { name })">
      <template v-for="line in lines" :key="line.key" #[`cell-${line.key}`]="{ thing }">
        <span class="project__figure">
          <FigureValue :metric="figureOf(thing.key, line.key)" :kind="line.kind" />
          <small v-if="line.key === 'lowest_cash' && month(figureOf(thing.key, line.key))">{{ month(figureOf(thing.key, line.key)) }}</small>
        </span>
      </template>
    </CompareTable>
    <ListNotes :notes="notes" />
    <FoldedPart v-if="rows.length > 0" :label="word('sensitivity')">
      <p class="project__how">{{ word('sensitivityNote') }}</p>
      <DataTable :columns="columns" :rows="rows">
        <template v-for="column in columns.slice(1, -1)" :key="column.key" #[`cell-${column.key}`]="{ row }"><FigureValue :metric="row[column.key]" /></template>
        <template #cell-nought="{ row }">
          <span v-if="isAvailable(row.nought)" class="num">{{ isolateFigures(formatPercent(row.nought.value, { locale, signed: true, decimals: 1 })) }}</span>
          <span v-else>{{ word('noNought') }}</span>
        </template>
      </DataTable>
    </FoldedPart>
  </div>
</template>

<style scoped>
.project { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.project__figure { display: grid; justify-items: start; font-weight: 500; }
.project__figure small { font-size: var(--type-1); font-weight: 400; color: var(--text-3); }
.project__how { margin: 0 0 var(--space-2); max-width: 70ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
