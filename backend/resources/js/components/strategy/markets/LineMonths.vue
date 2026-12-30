<script setup>
/*
 * The months of one line of a plan as small columns, hatched because none of it has happened. All lines of a plan in one currency stand on
 * one scale, so that the line that weighs is seen before it is read. A picture only: the amount stands beside it in words.
 */
import { computed } from 'vue';
import { fillOf } from '../../charts/looks.js';
import { known } from '../../charts/scale.js';

const props = defineProps({
    /** Amounts by month, the start being month nought: as a line of a plan holds them. */
    amounts: { type: [Array, Object], required: true },
    /** How many months the plan has, and the highest amount of any of its lines. */
    months: { type: Number, required: true },
    top: { type: Number, required: true },
    hue: { type: String, default: 'coral' },
});
const HIGH = 34;
const columns = computed(() => Object.entries(props.amounts).map(([month, amount]) => ({ month: Number(month), value: known(amount) })).filter(({ value }) => value !== null && value !== 0)
    .map(({ month, value }) => ({ key: month, x: `${(month / props.months) * 100}%`, high: Math.max(2, (Math.abs(value) / props.top) * HIGH) })));
</script>

<template>
  <svg class="months" :class="`hue-${hue}`" :height="HIGH + 2" aria-hidden="true">
    <rect v-for="one in columns" :key="one.key" :x="one.x" :y="HIGH - one.high" :width="`${72 / months}%`" :height="one.high" rx="2" :fill="fillOf('hatch', hue)" />
    <rect class="months__foot" x="0" :y="HIGH" width="100%" height="2" />
  </svg>
</template>

<style scoped>
.months { display: block; inline-size: 100%; min-inline-size: 7rem; }
.months__foot { fill: var(--ring-rest); }
</style>
