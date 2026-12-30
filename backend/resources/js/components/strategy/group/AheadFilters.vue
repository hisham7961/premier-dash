<script setup>
/* Which figure is carried on, and how far. Both stand in the address; what is chosen without a word leaves it. */
import { computed } from 'vue';
import FilterBar from '../../legal/FilterBar.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({ figure: { type: String, required: true }, months: { type: String, required: true } });
const emit = defineEmits(['choose']);
const { t, tn } = useI18n();
const word = (key) => t(`strategy.group.compare.${key}`);
const figures = computed(() => ['ledger_revenue', 'net_profit'].map((value) => ({ value, label: word(`figures.${value}`) })));
const lengths = computed(() => ['3', '6', '12'].map((value) => ({ value, label: tn('strategy.group.compare.months', Number(value)) })));
</script>

<template>
  <FilterBar>
    <UiField :label="word('figure')" for-id="compare-figure"><UiSelect id="compare-figure" :options="figures" :model-value="figure" @update:model-value="emit('choose', { figure: $event === 'ledger_revenue' ? null : $event })" /></UiField>
    <UiField :label="word('howFar')" for-id="compare-months"><UiSelect id="compare-months" :options="lengths" :model-value="months" @update:model-value="emit('choose', { months: $event === '3' ? null : $event })" /></UiField>
  </FilterBar>
</template>
