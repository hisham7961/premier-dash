<script setup>
/*
 * Whether a report is what it says it is made of: the companies, what translating them did, what was
 * taken out and what the group entered against what is stated, what is owned against what is owed, and
 * each company's books against themselves. What agrees is one line; whatever is left over stands with its figures.
 */
import { computed } from 'vue';
import AmountCell from './AmountCell.vue';
import DataTable from '../DataTable.vue';
import FigureText from '../ui/FigureText.vue';
import GroupReasons from './GroupReasons.vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
import StatusChip from '../StatusChip.vue';
import UiIcon from '../UiIcon.vue';
import { isolateFigures } from '../figureText.js';
import { CHECK_TONES, said } from '../../lib/consolidation.js';
import { formatNumber } from '../../lib/format.js';
import { isAvailable } from '../../lib/metric.js';
import { decimalSign } from '../../lib/money.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ report: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const word = (key, params) => t(`consolidation.agreement.${key}`, params);
const number = (n) => formatNumber(n, { locale: locale.value });

const found = computed(() => props.report.reconciliation);
const agrees = ({ state }) => state.code === 'agrees';

/* ── From the companies to the report. A step that did nothing to any of them has no column. ── */
const isUsed = (side) => found.value.measures.some((one) => !isAvailable(one[side]) || decimalSign(one[side].value) !== 0);
const all = computed(() => found.value.measures.every(agrees));
const steps = computed(() => ['companies', ...['translation', 'eliminations', 'adjustments'].filter(isUsed), 'consolidated', ...(all.value ? [] : ['difference'])]);
const measureColumns = computed(() => [
    { key: 'measure', label: word('measure'), primary: true },
    ...steps.value.map((side) => ({ key: side, label: word(side), numeric: true, figure: side === 'consolidated' })),
    ...(all.value ? [] : [{ key: 'state', label: word('state') }]),
]);
const measures = computed(() => found.value.measures.map((one) => ({ ...one, id: one.measure.code })));
/** Taken out, entered or translated: written with its sign, because it is a step. */
const isStep = (side) => !['companies', 'consolidated'].includes(side);

/** Why something cannot be checked. */
const unknown = computed(() => [...found.value.measures, found.value.balance].flatMap((one) => one.reasons));

/* ── The books of each company ── */
const books = computed(() => found.value.companies.filter(({ company }) => company).map((one) => ({ ...one, id: one.company.id })));
const isStill = computed(() => books.value.every((one) => agrees(one) && one.moved_since.length === 0));
const bookColumns = computed(() => [
    { key: 'company', label: word('company'), primary: true },
    { key: 'books_out_by', label: word('outBy'), numeric: true },
    { key: 'moved_since', label: word('moved'), prose: true },
    { key: 'state', label: word('state') },
]);

const lines = computed(() => (found.value.lines.off > 0
    ? tn('consolidation.agreement.lines.off', found.value.lines.off, { n: number(found.value.lines.off), all: number(found.value.lines.checked) })
    : tn('consolidation.agreement.lines.agree', found.value.lines.checked, { n: number(found.value.lines.checked) })));
</script>

