<script setup>
/* Two results that count and contradict each other, figure by figure, and the other one in whole. Neither is taken for right. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import OpenableName from '../../OpenableName.vue';
import ResultInWhole from './ResultInWhole.vue';
import ResultValue from '../work/ResultValue.vue';
import WhoLine from '../shared/WhoLine.vue';
import { formatDate } from '../../../lib/format.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ review: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.two.${key}`, values);
const rows = computed(() => props.review.differences.map((one, id) => ({ ...one, id })));
const columns = computed(() => [
    { key: 'label', label: word('figure') }, { key: 'as_of', label: word('day'), nowrap: true },
    ...['this', 'other'].map((key) => ({ key, label: word(key), numeric: true, align: 'end' })),
]);
const as = (row, value) => ({ value, currency: row.currency, unit: row.unit, unknown: null, estimated: false });
</script>

<template>
  <div class="two">
    <p v-if="review.beside_is_hidden" class="two__note">{{ word('hidden') }}</p>
    <DataTable v-if="rows.length > 0" :columns="columns" :rows="rows">
      <template #cell-label="{ row }">{{ saidIn(row.label, locale) }}</template>
      <template #cell-as_of="{ row }">{{ row.as_of ? formatDate(row.as_of, locale) : t('strategy.parts.notKnown') }}</template>
      <template v-for="key in ['this', 'other']" :key="key" #[`cell-${key}`]="{ row }"><ResultValue :value="as(row, row[key])" /></template>
    </DataTable>
    <p v-else-if="review.beside" class="two__note">{{ word('noDifference') }}</p>
    <template v-if="review.beside">
      <div class="two__other"><OpenableName :to="review.beside.order.to"><bdi>{{ review.beside.order.title ?? t('workforce.quality.review.noTitle') }}</bdi></OpenableName><WhoLine :who="review.beside.made_by" :size="28" /></div>
      <FoldedPart :label="word('whole')"><ResultInWhole :result="{ ...review.beside.content, who: review.beside.made_by, at: review.beside.made_at ?? null }" /></FoldedPart>
    </template>
  </div>
</template>

<style scoped>
.two { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.two__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.two__other { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); font-size: var(--type-1); font-weight: 500; }
</style>
