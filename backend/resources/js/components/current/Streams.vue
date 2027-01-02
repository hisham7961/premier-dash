<script setup>
/*
 * What a whole was made of as time went: one current for each part, lying on each other, each in its own hue and as thick as its figure.
 * The largest lies at the foot, so that it can be read by itself, and the rest lies on top.
 *
 *     <Streams :label="…" :steps="[{ key, name, short }]" :parts="[{ key, name, hue, values, isRest }]" :open="1" currency="KWD" :totals="[…]" />
 *
 * `open`: how many periods at the end are still running or a forecast. The way into them is hatched. A period with a part nobody knows has no
 * pile, because its height would say a sum that is not so: it leaves its place hatched, and its known parts are read by pointing. Parts that
 * fall under nought belong into `Stacks`. `totals` is written only as it was sent.
 */
import { computed, ref, useId } from 'vue';
import { comma } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';
import { fillOf, hueAt, nameOf } from '../charts/looks.js';
import { usePointer } from '../charts/pointer.js';
import { asStep, reach, thinned } from '../charts/scale.js';
import { useWidth } from '../charts/width.js';
import { useSays } from '../marks/says.js';
import { banded, levelled, ordered, piled } from './streams.js';

const props = defineProps({
    label: { type: String, required: true }, steps: { type: Array, required: true }, parts: { type: Array, required: true },
    totals: { type: Array, default: () => [] }, open: { type: Number, default: 0 }, height: { type: Number, default: 260 },
    kind: { type: String, default: 'money' }, currency: { type: String, default: null }, decimals: { type: Number, default: 0 },
});
const { short, full, missing } = useSays(props);
const [host, id] = [ref(null), useId()];
const width = useWidth(host, 720);
const [near, chosen] = [ref(null), ref(null)];
const SIDE = 46, FOOT = 26, TOP = 14;
const parts = computed(() => ordered(props.parts.map((one, i) => ({ ...one, hue: nameOf(one.hue) ?? (one.isRest ? 'graphite' : hueAt(i)) }))));
const pile = computed(() => piled(parts.value, props.steps.length));
const scale = computed(() => reach(pile.value.edges.flat(), { most: 3 }));
const x = (i) => SIDE + (props.steps.length < 2 ? 0.5 : i / (props.steps.length - 1)) * (width.value - SIDE - 8);
const y = (v) => TOP + ((scale.value.high - v) / (scale.value.high - scale.value.low || 1)) * (props.height - TOP - FOOT);
const { at, on } = usePointer({ count: () => props.steps.length, chosen, find: (event, box) => (props.steps.length < 2 ? 0 : Math.min(props.steps.length - 1, Math.max(0, Math.round(((event.clientX - box.left - SIDE) / (width.value - SIDE - 8)) * (props.steps.length - 1))))) });
/** A period that stands alone between two that do not is as wide as a third of a step. */
const along = (run) => (run.length > 1 ? run.map((i) => [x(i), i]) : ((half) => [[x(run[0]) - half, run[0]], [x(run[0]) + half, run[0]]])(Math.min(26, (width.value - SIDE) / props.steps.length / 3)));
const bands = computed(() => parts.value.map((one, k) => ({
    ...one,
    pieces: pile.value.runs.flatMap((run) => {
        const last = props.steps.length - 1 - props.open, spots = along(run);
        // What is over, and from its last period on what is still running.
        return [[spots.filter(([, i]) => i <= last), false], [spots.filter(([, i]) => i >= last), true]].filter(([some, isOpen]) => some.length > 1 && (!isOpen || props.open > 0))
            .map(([some, isOpen]) => { const over = some.map(([px, i]) => [px, y(pile.value.edges[i][k + 1])]); return { isOpen, key: `${run[0]}${isOpen}`, d: banded(over, some.map(([px, i]) => [px, y(pile.value.edges[i][k])])), line: `M${levelled(over)}` }; });
    }),
})));
const gaps = computed(() => { const half = Math.min(26, (width.value - SIDE) / Math.max(1, props.steps.length) / 3); return pile.value.gaps.map((i) => ({ i, x: Math.max(SIDE, x(i) - half), w: Math.min(width.value, x(i) + half) - Math.max(SIDE, x(i) - half) })); });
const shown = computed(() => at.value ?? props.steps.length - 1);
const written = computed(() => thinned(props.steps.map((one) => one.short ?? one.name), width.value - SIDE));
const rows = computed(() => [...parts.value].map((one) => ({ key: one.key, name: one.name, hue: one.hue, say: one.values[shown.value] })));
const { locale } = useI18n();
const said = computed(() => `${props.label}: ${props.steps.map((step, i) => `${step.name} ${parts.value.map((one) => `${one.name} ${full(one.values[i])}`).join(comma(locale.value))}`).join('. ')}`);
</script>

