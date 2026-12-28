<script setup>
/*
 * How one total became another, in named steps, drawn by `charts/Waterfall.vue`. Every step carries its sign, so that
 * colour is never the only one to say which way it went, and a total the steps do not arrive at stays beside what they do.
 */
import { computed } from 'vue';
import Waterfall from './charts/Waterfall.vue';
import { figure } from './figureText.js';
import { formatDecimal } from '../lib/money.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /*
     * [{ id, label, value, sign }] in the order they are read.
     *
     * `sign` is 0 for a total measured from nothing, and +1 or -1 for a step that moves the running figure. `value` is
     * the API's decimal string, unsigned: the direction is the sign, not the number.
     */
    steps: { type: Array, default: () => [] },
    currency: { type: String, default: null },
    decimals: { type: Number, default: 2 },
    height: { type: Number, default: 260 },
    label: { type: String, default: '' },
});

const { locale } = useI18n();
const drawn = computed(() => props.steps.map(({ id, label, value, sign }) => ({ key: id, name: label, value, sign })));
const signedLabel = (step) => (!step.sign ? step.label : `${step.sign > 0 ? '+' : '−'} ${step.label}`);
const isKnown = (value) => value !== null && value !== undefined && value !== '' && Number.isFinite(Number(value));
const table = computed(() => ({ head: null, rows: props.steps.map((step) => ({ key: step.id, cells: [signedLabel(step), isKnown(step.value) ? figure(formatDecimal(step.value, { decimals: props.decimals, locale: locale.value }), props.currency) : '—'] })) }));
</script>

<template>
  <Waterfall :steps="drawn" :currency="currency" :decimals="decimals" :height="height" :label="label" :table="table" />
</template>
