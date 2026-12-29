<script setup>
/*
 * What a part of a dashboard will look like, before it holds a figure: its form alone, drawn in one breath. It measures nothing.
 * A panel of a page of its own is drawn by the mark of that page.
 */
import UiIcon from '../UiIcon.vue';
import { markOf } from '../../lib/widgets.js';

defineProps({ kind: { type: String, required: true } });
</script>

<template>
  <span v-if="markOf(kind)" class="sketch sketch--page" aria-hidden="true"><UiIcon :name="markOf(kind)" :size="30" /></span>
  <svg v-else class="sketch" viewBox="0 0 96 56" aria-hidden="true">
    <g v-if="kind === 'kpi'"><rect x="6" y="8" width="30" height="6" rx="3" class="faint" /><rect x="6" y="22" width="62" height="20" rx="6" /><rect x="72" y="32" width="16" height="10" rx="4" class="faint" /></g>
    <g v-else-if="kind === 'scorecard'"><template v-for="x in [6, 36, 66]" :key="x"><rect :x="x" y="12" width="16" height="5" rx="2.5" class="faint" /><rect :x="x" y="24" width="24" height="16" rx="5" /></template></g>
    <path v-else-if="kind === 'line_chart'" d="M6 44 L24 28 L42 34 L62 14 L90 22" class="line" />
    <g v-else-if="kind === 'area_chart'"><path d="M6 44 L24 28 L42 34 L62 14 L90 22 L90 52 L6 52 Z" class="faint" /><path d="M6 44 L24 28 L42 34 L62 14 L90 22" class="line" /></g>
    <g v-else-if="kind === 'bar_chart'"><rect v-for="[x, h] in [[6, 22], [24, 36], [42, 28], [60, 44], [78, 32]]" :key="x" :x="x" :y="52 - h" width="13" :height="h" rx="4" /></g>
    <g v-else-if="kind === 'donut_chart'"><circle cx="48" cy="28" r="19" class="ring faint" /><circle cx="48" cy="28" r="19" class="ring" stroke-dasharray="74 120" transform="rotate(-90 48 28)" /></g>
    <g v-else-if="kind === 'ranking'"><rect v-for="[y, w] in [[6, 84], [18, 60], [30, 42], [42, 26]]" :key="y" x="6" :y="y" :width="w" height="8" rx="4" /></g>
    <g v-else><rect x="6" y="6" width="84" height="8" rx="3" /><template v-for="y in [20, 32, 44]" :key="y"><rect x="6" :y="y" width="34" height="6" rx="3" class="faint" /><rect x="48" :y="y" width="16" height="6" rx="3" class="faint" /><rect x="74" :y="y" width="16" height="6" rx="3" class="faint" /></template></g>
  </svg>
</template>

<style scoped>
.sketch { display: block; inline-size: 96px; block-size: 56px; fill: currentColor; }
.sketch--page { display: grid; place-items: center; }
.faint { opacity: 0.32; }
.line { fill: none; stroke: currentColor; stroke-width: 5; stroke-linecap: round; stroke-linejoin: round; }
.ring { fill: none; stroke: currentColor; stroke-width: 10; }
</style>