<template>
  <figure class="streams" :aria-label="label">
    <div ref="host" class="streams__draw" :style="{ blockSize: `${height}px` }" tabindex="0" role="img" :aria-label="said" v-on="on">
      <svg class="fits" :width="width" :height="height" aria-hidden="true">
        <defs><linearGradient v-for="one in parts" :id="`${id}-${one.hue}`" :key="one.key" x1="0" y1="0" x2="0" y2="1"><stop offset="0" :style="{ stopColor: `var(--${one.hue}-hue)` }" /><stop offset="1" :style="{ stopColor: `color-mix(in oklab, var(--${one.hue}-hue) 62%, var(--fill-b))` }" /></linearGradient></defs>
        <g v-for="tick in scale.ticks" :key="tick"><line :x1="SIDE" :x2="width" :y1="y(tick)" :y2="y(tick)" class="streams__rule" /><text x="0" :y="y(tick) + 4" class="streams__sum">{{ asStep(short(tick)) }}</text></g>
        <rect v-for="gap in gaps" :key="`g${gap.i}`" :x="gap.x" :width="gap.w" :y="TOP" :height="height - TOP - FOOT" rx="8" fill="url(#hatch-plain)" class="streams__gap" />
        <g v-for="(one, k) in bands" :key="one.key" class="streams__one" :class="{ 'is-quiet': near !== null && near !== one.key }" :style="{ '--n': k }" @pointerenter="near = one.key" @pointerleave="near = null">
          <template v-for="piece in one.pieces" :key="piece.key"><path :d="piece.d" :fill="piece.isOpen ? fillOf('hatch', one.hue) : `url(#${id}-${one.hue})`" /><path :d="piece.line" class="streams__seam" /></template>
        </g>
        <template v-if="pile.edges[shown]?.length">
          <line :x1="x(shown)" :x2="x(shown)" :y1="y(pile.edges[shown].at(-1))" :y2="height - FOOT" class="streams__at" />
          <circle v-for="(edge, k) in pile.edges[shown].slice(1)" :key="k" :cx="x(shown)" :cy="y(edge)" r="4.5" class="streams__bead" />
        </template>
        <text v-for="(step, i) in steps" v-show="written.has(i) || i === shown" :key="step.key" :x="Math.min(width - 14, Math.max(SIDE + 8, x(i)))" :y="height - 5" class="streams__name" :class="{ 'is-at': i === shown }">{{ step.short ?? step.name }}</text>
      </svg>
    </div>
    <figcaption aria-live="polite">
      <p><strong>{{ steps[shown]?.name }}</strong> <span v-if="totals.length" class="num">{{ totals[shown] === null || totals[shown] === undefined ? missing() : full(totals[shown]) }}</span></p>
      <ul>
        <li v-for="row in rows" :key="row.key" :class="{ 'is-near': near === row.key }" @pointerenter="near = row.key" @pointerleave="near = null"><i :style="{ background: `var(--${row.hue}-hue)` }" aria-hidden="true" /><span dir="auto">{{ row.name }}</span><b class="num">{{ row.say === null || row.say === undefined ? missing() : short(row.say) }}</b></li>
      </ul>
    </figcaption>
  </figure>
</template>

<style scoped>
.streams { container-type: inline-size; min-inline-size: 0; margin: 0; }
.streams__draw { position: relative; border-radius: var(--corner-small); cursor: crosshair; touch-action: pan-y; }
svg { position: absolute; inset: 0; display: block; direction: ltr; overflow: visible; font-family: var(--face); font-variant-numeric: tabular-nums; }
.streams__rule { stroke: var(--text-3); stroke-opacity: 0.3; stroke-dasharray: 1 6; stroke-linecap: round; }
:is(.streams__sum, .streams__name) { font-size: var(--type-0); fill: var(--text-3); }
.streams__name { text-anchor: middle; }
.streams__name.is-at { fill: var(--text); font-weight: var(--weight-name); }
.streams__one { transition: opacity var(--time-base) var(--spring); }
/* A line of the ground between two currents: they lie on each other and do not mix. */
.streams__seam { fill: none; stroke: var(--fill-b); stroke-width: 2.5; }
.streams__gap { stroke: var(--rest-lit); stroke-width: 1.5; }
.streams__at { stroke: var(--text); stroke-width: 1.5; stroke-dasharray: 1 5; stroke-linecap: round; }
.streams__bead { fill: var(--fill-b); stroke: var(--text); stroke-width: 2.5; }
figcaption { margin-block-start: var(--space-3); }
figcaption p { margin: 0 0 var(--space-1); font-size: var(--type-1); }
ul { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 13rem), 1fr)); gap: 0 var(--space-5); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); }
li { display: grid; grid-template-columns: 12px minmax(0, 1fr) auto; align-items: center; gap: var(--space-2); min-block-size: 30px; }
li i { inline-size: 12px; block-size: 12px; border-radius: var(--corner-mark); }
li span { color: var(--text-2); line-height: var(--leading-head); overflow-wrap: break-word; text-align: -webkit-match-parent; text-align: match-parent; }
li.is-near span { color: var(--text); }
li b { font-weight: var(--weight-name); }
@media (prefers-reduced-motion: no-preference) { .streams__one { animation: stream-in var(--time-slow) var(--spring) calc(var(--n) * 60ms) backwards; } }
@keyframes stream-in { from { opacity: 0; transform: translateY(12px); } }
</style>