<template>
  <Sheet :title="word('title')" :period="report.currency" :notes="[word('body')]">
    <template #acts><span v-if="all" class="ok"><UiIcon name="done" :size="18" />{{ word('nothingLeft') }}</span></template>
    <SheetPart flush>
      <DataTable :columns="measureColumns" :rows="measures">
        <template #cell-measure="{ row }">{{ said(row.measure, locale) }}</template>
        <template v-for="side in steps" :key="side" #[`cell-${side}`]="{ row }">
          <span v-if="isStep(side) && isAvailable(row[side]) && decimalSign(row[side].value) === 0" class="nought num">0</span>
          <AmountCell v-else :metric="row[side]" :signed="isStep(side)" :show-currency="false" :class="{ off: side === 'difference', end: side === 'consolidated' }" />
        </template>
        <template #cell-state="{ row }"><StatusChip :tone="CHECK_TONES[row.state.code]" :label="said(row.state, locale)" /></template>
      </DataTable>
    </SheetPart>

    <SheetPart :title="word('balance.title')">
      <template #acts><span v-if="agrees(found.balance)" class="ok"><UiIcon name="done" :size="18" />{{ said(found.balance.state, locale) }}</span><StatusChip v-else :tone="CHECK_TONES[found.balance.state.code]" :label="said(found.balance.state, locale)" /></template>
      <dl class="sum">
        <div class="hue-azure"><dt>{{ word('balance.assets') }}</dt><dd class="big"><FigureText :metric="found.balance.assets" :show-currency="false" /></dd></div>
        <span aria-hidden="true">−</span>
        <div class="hue-coral"><dt>{{ word('balance.liabilities') }}</dt><dd class="big"><FigureText :metric="found.balance.liabilities" :show-currency="false" /></dd></div>
        <span aria-hidden="true">{{ agrees(found.balance) ? '=' : found.balance.state.code === 'differs' ? '≠' : '?' }}</span>
        <div class="hue-violet"><dt>{{ word('balance.net_worth') }}</dt><dd class="big"><FigureText :metric="found.balance.net_worth" :show-currency="false" /></dd></div>
        <div v-if="!agrees(found.balance)" class="sum__off"><dt>{{ word('balance.difference') }}</dt><dd class="big"><FigureText :metric="found.balance.difference" :show-currency="false" reason tone="danger" /></dd></div>
      </dl>
    </SheetPart>

    <SheetPart v-if="unknown.length > 0" :title="word('unknown')"><GroupReasons :reasons="unknown" /></SheetPart>

    <SheetPart :title="word('lines.title')">
      <p class="check" :class="{ 'check--off': !agrees(found.lines) }"><UiIcon :name="agrees(found.lines) ? 'done' : 'alert'" :size="18" />{{ isolateFigures(lines) }}</p>
    </SheetPart>

    <SheetPart v-if="books.length > 0" :title="word('books.title')" :flush="!isStill">
      <p v-if="isStill" class="check"><UiIcon name="done" :size="18" />{{ word('books.still') }}</p>
      <DataTable v-else :columns="bookColumns" :rows="books">
        <template #cell-company="{ row }"><bdi>{{ row.company.name }}</bdi></template>
        <template #cell-books_out_by="{ row }"><AmountCell :metric="row.books_out_by" /></template>
        <template #cell-moved_since="{ row }">
          <template v-if="row.moved_since.length === 0">{{ word('notMoved') }}</template>
          <span v-for="one in row.moved_since" v-else :key="one.measure.code" class="moved">{{ said(one.measure, locale) }} <AmountCell :metric="one.by" signed /></span>
        </template>
        <template #cell-state="{ row }"><StatusChip :tone="CHECK_TONES[row.state.code]" :label="said(row.state, locale)" /></template>
      </DataTable>
    </SheetPart>
  </Sheet>
</template>

<style scoped>
.ok, .check { display: inline-flex; align-items: center; gap: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); }
.ok > :first-child, .check > :first-child { flex: none; color: var(--teal-ink); }
.check { margin: 0; font-size: var(--type-2); }
.check--off > :first-child { color: var(--critical); }
.nought { color: var(--text-3); }
.end { font-weight: var(--weight-name); color: var(--text); }
.off { font-weight: var(--weight-name); color: var(--critical); }
.moved { display: block; }
.sum { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-3) var(--space-5); margin: 0; }
.sum > div { padding-inline-start: var(--space-4); border-inline-start: 4px solid var(--hue, var(--critical)); }
.sum > span { font-size: var(--type-5); font-weight: var(--weight-text); line-height: var(--leading-tight); color: var(--text-3); }
.sum dt { font-size: var(--type-1); color: var(--text-2); }
.sum dd { margin: 0; font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); }
@media (max-width: 640px) { .sum { display: grid; } .sum > span { display: none; } }
</style>
