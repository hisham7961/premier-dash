<script setup>
/*
 * How far something went round towards its goal: one lap is the goal, and what went beyond it goes round again, each lap inside the one before.
 * So four times the goal looks like four times the goal. `share` is of the goal, 1 for all of it.
 */
import { computed } from 'vue';

const props = defineProps({ label: { type: String, required: true }, share: { type: Number, default: null }, size: { type: Number, default: 128 }, thick: { type: Number, default: 9 }, hues: { type: Array, default: () => ['lime', 'aqua', 'teal', 'petrol', 'gold'] }, rest: { type: Boolean, default: true } });
const laps = computed(() => {
    if (props.share === null) return [];
    const count = Math.min(5, Math.max(1, Math.ceil(props.share - 0.005)));

    return Array.from({ length: count }, (_, n) => {
        const r = props.size / 2 - props.thick / 2 - n * (props.thick + 2.5) - 1;

        return { n, r, long: 2 * Math.PI * r, share: Math.min(1, Math.max(0, props.share - n)), hue: props.hues[n % props.hues.length] };
    });
});
</script>

<template>
  <div class="laps" :style="{ inlineSize: `${size}px`, blockSize: `${size}px` }">
    <svg :width="size" :height="size" :viewBox="`0 0 ${size} ${size}`" role="img" :aria-label="label">
      <g :transform="`rotate(-90 ${size / 2} ${size / 2})`">
        <template v-for="lap in laps" :key="lap.n">
          <circle class="laps__way" :cx="size / 2" :cy="size / 2" :r="lap.r" :stroke-width="thick" />
          <circle class="laps__run" :cx="size / 2" :cy="size / 2" :r="lap.r" :stroke-width="thick" pathLength="1" :stroke-dasharray="`${Math.max(0.004, lap.share)} 1.2`" :stroke="`url(#hue-${lap.hue})`" :style="{ '--n': lap.n }" :stroke-linecap="lap.share >= 0.999 ? 'butt' : 'round'" />
        </template>
      </g>
    </svg>
    <div class="laps__mid"><slot /></div>
  </div>
</template>

<style scoped>
.laps { position: relative; flex: none; }
.laps svg { display: block; }
.laps circle { fill: none; }
.laps__way { stroke: color-mix(in srgb, var(--text) 9%, transparent); }
.laps__mid { position: absolute; inset: 0; display: grid; place-content: center; justify-items: center; line-height: 1.15; text-align: center; }
@media (prefers-reduced-motion: no-preference) { .laps__run { animation: lap 0.9s cubic-bezier(0.3, 0.1, 0.2, 1) calc(var(--n) * 160ms + 200ms) both; } }
@keyframes lap { from { stroke-dasharray: 0 1.2; } }
</style>
