<script setup>
/*
 * What each word for the worth of an improvement rests on: what it cost, what is left after that, whose word it is and what else has to be
 * read beside it. Only a word that was said has a row; the days they all count for are said once by the page. The amounts themselves are drawn
 * over the page, and stand here only for what was said before.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import ViewFigure from '../ViewFigure.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { written } from '../../../lib/enterprise/figures.js';

const props = defineProps({
    /** One for each word, or what was said before. */
    values: { type: Array, required: true },
    amounts: Boolean,
    /** The days all of them count for are said already. */
    daysSaid: Boolean,
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.assure.${key}`, values);
const day = (at) => formatDate(at, locale.value);
const figure = (read) => (read?.value ? written(read.value, { t, tn, locale: locale.value }) : word('unread'));
const ground = (one) => word(`grounds.${one.ground.by}`, one.ground.name ? { name: asWritten(sentenceOf(one.ground.name, locale.value)), before: figure(one.ground.before), after: figure(one.ground.after) } : {});

const columns = computed(() => [{ key: 'word', label: word('word'), primary: true }, ...(props.amounts ? [{ key: 'amount', label: word('amount'), sentence: true }] : []), { key: 'cost', label: word('cost'), numeric: true }, { key: 'net', label: word('net'), sentence: true }, { key: 'rests', label: word('restsOn'), sentence: true }]);
const rows = computed(() => props.values.filter((one) => one.version).map((one, at) => ({ id: `${one.kind}-${one.version}-${at}`, one })));
</script>

<template>
  <DataTable :columns="columns" :rows="rows" framed>
    <template #cell-word="{ row }">
      <span class="line">{{ word(`words.${row.one.kind}`) }}</span>
      <span class="line quiet">{{ row.one.by ? word('writtenBy', { name: asWritten(row.one.by), day: day(row.one.at) }) : word('readBy', { day: day(row.one.at) }) }}</span>
    </template>
    <template #cell-amount="{ row }"><ViewFigure :metric="row.one.amount" /></template>
    <template #cell-cost="{ row }"><ViewFigure v-if="row.one.cost_said !== null" :metric="row.one.cost" /><span v-else class="quiet">{{ word('costUnknown') }}</span></template>
    <template #cell-net="{ row }"><ViewFigure v-if="row.one.cost_said !== null" :metric="row.one.net" /></template>
    <template #cell-rests="{ row }">
      <span class="line">{{ ground(row.one) }}</span>
      <span v-if="!daysSaid" class="line quiet">{{ word('span', { from: day(row.one.from_day), to: day(row.one.until_day) }) }}</span>
      <span v-if="row.one.note" class="line quiet">{{ word('noteLine', { text: row.one.note }) }}</span>
      <span v-if="row.one.beside" class="line quiet">{{ word('besideLine', { text: row.one.beside }) }}</span>
    </template>
  </DataTable>
</template>

<style scoped>
.line { display: block; }
.quiet { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
</style>
