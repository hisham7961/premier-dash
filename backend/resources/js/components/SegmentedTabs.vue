<script setup>
/* A row of choices, of which one stands: a period, a view, a state. The chosen one is bone, and its mark goes from one to the next. */
import { ref } from 'vue';
import { useSlidingMark } from '../composables/useSlidingMark.js';

const props = defineProps({
    modelValue: { type: [String, Number], required: true },
    options: { type: Array, required: true }, // [{ value, label }]
    ariaLabel: { type: String, default: null },
});
defineEmits(['update:modelValue']);

const row = ref(null);
const mark = ref(null);
const { place, ready } = useSlidingMark(row, mark, () => [props.modelValue, props.options], '[aria-selected="true"]');

/** The arrows go along the row in the direction it is read in, as people expect of a row of tabs. */
function along(event) {
    const step = { ArrowLeft: -1, ArrowRight: 1 }[event.key];
    if (!step) return;
    const all = [...(row.value?.querySelectorAll('[role="tab"]') ?? [])];
    const by = getComputedStyle(row.value).direction === 'rtl' ? -step : step;
    const next = all[(all.indexOf(event.target) + by + all.length) % all.length];
    event.preventDefault();
    next?.focus();
}
</script>

<template>
    <div ref="row" class="seg" :class="{ 'seg--marked': ready }" role="tablist" :aria-label="ariaLabel ?? undefined" @keydown="along">
        <span v-show="ready" ref="mark" class="seg__mark" :style="place" aria-hidden="true" />
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            role="tab"
            class="seg__item"
            :class="{ 'seg__item--active': option.value === modelValue }"
            :aria-selected="option.value === modelValue ? 'true' : 'false'"
            @click="$emit('update:modelValue', option.value)"
        >
            {{ option.label }}
        </button>
    </div>
</template>

<style scoped>
.seg {
    position: relative;
    display: inline-flex;
    justify-self: start;
    width: fit-content;
    max-width: 100%;
    padding: var(--space-1);
    overflow-x: auto;
    background: var(--well-lit, var(--control));
    border-radius: var(--corner-pill);
    scrollbar-width: none;
}
.seg::-webkit-scrollbar { display: none; }
.seg__mark {
    position: absolute;
    background: var(--bone);
    border-radius: var(--corner-pill);
    transform-origin: 0 0;
}
.seg__item {
    position: relative;
    min-height: 36px;
    padding: 0 var(--space-4);
    border: 0;
    border-radius: var(--corner-pill);
    background: transparent;
    color: var(--text-2);
    font: inherit;
    font-size: var(--type-1);
    white-space: nowrap;
    cursor: pointer;
    transition: color var(--time-quick) var(--spring);
}
.seg__item:hover { color: var(--text); }
.seg__item--active,
.seg__item--active:hover { color: var(--on-bone); font-weight: var(--weight-name); }
.seg:not(.seg--marked) .seg__item--active { background: var(--bone); }
.seg__item:focus-visible { outline-offset: -2px; border-radius: var(--corner-pill); }
</style>
