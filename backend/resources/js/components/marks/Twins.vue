<script setup>
/*
 * Two that may be one, as two circles: the surer it is, the further one lies over the other. The first is full, the second a
 * ring over it; broken where something speaks against it. Once somebody has answered they are one, or stand apart.
 *
 *     <Twins sure="likely" :size="48" hue="amber" />      sure: certain | likely | weak      settled: one | two
 *
 * `unknown` leaves the first empty as well: nobody knows what hangs on it. The words stand beside it, always.
 */
import { computed } from 'vue';

const props = defineProps({
    sure: { type: String, default: 'likely' },
    settled: { type: String, default: null },
    size: { type: Number, default: 32 },
    hue: { type: String, default: 'teal' },
    against: { type: Boolean, default: false },
    unknown: { type: Boolean, default: false },
});
const APART = { certain: 0.3, likely: 0.58, weak: 0.86, one: 0, two: 1.2 };
const apart = computed(() => (APART[props.settled ?? props.sure] ?? APART.likely) * props.size);
const wide = computed(() => props.size + apart.value + 4);
const r = computed(() => props.size / 2);
</script>

<template>
  <svg class="twins" :class="[`hue-${hue}`, { 'is-unknown': unknown, 'is-against': against }]" :width="wide" :height="size + 4" :viewBox="`0 0 ${wide} ${size + 4}`" aria-hidden="true">
    <circle class="twins__one" :cx="r + 2" :cy="r + 2" :r="r" />
    <circle class="twins__other" :cx="r + 2 + apart" :cy="r + 2" :r="r" />
  </svg>
</template>

<style scoped>
.twins { display: block; flex: none; overflow: visible; }
:global([dir='rtl'] .twins) { transform: scaleX(-1); }
.twins__one { fill: var(--hue); }
.hue-graphite .twins__one { fill: var(--text-3); }
.twins__other { fill: var(--deep, var(--hue)); fill-opacity: .5; stroke: var(--text); stroke-width: 1.5; transition: cx var(--time-base); }
.is-unknown .twins__one { fill: none; stroke: var(--text-3); stroke-width: 1.5; }
.is-unknown .twins__other { fill: none; stroke: var(--text-2); }
.is-against .twins__other { stroke-dasharray: 4 4; }
@media (prefers-reduced-motion: reduce) { .twins__other { transition: none; } }
</style>
