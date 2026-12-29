<script setup>
/*
 * What came in, what it cost and what was left, as water: the sources join, what is spent leaves at its gate, and the rest runs into
 * its block at the end, with its share in it. Sold is violet, a cost amber, what is spent coral, what is left lime; where a block of lime
 * stands beside the river already, `goal.hue` is violet. Pointing at a part quiets the others and tells the page (`near`).
 * One stop of the tab key: the arrows go from part to part, Escape lets go, and a finger holds a part until it touches another place.
 * The trunk is dark enough for the white words on it in both themes; its lines end before the words begin.
 * The lines of the water run where a source comes in and where something leaves, and are gone in between: which money went where nobody knows.
 *
 *     <River :sources="[{ key, name, value, hue, say }]" :gates="[{ key, name, say }]" :branches="[{ key, name, value, hue, say, isUnsure }]"
 *            :goal="{ key, name, value, say, share, of?, hue? }" :total="…" />
 *
 * `say` is the figure as it is written. A part whose amount is not known has no thickness; it is hatched and named.
 */
import { computed, onBeforeUnmount, onMounted, ref, useId } from 'vue';
import { useParts } from './parts.js';
import { riverOf } from './river.js';
import { wideAs } from '../charts/scale.js';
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
/** A name turns over as many lines as it needs, and what is named stands as far from the next as those lines are high. */
const tall = (one, room) => ({ ...one, pitch: Math.max(props.pitch, 10 + 16 * Math.ceil((wideAs(one.name, 7) * 1.12) / room) + 19 * Math.ceil(wideAs(one.say, slim.value ? 8 : 9.6) / room) + (one.note ? 15 : 0)) });
const parts = computed(() => ({ ...props, sources: props.sources.map((one) => tall(one, start.value - 6)), branches: props.branches.map((one) => tall(one, end.value - 10)), goal: tall(props.goal, end.value - 10) }));
/** So high that the names of all of them stand free and the water still has its thickness. */
const least = computed(() => Math.max(props.height, 1.3 * Math.max(...[parts.value.sources, [parts.value.goal, ...parts.value.branches]].map((rows) => rows.reduce((sum, one) => sum + one.pitch, 0)))));
const mouth = computed(() => (slim.value ? 14 : Math.min(132, Math.max(64, (width.value - start.value - end.value) * 0.2))));
const tallest = computed(() => Math.max(high.value, least.value));
const river = computed(() => riverOf(parts.value, { width: width.value, height: tallest.value, start: start.value, end: end.value, pitch: props.pitch, mouth: mouth.value }));
/** A figure stands on the trunk where it has the room up to the next gate. */
const shownGates = computed(() => props.gates.map((gate, n) => ({ ...gate, at: river.value.gates[n], room: (river.value.gates[n + 1]?.x ?? river.value.goal.x1) - river.value.gates[n].x })).filter(({ at, room, name, say }) => at && room > Math.max(wideAs(name, 6.6), wideAs(say, 11)) + 16));
const isRtl = computed(() => locale.value === 'ar');
const goalHue = computed(() => props.goal.hue ?? 'lime');
const goalPart = computed(() => ({ ...props.goal }));
const rows = computed(() => [...props.sources, ...props.branches, goalPart.value]);
/** The mouth holds its share where it is wide and thick enough; else the share stands under the name. */
const showsMouth = computed(() => Boolean(river.value) && !slim.value && river.value.goal.thick > 58);
/** A place along the river as a share of its length, for the lines that fade. */
const part = (x, more) => Math.min(1, Math.max(0, (x - river.value.x0) / (river.value.xEnd - river.value.x0) + more));
const leaves = computed(() => river.value.out.filter(({ isUnsure, amount }) => isUnsure && amount > 0));
/* From the first source to the last that leaves: the order they are read in. */
const { told, enter, on } = useParts({ near, parts: () => rows.value, mirrored: () => isRtl.value });
const isAll = computed(() => near.value === null || near.value === props.goal.key);
const lit = (key) => (isAll.value || near.value === key || (props.sources.some((one) => one.key === near.value) && key === props.goal.key) ? null : 'is-quiet');
</script>

