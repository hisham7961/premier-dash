<script setup>
/*
 * The money of one way: three cases, cash month by month, and every line it is made of. Profit and cash stand in
 * columns of their own. A month in which an amount is not known has no sum, and that is no nought.
 */
import { computed, ref } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ChartFigure from '../ChartFigure.vue';
import DataTable from '../../DataTable.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import ForecastChart from '../../ForecastChart.vue';
import NothingYet from '../../legal/NothingYet.vue';
import ProjectFigures from '../ProjectFigures.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatBucket, formatNumber, sumDecimalStrings } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sumOf } from '../../../lib/strategy/chances.js';
import { useI18n } from '../../../i18n/index.js';

const BASES = { verified: 'positive', quoted: 'info', observed: 'info', assumed: 'warning' };
const props = defineProps({ shown: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.paper.${key}`, values);
const number = (value) => formatNumber(value, { locale: locale.value });

const ways = computed(() => props.shown.content.alternatives.filter(({ key }) => props.shown.figures.alternatives?.[key]));
const picked = ref(null);
const way = computed(() => ways.value.find(({ key }) => key === picked.value) ?? ways.value.find((one) => one.is_chosen) ?? ways.value[0] ?? null);
const tabs = computed(() => ways.value.map((one) => ({ value: one.key, label: one.title })));
const figures = computed(() => props.shown.figures.alternatives[way.value.key]);
const months = computed(() => figures.value.cases.base.months);
const month = (value) => formatBucket(value, 'month', locale.value);
/** Month nought is the beginning itself and has no month of its own; what is spent then is in the first month's sum. */
const dated = computed(() => months.value.filter((one) => one.month !== null));
const cash = computed(() => dated.value.map((one) => ({ bucket: one.month, value: one.cash_so_far, state: 'estimated' })));

const sum = (amount) => (amount === null ? t('strategy.parts.notKnown') : sumOf({ amount, currency: figures.value.currency }, locale.value));
const MONEY = ['revenue', 'costs', 'profit', 'cash', 'cash_so_far'];
const monthColumns = computed(() => [{ key: 'month', label: word('months.month'), primary: true }, ...MONEY.map((key) => ({ key, label: word(`months.${key}`), numeric: true }))]);
const costsOf = (one) => ([one.variable_cost, one.fixed_cost].includes(null) ? null : sumDecimalStrings([one.variable_cost, one.fixed_cost], 3));
const monthRows = computed(() => months.value.map((one) => ({ id: one.number, month: one.month === null ? word('months.begin') : month(one.month), ...Object.fromEntries(MONEY.map((key) => [key, sum(key === 'costs' ? costsOf(one) : one[key])])) })));

/** Months of a line nobody filled in: those that say so, and those left out between two others. */
function monthsWithout(amounts) {
    const months = Object.keys(amounts).map(Number);
    const known = Object.values(amounts).filter((value) => value !== null && value !== '').length;

    return months.length === 0 ? 0 : Math.max(...months) - Math.min(...months) + 1 - known;
}

/** The months of a line: once, each alike, or as many as there are. */
function spanOf({ amounts, amount, from, to, currency, change_percent: change, change_every: every }) {
    const at = amounts ? Object.entries(amounts).filter(([, value]) => value !== '0') : [];
    // Alike only where no month between them is missing, nought or another amount.
    const isOne = at.length > 0 && new Set(at.map(([, value]) => value)).size === 1 && Number(at.at(-1)[0]) - Number(at[0][0]) + 1 === at.length;
    if (amounts && !isOne) {
        const unknown = monthsWithout(amounts);

        return [tn('strategy.chances.paper.lines.differs', at.length, { n: number(at.length) }), unknown > 0 ? tn('strategy.chances.paper.lines.unknown', unknown, { n: number(unknown) }) : null].filter(Boolean).join(' ');
    }
    const [value, first, last] = amounts ? [at[0][1], Number(at[0][0]), Number(at.at(-1)[0])] : [amount, Number(from), Number(to)];
    const said = value === null || value === undefined ? t('strategy.parts.notKnown') : sumOf({ amount: value, currency }, locale.value);

    if (first === 0 && last === 0) return word('lines.atOnce', { sum: said });

    if (first === last) return word('lines.once', { sum: said, n: number(first) });

    const each = word('lines.each', { sum: said, from: number(first), to: number(last) });

    return !amounts && Number(change ?? 0) !== 0 ? `${each} ${tn('strategy.chances.paper.lines.changes', Number(every ?? 1), { percent: number(change), n: number(every ?? 1) })}` : each;
}
const lineColumns = computed(() => [['name', { primary: true, prose: true }], ['amount', { prose: true }], ['basis'], ['source', { prose: true }]].map(([key, more]) => ({ key, label: word(`lines.${key}`), ...more })));
const lineRows = computed(() => (way.value.plan?.lines ?? []).map((line) => ({ ...line, id: line.key, kind: t(`strategy.parts.project.kinds.${line.kind}`), amount: spanOf(line), source: line.source ? asWritten(line.source) : word('lines.noSource') })));
</script>

<template>
  <CenterRegion :title="word('money')" :subtitle="word('moneyNote')">
    <NothingYet v-if="!way" :text="word('noMoney')" />
    <div v-else class="money">
      <div v-if="ways.length > 1" class="tabs"><SegmentedTabs :options="tabs" :model-value="way.key" :aria-label="word('which')" @update:model-value="picked = $event" /></div>
      <ProjectFigures :key="way.key" :figures="figures" :name="way.title" />
      <ChartFigure :title="word('cashTitle')" :days="{ start: dated[0]?.month, end: dated.at(-1)?.month }" :unit="figures.currency" :method="[word('cashHow'), word('cashEstimate')]">
        <ForecastChart :history="cash" :label="word('cashTitle')" :currency="figures.currency" :currency-decimals="0" grain="month" :height="260" />
      </ChartFigure>
      <FoldedPart :label="word('months.title')"><p class="note">{{ word('months.note') }}</p><DataTable :columns="monthColumns" :rows="monthRows" :most="13" /></FoldedPart>
      <section>
        <h3>{{ word('lines.title') }}</h3>
        <DataTable :columns="lineColumns" :rows="lineRows" :most="15">
          <template #cell-name="{ row }"><span class="line"><bdi>{{ row.name }}</bdi><small>{{ row.kind }}</small></span></template>
          <template #cell-amount="{ row }">{{ isolateFigures(row.amount) }}</template>
          <template #cell-basis="{ row }"><StatusChip :tone="BASES[row.basis]" :label="t(`strategy.parts.project.bases.${row.basis}`)" /></template>
        </DataTable>
      </section>
    </div>
  </CenterRegion>
</template>

<style scoped>
.money { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.money h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: 500; }
.tabs { max-width: 100%; overflow-x: auto; }
.note { margin: 0 0 var(--space-2); max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.line { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; font-weight: 500; overflow-wrap: anywhere; }
.line small { font-size: var(--type-1); font-weight: 400; color: var(--text-muted); }
</style>
