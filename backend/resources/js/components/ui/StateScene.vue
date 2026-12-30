<script setup>
/*
 * A small drawing for each thing that can stand where an answer would have stood, in the hand of the current: five threads of water
 * and what they meet. Empty: they part round a place that is kept free. Missing: they end. Wrong: they are torn. Forbidden: a gate
 * stands across. Off: still water. Offline: two shores. Unknown: they go into something hatched. Old: they fade. Partly: some are
 * whole and some are not. It says nothing that the words beside it do not say.
 */
import { computed, useId } from 'vue';

const props = defineProps({
    state: { type: String, required: true },
    /** It has half a window: more threads and finer ones, in the two hues of the center. */
    wide: { type: Boolean, default: false },
});

const id = useId();
const ROWS = props.wide ? [-4, -3, -2, -1, 0, 1, 2, 3, 4] : [-2, -1, 0, 1, 2];
const STEP = props.wide ? 5 : 9;
const line = (from, to, at) => {
    const all = [];
    for (let x = from; x <= to; x += 4) all.push(`${all.length ? 'L' : 'M'}${x} ${Math.round(at(x) * 100) / 100}`);

    return all.join('');
};
const wave = (k) => (x) => 60 + k * STEP + Math.sin(x / 26 + k * 0.5) * 4;
/** Water that goes round a body of this size. */
const round = (k, r, cx = 110) => (x) => 60 + k * (props.wide ? 4.4 : 6) + Math.sign(k || 1) * (r + Math.abs(k) * (props.wide ? 1.2 : 2)) * Math.exp(-(((x - cx) / (r * 1.5)) ** 2)) + Math.sin(x / 30) * 2;

const SCENES = {
    empty: () => ({ threads: ROWS.filter((k) => k !== 0).map((k) => ({ d: line(0, 220, round(k, 22)) })), ring: { cx: 110, cy: 60, r: 17 } }),
    missing: () => ({ threads: ROWS.map((k) => ({ d: line(0, 92 - Math.abs(k) * 10, wave(k)) })), ring: { cx: 134, cy: 60, r: 20 }, seek: true }),
    error: () => ({
        threads: ROWS.flatMap((k) => [{ d: line(0, 88 + k * 3, (x) => wave(k)(x) + (x > 60 ? (x - 60) ** 2 / 90 : 0)) }, { d: line(124 + k * 3, 220, (x) => wave(k)(x) - (x < 152 ? (152 - x) ** 2 / 90 : 0)) }]),
        beads: ROWS.flatMap((k) => { const [a, b] = [88 + k * 3, 124 + k * 3]; return [{ x: a, y: wave(k)(a) + (a - 60) ** 2 / 90 }, { x: b, y: wave(k)(b) - (152 - b) ** 2 / 90 }]; }).filter((_, i) => i % 4 < 2 || i > 6).slice(0, 6),
    }),
    forbidden: () => ({ threads: ROWS.map((k) => ({ d: line(0, 100, wave(k)) })), after: ROWS.map((k) => ({ d: line(128, 220, wave(k)), thin: true })), gate: true }),
    off: () => ({ threads: ROWS.map((k) => ({ d: `M0 ${60 + k * STEP}H220`, thin: k !== 0 })), power: true }),
    offline: () => ({ threads: ROWS.flatMap((k) => [{ d: line(0, 74 - Math.abs(k) * 7, wave(k)) }, { d: line(146 + Math.abs(k) * 7, 220, wave(k)) }]), across: true }),
    unknown: () => ({ threads: ROWS.map((k) => ({ d: line(0, 84, wave(k)) })), hatched: { cx: 122, cy: 60, r: 32 } }),
    old: () => ({ threads: ROWS.map((k) => ({ d: line(0, 220, wave(k)), fades: true })), clock: true }),
    partly: () => ({ threads: ROWS.map((k) => ({ d: line(0, 220, wave(k)), thin: k > 0 })), half: { cx: 110, cy: 60, r: 24 } }),
};
const scene = computed(() => (SCENES[props.state] ?? SCENES.unknown)());
</script>

