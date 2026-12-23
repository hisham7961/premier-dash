<script setup>
/*
 * Whether a report is what it says it is made of: the companies, what translating them did, what was
 * taken out and what the group entered against what is stated, what is owned against what is owed, and
 * each company's books against themselves. Whatever is left over is shown.
 */
import { computed } from 'vue';
import AmountCell from './AmountCell.vue';
import DataTable from '../DataTable.vue';
import FigureStrip from '../FigureStrip.vue';
import GroupReasons from './GroupReasons.vue';
import PageSection from '../PageSection.vue';
import StatusChip from '../StatusChip.vue';
import { isolateFigures } from '../figureText.js';
import { CHECK_TONES, said } from '../../lib/consolidation.js';
import { formatNumber } from '../../lib/format.js';
import { decimalSign } from '../../lib/money.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ report: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const word = (key, params) => t(`consolidation.agreement.${key}`, params);
const number = (n) => formatNumber(n, { locale: locale.value });

const found = computed(() => props.report.reconciliation);

const SIDES = ['companies', 'translation', 'eliminations', 'adjustments', 'consolidated', 'difference'];
const measureColumns = computed(() => [
    { key: 'measure', label: word('measure'), primary: true },
    ...SIDES.map((side) => ({ key: side, label: word(side), numeric: true })),
    { key: 'state', label: word('state') },
]);
const measures = computed(() => found.value.measures.map((one) => ({ ...one, id: one.measure.code })));

const balance = computed(() => ['assets', 'liabilities', 'net_worth', 'difference'].map((key) => ({
    key, label: word(`balance.${key}`), metric: found.value.balance[key], ...(key === 'difference' ? { tone: 'danger' } : {}),
})));

/** Why something cannot be checked, each reason once. */
const unknown = computed(() => {
    const reasons = [...found.value.measures, found.value.balance].flatMap((one) => one.reasons);

    return [...new Map(reasons.map((reason) => [reason.en, reason])).values()];
});

const bookColumns = computed(() => [
    { key: 'company', label: word('company'), primary: true },
    { key: 'books_out_by', label: word('outBy'), numeric: true },
    { key: 'moved_since', label: word('moved'), prose: true },
    { key: 'state', label: word('state') },
]);
const books = computed(() => found.value.companies.filter(({ company }) => company).map((one) => ({ ...one, id: one.company.id })));
</script>

<template>
  <PageSection :title="word('title')" :subtitle="word('body')" framed>
    <DataTable :columns="measureColumns" :rows="measures">
      <template #cell-measure="{ row }">{{ said(row.measure, locale) }}</template>
      <template v-for="side in SIDES" :key="side" #[`cell-${side}`]="{ row }">
        <AmountCell :metric="row[side]" :show-currency="false" :class="{ off: side === 'difference' && decimalSign(row[side]?.value) !== 0 }" />
      </template>
      <template #cell-state="{ row }"><StatusChip :tone="CHECK_TONES[row.state.code]" :label="said(row.state, locale)" /></template>
    </DataTable>
  </PageSection>

  <PageSection :title="word('balance.title')" :subtitle="word('balance.body')">
    <template #actions><StatusChip :tone="CHECK_TONES[found.balance.state.code]" :label="said(found.balance.state, locale)" /></template>
    <FigureStrip :figures="balance" />
  </PageSection>

  <PageSection v-if="unknown.length > 0" :title="word('unknown')"><GroupReasons :reasons="unknown" /></PageSection>

  <PageSection :title="word('lines.title')">
    <template #actions><StatusChip :tone="CHECK_TONES[found.lines.state.code]" :label="said(found.lines.state, locale)" /></template>
    <p class="note">{{ isolateFigures(found.lines.off > 0
      ? tn('consolidation.agreement.lines.off', found.lines.off, { n: number(found.lines.off), all: number(found.lines.checked) })
      : tn('consolidation.agreement.lines.agree', found.lines.checked, { n: number(found.lines.checked) })) }}</p>
  </PageSection>

  <PageSection v-if="books.length > 0" :title="word('books.title')" :subtitle="word('books.body')" framed>
    <DataTable :columns="bookColumns" :rows="books">
      <template #cell-company="{ row }"><bdi>{{ row.company.name }}</bdi></template>
      <template #cell-books_out_by="{ row }"><AmountCell :metric="row.books_out_by" /></template>
      <template #cell-moved_since="{ row }">
        <template v-if="row.moved_since.length === 0">{{ word('notMoved') }}</template>
        <span v-for="one in row.moved_since" v-else :key="one.measure.code" class="moved">{{ said(one.measure, locale) }} <AmountCell :metric="one.by" signed /></span>
      </template>
      <template #cell-state="{ row }"><StatusChip :tone="CHECK_TONES[row.state.code]" :label="said(row.state, locale)" /></template>
    </DataTable>
  </PageSection>
</template>

<style scoped>
.note { margin: 0; max-width: 46rem; font-size: 14px; line-height: 1.7; color: var(--text-muted); }
.off { font-weight: 600; color: var(--danger-text); }
.moved { display: block; }
</style>
