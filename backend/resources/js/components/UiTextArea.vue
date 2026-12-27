<script setup>
/* Several lines of text, drawn as `UiInput` draws one. */
import { useFieldLabel } from '../composables/useFieldLabel.js';

defineProps({
    modelValue: { type: String, default: '' },
    id: { type: String, default: null },
    rows: { type: Number, default: 3 },
    placeholder: { type: String, default: null },
    disabled: { type: Boolean, default: false },
    invalid: { type: Boolean, default: false },
});
defineEmits(['update:modelValue']);

const label = useFieldLabel();
</script>

<template>
  <textarea
    :id="id"
    class="area"
    :class="{ 'area--invalid': invalid }"
    dir="auto"
    :rows="rows"
    :value="modelValue"
    :placeholder="placeholder"
    :disabled="disabled"
    :aria-labelledby="$attrs['aria-label'] ? null : label"
    :aria-invalid="invalid ? 'true' : 'false'"
    @input="$emit('update:modelValue', $event.target.value)"
  />
</template>

<style scoped>
.area {
    display: block;
    width: 100%;
    padding: var(--space-2) var(--space-3);
    font: inherit;
    line-height: var(--leading-body);
    color: var(--text);
    background: var(--surface);
    border: 1px solid var(--border-control);
    border-radius: var(--radius-md);
    resize: vertical;
}
.area::placeholder { color: var(--text-subtle); }
.area:disabled { color: var(--text-muted); background: var(--surface-sunken); }
.area--invalid { border-color: var(--danger-text); }
</style>