<template>
  <svg class="scene" :class="[`scene--${state}`, { 'scene--wide': wide }]" viewBox="0 10 220 100" aria-hidden="true" focusable="false">
    <defs>
      <linearGradient :id="`${id}w`" gradientUnits="userSpaceOnUse" x1="0" x2="220" y1="0" y2="0"><stop offset="0" class="scene__s1" /><stop offset="0.5" class="scene__s2" /><stop offset="1" class="scene__s3" /></linearGradient>
      <linearGradient :id="`${id}o`" gradientUnits="userSpaceOnUse" x1="0" x2="220" y1="0" y2="0"><stop offset="0" class="scene__s2" /><stop offset="1" class="scene__s0" /></linearGradient>
      <pattern :id="`${id}h`" width="7" height="7" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="2.4" height="7" class="scene__hatch" /></pattern>
    </defs>
    <path v-for="(one, i) in [...scene.threads, ...(scene.after ?? [])]" :key="i" :d="one.d" class="scene__thread" :class="{ 'scene__thread--thin': one.thin }" :stroke="`url(#${id}${one.fades ? 'o' : 'w'})`" />
    <circle v-for="(bead, i) in scene.beads ?? []" :key="`b${i}`" :cx="bead.x" :cy="bead.y" r="4.5" class="scene__bead" />
    <circle v-if="scene.ring" v-bind="scene.ring" class="scene__ring" />
    <path v-if="scene.seek" d="M149 75l14 14" class="scene__stroke" />
    <g v-if="scene.gate"><rect x="102" y="12" width="24" height="96" rx="12" class="scene__gate" /><circle cx="114" cy="56" r="4.5" class="scene__hole" /><rect x="112" y="58" width="4" height="12" rx="2" class="scene__hole" /></g>
    <g v-if="scene.power"><circle cx="110" cy="60" r="25" class="scene__plate" /><path d="M110 47v12M102 52a12 12 0 1 0 16 0" class="scene__stroke" /></g>
    <g v-if="scene.across"><path d="M84 60h52" class="scene__gap" /><circle cx="78" cy="60" r="5" class="scene__bead" /><circle cx="142" cy="60" r="5" class="scene__bead" /></g>
    <g v-if="scene.hatched"><circle v-bind="scene.hatched" class="scene__plate" /><circle v-bind="scene.hatched" :fill="`url(#${id}h)`" class="scene__edge" /></g>
    <g v-if="scene.clock"><circle cx="110" cy="60" r="25" class="scene__plate" /><circle cx="110" cy="60" r="17" class="scene__stroke" /><path d="M110 50v10l7 5" class="scene__stroke" /></g>
    <g v-if="scene.half"><circle v-bind="scene.half" class="scene__plate" /><path d="M110 40a20 20 0 0 1 0 40z" class="scene__full" /><path d="M110 40a20 20 0 0 0 0 40z" :fill="`url(#${id}h)`" class="scene__edge" /></g>
  </svg>
</template>

<style scoped>
.scene { --mark: var(--text); display: block; inline-size: 100%; block-size: auto; overflow: visible; }
html[dir='rtl'] .scene { transform: scaleX(-1); }
.scene--error { --mark: var(--coral-b); }
.scene--forbidden, .scene--offline { --mark: var(--amber-b); }
.scene__s0 { stop-color: var(--teal-b); stop-opacity: 0; }
.scene__s1 { stop-color: var(--teal-b); stop-opacity: 0; }
.scene__s2 { stop-color: var(--teal-b); }
.scene__s3 { stop-color: var(--aqua-b); stop-opacity: 0; }
.scene__thread { fill: none; stroke-width: 4; stroke-linecap: round; }
.scene__thread--thin { stroke-width: 2; stroke-dasharray: 1 7; }
.scene--off .scene__thread { stroke-width: 3; stroke-dasharray: none; opacity: 0.5; }
.scene__bead { fill: var(--mark); stroke: var(--fill-b, var(--page)); stroke-width: 3; }
.scene__ring { fill: none; stroke: var(--text-2); stroke-width: 2.5; stroke-dasharray: 5 6; stroke-linecap: round; }
.scene--wide .scene__thread { stroke-width: 1.7; }
.scene--wide .scene__thread--thin { stroke-width: 1.2; stroke-dasharray: 0.5 4; }
.scene--wide .scene__s2 { stop-color: var(--center-b); }
.scene--wide :is(.scene__s1, .scene__s0) { stop-color: var(--center-b); }
.scene--wide .scene__s3 { stop-color: var(--center-d); stop-opacity: 0.9; }
.scene--wide .scene__ring { stroke-width: 1.4; stroke-dasharray: 3 4; }
.scene--wide .scene__stroke { stroke-width: 2; }
.scene--wide .scene__bead { stroke-width: 1.4; r: 2.6px; }
.scene__gate { fill: var(--mark); }
.scene__hole { fill: #1f1200; }
.scene__stroke { fill: none; stroke: var(--text); stroke-width: 3.2; stroke-linecap: round; stroke-linejoin: round; }
.scene__plate { fill: var(--fill-b, var(--page)); stroke: none; }
.scene__edge { stroke: var(--text-3); stroke-width: 2; }
.scene__hatch { fill: var(--text-3); }
.scene__full { fill: var(--aqua-b); }
.scene__gap { stroke: var(--text-3); stroke-width: 2.5; stroke-dasharray: 1 8; stroke-linecap: round; }
</style>