<template>
  <figure ref="host" class="river" :class="{ 'river--slim': slim }" :style="{ minBlockSize: `${least}px` }" :aria-label="label" role="group" tabindex="0" v-on="on">
    <svg v-if="river" :viewBox="`0 0 ${width} ${tallest}`" :width="width" :height="tallest" aria-hidden="true">
      <defs>
        <linearGradient :id="`${id}t`" gradientUnits="userSpaceOnUse" :x1="river.xT" y1="0" :x2="river.goal.x1" y2="0">
          <stop offset="0" style="stop-color: var(--trunk)" /><stop offset="0.55" style="stop-color: var(--trunk)" /><stop offset="1" style="stop-color: var(--violet-lit)" />
        </linearGradient>
        <linearGradient v-for="one in river.inflows" :id="`${id}${one.key}`" :key="one.key" gradientUnits="userSpaceOnUse" :x1="river.x0" y1="0" :x2="river.xT" y2="0">
          <stop offset="0" :style="{ stopColor: `var(--${one.hue}-lit)` }" /><stop offset="0.45" :style="{ stopColor: `var(--${one.hue}-hue)` }" /><stop offset="1" style="stop-color: var(--trunk)" />
        </linearGradient>
        <linearGradient v-for="one in river.out" :id="`${id}${one.key}`" :key="one.key" gradientUnits="userSpaceOnUse" :x1="one.x0" y1="0" :x2="river.xEnd" y2="0">
          <stop offset="0" style="stop-color: var(--trunk)" /><stop offset="0.24" :style="{ stopColor: `color-mix(in oklch, var(--trunk), var(--${one.hue}-hue) 55%)` }" /><stop offset="0.5" :style="{ stopColor: `var(--${one.hue}-hue)` }" /><stop offset="1" :style="{ stopColor: `var(--${one.hue}-lit)` }" />
        </linearGradient>
        <!-- What is hatched leaves the water as water does, and is hatched from there on. -->
        <linearGradient v-for="one in leaves" :id="`${id}${one.key}l`" :key="`${one.key}-l`" gradientUnits="userSpaceOnUse" :x1="one.x0" y1="0" :x2="river.xEnd" y2="0">
          <stop offset="0" style="stop-color: var(--trunk)" /><stop offset="0.5" style="stop-color: var(--trunk); stop-opacity: 0" />
        </linearGradient>
        <linearGradient :id="`${id}f`" gradientUnits="userSpaceOnUse" :x1="river.x0" y1="0" :x2="river.xEnd" y2="0">
          <stop offset="0" stop-color="white" /><stop :offset="part(river.xT, -0.07)" stop-color="white" stop-opacity="0.75" /><stop :offset="part(river.xT, 0.01)" stop-color="white" stop-opacity="0" /><stop :offset="part(river.goal.x0, 0.04)" stop-color="white" stop-opacity="0" /><stop :offset="part(river.goal.x0, 0.16)" stop-color="white" stop-opacity="0.9" /><stop offset="1" stop-color="white" />
        </linearGradient>
        <mask :id="`${id}m`" maskUnits="userSpaceOnUse" x="0" y="-20" :width="width" :height="tallest + 40"><rect x="0" y="-20" :width="width" :height="tallest + 40" :fill="`url(#${id}f)`" /></mask>
        <clipPath :id="`${id}c`"><rect class="river__fills" x="0" y="-20" :width="width" :height="tallest + 40" /></clipPath>
      </defs>
      <g :transform="isRtl ? `translate(${width} 0) scale(-1 1)` : null">
        <g :clip-path="`url(#${id}c)`">
          <path v-for="one in river.out" :key="one.key" class="river__part" :class="lit(one.key)" :d="one.d" :fill="one.isUnsure ? `url(#hatch-${one.hue})` : `url(#${id}${one.key})`" @pointerenter="enter(one.key)" />
          <path v-for="one in leaves" :key="`${one.key}-l`" class="river__part river__leave" :class="lit(one.key)" :d="one.d" :fill="`url(#${id}${one.key}l)`" />
          <path v-for="one in river.inflows" :key="one.key" class="river__part" :class="lit(one.key)" :d="one.d" :fill="one.isUnsure ? `url(#hatch-${one.hue})` : `url(#${id}${one.key})`" @pointerenter="enter(one.key)" />
          <path class="river__part" :class="lit(goal.key)" :d="river.line" :fill="`url(#${id}t)`" @pointerenter="enter(goal.key)" />
          <g class="river__streams" :mask="`url(#${id}m)`"><path v-for="one in river.streams" :key="one.key" :d="one.d" :class="{ 'is-quiet': !isAll && near !== one.from && near !== one.to }" /></g>
          <g class="river__run"><path v-for="one in river.streams.slice(0, 1)" :key="one.key" :d="one.d" pathLength="100" /></g>
          <line v-for="(gate, n) in river.gates.slice(0, gates.length)" :key="n" class="river__gate" :x1="gate.x" :x2="gate.x" :y1="gate.y + 8" :y2="gate.y + gate.thick - 8" />
        </g>
        <rect v-for="one in river.inflows" :key="one.key" class="river__post" :class="lit(one.key)" :x="river.x0 - 14" :y="one.y" width="10" :height="one.amount > 0 ? Math.max(5, one.thick) : 0" :rx="Math.min(5, Math.max(5, one.thick) / 2)" :style="{ fill: one.isUnsure ? `url(#hatch-${one.hue})` : `var(--${one.hue}-hue)` }" />
        <rect v-for="one in river.out" :key="one.key" class="river__post" :class="lit(one.key)" :x="river.xEnd + 4" :y="one.y" width="10" :height="one.amount > 0 ? Math.max(5, one.thick) : 0" :rx="Math.min(5, Math.max(5, one.thick) / 2)" :style="{ fill: one.isUnsure ? `url(#hatch-${one.hue})` : `var(--${one.hue}-hue)` }" />
        <rect class="river__post" :class="lit(goal.key)" :x="river.goal.x1 + 4" :y="river.goal.y" :width="river.xEnd + 14 - river.goal.x1 - 4" :height="Math.max(6, river.goal.thick)" :rx="Math.min(24, Math.max(6, river.goal.thick) / 2, (river.xEnd + 10 - river.goal.x1) / 2)" :style="{ fill: goalHue === 'lime' ? 'var(--lime-hue)' : goalHue === 'violet' ? 'var(--trunk)' : `var(--${goalHue}-hue)` }" @pointerenter="enter(goal.key)" />
      </g>
    </svg>
    <template v-if="river">
      <span v-for="one in river.inflows" :key="one.key" class="river__name river__name--start" :class="lit(one.key)" :style="{ inlineSize: `${start - 6}px`, insetBlockStart: `${one.y + one.thick / 2}px` }" @pointerenter="enter(one.key)"><b dir="auto">{{ one.name }}</b><span class="num">{{ one.say }}</span></span>
      <span v-for="one in river.out" :key="one.key" class="river__name river__name--end" :class="lit(one.key)" :style="{ inlineSize: `${end - 10}px`, insetBlockStart: `${one.y + one.thick / 2}px` }" @pointerenter="enter(one.key)"><b dir="auto">{{ one.name }}</b><span class="num">{{ one.say }}</span><em v-if="one.note">{{ one.note }}</em></span>
      <span class="river__name river__name--end" :class="lit(goal.key)" :style="{ inlineSize: `${end - 10}px`, insetBlockStart: `${river.goal.y + river.goal.thick / 2}px` }"><b dir="auto">{{ goal.name }}</b><span class="num">{{ goal.say }}<small v-if="!showsMouth && goal.share">{{ goal.share }}</small></span><small v-if="!showsMouth && goal.of" class="river__of">{{ goal.of }}</small></span>
      <span v-for="gate in shownGates" :key="gate.key" class="river__at" :class="{ 'is-quiet': !isAll && near !== gate.key }" :style="{ insetInlineStart: `${gate.at.x + 16}px`, insetBlockStart: `${river.top + 13}px` }"><b>{{ gate.name }}</b><span class="num">{{ gate.say }}</span><em v-if="gate.note">{{ gate.note }}</em></span>
      <span v-if="showsMouth" class="river__goal" :class="lit(goal.key)" :style="{ insetInlineStart: `${river.goal.x1 + 4}px`, inlineSize: `${river.xEnd + 10 - river.goal.x1}px`, insetBlockStart: `${river.goal.y + river.goal.thick / 2}px`, color: goalHue === 'violet' ? 'var(--on-trunk)' : `var(--${goalHue}-on)`, '--big': `${Math.min(38, mouth * 0.29)}px` }"><span class="num">{{ goal.share }}</span><b>{{ goal.nameIn ?? goal.name }}</b><small v-if="goal.of">{{ goal.of }}</small></span>
      <slot name="end" :river="river" />
    </template>
    <span class="sr-only" aria-live="polite">{{ told ? `${told.name}: ${told.say}` : '' }}</span>
    <figcaption class="sr-only"><ul><li v-for="one in rows" :key="one.key">{{ one.name }}: {{ one.say }}<template v-if="one.note">, {{ one.note }}</template><template v-if="one.key === goal.key && goal.share">, {{ goal.share }} {{ goal.of }}</template></li></ul></figcaption>
  </figure>
