<script setup>
/*
 * What came in, what it cost and what was left, as water: the sources join, what is spent leaves at its gate, and the rest arrives.
 * Pointing at a part quiets the others and tells the page (`near`), which lights the tile that explains it.
 *
 *     <River :sources="[{ key, name, value, hue, say }]" :gates="[{ key, name, say }]" :branches="[{ key, name, value, hue, say, isUnsure }]"
 *            :goal="{ key, name, value, say, share }" :total="…" />
 *
 * `say` is the figure as it is written. A part whose amount is not known has no thickness; it is hatched and named.
 */
import { computed, onBeforeUnmount, onMounted, ref, useId } from 'vue';
import { riverOf } from './river.js';
import { useWidth } from '../charts/width.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    label: { type: String, required: true },
    sources: { type: Array, required: true },
    branches: { type: Array, required: true },
    goal: { type: Object, required: true },
    gates: { type: Array, default: () => [] },
    total: { type: [String, Number], default: null },
    height: { type: Number, default: 290 },
    start: { type: Number, default: 156 },
    end: { type: Number, default: 150 },
    pitch: { type: Number, default: 36 },
});
const near = defineModel('near', { type: String, default: null });
const { locale } = useI18n();
const id = useId();
const host = ref(null);
const width = useWidth(host, 850);
/** It takes the room its tile has, and never less than `height`. */
const high = ref(props.height);
let watching = null;
onMounted(() => { if (typeof ResizeObserver === 'undefined') return; watching = new ResizeObserver(([entry]) => { const found = Math.max(props.height, Math.floor(entry.contentRect.height)); if (Math.abs(found - high.value) > 1) high.value = found; }); watching.observe(host.value); });
onBeforeUnmount(() => watching?.disconnect());
/* In a small window the names give way to the water: they turn over two lines, and stand further from each other. */
const slim = computed(() => width.value < 520);
const start = computed(() => (slim.value ? 84 : props.start));
const end = computed(() => (slim.value ? 92 : props.end));
const river = computed(() => riverOf(props, { width: width.value, height: high.value, start: start.value, end: end.value, pitch: slim.value ? 50 : props.pitch }));
const isRtl = computed(() => locale.value === 'ar');
const goalPart = computed(() => ({ ...props.goal }));
const rows = computed(() => [...props.sources, ...props.branches, goalPart.value]);
const off = (...keys) => near.value !== null && !keys.includes(near.value);
const isSource = computed(() => props.sources.some((one) => one.key === near.value));
const isAll = computed(() => near.value === null || near.value === props.goal.key);
const lit = (key) => (isAll.value || near.value === key || (props.sources.some((one) => one.key === near.value) && key === props.goal.key) ? null : 'is-quiet');
</script>

