<script setup>
/* What the messages are narrowed by. It stands by itself, so that it is there while the messages are not. */
import FilterBar from '../../legal/FilterBar.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({ filters: { type: Object, required: true }, states: { type: Array, required: true }, sources: { type: Array, required: true } });
defineEmits(['set']);
const { t } = useI18n();
</script>

<template>
  <FilterBar>
    <UiField :label="t('enterprise.hub.messages.state')" for-id="messages-state"><UiSelect id="messages-state" :model-value="filters.state" :options="states" @update:model-value="$emit('set', { state: $event })" /></UiField>
    <UiField :label="t('enterprise.hub.source')" for-id="messages-source"><UiSelect id="messages-source" :model-value="filters.source" :options="sources" @update:model-value="$emit('set', { source: $event })" /></UiField>
  </FilterBar>
</template>
