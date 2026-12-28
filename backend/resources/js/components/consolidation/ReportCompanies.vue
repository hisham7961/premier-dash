<script setup>
/*
 * Whose books are in a report and how much of each could be read: how it is taken in, when its books
 * were last read, which of its accounts have a place, and what is still open between it and the others.
 */
import { computed } from 'vue';
import AmountCell from './AmountCell.vue';
import DataTable from '../DataTable.vue';
import FigureStrip from '../FigureStrip.vue';
import GroupReasons from './GroupReasons.vue';
import PageSection from '../PageSection.vue';
import RowList from '../legal/RowList.vue';
import { isolateFigures } from '../figureText.js';
import { asCell, said } from '../../lib/consolidation.js';
import { formatDate, formatDateTime, formatList, formatNumber } from '../../lib/format.js';
import { decimalsOf, formatPercent } from '../../lib/money.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ report: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const word = (key, params) => t(`consolidation.coverage.${key}`, params);
const number = (n) => formatNumber(n, { locale: locale.value });
const percent = (share) => formatPercent(share, { locale: locale.value, decimals: decimalsOf(share, 0) });

const coverage = computed(() => props.report.coverage);
const counted = (n) => ({ state: 'ok', value: String(n) });
const figures = computed(() => [
    { key: 'companies', label: word('companies'), kind: 'count', metric: counted(props.report.companies.filter((one) => one.counts).length), note: word('ofCompanies', { n: number(props.report.companies.length) }) },
    { key: 'placed', label: word('placed'), kind: 'count', metric: counted(coverage.value.accounts.placed), note: word(coverage.value.accounts.by === 'accounts' ? 'ofAccounts' : 'byTypes', { n: number(coverage.value.accounts.count) }) },
    { key: 'pairs', label: word('pairs'), kind: 'count', metric: counted(coverage.value.pairs) },
]);

/** What is still open between one company and the others, each count only where there is one. */
function dealings(of) {
    const open = ['verified', 'waiting', 'changed', 'left_in'].filter((what) => of?.[what] > 0).map((what) => word(`dealings.${what}`, { n: number(of[what]) }));

    return open.length > 0 ? word('dealt', { list: formatList(open, locale.value) }) : null;
}

const LISTS = ['not_placed', 'without_a_type', 'beside'];

const rows = computed(() => props.report.companies.filter(({ company }) => company).map((one) => ({
    key: one.company.id,
    name: one.company.name,
    about: [
        one.left_out ? null : formatList([asCell(one.method, locale.value), one.ownership ? word('owned', { share: percent(one.ownership) }) : null], locale.value),
        one.counted_from && one.counted_from !== props.report.period.from ? word('countedFrom', { on: formatDate(one.counted_from, locale.value) }) : null,
        one.books_read_at ? word('read', { currency: one.currency, on: formatDateTime(one.books_read_at, locale.value) }) : null,
        one.year_end ? word('yearEnd', { on: formatDate(one.year_end, locale.value) }) : null,
        one.accounts ? tn('consolidation.coverage.accounts', one.accounts.count, { placed: number(one.accounts.placed), n: number(one.accounts.count) }) : null,
        dealings(one.dealings),
    ],
    state: word(one.counts ? (one.is_complete ? 'complete' : 'incomplete') : 'leftOut'),
    tone: one.is_complete ? (one.counts ? 'positive' : 'neutral') : 'warning',
    reasons: [...(one.left_out ? [one.left_out] : []), ...one.reasons],
    lists: LISTS.map((what) => ({ what, accounts: (one.accounts?.[what] ?? []).map((account, at) => ({ ...account, id: at })) })).filter(({ accounts }) => accounts.length > 0),
})));

const accountColumns = computed(() => [
    { key: 'code', label: word('code'), mono: true },
    { key: 'name', label: word('account'), primary: true },
    { key: 'type', label: word('type') },
    { key: 'amount', label: word('amount'), numeric: true },
]);
</script>

<template>
  <PageSection v-if="coverage" :title="word('title')" :subtitle="word('body')"><FigureStrip :figures="figures" /></PageSection>

  <PageSection :title="word('each')">
    <RowList :rows="rows">
      <template #within="{ row }">
        <GroupReasons v-if="row.reasons.length > 0" :reasons="row.reasons" class="why" />
        <details v-for="list in row.lists" :key="list.what" class="accounts">
          <summary>{{ isolateFigures(tn(`consolidation.coverage.${list.what}`, list.accounts.length, { n: number(list.accounts.length) })) }}</summary>
          <DataTable :columns="accountColumns" :rows="list.accounts">
            <template #cell-type="{ value }">{{ said(value, locale) ?? word('noType') }}</template>
            <template #cell-amount="{ value }"><AmountCell :metric="value" /></template>
          </DataTable>
        </details>
      </template>
    </RowList>
  </PageSection>
</template>

<style scoped>
.why { margin-block-start: var(--space-2); }
.accounts { margin-block-start: var(--space-2); font-size: var(--type-1); }
.accounts summary { width: fit-content; padding-block: var(--space-1); font-weight: 500; color: var(--brand-ink); cursor: pointer; }
</style>