<template>
  <figure ref="host" class="river" :class="{ 'river--slim': slim }" :style="{ minBlockSize: `${height}px` }" :aria-label="label" @pointerleave="near = null">
    <svg v-if="river" :viewBox="`0 0 ${width} ${high}`" :width="width" :height="high" aria-hidden="true">
      <defs>
        <linearGradient :id="`${id}t`" gradientUnits="userSpaceOnUse" :x1="river.xT" y1="0" :x2="river.xEnd" y2="0">
          <stop offset="0" style="stop-color: var(--teal-a)" /><stop offset="0.45" style="stop-color: var(--aqua-a)" /><stop offset="0.8" style="stop-color: var(--lime-a)" /><stop offset="1" style="stop-color: var(--lime-b)" />
        </linearGradient>
        <linearGradient v-for="one in river.inflows" :id="`${id}${one.key}`" :key="one.key" gradientUnits="userSpaceOnUse" :x1="river.x0" y1="0" :x2="river.xT" y2="0">
          <stop offset="0" :style="{ stopColor: `var(--${one.hue}-b)` }" /><stop offset="0.35" :style="{ stopColor: `var(--${one.hue}-a)` }" /><stop offset="1" style="stop-color: var(--teal-a)" />
        </linearGradient>
        <linearGradient v-for="one in river.out" :id="`${id}${one.key}`" :key="one.key" gradientUnits="userSpaceOnUse" :x1="one.x0" y1="0" :x2="river.xEnd" y2="0">
          <stop offset="0" style="stop-color: var(--aqua-a)" /><stop offset="0.3" :style="{ stopColor: `var(--${one.hue}-a)` }" /><stop offset="1" :style="{ stopColor: `var(--${one.hue}-b)` }" />
        </linearGradient>
        <linearGradient :id="`${id}s`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff" stop-opacity="0.38" /><stop offset="0.22" stop-color="#fff" stop-opacity="0" /><stop offset="0.72" stop-color="#002a30" stop-opacity="0" /><stop offset="1" stop-color="#002a30" stop-opacity="0.22" /></linearGradient>
        <!-- The lines run through the trunk as a texture. Which money went where nobody knows, so what is pointed at lights its own stretch only. -->
        <clipPath :id="`${id}n`"><rect :x="isSource ? 0 : river.xT" y="-20" :width="isSource ? river.xT : width" :height="high + 40" /></clipPath>
        <clipPath :id="`${id}c`"><rect class="river__fills" x="0" y="-20" :width="width" :height="high + 40" /></clipPath>
      </defs>
      <g :transform="isRtl ? `translate(${width} 0) scale(-1 1)` : null">
        <g :clip-path="`url(#${id}c)`">
          <path v-for="one in river.out" :key="one.key" class="river__part" :class="lit(one.key)" :d="one.d" :fill="one.isUnsure ? 'url(#hatch-plain)' : `url(#${id}${one.key})`" @pointerenter="near = one.key" />
          <path v-for="one in river.inflows" :key="one.key" class="river__part" :class="lit(one.key)" :d="one.d" :fill="one.isUnsure ? 'url(#hatch-plain)' : `url(#${id}${one.key})`" @pointerenter="near = one.key" />
          <path class="river__part" :class="lit(goal.key)" :d="river.line" :fill="`url(#${id}t)`" @pointerenter="near = goal.key" />
          <path class="river__shade" :d="river.line" :fill="`url(#${id}s)`" />
          <g class="river__streams" :clip-path="isAll ? null : `url(#${id}n)`"><path v-for="one in river.streams" :key="one.key" :d="one.d" :class="{ 'is-quiet': !isAll && near !== one.from && near !== one.to, 'is-lit': !isAll && (near === one.from || near === one.to) }" /></g>
          <g class="river__run"><path v-for="one in river.streams" :key="one.key" :d="one.d" pathLength="100" /></g>
          <line v-for="(gate, n) in river.gates.slice(0, gates.length)" :key="n" class="river__gate" :x1="gate.x" :x2="gate.x" :y1="gate.y + 2" :y2="gate.y + gate.thick - 2" />
        </g>
        <rect v-for="one in river.inflows" :key="one.key" class="river__post" :x="river.x0 - 11" :y="one.y" width="7" :height="Math.max(3, one.thick)" rx="3.5" :style="{ fill: one.isUnsure ? 'url(#hatch-plain)' : `var(--${one.hue}-a)` }" />
        <rect v-for="one in [river.goal, ...river.out]" :key="one.key" class="river__post" :x="river.xEnd + 4" :y="one.y" width="7" :height="Math.max(3, one.thick)" rx="3.5" :style="{ fill: one.isUnsure ? 'url(#hatch-plain)' : one.key === goal.key ? 'var(--lime-b)' : `var(--${one.hue}-b)` }" />
      </g>
    </svg>
    <template v-if="river">
      <span v-for="one in river.inflows" :key="one.key" class="river__name river__name--start" :class="lit(one.key)" :style="{ inlineSize: `${start}px`, insetBlockStart: `${one.y + one.thick / 2}px` }" @pointerenter="near = one.key"><b>{{ one.name }}</b><span class="num">{{ one.say }}</span></span>
      <span v-for="one in river.out" :key="one.key" class="river__name river__name--end" :class="lit(one.key)" :style="{ inlineSize: `${end - 10}px`, insetBlockStart: `${one.y + one.thick / 2}px` }" @pointerenter="near = one.key"><b>{{ one.name }}</b><span class="num">{{ one.say }}</span></span>
      <span class="river__name river__name--end" :class="lit(goal.key)" :style="{ inlineSize: `${end - 10}px`, insetBlockStart: `${river.goal.y + river.goal.thick / 2}px` }"><b>{{ goal.name }}</b><span class="num">{{ goal.say }}</span></span>
      <span v-for="(gate, n) in gates" :key="gate.key" class="river__at" :class="{ 'is-quiet': !isAll && near !== gate.key }" :style="{ insetInlineStart: `${river.gates[n].x + 12}px`, insetBlockStart: `${river.top + 11}px` }"><b>{{ gate.name }}</b><span class="num">{{ gate.say }}</span></span>
      <span v-if="!slim" class="river__goal" :class="lit(goal.key)" :style="{ insetInlineEnd: `${end + 26}px`, insetBlockStart: `${river.goal.y + river.goal.thick / 2}px` }"><span class="num">{{ goal.share }}</span><b>{{ goal.nameIn ?? goal.name }}</b></span>
      <slot name="end" :river="river" />
    </template>
    <figcaption class="sr-only"><ul><li v-for="one in rows" :key="one.key">{{ one.name }}: {{ one.say }}</li></ul></figcaption>
  </figure>
