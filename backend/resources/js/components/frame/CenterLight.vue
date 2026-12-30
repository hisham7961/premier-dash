<script setup>
/*
 * The light of a center: the pattern that is its own, in its two hues, at rest behind what is read. It says nothing and is not
 * announced. It fills whatever holds it, from the end of the page towards the middle, and fades before it comes to a word.
 *
 *     <CenterLight center="legal" />              in the foot of the rail, a tile that leads, a place on the map
 *
 * `strength` is how much of it is seen, 1 for all.
 */
import { computed, useId } from 'vue';
import { CENTER } from '../../lib/designTokens.js';

const props = defineProps({
    center: { type: String, required: true },
    strength: { type: Number, default: 1 },
    /** Where it is brightest: `foot` or `end`. */
    from: { type: String, default: 'foot' },
});
const id = useId();
const many = (count, make) => Array.from({ length: count }, (_, n) => make(n));

/* Each is drawn in a field of 400 by 260: lines as paths, points as circles, bodies as rectangles. The later ones stand nearer. */
const DRAWN = {
    current: () => ({ lines: many(10, (n) => `M-10 ${70 + n * 19}C90 ${22 + n * 21} 170 ${136 + n * 13} 410 ${34 + n * 20}`) }),
    falls: () => ({ lines: many(11, (n) => `M${-20 + n * 8} ${40 + n * 9}H${150 + n * 13}C${190 + n * 14} ${40 + n * 9} ${206 + n * 15} ${70 + n * 8} ${206 + n * 15} ${118 + n * 6}V270`) }),
    columns: () => ({ bodies: many(29, (n) => { const high = 40 + n * 5 + ((n * 37) % 11) * 7; return { x: 3 + n * 14, y: 262 - high, w: 6, h: high + 20, r: 3 }; }) }),
    crates: () => ({ bodies: many(20, (n) => n).flatMap((n) => many(2 + Math.floor(n / 3) + ((n * 7) % 4), (up) => ({ x: 4 + n * 20, y: 242 - up * 20, w: 14, h: 14, r: 4 }))) }),
    threads: () => ({ lines: many(12, (n) => `M-10 ${34 + n * 19}C150 ${34 + n * 19} 230 ${240 - ((n * 7) % 12) * 19} 410 ${240 - ((n * 7) % 12) * 19}`) }),
    seal: () => ({ rings: many(9, (n) => ({ x: 306, y: 206, r: 26 + n * 24 })) }),
    circuit: () => ({
        lines: many(8, (n) => `M-10 ${46 + n * 26}H${70 + n * 22}l26 ${n % 2 ? 26 : -26}H${300 + (n % 3) * 27}l20 ${n % 2 ? -20 : 20}H410`),
        // Where a line turns first, and where it has turned for the last time: the narrow foot of the rail sees only the latter.
        points: [...many(8, (n) => ({ x: 70 + n * 22, y: 46 + n * 26, r: 3.4 })), ...many(8, (n) => ({ x: 320 + (n % 3) * 27, y: 46 + n * 26 + (n % 2 ? 6 : -6), r: 3.4 }))],
    }),
    swarm: () => ({ points: many(12, (row) => many(20, (n) => ({ x: 8 + n * 20 + (row % 2) * 10, y: 24 + row * 20, r: 1 + ((row * n + n) % 5) * 0.62 }))).flat() }),
    branches: () => ({ lines: many(11, (n) => `M-10 150C120 150 150 ${150 + (n - 5) * 4} 410 ${150 + (n - 5) * 27}`), points: [{ x: 98, y: 150, r: 4 }] }),
    weave: () => ({ lines: [...many(9, (n) => `M${-20 + n * 54} 270L${120 + n * 54} -10`), ...many(9, (n) => `M${-120 + n * 54} -10L${20 + n * 54} 270`)] }),
    grid: () => ({ lines: [...many(11, (n) => `M${n * 40} -10V270`), ...many(7, (n) => `M-10 ${20 + n * 40}H410`)] }),
};
const drawn = computed(() => (DRAWN[CENTER[props.center]?.pattern ?? 'current'])());
/** The first is the furthest, and the last the nearest. */
const near = (n, of) => ({ opacity: (0.16 + 0.5 * (n / Math.max(1, of - 1))).toFixed(3) });
</script>

<template>
  <svg class="light" :data-center="center" :style="{ opacity: strength }" viewBox="0 0 400 260" preserveAspectRatio="xMaxYMax slice" aria-hidden="true" focusable="false">
    <defs>
      <linearGradient :id="`${id}s`" x1="0" y1="0" x2="1" y2="0"><stop offset="0" class="light__c" /><stop offset="1" class="light__a" /></linearGradient>
      <linearGradient :id="`${id}f`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" class="light__a" /><stop offset="1" class="light__a" stop-opacity="0.06" /></linearGradient>
      <linearGradient :id="`${id}v`" :x1="0" :y1="0" :x2="from === 'end' ? 1 : 0.12" :y2="from === 'end' ? 0.12 : 1"><stop offset="0.12" stop-color="#fff" stop-opacity="0" /><stop offset="1" stop-color="#fff" /></linearGradient>
      <mask :id="`${id}m`"><rect width="400" height="260" :fill="`url(#${id}v)`" /></mask>
    </defs>
    <g :mask="`url(#${id}m)`">
      <rect v-for="(one, n) in drawn.bodies" :key="`b${n}`" :x="one.x" :y="one.y" :width="one.w" :height="one.h" :rx="one.r" :fill="`url(#${id}f)`" :opacity="0.12 + 0.3 * (n / drawn.bodies.length)" />
      <path v-for="(line, n) in drawn.lines" :key="`l${n}`" :d="line" fill="none" :stroke="`url(#${id}s)`" stroke-width="1.2" vector-effect="non-scaling-stroke" v-bind="near(n, drawn.lines.length)" />
      <circle v-for="(ring, n) in drawn.rings" :key="`r${n}`" :cx="ring.x" :cy="ring.y" :r="ring.r" fill="none" class="light__line" stroke-width="1.2" vector-effect="non-scaling-stroke" v-bind="near(drawn.rings.length - n - 1, drawn.rings.length)" />
      <circle v-for="(point, n) in drawn.points" :key="`p${n}`" :cx="point.x" :cy="point.y" :r="point.r" class="light__point" opacity="0.6" />
    </g>
  </svg>
</template>

<style scoped>
.light { position: absolute; inset: 0; inline-size: 100%; block-size: 100%; pointer-events: none; }
html[dir='rtl'] .light { transform: scaleX(-1); }
.light__a { stop-color: var(--center-a); }
.light__c { stop-color: var(--center-c); }
.light__line { stroke: var(--center-a); }
.light__point { fill: var(--center-a); }
</style>
