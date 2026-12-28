<script setup>
import { computed } from 'vue';
import { useFieldLabel } from '../composables/useFieldLabel.js';
import { inLatinDigits } from '../lib/digits.js';
import { formatDate } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';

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
const { locale } = useI18n();

/** A day reads as days read on the page. While it is typed the browser shows it in its own order. */
const day = computed(() => (props.type === 'date' && /^\d{4}-\d\d-\d\d$/.test(String(props.modelValue ?? '')) ? formatDate(String(props.modelValue), locale.value) : null));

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
        :data-day="type === 'date' ? day ?? '' : null"
        :aria-labelledby="$attrs['aria-label'] ? null : label"
        :aria-invalid="invalid ? 'true' : 'false'"
        @input="$emit('update:modelValue', asHeld($event.target.value))"
    />
</template>

<style scoped>
.input {
    width: 100%;
    min-height: 44px;
    padding: 0 var(--space-3);
    border: 1px solid var(--edge);
    border-radius: var(--corner-inner);
    background: transparent;
    color: var(--text);
    font: inherit;
    font-size: var(--type-1);
}
/* Under 16 pixels a phone draws the page larger as soon as somebody writes. */
@media (pointer: coarse) { .input { font-size: var(--type-3); } }
.input::placeholder { color: var(--text-3); }
.input:disabled { color: var(--text-3); border-color: var(--line); }
.input--invalid { border-color: var(--critical); }
.input[type='date'] { display: inline-flex; align-items: center; }
.input[type='date']:not(:focus)::before { content: attr(data-day); flex: 1; }
.input[type='date']:not(:focus)::-webkit-datetime-edit { flex: 0 0 0; inline-size: 0; overflow: hidden; opacity: 0; }
.input::-webkit-calendar-picker-indicator {
    inline-size: 16px;
    block-size: 16px;
    padding: 0;
    background: var(--text-3);
    mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23000' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M8 2v4M16 2v4M3 10h18'/%3E%3Crect width='18' height='18' x='3' y='4' rx='2'/%3E%3C/svg%3E") center / contain no-repeat;
    filter: none;
    cursor: pointer;
}
.input::-webkit-search-cancel-button { appearance: none; }
</style>
