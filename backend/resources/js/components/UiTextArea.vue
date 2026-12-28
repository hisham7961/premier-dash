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
    padding: var(--space-3);
    border: 1px solid var(--edge);
    border-radius: var(--corner-inner);
    background: transparent;
    color: var(--text);
    font: inherit;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    resize: vertical;
}
@media (pointer: coarse) { .area { font-size: var(--type-3); } }
.area::placeholder { color: var(--text-3); }
.area:disabled { color: var(--text-3); border-color: var(--line); }
.area--invalid { border-color: var(--critical); }
</style>
