<script setup>
import { useFieldLabel } from '../composables/useFieldLabel.js';
import { inLatinDigits } from '../lib/digits.js';

const props = defineProps({
    modelValue: { type: [String, Number], default: '' },
    type: { type: String, default: 'text' },
    placeholder: { type: String, default: null },
    id: { type: String, default: null },
    autocomplete: { type: String, default: null },
    disabled: { type: Boolean, default: false },
    invalid: { type: Boolean, default: false },
    inputmode: { type: String, default: null },
    numeric: { type: Boolean, default: false },
});
defineEmits(['update:modelValue']);

const label = useFieldLabel();

/** A box for figures takes the digits of either keyboard, and holds them as the server reads them. */
const asHeld = (typed) => (props.numeric || ['numeric', 'decimal'].includes(props.inputmode) ? inLatinDigits(typed) : typed);
</script>

<template>
    <input
        :id="id"
        class="input"
        :class="{ 'input--invalid': invalid, num: numeric }"
        :type="type"
        :value="modelValue"
        :placeholder="placeholder"
        :autocomplete="autocomplete"
        :disabled="disabled"
        :inputmode="inputmode"
        :aria-labelledby="$attrs['aria-label'] ? null : label"
        :aria-invalid="invalid ? 'true' : 'false'"
        @input="$emit('update:modelValue', asHeld($event.target.value))"
    />
</template>

<style scoped>
.input {
    width: 100%;
    min-height: 38px;
    padding: 0 var(--space-3);
    border-radius: var(--radius-md);
    /* `--border-control`, not `--border-strong`: a field's boundary is the affordance that
       says where it is, and `--border-strong` measured 1.48:1 on the card and 1.67:1 in the
       dark theme — below the 3:1 a user interface component's boundary needs, worst on
       /login where an infrequent reader has no memory of the layout to fall back on. */
    border: 1px solid var(--border-control);
    background: var(--surface);
    color: var(--text);
    font: inherit;
}
.input::placeholder {
    color: var(--text-subtle);
}
.input:disabled {
    background: var(--surface-sunken);
    color: var(--text-muted);
}
.input--invalid {
    border-color: var(--danger-text);
}
</style>
