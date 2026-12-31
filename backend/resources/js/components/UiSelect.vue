<script setup>
import { computed, ref } from 'vue';
import { endsItsWay } from '../lib/bilingual.js';
import { useFieldLabel } from '../composables/useFieldLabel.js';
import { useNarrowingControl } from '../composables/useNarrowing.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    modelValue: { type: [String, Number, null], default: '' },
    /** `[{ value, label, disabled?, group? }]`: those of one `group` stand together under its name. */
    options: { type: Array, required: true },
    id: { type: String, default: null },
    disabled: { type: Boolean, default: false },
    placeholder: { type: String, default: null },
    invalid: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue']);

const { locale } = useI18n();
const written = (name) => (locale.value === 'ar' ? endsItsWay(name) : name);
const label = useFieldLabel();
const groups = computed(() => [...new Set(props.options.map(({ group }) => group ?? null))]
    .map((name) => ({ name, options: props.options.filter(({ group }) => (group ?? null) === name) })));

/*
 * In a row of filters no words stand beside a list. It is then called by what it shows while
 * nothing is chosen, as a hint: a browser reads a hint only where nothing else names a field.
 */
const hint = computed(() => props.placeholder ?? props.options.find((option) => option.value === '')?.label ?? null);

/** Something is chosen, where nothing chosen is one of the choices. */
const box = ref(null);
const said = computed(() => {
    const lets = props.placeholder !== null || props.options.some((option) => option.value === '');
    if (!lets || props.modelValue === '' || props.modelValue === null) return null;

    return props.options.find((option) => String(option.value) === String(props.modelValue))?.label ?? null;
});
useNarrowingControl({ el: box, label: () => box.value?.labels?.[0]?.textContent?.trim() ?? hint.value, said, clear: () => emit('update:modelValue', '') });
</script>

<template>
    <select
        :id="id"
        ref="box"
        class="select"
        :aria-invalid="invalid ? 'true' : null"
        :class="{ 'select--chosen': said !== null, 'select--wrong': invalid }"
        :value="modelValue"
        :disabled="disabled"
        :aria-labelledby="$attrs['aria-label'] ? null : label"
        :title="label ? null : hint"
        @change="$emit('update:modelValue', $event.target.value)"
    >
        <option v-if="placeholder" value="">{{ placeholder }}</option>
        <template v-for="group in groups" :key="group.name ?? ''">
            <optgroup v-if="group.name" :label="group.name"><option v-for="option in group.options" :key="option.value" :value="option.value" :disabled="option.disabled === true">{{ written(option.label) }}</option></optgroup>
            <template v-else><option v-for="option in group.options" :key="option.value" :value="option.value" :disabled="option.disabled === true">{{ written(option.label) }}</option></template>
        </template>
    </select>
</template>

<style scoped>
/*
 * One list control everywhere. Where the browser lets a page draw the list, it opens as what floats; elsewhere the list is
 * the browser's and the closed control is ours all the same, with one chevron.
 */
.select {
    width: 100%;
    min-height: 46px;
    gap: var(--space-2);
    padding: 0 var(--space-4);
    border: 1px solid var(--well-rim);
    border-radius: var(--corner-inner);
    background-color: var(--well);
    box-shadow: var(--well-shade);
    color: var(--text);
    font: inherit;
    font-size: var(--type-1);
    line-height: var(--leading-read);
    text-overflow: ellipsis;
    cursor: pointer;
}
/* As large as what is typed beside it, and no browser of a phone draws the page nearer to read it. */
@media (pointer: coarse) { .select { font-size: var(--type-3); } }
.select:hover:not(:disabled) { background-color: var(--well-lit); }
.select:focus-visible { outline: 1px solid var(--reached); outline-offset: 0; border-color: var(--reached); border-radius: var(--corner-inner); box-shadow: var(--halo); }
.select--wrong { border-color: var(--critical); background-color: color-mix(in srgb, var(--critical) 7%, transparent); }
.select:disabled { color: var(--text-3); border-color: transparent; background-color: var(--control); box-shadow: none; cursor: not-allowed; }
.select option { background: var(--float); color: var(--text); }
.select optgroup { font-weight: var(--weight-name); color: var(--text-2); }
.select optgroup option { font-weight: 400; }
@supports not (appearance: base-select) {
    .select {
        appearance: none;
        padding-inline-end: var(--space-6);
        background-image:
            linear-gradient(45deg, transparent 40%, var(--text-3) 40% 62%, transparent 62%),
            linear-gradient(135deg, transparent 38%, var(--text-3) 38% 60%, transparent 60%);
        background-position: right 17px center, right 12px center;
        background-size: 5px 5px;
        background-repeat: no-repeat;
    }
    html[dir='rtl'] .select { background-position: left 12px center, left 17px center; }
}
@supports (appearance: base-select) {
    /* The room for the mark is always kept, so no name runs under it: one that needs more goes on in a second line. */
    .select { position: relative; appearance: base-select; display: inline-flex; align-items: center; padding-block: var(--space-1); padding-inline-end: calc(var(--space-6) + var(--space-1)); line-height: var(--leading-head); white-space: normal; overflow-wrap: anywhere; }
    .select::picker-icon {
        content: '';
        position: absolute;
        inset-block-start: calc(50% - 7px);
        inset-inline-end: var(--space-4);
        inline-size: 14px;
        block-size: 14px;
        background: var(--text-3);
        mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23000' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E") center / contain no-repeat;
        transition: transform var(--time-quick) var(--spring);
    }
    .select:open::picker-icon { transform: rotate(180deg); }
    .select::picker(select) {
        appearance: base-select;
        margin-block: var(--space-1);
        padding: var(--space-2);
        max-block-size: min(420px, 60dvh);
        border: 0;
        border-radius: var(--corner-tile);
        background: var(--float);
        color: var(--text);
        box-shadow: inset 0 0 0 1px var(--lit-b), inset 0 1px 0 var(--lit-a), var(--e3);
        font-size: var(--type-1);
    }
    .select option { display: flex; white-space: normal; align-items: center; min-height: 40px; padding: var(--space-1) var(--space-3); border-radius: var(--corner-inner); background: none; }
    .select option:hover,
    .select option:focus-visible { background: var(--up); outline: none; }
    .select option:checked { background: var(--bone); color: var(--on-bone); }
    .select option:disabled { color: var(--text-3); }
    .select option::checkmark { display: none; }
}
</style>
