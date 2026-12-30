<script setup>
/* What a list of the academy is narrowed to: a choice for each of its keys, in the words the server has for them. */
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';

defineProps({
    /** `[{ key, label, any, options: [{ value, label }] }]` */
    by: { type: Array, required: true },
    list: { type: Object, required: true },
});
</script>

<template>
  <div class="narrow">
    <UiField v-for="one in by" :key="one.key" :label="one.label" :for-id="`narrow-${one.key}`">
      <UiSelect :id="`narrow-${one.key}`" :model-value="list.filters.value[one.key]" :options="[{ value: '', label: one.any }, ...one.options]" @update:model-value="(value) => list.set({ [one.key]: value })" />
    </UiField>
    <div v-if="$slots.default" class="narrow__act"><slot /></div>
  </div>
</template>

<style scoped>
.narrow { display: grid; grid-template-columns: repeat(auto-fit, minmax(11rem, 15rem)); align-items: end; gap: var(--space-3) var(--space-4); }
/* What makes a new one stands at the end of the same line. */
.narrow:has(.narrow__act) { display: flex; flex-wrap: wrap; }
.narrow:has(.narrow__act) > :not(.narrow__act) { flex: 0 1 15rem; }
.narrow__act { margin-inline-start: auto; }
@media (max-width: 520px) { .narrow, .narrow:has(.narrow__act) { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); } .narrow__act { grid-column-end: -1; justify-self: end; } }
</style>
