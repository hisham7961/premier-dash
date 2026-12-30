<script setup>
/*
 * The months of one line of a plan as small columns, hatched because none of it has happened. All lines of a plan in one currency stand on
 * one scale, so that the line that weighs is seen before it is read. A picture only: the amount stands beside it in words.
 */
import { computed } from 'vue';
import { known } from '../../charts/scale.js';

const props = defineProps({
    /** Amounts by month, the start being month nought: as a line of a plan holds them. */
    amounts: { type: [Array, Object], required: true },
    /** How many months the plan has, and the highest amount of any of its lines. */
    months: { type: Number, required: true },
    top: { type: Number, required: true },
    hue: { type: String, default: 'coral' },
});
const columns = computed(() => Object.entries(props.amounts).map(([month, amount]) => ({ month: Number(month), value: known(amount) })).filter(({ value }) => value !== null && value !== 0)
    .map(({ month, value }) => ({ key: month, style: { insetInlineStart: `${(month / props.months) * 100}%`, inlineSize: `${72 / props.months}%`, blockSize: `${Math.max(6, (Math.abs(value) / props.top) * 100)}%` } })));
</script>

<template>
  <span class="months" :class="`months--${hue}`" aria-hidden="true"><span v-for="one in columns" :key="one.key" class="months__one" :style="one.style" /></span>
</template>

<style scoped>
/* The months run as they do in the drawing at the head, in either language. */
.months { direction: ltr; position: relative; display: block; inline-size: 100%; min-inline-size: 7rem; block-size: calc(var(--space-6) + var(--space-3)); border-block-end: 2px solid var(--ring-rest); }
.months--coral { --lit: var(--coral-hue); }
.months--violet { --lit: var(--violet-hue); }
.months__one { position: absolute; inset-block-end: 0; border-start-start-radius: 2px; border-start-end-radius: 2px; background: repeating-linear-gradient(135deg, var(--lit) 0 2px, transparent 2px 5px); }
</style>
