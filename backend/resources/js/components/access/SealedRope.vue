<script setup>
/*
 * Whether a log is whole, as a rope of two strands with a seal at every turn. Whole: both run through. Not read through yet, or not
 * readable: they are drawn open, because nobody knows. Changed behind the platform: the rope is parted. The words beside it say which.
 */
import { computed, useId } from 'vue';

const props = defineProps({ state: { type: String, default: 'unknown', validator: (v) => ['whole', 'unknown', 'parted'].includes(v) } });
const id = useId();
const TURN = 62;
const strand = (from, to, side) => { const at = []; for (let x = from; x <= to; x += 4) at.push(`${x} ${(60 + side * 30 * Math.sin((x / TURN) * Math.PI)).toFixed(1)}`); return `M${at.join('L')}`; };
const parts = computed(() => (props.state === 'parted' ? [[0, 372], [496, 868]] : [[0, 868]]));
const seals = computed(() => Array.from({ length: 15 }, (_, i) => i * TURN).filter((x) => parts.value.some(([from, to]) => x >= from && x <= to)));
</script>

<template>
  <svg class="rope" :class="`rope--${state}`" viewBox="-8 0 884 120" aria-hidden="true" focusable="false">
    <defs><linearGradient :id="id" gradientUnits="userSpaceOnUse" x1="0" x2="868" y1="0" y2="0"><stop offset="0" class="rope__a" /><stop offset="1" class="rope__b" /></linearGradient></defs>
    <g v-for="[from, to] in parts" :key="from" :stroke="`url(#${id})`">
      <template v-for="k in 3" :key="k"><path :d="strand(from, to, 1 - k * 0.14)" /><path :d="strand(from, to, -(1 - k * 0.14))" class="rope__under" /></template>
    </g>
    <circle v-for="x in seals" :key="x" :cx="x" cy="60" r="7" :class="{ 'rope__end': state === 'parted' && (x === 372 || x === 496) }" />
  </svg>
</template>

<style scoped>
.rope { display: block; inline-size: 100%; block-size: auto; }
html[dir='rtl'] .rope { transform: scaleX(-1); }
.rope path { fill: none; stroke-width: 4; }
.rope__under { opacity: 0.55; }
.rope__a { stop-color: var(--teal-hue); }
.rope__b { stop-color: var(--now); }
.rope circle { fill: var(--bone); }
.rope--unknown path { stroke: var(--text-3); stroke-width: 3; stroke-dasharray: 3 9; stroke-linecap: round; }
.rope--unknown circle { fill: var(--fill-b); stroke: var(--text-2); stroke-width: 2.5; }
.rope--parted .rope__b { stop-color: var(--coral-hue); }
.rope .rope__end { fill: var(--coral-hue); }
</style>
