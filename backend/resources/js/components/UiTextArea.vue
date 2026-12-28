<script setup>
/* Several lines of text, drawn as `UiInput` draws one. */
import './ui/controls.css';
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
    padding: var(--space-3) var(--space-4);
    border: 1px solid var(--well-rim);
    border-radius: var(--corner-inner);
    background: var(--well);
    box-shadow: var(--well-shade);
    transition: background-color var(--time-quick) var(--spring), box-shadow var(--time-quick) var(--spring);
    color: var(--text);
    font: inherit;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    resize: vertical;
}
@media (pointer: coarse) { .area { font-size: var(--type-3); } }
.area::placeholder { color: var(--text-3); }
.area:hover:not(:disabled) { background: var(--well-lit); }
.area:focus { outline: 1px solid var(--reached); outline-offset: 0; border-color: var(--reached); border-radius: var(--corner-inner); box-shadow: var(--halo); }
.area:disabled { color: var(--text-3); border-color: transparent; background: var(--control); box-shadow: none; }
.area--invalid { border-color: var(--critical); background: color-mix(in srgb, var(--critical) 7%, transparent); }
</style>
