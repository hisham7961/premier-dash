<script setup>
/*
 * From a question to the place where questions are asked: a stream for each of the four that are offered, in the colour of the matter
 * it is about, and together where one writes. It says nothing the words under it do not.
 */
import { useId } from 'vue';

defineProps({ hues: { type: Array, required: true }, /** Nothing runs while nothing can be asked: the streams are dots. */ still: { type: Boolean, default: false }, /** They run from the matters down into the place where one writes, and not out of it. */ into: { type: Boolean, default: false } });
const id = useId();
const THREADS = [-2, -1, 0, 1, 2];
const way = (i, k, of) => { const [from, to] = [500 + (i - (of - 1) / 2) * 34 + k * 6, ((i + 0.5) / of) * 1000 + k * 9]; return `M${from} 0C${from} 52 ${to} 26 ${to} 84`; };
</script>

<template>
  <svg class="streams" :class="{ 'streams--still': still, 'streams--into': into }" viewBox="0 0 1000 84" preserveAspectRatio="none" aria-hidden="true" focusable="false">
    <defs><linearGradient v-for="(hue, i) in hues" :id="`${id}${i}`" :key="hue" gradientUnits="userSpaceOnUse" x1="0" x2="0" y1="0" y2="84"><stop offset="0" class="streams__one" /><stop offset="0.62" :style="{ stopColor: `var(--${hue}-hue)` }" /><stop offset="1" :style="{ stopColor: `var(--${hue}-hue)`, stopOpacity: 0.25 }" /></linearGradient></defs>
    <template v-for="(hue, i) in hues" :key="hue"><path v-for="k in THREADS" :key="k" :d="way(i, k, hues.length)" :stroke="`url(#${id}${i})`" class="streams__thread" /></template>
  </svg>
</template>

<style scoped>
.streams { display: block; inline-size: 100%; block-size: 84px; }
html[dir='rtl'] .streams { transform: scaleX(-1); }
.streams--into { transform: scaleY(-1); }
html[dir='rtl'] .streams--into { transform: scale(-1, -1); }
.streams__thread { fill: none; stroke-width: 2.6; vector-effect: non-scaling-stroke; }
.streams__one { stop-color: var(--lime-hue); }
@media (max-width: 899px) { .streams { display: none; } }
.streams--still .streams__thread { stroke-dasharray: 0.1 9; stroke-linecap: round; }
</style>
