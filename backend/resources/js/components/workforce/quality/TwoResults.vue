<script setup>
/* Two results that count and contradict each other, figure by figure, and the other one in whole. Neither is taken for right. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FigureValue from '../../FigureValue.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import OpenableName from '../../OpenableName.vue';
import ResultContent from '../shared/ResultContent.vue';
import WhoLine from '../shared/WhoLine.vue';
import { formatDate } from '../../../lib/format.js';
import { kindOf, metricOf } from '../../../lib/workforce/quality.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ review: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.two.${key}`, values);
const rows = computed(() => props.review.differences.map((one, id) => ({ ...one, id })));
const columns = computed(() => [
    { key: 'label', label: t('workforce.quality.result.figure') }, { key: 'as_of', label: t('workforce.quality.result.day'), nowrap: true },
    ...['this', 'other'].map((key) => ({ key, label: word(key), numeric: true, align: 'end' })),
]);
const as = (row, value) => ({ value, currency: row.currency, unit: row.unit });
</script>

<template>
  <div class="two">
    <p v-if="review.beside_is_hidden" class="two__note">{{ word('hidden') }}</p>
    <DataTable v-if="rows.length > 0" :columns="columns" :rows="rows" framed>
      <template #cell-label="{ row }">{{ saidIn(row.label, locale) }}</template>
      <template #cell-as_of="{ row }">{{ row.as_of ? formatDate(row.as_of, locale) : t('strategy.parts.notKnown') }}</template>
      <template v-for="key in ['this', 'other']" :key="key" #[`cell-${key}`]="{ row }"><FigureValue :metric="metricOf(as(row, row[key]))" :kind="kindOf(row)" /></template>
    </DataTable>
    <p v-else-if="review.beside" class="two__note">{{ word('noDifference') }}</p>
    <template v-if="review.beside">
      <div class="two__other"><OpenableName :to="review.beside.order.to"><bdi>{{ review.beside.order.title ?? t('workforce.quality.review.noTitle') }}</bdi></OpenableName><WhoLine :who="review.beside.made_by" :size="28" /></div>
      <FoldedPart :label="word('whole')"><ResultContent :result="review.beside.content" /></FoldedPart>
    </template>
  </div>
</template>

<style scoped>
.two { display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; }
.two__note { margin: 0; font-size: 14px; line-height: 1.7; color: var(--text-muted); }
.two__other { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 6px 20px; font-size: 14px; font-weight: 600; }
</style>
