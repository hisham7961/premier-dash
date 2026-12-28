<script setup>
/*
 * Where the revenue went, seen from the side: it runs from the accounts it came in on, every expense falls out of it into its own well, and
 * the figures the books stop at stand on it where they are reached.
 *
 *     <Falls :sources :drops="[{ key, name, value, say, hue, isUnsure }]" :marks="[{ after, name, say }]" :goal="{ name, say, share }" :total />
 */
import { computed, ref, useId } from 'vue';
import { fallsOf } from './falls.js';
import { useWidth } from '../charts/width.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    label: { type: String, required: true }, sources: { type: Array, required: true }, drops: { type: Array, required: true }, marks: { type: Array, default: () => [] },
    goal: { type: Object, required: true }, total: { type: [String, Number], default: null }, height: { type: Number, default: 320 }, start: { type: Number, default: 150 }, end: { type: Number, default: 34 }, most: { type: Number, default: 190 },
});
const near = defineModel('near', { type: String, default: null });
const { locale } = useI18n();
const id = useId();
const host = ref(null);
const width = useWidth(host, 1100);
const isRtl = computed(() => locale.value === 'ar');
const HEAD = 6;
const falls = computed(() => fallsOf(props, { width: width.value, height: props.height, start: props.start, end: props.end, head: HEAD, most: props.most }));
const markAt = (mark) => { const lane = falls.value.lanes.find(({ key }) => key === mark.after); return lane ? lane.mid + lane.thick / 2 + 18 : falls.value.x0 + 16; };
const quiet = (key) => near.value !== null && near.value !== key;
</script>

<template>
  <figure ref="host" class="falls" :style="{ blockSize: `${height}px` }" :aria-label="label" @pointerleave="near = null">
    <svg v-if="falls" :viewBox="`0 0 ${width} ${height}`" :width="width" :height="height" aria-hidden="true">
      <defs>
        <linearGradient :id="`${id}t`" gradientUnits="userSpaceOnUse" :x1="falls.x0" y1="0" :x2="falls.xEnd" y2="0">
          <stop offset="0" style="stop-color: var(--petrol-a)" /><stop offset="0.24" style="stop-color: var(--teal-a)" /><stop offset="0.6" style="stop-color: var(--aqua-a)" /><stop offset="0.88" style="stop-color: var(--lime-a)" /><stop offset="1" style="stop-color: var(--lime-b)" />
        </linearGradient>
        <linearGradient :id="`${id}s`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff" stop-opacity="0.42" /><stop offset="0.14" stop-color="#fff" stop-opacity="0.04" /><stop offset="0.7" stop-color="#002a30" stop-opacity="0" /><stop offset="1" stop-color="#002a30" stop-opacity="0.3" /></linearGradient>
        <linearGradient v-for="lane in falls.lanes" :id="`${id}${lane.key}`" :key="lane.key" gradientUnits="userSpaceOnUse" x1="0" :y1="lane.y1" x2="0" :y2="falls.yFoot"><stop offset="0" style="stop-color: var(--aqua-a)" /><stop offset="0.35" :style="{ stopColor: `var(--${lane.hue}-a)` }" /><stop offset="1" :style="{ stopColor: `var(--${lane.hue}-b)` }" /></linearGradient>
      </defs>
      <g :transform="isRtl ? `translate(${width} 0) scale(-1 1)` : null">
        <g v-for="lane in falls.lanes" :key="lane.key" class="falls__lane" :class="{ 'is-quiet': quiet(lane.key) }" :style="{ '--n': lane.n }" @pointerenter="near = lane.key">
          <!-- The well: as wide for all of them, so that only what stands in it says how much. -->
          <ellipse :cx="lane.mid" :cy="falls.yFoot" :rx="Math.max(26, lane.thick)" ry="7" :style="{ fill: `var(--${lane.hue}-b)`, opacity: 0.35 }" />
          <ellipse :cx="lane.mid" :cy="falls.yFoot" :rx="Math.max(15, lane.thick * 0.7)" ry="4" :style="{ fill: `var(--${lane.hue}-a)`, opacity: 0.8 }" />
          <path :d="lane.d" :fill="lane.isUnsure ? 'url(#hatch-plain)' : `url(#${id}${lane.key})`" />
          <rect :x="lane.mid - 48" :y="lane.y2" width="96" :height="height - lane.y2" fill="transparent" />
        </g>
        <ellipse :cx="falls.goal.mid" :cy="falls.yFoot" :rx="falls.goal.thick * 0.78" ry="15" style="fill: var(--lime-b)" opacity="0.22" /><ellipse :cx="falls.goal.mid" :cy="falls.yFoot" :rx="falls.goal.thick * 0.6" ry="8" style="fill: var(--lime-a)" opacity="0.6" />
        <path class="falls__body" :class="{ 'is-quiet': near !== null }" :d="falls.line" :fill="`url(#${id}t)`" /><path :d="falls.line" :fill="`url(#${id}s)`" class="falls__shade" />
        <g class="falls__streams"><path v-for="one in falls.streams" :key="one.key" :d="one.d" :class="{ 'is-lit': near !== null && one.to === near }" /></g>
        <g class="falls__run"><path v-for="one in falls.streams" :key="one.key" :d="one.d" pathLength="100" /></g>
        <rect v-for="one in falls.inlets" :key="one.key" :x="falls.x0 - 12" :y="one.y" width="7" :height="Math.max(3, one.thick - 1)" rx="3" :style="{ fill: `var(--${one.hue}-a)` }" />
      </g>
    </svg>
    <template v-if="falls">
      <span v-for="(one, n) in falls.inlets" :key="one.key" class="falls__name" :style="{ inlineSize: `${start - 22}px`, insetBlockStart: n === 0 ? `${one.y + one.thick / 2 - 18}px` : `${one.y - 14 + n * 14}px` }"><b dir="auto">{{ one.name }}</b><span class="num">{{ one.say }}</span></span>
      <span v-for="(mark, n) in marks" :key="mark.name" class="falls__mark" :class="{ 'is-quiet': near !== null, 'falls__mark--first': n === 0 }" :style="{ insetInlineStart: `${markAt(mark)}px`, insetBlockStart: `${falls.head + 12}px` }"><b>{{ mark.name }}</b><span class="num">{{ mark.say }}</span></span>
      <span class="falls__goal" :style="{ insetInlineStart: `${falls.goal.mid}px`, insetBlockStart: `${(falls.head + 40 + falls.yFoot) / 2 + 14}px` }"><span class="num">{{ goal.share }}</span><b>{{ goal.name }}</b></span>
      <span v-for="lane in falls.lanes" :key="lane.key" class="falls__well" :class="{ 'is-quiet': quiet(lane.key) }" :style="{ insetInlineStart: `${lane.mid}px`, insetBlockStart: `${falls.yFoot + 10}px` }"><b dir="auto">{{ lane.name }}</b><span class="num">{{ lane.say }}</span></span>
    </template>
    <figcaption class="sr-only"><ul><li v-for="one in [...sources, ...drops, goal]" :key="one.key">{{ one.name }}: {{ one.say }}</li></ul></figcaption>
  </figure>
