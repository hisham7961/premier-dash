<script setup>
/* Every search that left for the company: its words, where each is from, whom it was put to and what it cost. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import TablePager from '../../TablePager.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { paidOf, whereOf } from '../../../lib/strategy/look.js';
import { asWritten } from '../../../lib/bilingual.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, locale } = useI18n();
const { resource, rows, meta, set } = useStrategyList((ask, params) => ask('/research/searches', { per_page: 10, ...params }), [], { under: 'words' });
const word = (key) => t(`strategy.look.searches.${key}`);

const columns = computed(() => [
    { key: 'words', label: word('words'), prose: true },
    { key: 'origin', label: word('origin'), prose: true },
    { key: 'state', label: word('state'), prose: true },
    { key: 'hits', label: word('hits'), numeric: true },
    { key: 'cost', label: word('cost'), numeric: true },
    { key: 'asked_at', label: word('askedAt') },
]);
const shown = computed(() => rows.value.map((one) => ({
    id: one.id, words: one.words, where: whereOf(one, locale.value),
    origin: one.origin.map((part) => t('strategy.look.plan.from', { text: asWritten(part.text), from: said(part.from, locale.value) })).join('. '),
    state: said(one.state, locale.value), why: said(one.reason, locale.value),
    hits: one.state.code === 'answered' ? formatNumber(one.hits.length, { locale: locale.value }) : '–',
    cost: one.cost === null ? word('free') : paidOf({ [one.currency]: one.cost }, locale.value),
    asked_at: one.asked_at ? formatDateTime(one.asked_at, locale.value) : word('notYet'),
})));
</script>

<template>
  <CenterRegion framed :title="word('title')" :subtitle="word('subtitle')" :resource="resource" :is-empty="(answer) => answer.data.length === 0" :empty="word('none')">
    <DataTable :columns="columns" :rows="shown" :most="4">
      <template #cell-words="{ row }"><bdi>{{ row.words }}</bdi><small class="under">{{ row.where }}</small></template>
      <!-- A sentence of the page with words in it that somebody wrote, and so in the direction of the page. -->
      <template #cell-origin="{ row }">{{ row.origin }}</template>
      <template #cell-state="{ row }">{{ row.state }}<small v-if="row.why && row.why !== row.state" class="under">{{ row.why }}</small></template>
    </DataTable>
    <TablePager v-if="meta && meta.last_page > 1" :meta="meta" :per-page-options="[meta.per_page]" @page="set({ page: $event })" />
  </CenterRegion>
</template>

<style scoped>
.under { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
</style>
