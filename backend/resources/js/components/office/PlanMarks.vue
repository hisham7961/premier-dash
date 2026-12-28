<script setup>
/*
 * What lies over the plan of a floor while it is arranged: the quiet grid, what is chosen with its handles, the lines
 * a piece clings to, and what cannot stand where it is. As `office/arrange/drawing.js` draws them in the model.
 */
import { useId } from 'vue';

defineProps({
    /** A floor of `readPlan`. */
    floor: { type: Object, required: true },
    /** `{ x, z, w, d, turn, kind, hot, wrong }`, from `arrangeFlat`. */
    sheets: { type: Array, default: () => [] },
    /** `{ x, z, w, d, turn }`: hatched. */
    wrong: { type: Array, default: () => [] },
    grid: { type: Boolean, default: true },
    rim: { type: Number, default: 0.7 },
});

const id = useId();
const box = ({ x, z, w, d, turn = 0 }) => ({ x: -w / 2, y: -d / 2, width: w, height: d, transform: `translate(${x} ${z}) rotate(${-turn})` });
</script>

<template>
  <svg class="marks" :viewBox="[-rim, -rim, floor.width + 2 * rim, floor.depth + 2 * rim].join(' ')" aria-hidden="true" focusable="false">
    <defs>
      <pattern :id="`${id}-grid`" width="1" height="1" patternUnits="userSpaceOnUse"><path class="marks__line" d="M1 0H0V1" /></pattern>
      <pattern :id="`${id}-hatch`" width="0.24" height="0.24" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect class="marks__ground" width="0.24" height="0.24" /><rect class="marks__stripe" width="0.1" height="0.24" /></pattern>
    </defs>
    <rect v-if="grid" :width="floor.width" :height="floor.depth" :fill="`url(#${id}-grid)`" />
    <rect v-for="(one, n) in wrong" :key="`w${n}`" class="marks__wrong" v-bind="box(one)" :fill="`url(#${id}-hatch)`" />
    <template v-for="(one, n) in sheets" :key="n">
      <circle v-if="one.kind === 'knob'" class="marks__knob" :class="{ 'marks__knob--hot': one.hot }" :cx="one.x" :cy="one.z" :r="one.w / 2" />
      <rect v-else :class="[`marks__${one.kind}`, { [`marks__${one.kind}--hot`]: one.hot, 'marks__chosen--wrong': one.wrong }]" v-bind="box(one)" :rx="one.kind === 'guide' ? 0 : 0.06" />
    </template>
  </svg>
</template>

<style scoped>
.marks { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; }
.marks__line { fill: none; stroke: var(--hq-plan-wall); stroke-width: 0.015; opacity: 0.35; }
.marks__ground { fill: var(--danger-tint); opacity: 0.7; }
.marks__stripe { fill: var(--danger); }
.marks__wrong { stroke: var(--danger-text); stroke-width: 0.05; }
.marks__chosen, .marks__spot { fill: none; stroke: var(--hq-chosen); stroke-width: 0.07; }
.marks__chosen--wrong { stroke: var(--danger-text); }
.marks__meant { fill: none; stroke: var(--hq-chosen); stroke-width: 0.04; opacity: 0.7; }
.marks__guide { fill: var(--hq-brass); }
.marks__bar { fill: var(--hq-chosen); }
.marks__bar--hot, .marks__knob--hot { fill: var(--hq-brass); }
.marks__knob { fill: var(--hq-chosen); }
</style>
