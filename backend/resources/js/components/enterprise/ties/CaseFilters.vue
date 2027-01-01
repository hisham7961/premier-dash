<script setup>
/* What the cases are narrowed by. It stands by itself, so that it is there while the cases are not: what they failed over can be taken away. */
import { computed } from 'vue';
import FilterBar from '../../legal/FilterBar.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { formatNumber } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    filters: { type: Object, required: true },
    /** What was said of all the cases, or null where that never came. */
    meta: { type: Object, default: null },
    /** Nothing is open and nothing is narrowed: what was settled, accepted or is on its way can still be asked for. */
    stateAlone: Boolean,
});
defineEmits(['set']);
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.ties.${key}`, values);
const kinds = computed(() => [{ value: '', label: word('everyKind') }, ...(props.meta?.kinds ?? []).filter(({ key, count }) => count > 0 || key === props.filters.kind)
    .map(({ key, title, count }) => ({ value: key, label: `${sentenceOf(title, locale.value)} (${formatNumber(count, { locale: locale.value })})` }))]);
const states = computed(() => (props.meta?.states ?? []).map(({ key, title }) => ({ value: key === 'unsettled' ? '' : key, label: sentenceOf(title, locale.value) })));
const currencies = computed(() => [{ value: '', label: word('anyCurrency') }, ...[...new Set([props.filters.currency, ...(props.meta?.open ?? []).map(({ amount }) => amount.currency)].filter(Boolean))].sort().map((value) => ({ value, label: value }))]);
const sorts = computed(() => ['', 'age', 'moved'].map((value) => ({ value, label: word(`sorts.${value || 'amount'}`) })));
</script>

<template>
  <FilterBar>
    <UiField v-if="!stateAlone" :label="word('kind')" for-id="cases-kind"><UiSelect id="cases-kind" :model-value="filters.kind" :options="kinds" @update:model-value="$emit('set', { kind: $event })" /></UiField>
    <UiField :label="word('state')" for-id="cases-state"><UiSelect id="cases-state" :model-value="filters.state" :options="states" @update:model-value="$emit('set', { state: $event })" /></UiField>
    <UiField v-if="!stateAlone" :label="word('currency')" for-id="cases-currency"><UiSelect id="cases-currency" :model-value="filters.currency" :options="currencies" @update:model-value="$emit('set', { currency: $event })" /></UiField>
    <UiField v-if="!stateAlone" :label="word('sort')" for-id="cases-sort"><UiSelect id="cases-sort" :model-value="filters.sort" :options="sorts" @update:model-value="$emit('set', { sort: $event })" /></UiField>
  </FilterBar>
</template>
