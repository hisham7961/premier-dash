<script setup>
/*
 * How far something went round towards its goal: one lap is the goal, and what went beyond it goes round again, each lap inside the one before.
 * So four times the goal looks like four times the goal. The laps that are done stand in the hue of the matter; the one that runs now has a
 * bead at its head and, with `now`, the colour of what stands now. `share` is of the goal, 1 for all of it.
 */
import { computed } from 'vue';
import { fillOf } from '../charts/looks.js';

const props = defineProps({ label: { type: String, required: true }, share: { type: Number, default: null }, size: { type: Number, default: 128 }, thick: { type: Number, default: 9 }, hue: { type: String, default: 'violet' }, now: { type: Boolean, default: false }, open: { type: Boolean, default: false } });
/** The more laps, the thinner each: the middle stays free for the figure. */
const thin = computed(() => Math.min(props.thick, (props.size / 2 - props.size * 0.23) / Math.min(5, Math.max(1, Math.ceil((props.share ?? 1) - 0.005))) - 2.5));
const laps = computed(() => {
    if (props.share === null) return [];
    const count = Math.min(5, Math.max(1, Math.ceil(props.share - 0.005)));

    return Array.from({ length: count }, (_, n) => {
        const r = props.size / 2 - thin.value / 2 - n * (thin.value + 2.5) - 1;

        return { n, r, long: 2 * Math.PI * r, share: Math.min(1, Math.max(0, props.share - n)), isLast: n === count - 1, head: [props.size / 2 + r * Math.sin(2 * Math.PI * Math.min(1, Math.max(0, props.share - n))), props.size / 2 - r * Math.cos(2 * Math.PI * Math.min(1, Math.max(0, props.share - n)))] };
    });
});
</script>

<template>
  <div class="laps" :style="{ inlineSize: `${size}px`, blockSize: `${size}px` }">
    <svg :width="size" :height="size" :viewBox="`0 0 ${size} ${size}`" role="img" :aria-label="label">
      <g :transform="`rotate(-90 ${size / 2} ${size / 2})`">
        <circle v-if="share === null" class="laps__way is-open" :cx="size / 2" :cy="size / 2" :r="size / 2 - thin / 2 - 1" :stroke-width="thin" />
        <template v-for="lap in laps" :key="lap.n">
          <circle class="laps__way" :cx="size / 2" :cy="size / 2" :r="lap.r" :stroke-width="thin" />
          <circle v-if="lap.share > 0" class="laps__run" :cx="size / 2" :cy="size / 2" :r="lap.r" :stroke-width="thin" pathLength="1" :stroke-dasharray="`${Math.max(0.004, lap.share)} 1.2`" :class="{ 'is-now': now && lap.isLast }" :style="{ '--n': lap.n, stroke: open ? fillOf('hatch', hue) : now && lap.isLast ? 'var(--now)' : `var(--${hue}-${['hue', 'lit', 'deep', 'hue', 'lit'][lap.n]})` }" :stroke-linecap="lap.share >= 0.999 ? 'butt' : 'round'" />
        </template>
      </g>
      <circle v-if="laps.length && !open && share > 0.03 && thin >= 9" class="laps__bead" :cx="laps[laps.length - 1].head[0]" :cy="laps[laps.length - 1].head[1]" :r="thin * 0.24" />
    </svg>
    <div class="laps__mid"><slot /></div>
  </div>
</template>

<style scoped>
.laps { position: relative; flex: none; }
.laps svg { display: block; }
.laps circle { fill: none; }
.laps__way { stroke: var(--rest); }
/* Nobody has the figure: the way stands in dashes and nothing has gone round it. */
.laps__way.is-open { stroke: var(--rest-lit); stroke-dasharray: 3 5; }
.laps circle.laps__bead { fill: var(--behind, var(--fill-b)); }
.laps__mid { position: absolute; inset: 0; display: grid; place-content: center; justify-items: center; line-height: var(--leading-tight); text-align: center; }
@media (prefers-reduced-motion: no-preference) { .laps__run { animation: lap var(--time-slow) cubic-bezier(0.3, 0.1, 0.2, 1) calc(var(--n) * var(--time-quick) + var(--time-quick)) backwards; } }
@keyframes lap { from { stroke-dasharray: 0 1.2; } }
</style>