</template>

<style scoped>
.falls { position: relative; margin: 0; }
.falls svg { position: absolute; inset: 0; display: block; overflow: visible; }
.falls__lane, .falls__body, .falls span { transition: opacity var(--time-base) var(--spring); }
.is-quiet { opacity: 0.28; }
.falls__shade { mix-blend-mode: soft-light; pointer-events: none; }
.falls__streams, .falls__run { pointer-events: none; }
.falls__streams path { fill: none; stroke: #fff; stroke-opacity: 0.15; }
.falls__streams path:nth-child(3n) { stroke-opacity: 0.3; }
.falls__streams path.is-lit { stroke-opacity: 0.95; }
.falls__run { display: none; }
.falls__run path { fill: none; stroke: #fff; stroke-width: 2; stroke-linecap: round; stroke-dasharray: 4 200; stroke-dashoffset: 5; }
.falls__name, .falls__mark, .falls__goal, .falls__well { position: absolute; display: grid; line-height: 1.25; }
.falls__name { inset-inline-start: 0; font-size: var(--type-0); color: var(--text-2); }
:is(.falls__name, .falls__well) b { overflow: hidden; font-weight: 500; text-overflow: ellipsis; white-space: nowrap; }
.falls__name .num { font-size: 16px; font-weight: 650; color: var(--text); }
.falls__mark { color: #042a30; font-size: 11.5px; pointer-events: none; }
.falls__mark b { font-weight: 500; }
.falls__mark .num { font-size: 21px; font-weight: 750; letter-spacing: -0.02em; }
.falls__mark--first { color: #eafffb; }
.falls__goal { translate: 0 -50%; inline-size: 190px; margin-inline-start: -95px; color: #12240a; text-align: center; justify-items: center; pointer-events: none; }
.falls__goal .num { font-size: 38px; font-weight: 750; line-height: 1; letter-spacing: -0.035em; }
.falls__goal b { font-size: var(--type-1); font-weight: 600; }
.falls__well { justify-items: center; inline-size: 128px; margin-inline-start: -64px; font-size: var(--type-0); color: var(--text-2); text-align: center; }
.falls__well b { max-inline-size: 128px; }
.falls__well .num { font-size: 15px; font-weight: 650; color: var(--text); }
@media (prefers-reduced-motion: no-preference) {
    .falls__body { clip-path: inset(-20px 0 -20px 0); animation: falls-in 0.9s cubic-bezier(0.3, 0.1, 0.2, 1) both; }
    .falls__lane { animation: falls-down 0.6s cubic-bezier(0.5, 0, 0.7, 1) calc(0.35s + var(--n) * 110ms) both; }
    .falls__run { display: inline; animation: river-off 0.5s 3.4s both; }
    .falls__run path { animation: falls-run 2.6s cubic-bezier(0.4, 0.1, 0.6, 1) 0.8s both; }
}
@keyframes falls-in { from { clip-path: inset(-20px 100% -20px 0); } }
@keyframes falls-down { from { clip-path: inset(0 0 100% 0); } to { clip-path: inset(-20px -60px -20px -60px); } }
@keyframes falls-run { to { stroke-dashoffset: -100; } }
@keyframes river-off { to { opacity: 0; } }
@media (max-width: 899px) { .falls { min-inline-size: 700px; } }
</style>
