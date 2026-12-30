<script setup>
/* What a list of the academy is narrowed to: a choice for each of its keys, in the words the server has for them. */
import FilterBar from '../../legal/FilterBar.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';

defineProps({
    /** `[{ key, label, any, options: [{ value, label }] }]` */
    by: { type: Array, required: true },
    list: { type: Object, required: true },
});
</script>

<template>
  <FilterBar>
    <UiField v-for="one in by" :key="one.key" :label="one.label" :for-id="`narrow-${one.key}`">
      <UiSelect :id="`narrow-${one.key}`" :model-value="list.filters.value[one.key]" :options="[{ value: '', label: one.any }, ...one.options]" @update:model-value="(value) => list.set({ [one.key]: value })" />
    </UiField>
  </FilterBar>
</template>
