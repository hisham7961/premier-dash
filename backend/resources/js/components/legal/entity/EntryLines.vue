<script setup>
/* Lines out of a company's books, one below the other: the day, the account, and the side each is on. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import { amount } from '../../../lib/entityWords.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ lines: { type: Array, required: true } });

const { t, locale } = useI18n();
const columns = computed(() => [
    { key: 'date', label: t('legal.shared.date'), nowrap: true },
    { key: 'account', label: t('legal.books.account'), primary: true },
    { key: 'debit', label: t('legal.books.debit'), numeric: true },
    { key: 'credit', label: t('legal.books.credit'), numeric: true },
]);
/** The side a line is not on is left empty. */
const figure = (value, currency) => (/^0*\.?0*$/.test(value) ? null : amount(value, currency, locale.value));
const rows = computed(() => props.lines.map((one) => ({
    id: one.id ?? one.line,
    date: formatDate(one.date, locale.value),
    account: [one.account_code, one.account_name ?? one.description].filter(Boolean).join(' '),
    debit: figure(one.debit, one.currency), credit: figure(one.credit, one.currency),
})));
</script>

<template>
  <DataTable :columns="columns" :rows="rows">
    <template #cell-account="{ value }"><bdi>{{ value }}</bdi></template>
    <template #cell-debit="{ value }">{{ value ?? '' }}</template>
    <template #cell-credit="{ value }">{{ value ?? '' }}</template>
  </DataTable>
</template>
