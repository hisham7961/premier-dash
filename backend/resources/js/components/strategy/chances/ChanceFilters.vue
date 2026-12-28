<script setup>
/* What narrows the opportunities, the same over the board and over the list. The names of the types and stages come with the answer. */
import { computed } from 'vue';
import FilterBar from '../../legal/FilterBar.vue';
import SearchField from '../../legal/SearchField.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { optionsOf } from '../../../lib/strategy/chances.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** What `useStrategyList` gave. */
    list: { type: Object, required: true },
    /** The stage and the order, which a board has by itself. */
    withStages: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const word = (key) => t(`strategy.chances.pipeline.${key}`);
const { filters, meta, set } = props.list;
const any = computed(() => ({ value: '', label: word('any') }));
const types = computed(() => [any.value, ...optionsOf(meta.value?.types, locale.value)]);
const whose = computed(() => [any.value, ...['mine', 'nobody'].map((value) => ({ value, label: word(`whose.${value}`) }))]);
const stages = computed(() => [{ value: '', label: word('stages.open') }, ...['settled', 'all'].map((value) => ({ value, label: word(`stages.${value}`) })), ...optionsOf(meta.value?.stages, locale.value)]);
const orders = computed(() => [{ value: '', label: word('sorts.priority') }, ...['due', 'found'].map((value) => ({ value, label: word(`sorts.${value}`) }))]);
</script>

<template>
  <FilterBar class="filters">
    <SearchField id="chances-words" :label="word('search')" :model-value="filters.words" @update:model-value="set({ words: $event })" />
    <UiField v-if="withStages" :label="word('stage')" for-id="chances-stage"><UiSelect id="chances-stage" :options="stages" :model-value="filters.stage" @update:model-value="set({ stage: $event })" /></UiField>
    <UiField :label="word('type')" for-id="chances-type"><UiSelect id="chances-type" :options="types" :model-value="filters.type" @update:model-value="set({ type: $event })" /></UiField>
    <UiField :label="word('owner')" for-id="chances-whose"><UiSelect id="chances-whose" :options="whose" :model-value="filters.whose" @update:model-value="set({ whose: $event })" /></UiField>
    <UiField v-if="withStages" :label="word('order')" for-id="chances-sort"><UiSelect id="chances-sort" :options="orders" :model-value="filters.sort" @update:model-value="set({ sort: $event })" /></UiField>
  </FilterBar>
</template>

<style scoped>
.filters { margin-block-end: var(--space-3); }
</style>
