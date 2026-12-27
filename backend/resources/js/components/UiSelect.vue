<script setup>
import { computed } from 'vue';
import { useFieldLabel } from '../composables/useFieldLabel.js';

const props = defineProps({
    modelValue: { type: [String, Number, null], default: '' },
    options: { type: Array, required: true }, // [{ value, label }]
    id: { type: String, default: null },
    disabled: { type: Boolean, default: false },
    placeholder: { type: String, default: null },
});
defineEmits(['update:modelValue']);

const label = useFieldLabel();

/*
 * In a row of filters no words stand beside a list. It is then called by what it shows while
 * nothing is chosen, as a hint: a browser reads a hint only where nothing else names a field.
 */
const hint = computed(() => props.placeholder ?? props.options.find((option) => option.value === '')?.label ?? null);
</script>

<template>
    <select
        :id="id"
        class="select"
        :value="modelValue"
        :disabled="disabled"
        :aria-labelledby="$attrs['aria-label'] ? null : label"
        :title="label ? null : hint"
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
    padding: 0 var(--space-3);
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