</template>

<style scoped>
.river { position: relative; flex: 1 1 auto; margin: 0; border-radius: var(--corner-inner); outline: 0; }
.river:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 6px; }
.river__leave { pointer-events: none; }
.river em { font-size: var(--type-0); font-style: normal; color: inherit; }
.river svg { position: absolute; inset: 0; display: block; overflow: visible; }
.river__part, .river__post { transition: opacity var(--time-base) var(--spring); cursor: default; }
:is(.river__part, .river__post).is-quiet { opacity: 0.16; }
.river__streams { pointer-events: none; }
.river__streams path { fill: none; stroke: white; stroke-opacity: 0.32; stroke-width: 1.4; transition: stroke-opacity var(--time-base); }
.river__streams path:nth-child(3n) { stroke-opacity: 0.6; }
.river__streams path.is-quiet { stroke-opacity: 0; }
.river__run { pointer-events: none; display: none; }
.river__run path { fill: none; stroke: white; stroke-width: 3; stroke-linecap: round; stroke-dasharray: 6 200; stroke-dashoffset: 7; }
.river__gate { stroke: white; stroke-opacity: 0.55; stroke-width: 2; stroke-dasharray: 0.1 6; stroke-linecap: round; pointer-events: none; }
.river__name, .river__at, .river__goal { position: absolute; display: grid; line-height: var(--leading-head); transition: opacity var(--time-base); }
.river__name { translate: 0 -50%; font-size: var(--type-0); color: var(--text-2); }
.river__name b { font-weight: var(--weight-word); overflow-wrap: break-word; }
.river__name .num { font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
.river__name small { margin-inline-start: var(--space-2); font-size: 0.8em; font-weight: var(--weight-word); color: var(--text-2); }
.river__name--start { inset-inline-start: 0; text-align: start; }
.river__name--end { inset-inline-end: 0; text-align: start; }
.river__at { color: var(--on-trunk); font-size: var(--type-0); pointer-events: none; }
.river__at b { font-weight: var(--weight-word); }
.river__at .num { font-size: var(--type-4); font-weight: var(--weight-figure); }
.river__goal { translate: 0 -50%; justify-items: center; text-align: center; pointer-events: none; }
.river__goal .num { font-size: var(--big, 38px); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.river__goal small, .river__of { font-size: var(--type-0); }
.river__goal :is(b, small) { max-inline-size: calc(100% - var(--space-3)); text-wrap: balance; }
.river__goal b { margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: var(--weight-name); }
:is(.river__name, .river__at, .river__goal).is-quiet { opacity: 0.32; }
/* In a block of colour the water is the ink of the block, and what leaves it is the same ink, further off. What is left stays lime. */
.block .river { --trunk: color-mix(in oklab, var(--on) 88%, var(--off)); --on-trunk: var(--off); --violet-hue: color-mix(in oklab, var(--on) 88%, var(--off)); --violet-lit: var(--on); --violet-on: var(--off); --amber-hue: color-mix(in oklab, var(--on) 62%, var(--off)); --amber-lit: color-mix(in oklab, var(--on) 74%, var(--off)); --coral-hue: color-mix(in oklab, var(--on) 42%, var(--off)); --coral-lit: color-mix(in oklab, var(--on) 54%, var(--off)); --orchid-hue: color-mix(in oklab, var(--on) 70%, var(--off)); --orchid-lit: color-mix(in oklab, var(--on) 82%, var(--off)); --azure-hue: color-mix(in oklab, var(--on) 54%, var(--off)); --azure-lit: color-mix(in oklab, var(--on) 66%, var(--off)); --rest: color-mix(in oklab, var(--on) 18%, transparent); }
.block .river__streams path { stroke: var(--off); }
@media (prefers-reduced-motion: no-preference) {
    .river__fills { animation: river-fill var(--time-slow) cubic-bezier(0.3, 0.1, 0.2, 1) both; }
    .river__run { display: inline; animation: river-gone var(--time-slow) var(--time-slow) both; }
    .river__run path { animation: river-run var(--time-slow) cubic-bezier(0.4, 0.1, 0.5, 1) var(--time-slow) both; }
}
@keyframes river-fill { from { width: 0; } }
@keyframes river-run { from { stroke-dashoffset: 6; } to { stroke-dashoffset: -100; } }
@keyframes river-gone { to { opacity: 0; } }
.river--slim .river__name { font-size: var(--type-0); }
.river--slim .river__name .num { font-size: var(--type-1); }
.river--slim .river__at { display: none; }
</style>