</template>

<style scoped>
.river { position: relative; flex: 1 1 auto; margin: 0; }
.river svg { position: absolute; inset: 0; display: block; overflow: visible; }
.river__part { transition: opacity var(--time-base) var(--spring); cursor: default; }
.river__part.is-quiet { opacity: 0.14; }
.river__shade { pointer-events: none; mix-blend-mode: soft-light; }
.river__streams { pointer-events: none; }
.river__streams path { fill: none; stroke: #fff; stroke-opacity: 0.34; stroke-width: 1; transition: stroke-opacity var(--time-base); }
.river__streams path:nth-child(3n) { stroke-opacity: 0.55; }
.river__streams path:nth-child(4n + 1) { stroke: #04333a; stroke-opacity: 0.16; }
.river__streams path.is-quiet { stroke-opacity: 0.05; }
.river__streams path.is-lit { stroke: #fff; stroke-opacity: 0.8; }
.river__run { pointer-events: none; display: none; }
.river__run path { fill: none; stroke: #fff; stroke-width: 2; stroke-linecap: round; stroke-dasharray: 5 200; stroke-dashoffset: 6; }
.river__gate { stroke: #04222a; stroke-opacity: 0.5; stroke-width: 1.5; stroke-dasharray: 2 4; pointer-events: none; }
.river__name, .river__at, .river__goal { position: absolute; display: grid; line-height: 1.25; transition: opacity var(--time-base); }
.river__name { translate: 0 -50%; font-size: var(--type-0); color: var(--text-2); }
.river__name b { overflow: hidden; font-weight: 500; text-overflow: ellipsis; white-space: nowrap; }
.river__name .num { font-size: 15px; font-weight: 650; color: var(--text); }
.river__name--start { inset-inline-start: 0; text-align: start; }
.river__name--end { inset-inline-end: 0; text-align: start; }
.river__at { color: #04222a; font-size: 11.5px; pointer-events: none; }
.river__at b { font-weight: 500; }
.river__at .num { font-size: 17px; font-weight: 700; }
.river__goal { translate: 0 -50%; color: #12240a; text-align: end; pointer-events: none; }
.river__goal .num { font-size: 40px; font-weight: 750; line-height: 1; letter-spacing: -0.03em; }
.river__goal b { font-size: var(--type-1); font-weight: 600; }
:is(.river__name, .river__at, .river__goal).is-quiet { opacity: 0.32; }
@media (prefers-reduced-motion: no-preference) {
    .river__fills { animation: river-fill 1.3s cubic-bezier(0.3, 0.1, 0.2, 1) both; }
    .river__run { display: inline; animation: river-gone 0.6s 3.4s both; }
    .river__run path { animation: river-run 2.6s cubic-bezier(0.4, 0.1, 0.5, 1) 0.8s both; }
    .river__run path:nth-child(3n) { animation-delay: 1.1s; }
    .river__run path:nth-child(5n + 2) { animation-delay: 1.35s; }
}
@keyframes river-fill { from { width: 0; } }
@keyframes river-run { from { stroke-dashoffset: 6; } to { stroke-dashoffset: -100; } }
@keyframes river-gone { to { opacity: 0; } }
.river--slim .river__name { font-size: 11px; }
.river--slim .river__name b { white-space: normal; }
.river--slim .river__at { display: none; }
</style>
