<script setup>
/*
 * What is missing and what is over, along their days: over the line stands what was expected and not seen, under it what was seen and not
 * expected, each as tall as its amount and as far back as it is old. Two that may answer each other stand as a figure and its reflection.
 *
 *     <Reflection :items="[{ id, days, value, waits }]" v-model:near="ids" :days="(n) => …" @choose="…" />
 *
 * `value` below nought stands under the line; `waits` hatches what is only on its way. The rows of the page say the same in words.
 */
import { computed, ref } from 'vue';
import { useWidth } from '../charts/width.js';
import { fillOf } from '../charts/looks.js';

const props = defineProps({
    items: { type: Array, required: true },
    /** The words of an age. */
    days: { type: Function, required: true },
    now: { type: String, required: true },
    /** How high both sides are together: what is over and what is under share one scale, and each has the room it needs. */
    height: { type: Number, default: 232 },
});
const near = defineModel('near', { type: Array, default: () => [] });
defineEmits(['choose']);
const host = ref(null);
const width = useWidth(host, 640);
const MIDDLE = 26;
const oldest = computed(() => Math.max(7, ...props.items.map(({ days }) => days)));
const slot = computed(() => width.value / (oldest.value + 1));
const wide = computed(() => Math.max(3, Math.min(22, slot.value * 0.72)));
/** Those of one day stand on each other, so the tallest day gives the scale. */
const stacks = computed(() => {
    const found = new Map();
    for (const one of props.items) {
        const key = `${one.days} ${one.value < 0 ? 'under' : 'over'}`;
        found.set(key, [...(found.get(key) ?? []), one]);
    }

    return [...found.values()];
});
const tallest = (under) => Math.max(0, ...stacks.value.filter(([{ value }]) => (value < 0) === under).map((stack) => stack.reduce((sum, { value }) => sum + Math.abs(value), 0)));
const scale = computed(() => (props.height - MIDDLE - 12) / (tallest(false) + tallest(true) || 1));
const tall = computed(() => tallest(false) * scale.value + (tallest(false) > 0 ? 6 : 0));
const bars = computed(() => stacks.value.flatMap((stack) => {
    let from = 0;

    return stack.map((one) => {
        const high = Math.max(4, Math.abs(one.value) * scale.value - 2 * (stack.length > 1));
        const under = one.value < 0;
        const y = under ? tall.value + MIDDLE + from : tall.value - from - high;
        from += high + 2;

        return { ...one, under, x: (oldest.value - one.days) * slot.value + (slot.value - wide.value) / 2, y, high };
    });
}));
const marks = computed(() => {
    const step = [7, 10, 14, 20, 30, 60, 90, 180, 365].find((one) => oldest.value / one <= (width.value < 480 ? 2.5 : 4)) ?? 730;

    return Array.from({ length: Math.floor(oldest.value / step) }, (_, i) => (i + 1) * step).map((n) => ({ n, x: (oldest.value - n) * slot.value + slot.value / 2 })).filter(({ x }) => x > 24 && x < width.value - 90);
});
const isBack = (id) => near.value.length > 0 && !near.value.includes(id);
</script>

<template>
  <div ref="host" class="reflection" dir="ltr" aria-hidden="true" @pointerleave="near = []">
    <svg :width="width" :height="height">
      <line x1="0" :x2="width" :y1="tall + 1" :y2="tall + 1" />
      <line x1="0" :x2="width" :y1="tall + MIDDLE - 1" :y2="tall + MIDDLE - 1" />
      <g v-for="one in bars" :key="one.id" class="reflection__one" :class="[one.under ? 'hue-azure' : 'hue-coral', { 'is-back': isBack(one.id) }]" @pointerenter="near = [one.id]" @click="$emit('choose', one.id)">
        <rect class="reflection__reach" :x="one.x - 2" :y="one.y" :width="wide + 4" :height="one.high" />
        <rect :x="one.x" :y="one.y" :width="wide" :height="one.high" :rx="Math.min(5, wide / 2)" :fill="one.waits ? fillOf('hatch', 'aqua') : 'var(--hue)'" />
      </g>
      <text v-for="mark in marks" :key="mark.n" :x="mark.x" :y="tall + 17" text-anchor="middle">{{ days(mark.n) }}</text>
      <text :x="width" :y="tall + 17" text-anchor="end">{{ now }}</text>
    </svg>
  </div>
</template>

<style scoped>
.reflection { inline-size: 100%; min-inline-size: 0; }
svg { display: block; overflow: visible; }
line { stroke: var(--line); stroke-width: 1; }
text { fill: var(--text-2); font-size: var(--type-1); direction: inherit; unicode-bidi: plaintext; }
.reflection__one { cursor: pointer; transition: opacity var(--time-quick); }
.reflection__one.is-back { opacity: .3; }
.reflection__reach { fill: transparent; }
</style>
