<script setup>
/*
 * What changed rules would come to for one company: all of it, each tax that moves, each rule, and the
 * changes nobody can put an amount on with the reason. Under each tax two bars: what it comes to now, and hatched what it would come to.
 *
 * The last list is as much an answer as the figure. A changed limit or penalty has an unknown cost, and
 * without its line the figure above would read as the whole of it.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FigureValue from '../../FigureValue.vue';
import FigureText from '../../ui/FigureText.vue';
import NoteLine from '../../ui/NoteLine.vue';
import Pair from '../../marks/Pair.vue';
import RowList from '../RowList.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDate, formatDateRange } from '../../../lib/format.js';
import { figureNotes } from '../../../lib/figureNotes.js';
import { isAvailable } from '../../../lib/metric.js';
import { rateText } from '../../../lib/legalSources.js';
import { figuresAreSupposed } from '../../../composables/useEstimates.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `figure` of `/legal/changes/{id}/impact`, or of one company of a version's impact. */
    figure: { type: Object, required: true },
    label: { type: String, default: '' },
    /** The rules as the page around it names them, by version. */
    named: { type: Map, default: () => new Map() },
});

const { t, locale } = useI18n();
const span = ({ from, to }) => formatDateRange(from, to, locale.value);
const taxes = computed(() => props.figure.taxes ?? []);
const onSales = computed(() => taxes.value.every((one) => one.on_sales));
const over = computed(() => t(onSales.value ? 'legal.change.costOver' : 'legal.change.costOn', { period: span(props.figure.period) }));
/** What the total rests on, or why there is none, under it. */
const saidAlready = figuresAreSupposed();
const notes = computed(() => figureNotes([{ label: props.label, metric: props.figure.total }], { t, locale: locale.value, basis: !saidAlready }).map(({ text }) => text));
const ofOnePeriod = computed(() => new Set(taxes.value.map(({ period }) => span(period))).size < 2);

const byTax = computed(() => [
    { key: 'tax', label: t('legal.change.costTax'), primary: true, prose: true },
    ...(ofOnePeriod.value ? [] : [{ key: 'period', label: t('legal.change.costPeriod') }]),
    { key: 'now', label: t('legal.change.costNow'), numeric: true, align: 'end' },
    { key: 'then', label: t('legal.change.costThen'), numeric: true, align: 'end' },
    { key: 'difference', label: t('legal.change.difference'), numeric: true, align: 'end' },
]);

const rules = computed(() => {
    const rows = props.figure.rules ?? [];
    const often = (row) => rows.filter((one) => one.rule_version_id === row.rule_version_id).length > 1;

    // A rule of a country about the taxes of its parts moves several of them, and each line says which.
    return rows.map((row) => ({ ...row, key: `${row.rule_version_id}:${row.tax}:${row.place?.id}`, in: often(row) ? asWritten(inLocale(row.place, 'name', locale.value)) : null }));
});
/** A relief has no rate, so its columns are not called one. */
const haveRates = computed(() => rules.value.every((row) => row.rate_now || row.rate_proposed));
const byRule = computed(() => [
    { key: 'rule', label: t('legal.change.rule'), primary: true, prose: true },
    { key: 'was', label: t(haveRates.value ? 'legal.change.rateNow' : 'legal.change.costNow'), numeric: true, align: 'end' },
    { key: 'is', label: t(haveRates.value ? 'legal.change.rateThen' : 'legal.change.costThen'), numeric: true, align: 'end' },
    { key: 'base', label: t(onSales.value ? 'legal.change.base' : 'legal.change.costBase'), numeric: true, align: 'end' },
    { key: 'difference', label: t('legal.change.difference'), numeric: true, align: 'end' },
]);

const nameOf = (row) => inLocale(props.named.get(row.rule_version_id), 'title', locale.value) ?? inLocale(row, 'title', locale.value) ?? row.rule_key;
const wording = (said, rate) => saidIn(said, locale.value) ?? (rate == null ? t('legal.change.costNone') : rateText(rate, locale.value));

const without = computed(() => (props.figure.without_an_amount ?? []).map((row) => ({
    key: `${row.rule_version_id}`,
    name: nameOf(row),
    about: [saidIn(row.why, locale.value)],
    state: saidIn(row.move, locale.value),
    tone: 'neutral',
})));
</script>

<template>
  <div class="cost">
    <!-- Where several companies stand under one another, the total is a line of its company and not a lead. -->
    <slot name="total">
      <div class="cost__total">
        <h3>{{ label }}</h3>
        <p class="big"><FigureText :metric="figure.total" /></p>
        <NoteLine v-if="notes.length > 0" class="cost__note" :notes="notes" />
        <p class="cost__note">{{ isolateFigures(over) }}</p>
      </div>
    </slot>
    <p v-if="figure.law_of" class="cost__note">{{ isolateFigures(t('legal.change.costLaw', { day: formatDate(figure.law_of, locale) })) }}</p>

    <div v-if="taxes.length > 0" class="cost__table">
      <DataTable :columns="byTax" :rows="taxes.map((one) => ({ ...one, key: `${one.tax}:${one.place.id}` }))" row-key="key">
        <template #cell-tax="{ row }">{{ t('legal.change.costTaxIn', { tax: asWritten(inLocale(row, 'label', locale)), place: asWritten(inLocale(row.place, 'name', locale)) }) }}<Pair v-if="isAvailable(row.now) && isAvailable(row.then)" class="cost__pair" :now="row.then.value" :before="row.now.value" hue="coral" open /></template>
        <template #cell-period="{ value }">{{ isolateFigures(span(value)) }}</template>
        <template #cell-now="{ value }"><FigureValue :metric="value" /></template>
        <template #cell-then="{ value }"><FigureValue :metric="value" /></template>
        <template #cell-difference="{ value }"><FigureValue :metric="value" signed /></template>
      </DataTable>
    </div>

    <template v-if="rules.length > 0">
      <div class="cost__table">
        <DataTable :columns="byRule" :rows="rules" row-key="key">
          <template #cell-rule="{ row }"><bdi>{{ nameOf(row) }}</bdi><span v-if="row.in" class="cost__move">{{ row.in }}</span><span v-if="row.move && row.move.code !== 'changes'" class="cost__move">{{ saidIn(row.move, locale) }}</span></template>
          <template #cell-was="{ row }">{{ isolateFigures(wording(row.said_now, row.rate_now)) }}</template>
          <template #cell-is="{ row }">{{ isolateFigures(wording(row.said_proposed, row.rate_proposed)) }}</template>
          <template #cell-base="{ value }"><FigureValue :metric="value" /></template>
          <template #cell-difference="{ value }"><FigureValue :metric="value" signed /></template>
        </DataTable>
      </div>
      <p v-if="rules.some((row) => row.by_itself)" class="cost__note">{{ t('legal.change.costAlone') }}</p>
    </template>

    <section v-if="without.length > 0">
      <h3 class="cost__head">{{ t('legal.change.costWithout') }}</h3>
      <RowList :rows="without" />
    </section>
  </div>
</template>

<style scoped>
.cost { display: grid; gap: var(--space-3); min-width: 0; }
.cost__total h3 { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-text); color: var(--text-2); }
.cost__total .big { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); overflow-wrap: anywhere; }
.cost__pair { max-inline-size: 280px; margin-block-start: var(--space-2); }
.cost__head { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.cost__note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.cost__move { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
@media (min-width: 641px) {
    .cost__table { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
}
</style>
