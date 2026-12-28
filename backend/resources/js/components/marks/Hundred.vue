<script setup>
/* A share of a hundred as a hundred dots: those it reaches are full, or rings where the share is an estimate, and the rest are faint. */
import { computed } from 'vue';
const props = defineProps({ value: { type: [String, Number], default: null }, label: { type: String, required: true }, hue: { type: String, default: 'chalk' }, open: { type: Boolean, default: false }, across: { type: Number, default: 20 } });
const rows = computed(() => 100 / props.across);
const dots = computed(() => Array.from({ length: 100 }, (_, i) => ({ i, x: Math.floor(i / rows.value) + 0.5, y: rows.value - (i % rows.value) - 0.5, on: props.value !== null && i < Math.round(Number(props.value)) })));
</script>

<template>
  <svg class="hundred" :class="`hue-${hue}`" :viewBox="`0 0 ${across} ${rows}`" role="img" :aria-label="label">
    <circle v-for="dot in dots" :key="dot.i" :cx="dot.x" :cy="dot.y" :r="dot.on && open ? 0.31 : 0.38" :class="dot.on ? (open ? 'ringed' : 'on') : 'off'" :style="{ '--i': dot.i }" />
  </svg>
</template>

<style scoped>
.hundred { display: block; inline-size: 100%; }
[dir='rtl'] .hundred { transform: scaleX(-1); }
circle { animation: come 300ms var(--spring) both; animation-delay: calc(var(--i) * 4ms); }
@keyframes come { from { opacity: 0; } }
.on { fill: var(--hue); }
.ringed { fill: none; stroke: var(--hue); stroke-width: 0.17; }
.off { fill: var(--ring-rest); }
</style>
