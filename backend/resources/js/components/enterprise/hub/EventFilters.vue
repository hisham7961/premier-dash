<script setup>
/* What the events are narrowed by. It stands by itself, so that it is there while the events are not: what they failed over can be taken away. */
import { computed } from 'vue';
import FilterBar from '../../legal/FilterBar.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import { say } from '../../../lib/enterprise/hub.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    filters: { type: Object, required: true },
    /** What was said of all the events, or null where that never came. */
    meta: { type: Object, default: null },
});
const emit = defineEmits(['set']);
const { t, locale } = useI18n();
const word = (key) => t(`enterprise.hub.${key}`);
const choices = (all, every) => computed(() => [{ value: '', label: word(every) }, ...(props.meta?.[all] ?? []).map((one) => ({ value: String(one.code ?? one.id), label: one.name ?? say(one, locale.value) }))]);
const [types, severities, sources, turns] = [choices('types', 'everyType'), choices('severities', 'anySeverity'), choices('sources', 'everySource'), choices('turns', 'anyTurn')];
/** Of the six choices, the three asked every day stand in the bar; how many of the others narrow the list is said on the button. */
const asideSet = computed(() => ['source', 'from', 'to'].filter((key) => props.filters[key]).length);
const set = (changed) => emit('set', changed);
</script>

<template>
  <FilterBar :hidden="asideSet">
    <UiField :label="word('type')" for-id="events-type"><UiSelect id="events-type" :model-value="filters.type" :options="types" @update:model-value="set({ type: $event })" /></UiField>
    <UiField :label="word('severity')" for-id="events-severity"><UiSelect id="events-severity" :model-value="filters.severity" :options="severities" @update:model-value="set({ severity: $event })" /></UiField>
    <UiField :label="word('turn')" for-id="events-turn"><UiSelect id="events-turn" :model-value="filters.turn" :options="turns" @update:model-value="set({ turn: $event })" /></UiField>
    <template #more>
      <UiField :label="word('source')" for-id="events-source"><UiSelect id="events-source" :model-value="filters.source" :options="sources" @update:model-value="set({ source: $event })" /></UiField>
      <UiField :label="word('from')" for-id="events-from"><UiInput id="events-from" type="date" :model-value="filters.from" :max="filters.to || null" @change="set({ from: $event.target.value })" /></UiField>
      <UiField :label="word('to')" for-id="events-to"><UiInput id="events-to" type="date" :model-value="filters.to" :min="filters.from || null" @change="set({ to: $event.target.value })" /></UiField>
    </template>
  </FilterBar>
</template>
