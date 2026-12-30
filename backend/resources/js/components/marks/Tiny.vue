<script setup>
/* The course of one figure in the size of a word: columns, the last one now. */
import { computed, ref } from 'vue';
import { useWidth } from '../charts/width.js';
import { barOf } from '../../lib/pieces.js';

const props = defineProps({ values: { type: Array, required: true }, hue: { type: String, default: 'violet' }, height: { type: Number, default: 44 }, label: { type: String, default: null } });
const host = ref(null);
const width = useWidth(host, 160);
const numbers = computed(() => props.values.map((v) => (v === null || v === undefined ? null : Number(v))));
const most = computed(() => Math.max(...numbers.value.map((v) => Math.abs(v ?? 0))) || 1);
const slot = computed(() => width.value / Math.max(1, numbers.value.length));
const bars = computed(() => numbers.value.map((v, i) => { const w = Math.max(1.5, slot.value - Math.min(4, slot.value * 0.28)), h = v === null ? props.height * 0.5 : v === 0 ? 0 : Math.max(2, (Math.abs(v) / most.value) * props.height); return { i, h, d: barOf(slot.value * i + (slot.value - w) / 2, props.height - h, w, h, Math.min(5, w / 2), 1.5), none: v === null }; }));
</script>

<template>
  <div ref="host" class="tiny" :class="`hue-${hue}`" :style="{ '--pace': `${Math.min(18, 360 / Math.max(1, values.length)).toFixed(1)}ms` }"><svg class="fits" :width="width" :height="height" :role="label ? 'img' : null" :aria-label="label" :aria-hidden="label ? null : 'true'"><path v-for="one in bars" v-show="one.h > 0" :key="one.i" :d="one.d" :class="{ now: one.i === bars.length - 1, none: one.none }" :style="{ '--i': one.i }" /></svg></div>
</template>

<style scoped>
.tiny { min-width: 0; }
svg { display: block; direction: ltr; }
path { fill: var(--tiny, var(--hue)); transform-box: fill-box; transform-origin: 50% 100%; animation: rise var(--time-slow) var(--spring) backwards; animation-delay: calc(var(--i) * var(--pace)); }
.now { fill: var(--now); }
/* Nobody knows it: hatched, and no height of its own. Nought has nothing at all. */
.none { fill: url(#hatch-plain); opacity: 0.6; }
@keyframes rise { from { transform: scaleY(0.05); } }
</style>
