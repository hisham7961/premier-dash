<script setup>
/*
 * Whose books are in a report and how much of each could be read: how much of it the group owns, when its books
 * were last read, which of its accounts have a place, and what is still open between it and the others.
 */
import { computed } from 'vue';
import AmountCell from './AmountCell.vue';
import DataTable from '../DataTable.vue';
import GroupReasons from './GroupReasons.vue';
import HeldCompanies from './HeldCompanies.vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
import StatusChip from '../StatusChip.vue';
import { isolateFigures } from '../figureText.js';
import { asCell, said } from '../../lib/consolidation.js';
import { formatDate, formatDateTime, formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ report: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const word = (key, params) => t(`consolidation.coverage.${key}`, params);
const number = (n) => formatNumber(n, { locale: locale.value });

const coverage = computed(() => props.report.coverage);
/** How much of the books is in it, each said against the whole it is of. */
const measures = computed(() => (coverage.value ? [
    { key: 'companies', label: word('companies'), of: props.report.companies.filter((one) => one.counts).length, all: word('ofCompanies', { n: number(props.report.companies.length) }) },
    { key: 'placed', label: word('placed'), of: coverage.value.accounts.placed, all: word(coverage.value.accounts.by === 'accounts' ? 'ofAccounts' : 'byTypes', { n: number(coverage.value.accounts.count) }) },
    { key: 'pairs', label: word('pairs'), of: coverage.value.pairs, all: null },
] : []));

const OPEN = [['verified', 'teal'], ['waiting', 'amber'], ['changed', 'coral'], ['left_in', 'graphite']];
const LISTS = ['not_placed', 'without_a_type', 'beside'];

const rows = computed(() => props.report.companies.filter(({ company }) => company).map((one) => ({
    key: one.company.id,
    name: one.company.name,
    mark: one.currency,
    share: one.left_out ? undefined : one.ownership,
    out: !one.counts,
    says: [
        one.left_out ? null : asCell(one.method, locale.value),
        one.counted_from && one.counted_from !== props.report.period.from ? word('countedFrom', { on: formatDate(one.counted_from, locale.value) }) : null,
        one.books_read_at ? word('readOn', { on: formatDateTime(one.books_read_at, locale.value) }) : null,
        one.year_end ? word('yearEnd', { on: formatDate(one.year_end, locale.value) }) : null,
        one.accounts ? tn('consolidation.coverage.accounts', one.accounts.count, { placed: number(one.accounts.placed), n: number(one.accounts.count) }) : null,
    ].map((words) => (words === null ? null : isolateFigures(words))),
    state: one.counts ? (one.is_complete ? null : word('incomplete')) : word('leftOut'),
    tone: one.counts ? 'warning' : 'neutral',
    // What is still open between it and the others: a document can wait and still be in the figures, so these are no parts of one whole.
    dealings: OPEN.filter(([what]) => one.dealings?.[what] > 0).map(([what, hue]) => ({ key: what, hue, words: word(`dealings.${what}`, { n: number(one.dealings[what]) }) })),
    reasons: [...(one.left_out ? [one.left_out] : []), ...one.reasons],
    lists: LISTS.map((what) => ({ what, accounts: (one.accounts?.[what] ?? []).map((account, at) => ({ ...account, id: at })) })).filter(({ accounts }) => accounts.length > 0),
})));

/* What a company this reader does not hold lacks is counted in the lead, so it is named here, without the name of the company. */
const notYours = computed(() => props.report.companies.filter(({ company }) => !company).flatMap((one) => [...(one.left_out ? [one.left_out] : []), ...one.reasons]));
const accountColumns = computed(() => [
    { key: 'code', label: word('code'), mono: true },
    { key: 'name', label: word('account'), primary: true },
    { key: 'type', label: word('type') },
    { key: 'amount', label: word('amount'), numeric: true },
]);
</script>

<template>
  <Sheet :title="word('each')">
    <template v-if="measures.length > 0" #acts>
      <dl class="covers"><div v-for="one in measures" :key="one.key"><dt>{{ one.label }}</dt><dd><b class="num">{{ number(one.of) }}</b><small v-if="one.all">{{ isolateFigures(one.all) }}</small></dd></div></dl>
    </template>
    <SheetPart>
      <HeldCompanies :label="word('each')" :items="rows">
        <template #acts="{ item }"><StatusChip v-if="item.state" :tone="item.tone" :label="item.state" /></template>
        <template #under="{ item }">
          <p v-if="item.dealings.length > 0" class="open"><span class="open__of">{{ word('dealtWith') }}</span><span v-for="one in item.dealings" :key="one.key" :class="`hue-${one.hue}`">{{ isolateFigures(one.words) }}</span></p>
          <GroupReasons v-if="item.reasons.length > 0" :reasons="item.reasons" class="why" />
          <details v-for="list in item.lists" :key="list.what" class="accounts">
            <summary>{{ isolateFigures(tn(`consolidation.coverage.${list.what}`, list.accounts.length, { n: number(list.accounts.length) })) }}</summary>
            <DataTable :columns="accountColumns" :rows="list.accounts">
              <template #cell-type="{ value }">{{ said(value, locale) ?? word('noType') }}</template>
              <template #cell-amount="{ value }"><AmountCell :metric="value" /></template>
            </DataTable>
          </details>
        </template>
      </HeldCompanies>
    </SheetPart>
    <SheetPart v-if="notYours.length > 0" :title="t('consolidation.notYours')"><GroupReasons :reasons="notYours" /></SheetPart>
  </Sheet>
</template>

<style scoped>
.covers { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin: 0; }
.covers dt { font-size: var(--type-1); color: var(--text-2); }
.covers dd { display: flex; align-items: baseline; gap: var(--space-2); margin: 0; }
.covers b { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.covers small { font-size: var(--type-1); color: var(--text-3); }
.open { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-4); margin: var(--space-3) 0 0; font-size: var(--type-1); }
.open__of { color: var(--text-3); }
.open > span:not(.open__of) { display: inline-flex; align-items: center; gap: var(--space-2); font-weight: var(--weight-word); }
.open > span:not(.open__of)::before { content: ''; inline-size: 10px; block-size: 10px; border-radius: var(--corner-mark); background: var(--hue); }
.why { margin-block-start: var(--space-4); }
.accounts { margin-block-start: var(--space-3); font-size: var(--type-1); }
.accounts summary { inline-size: fit-content; padding-block: var(--space-2); font-weight: var(--weight-word); cursor: pointer; }
</style>
