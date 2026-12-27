<script setup>
/* The five words for what an improvement is worth, beside each other and never added. A loss stands as large as what was won. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import RowList from '../../legal/RowList.vue';
import ViewFigure from '../ViewFigure.vue';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { written } from '../../../lib/enterprise/figures.js';

const props = defineProps({ /** One for each word, or what was said before. */ values: { type: Array, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.assure.${key}`, values);
const day = (at) => formatDate(at, locale.value);
const figure = (read) => (read?.value ? written(read.value, { t, tn, locale: locale.value }) : word('unread'));
const ground = (one) => word(`grounds.${one.ground.by}`, one.ground.name ? { name: sentenceOf(one.ground.name, locale.value), before: figure(one.ground.before), after: figure(one.ground.after) } : {});

const columns = computed(() => [{ key: 'word', label: word('word'), primary: true }, { key: 'amount', label: word('amount'), numeric: true }, { key: 'cost', label: word('cost'), numeric: true }, { key: 'net', label: word('net'), numeric: true }, { key: 'rests', label: word('restsOn'), sentence: true }]);
const rows = computed(() => props.values.map((one, at) => ({ id: `${one.kind}-${one.version ?? 0}-${at}`, one, word: word(`words.${one.kind}`) })));
/** What has to be read beside an amount: why, what else happened, and a ground that moved since. */
const besides = computed(() => props.values.filter((one) => one.note || one.beside || one.moved).map((one, at) => ({
    key: `${one.kind}-${at}`, name: word(`words.${one.kind}`), state: one.moved ? word('movedTo') : null, tone: 'warning',
    about: [one.note ? word('noteLine', { text: one.note }) : null, one.beside ? word('besideLine', { text: one.beside }) : null, one.moved ? `${written(one.moved.amount, { t, tn, locale: locale.value })}, ${day(one.moved.at)}` : null],
})));
</script>

<template>
  <div class="worth">
    <DataTable :columns="columns" :rows="rows" framed>
      <template #cell-amount="{ row }"><ViewFigure v-if="row.one.version" :metric="row.one.amount" /><span v-else class="quiet">{{ word('notYet') }}</span></template>
      <template #cell-cost="{ row }"><ViewFigure v-if="row.one.version && row.one.cost_said !== null" :metric="row.one.cost" /><span v-else-if="row.one.version" class="quiet">{{ word('costUnknown') }}</span></template>
      <template #cell-net="{ row }"><ViewFigure v-if="row.one.version && row.one.cost_said !== null" :metric="row.one.net" /></template>
      <template #cell-rests="{ row }">
        <template v-if="row.one.version">
          <span class="line">{{ ground(row.one) }}</span>
          <span class="line quiet">{{ word('span', { from: day(row.one.from_day), to: day(row.one.until_day) }) }}</span>
          <span class="line quiet">{{ row.one.by ? word('writtenBy', { name: row.one.by, day: day(row.one.at) }) : word('readBy', { day: day(row.one.at) }) }}</span>
        </template>
      </template>
    </DataTable>
    <RowList v-if="besides.length > 0" :rows="besides" />
  </div>
</template>

<style scoped>
.worth { display: grid; gap: var(--space-3); }
.line { display: block; }
.quiet { font-size: var(--type-1); color: var(--text-muted); }
</style>
