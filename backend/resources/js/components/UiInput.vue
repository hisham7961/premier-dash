<script setup>
import { computed } from 'vue';
import { useFieldLabel } from '../composables/useFieldLabel.js';
import { inLatinDigits } from '../lib/digits.js';
import { formatDate, formatDateTime } from '../lib/format.js';
import { state as language } from '../i18n/locale.js';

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

/** A day, and a day with its hour, read as they read on the page. While it is typed the browser shows it in its own order. */
const isDay = computed(() => ['date', 'datetime-local'].includes(props.type));
const day = computed(() => {
    const [held, at] = [String(props.modelValue ?? ''), language.locale];
    if (props.type === 'date' && /^\d{4}-\d\d-\d\d$/.test(held)) return formatDate(held, at);
    // The hour on the clock of whoever wrote it: it is shown as it was typed and moved to no other zone.
    if (props.type === 'datetime-local' && /^\d{4}-\d\d-\d\dT\d\d:\d\d/.test(held)) return formatDateTime(`${held.slice(0, 16)}:00Z`, at, 'UTC');

    return '';
});

/** A box for figures takes the digits of either keyboard, and holds them as the server reads them. */
const asHeld = (typed) => (props.numeric || ['numeric', 'decimal'].includes(props.inputmode) ? inLatinDigits(typed) : typed);
</script>

<template>
    <input
        :id="id"
        class="input"
        :class="{ 'input--invalid': invalid, num: numeric, 'input--day': isDay }"
        :type="type"
        :value="modelValue"
        :placeholder="placeholder"
        :autocomplete="autocomplete"
        :disabled="disabled"
        :inputmode="inputmode"
        :data-day="isDay ? day : null"
        :aria-labelledby="$attrs['aria-label'] ? null : label"
        :aria-invalid="invalid ? 'true' : 'false'"
        @input="$emit('update:modelValue', asHeld($event.target.value))"
    />
</template>

<style scoped>
.input {
    width: 100%;
    min-height: 46px;
    padding: 0 var(--space-4);
    border: 1px solid var(--well-rim);
    border-radius: var(--corner-inner);
    background: var(--well);
    box-shadow: var(--well-shade);
    color: var(--text);
    font: inherit;
    font-size: var(--type-1);
    line-height: var(--leading-read);
    transition: background-color var(--time-quick) var(--spring), border-color var(--time-quick) var(--spring), box-shadow var(--time-quick) var(--spring);
}
.input:hover:not(:disabled) { background: var(--well-lit); }
.input:focus { outline: 1px solid var(--reached); outline-offset: 0; border-color: var(--reached); border-radius: var(--corner-inner); box-shadow: var(--halo); }
/* Under 16 pixels a phone draws the page larger as soon as somebody writes. */
@media (pointer: coarse) { .input { font-size: var(--type-3); } }
/* It is cut off at the line of the first face, and the Arabic letters hang lower: two dots under a yeh were gone. */
.input::placeholder { padding-block: var(--space-1); color: color-mix(in srgb, var(--text-3) 80%, var(--text)); }
.input:disabled { color: var(--text-3); border-color: transparent; background: var(--control); box-shadow: none; cursor: not-allowed; }
.input--invalid { border-color: var(--critical); background: color-mix(in srgb, var(--critical) 7%, transparent); }
.input--invalid:focus { outline-color: var(--critical); border-color: var(--critical); box-shadow: 0 0 0 4px color-mix(in srgb, var(--critical) 22%, transparent); }
.input--day { display: inline-flex; align-items: center; column-gap: var(--space-2); }
.input--day:not(:focus)::before { content: attr(data-day); flex: 1; margin-inline: var(--space-1); unicode-bidi: plaintext; text-align: start; white-space: nowrap; }
/* A day stays on one line in half a phone too. */
@media (pointer: coarse) { .input--day { padding-inline: var(--space-3); } .input--day:not(:focus)::before { margin-inline: 0; } }
html[dir='rtl'] .input--day { direction: rtl; }
.input--day:not(:focus)::-webkit-datetime-edit { flex: 0 0 0; inline-size: 0; overflow: hidden; opacity: 0; }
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
