<script setup>
/* The month told apart by one thing at a time, the dearest first, each with the way to its calls. */
import { computed, useId } from 'vue';
import DataTable from '../../DataTable.vue';
import MoneyText from '../../MoneyText.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { WAYS, calledIn, digitsFor } from '../../../lib/workforce/cost.js';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    month: { type: String, default: '' },
    way: { type: String, default: '' },
});
const emit = defineEmits(['way']);

const { t, locale } = useI18n();
const id = useId();
const say = (key) => t(`workforce.cost.by.${key}`);
const chosen = computed(() => (WAYS.includes(props.way) ? props.way : WAYS[0]));
const asked = computed(() => (props.month ? { month: props.month } : {}));
const answer = useWorkforceResource((ask) => ask(`/costs/by/${chosen.value}`, asked.value), { also: () => [chosen.value, asked.value] });

const PARTS = ['charged', 'estimated', 'held', 'total'];
/** The way the rows on screen were told apart by, which is the one chosen before until the next answer is there. */
const told = computed(() => answer.data.value?.data.by ?? chosen.value);
const rows = computed(() => (answer.data.value?.data.rows ?? []).map((row) => ({ ...row, id: row.of ?? 'none', name: calledIn(row, told.value, t, locale.value) })));
const digits = computed(() => digitsFor(rows.value.flatMap(({ spent }) => PARTS.map((key) => spent[key]))));
const columns = computed(() => [
    { key: 'name', label: t(`workforce.cost.ways.${told.value}`) },
    ...PARTS.map((key) => ({ key, label: `${t(`workforce.cost.parts.${key}`)} (USD)`, numeric: true, align: 'end' })),
    ...['calls', 'tokens'].map((key) => ({ key, label: t(`workforce.cost.used.${key}`), numeric: true, align: 'end' })),
]);
const linesOf = (row) => (row.of === null ? null : { path: '/workforce/costs/lines', query: { ...asked.value, [`of_${told.value}`]: String(row.of) } });
</script>

<template>
  <WorkforceRegion :title="say('title')" :subtitle="say('note')" :resource="answer" :is-empty="() => rows.length === 0" :empty="say('none')" framed>
    <template #actions>
      <UiField class="way" :label="say('choose')" :for-id="id">
        <UiSelect :id="id" :model-value="chosen" :options="WAYS.map((value) => ({ value, label: t(`workforce.cost.ways.${value}`) }))" @update:model-value="(way) => emit('way', way)" />
      </UiField>
    </template>
    <DataTable :columns="columns" :rows="rows" :row-to="linesOf" :most="10">
      <template v-for="part in PARTS" :key="part" #[`cell-${part}`]="{ row }"><MoneyText :value="row.spent[part]" currency="USD" :decimals="digits" :show-currency="false" /></template>
      <template #cell-calls="{ row }">{{ formatNumber(row.calls, { locale }) }}</template>
      <template #cell-tokens="{ row }">{{ formatNumber(row.tokens, { locale }) }}</template>
    </DataTable>
  </WorkforceRegion>
</template>

<style scoped>
.way { width: 100%; max-width: 240px; }
</style>
