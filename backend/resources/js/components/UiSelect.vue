<script setup>
import { useFieldLabel } from '../composables/useFieldLabel.js';

defineProps({
    modelValue: { type: [String, Number, null], default: '' },
    options: { type: Array, required: true }, // [{ value, label }]
    id: { type: String, default: null },
    disabled: { type: Boolean, default: false },
    placeholder: { type: String, default: null },
});
defineEmits(['update:modelValue']);

const label = useFieldLabel();
</script>

<template>
    <select
        :id="id"
        class="select"
        :value="modelValue"
        :disabled="disabled"
        :aria-labelledby="$attrs['aria-label'] ? null : label"
        @change="$emit('update:modelValue', $event.target.value)"
    >
        <option v-if="placeholder" value="">{{ placeholder }}</option>
        <option
            v-for="option in options"
            :key="option.value"
            :value="option.value"
            :disabled="option.disabled === true"
        >{{ option.label }}</option>
    </select>
</template>

<style scoped>
.select {
    width: 100%;
    min-height: 38px;
    padding: 0 12px;
    border-radius: var(--radius-md);
    /* The same boundary token as UiInput and SearchBox, so the three controls agree. */
    border: 1px solid var(--border-control);
    background: var(--surface);
    color: var(--text);
    font: inherit;
}
.select:disabled {
    background: var(--surface-sunken);
    color: var(--text-muted);
}
</style>
