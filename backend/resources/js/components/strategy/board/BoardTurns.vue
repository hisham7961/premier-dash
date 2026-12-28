<script setup>
/* What turns the order: which option would lead if one criterion counted for nothing, for half or for twice as much. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ criterion, weight, first, turns, first_name }]`. */
    turns: { type: Array, required: true },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.board.turns.${key}`, values);
const HOW = { 0: 'none', 0.5: 'half', 2: 'twice' };
const criteria = computed(() => [...new Set(props.turns.map(({ criterion }) => criterion))]);
const nameOf = (criterion) => t(`strategy.board.criteria.${criterion}`);
const turning = computed(() => criteria.value.filter((criterion) => props.turns.some((one) => one.criterion === criterion && one.turns)));
const columns = computed(() => [{ key: 'criterion', label: word('criterion'), primary: true }, ...Object.values(HOW).map((key) => ({ key, label: word(key), prose: true }))]);
const rows = computed(() => turning.value.map((criterion) => ({ id: criterion, criterion: nameOf(criterion), ...Object.fromEntries(props.turns.filter((one) => one.criterion === criterion).map((one) => [HOW[Number(one.weight)], one])) })));
</script>

<template>
  <p class="turns">{{ isolateFigures(turning.length === 0 ? word('nothing') : word('some', { of: formatList(turning.map(nameOf), locale) })) }}</p>
  <DataTable v-if="rows.length > 0" :columns="columns" :rows="rows">
    <template v-for="key in Object.values(HOW)" :key="key" #[`cell-${key}`]="{ row }">
      <span v-if="row[key]" class="turns__cell"><bdi>{{ asWritten(row[key].first_name ?? '') || word('nobody') }}</bdi><StatusChip v-if="row[key].turns" tone="warning" :label="word('turned')" /></span>
    </template>
  </DataTable>
</template>

<style scoped>
.turns { margin: 0 0 var(--space-2); max-width: 46rem; font-size: var(--type-2); line-height: var(--leading-body); }
.turns__cell { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
</style>
