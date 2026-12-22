<script setup>
/* What one file of a company's books holds: why a line of it cannot be read, what it adds up to, and its first lines. */
import { computed, ref } from 'vue';
import DataTable from '../../DataTable.vue';
import FactList from '../FactList.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import { amount, nameOf, textOf } from '../../../lib/entityWords.js';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';
import { useResource } from '../../../composables/useResource.js';

const props = defineProps({
    book: { type: Number, required: true },
    /** Read it without being asked: a file nobody has answered is there to be looked at. */
    start: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const { entityId } = useEntityRecord();
const resource = useResource((signal) => api.book(entityId.value, props.book, signal));
const asked = ref(false);
const it = computed(() => resource.data.value.data);

function look() {
    asked.value = true;
    resource.load();
}
if (props.start) look();

const problems = computed(() => [
    { key: 'line', label: t('legal.books.line'), numeric: true },
    { key: 'column', label: t('legal.books.column') },
    { key: 'why', label: t('legal.shared.why'), primary: true },
]);
const lines = computed(() => [
    { key: 'date', label: t('legal.shared.date'), nowrap: true },
    { key: 'account', label: t('legal.books.account'), primary: true },
    { key: 'debit', label: t('legal.books.debit'), numeric: true },
    { key: 'credit', label: t('legal.books.credit'), numeric: true },
]);
const isNought = (value) => /^0*\.?0*$/.test(value);
const figure = (value, currency) => (isNought(value) ? null : amount(value, currency, locale.value));
const totals = computed(() => it.value.totals.map((one) => ({
    key: one.currency, label: t('legal.books.total', { currency: one.currency }), sentence: true,
    value: t(one.balances ? 'legal.books.balances' : 'legal.books.unequal', {
        debit: amount(one.debit, one.currency, locale.value), credit: amount(one.credit, one.currency, locale.value),
    }),
})));
</script>

<template>
  <UiButton v-if="!asked" size="sm" @click="look">{{ t('legal.books.look') }}</UiButton>
  <ResourceState v-else :resource="resource" :rows="3">
    <DataTable
      v-if="it.problems.length > 0"
      :columns="problems"
      :rows="it.problems.map((one, id) => ({ id, line: formatNumber(one.line, { locale }), column: nameOf(one.column, locale), why: textOf(one, locale) }))"
    />
    <FactList :facts="totals" />
    <DataTable
      v-if="it.lines.length > 0"
      :columns="lines"
      :rows="it.lines.map((one) => ({ id: one.line, date: formatDate(one.date, locale), account: [one.account_code, one.account_name ?? one.description].filter(Boolean).join(' '), debit: figure(one.debit, one.currency), credit: figure(one.credit, one.currency) }))"
    >
      <template #cell-account="{ value }"><bdi>{{ value }}</bdi></template>
      <template #cell-debit="{ value }">{{ value ?? '' }}</template>
      <template #cell-credit="{ value }">{{ value ?? '' }}</template>
    </DataTable>
    <p v-if="it.rows.new > it.lines.length" class="lines__more">{{ t('legal.books.firstLines', { n: formatNumber(it.lines.length, { locale }) }) }}</p>
  </ResourceState>
</template>

<style scoped>
.lines__more { margin: 6px 0 0; font-size: 13px; color: var(--text-muted); }
</style>
