<script setup>
/*
 * Where the revenue went, seen from the side: it runs from the accounts it came in on, every expense falls out of it into its own well, and
 * the figures the books stop at stand on it where they are reached. The trunk is dark enough for the white words on it in both themes.
 * An amount that is an estimate, or that has no kind yet, falls hatched; nought falls not at all and keeps its well and its written 0.
 * One stop of the tab key: the arrows go from fall to fall, Escape lets go, and a finger holds one until it touches another place.
 *
 *     <Falls :sources :drops="[{ key, name, value, say, hue, isUnsure }]" :marks="[{ after, name, say, note }]" :goal="{ name, say, share, of }" :total />
 */
import { computed, ref, useId } from 'vue';
import { fallsOf } from './falls.js';
import { useParts } from './parts.js';
import { turned } from '../marks/words.js';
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
/* In a narrow place the names of the sources have no room before the water: the first figure stands on it, and all of them are named under it. */
const slim = computed(() => width.value < 620);
const spread = computed(() => (width.value - (slim.value ? 14 : props.start) - (slim.value ? 6 : props.end)) / (props.drops.length + 1.4));
/** Names under the wells: each over the width of its own lane, and in two rows where a lane is narrower than a word. */
const rowsOf = computed(() => (spread.value < 116 && props.drops.length > 2 ? 2 : 1));
/** Where not even two rows hold the names they stand in a list under the water, in the order of the wells. */
const isListed = computed(() => spread.value * 2 < 104 && props.drops.length > 2);
/** Where the falls come down does not hang on how tall the names under them are: a name is as wide as the way to the next one in its row. */
const mids = computed(() => fallsOf(props, { width: width.value, height: props.height, start: slim.value ? 14 : props.start, end: slim.value ? 6 : props.end, head: HEAD, most: slim.value ? Math.min(130, props.most) : props.most, foot: 100, sunk: 24 }).lanes.map(({ mid }) => mid));
const nameWide = computed(() => Math.max(56, Math.min(150, ...mids.value.slice(rowsOf.value).map((mid, n) => mid - mids.value[n] - 10))));
/** Each row of names is as tall as its longest name turned over the lines it needs, with the figure under it. */
const rowTall = computed(() => Array.from({ length: rowsOf.value }, (_, row) => Math.max(1, ...props.drops.filter((_one, n) => n % rowsOf.value === row).map(({ name }) => turned(name, nameWide.value, { each: 6.9, most: 5 })?.length ?? 3)) * 18 + 26));
const foot = computed(() => (isListed.value ? 14 : 16 + rowTall.value.reduce((all, one) => all + one, 0)));
const falls = computed(() => fallsOf(props, { width: width.value, height: props.height, start: slim.value ? 14 : props.start, end: slim.value ? 6 : props.end, head: HEAD, most: slim.value ? Math.min(130, props.most) : props.most, foot: foot.value, sunk: 24 }));
/** A well is as wide for all of them, and never so wide that it runs into the next. */
const wellWide = computed(() => { const mids = falls.value.lanes.map(({ mid }) => mid); return Math.max(10, Math.min(52, ...falls.value.lanes.slice(1).map(({ mid }, n) => Math.min(mid - mids[n], (mid - mids[n]) * 2 - falls.value.lanes[n].thick) - 6))); });
/** Under a wide fall its well is wider, as far as its neighbours leave room. */
const wellOf = (lane) => {
    const free = falls.value.lanes.filter((one) => one.key !== lane.key).map((one) => Math.abs(one.mid - lane.mid) * 2 - Math.max(wellWide.value, one.thick) - 8);

    return Math.max(lane.thick, wellWide.value, Math.min(lane.thick + wellWide.value * 0.3, ...free));
};
const goalHue = computed(() => props.goal.hue ?? 'lime');
/** What is left of what was sold is the same water; in another hue it is a block of its own. */
const goalFill = computed(() => (goalHue.value === 'violet' ? 'var(--trunk)' : `var(--${goalHue.value}-hue)`));
const markAt = (mark) => { const lane = falls.value.lanes.find(({ key }) => key === mark.after); return lane ? lane.mid + lane.thick / 2 + 18 : falls.value.x0 + 18; };
/** A mark is as wide as the water up to the next one, and the last as far as the bend of the water, so that no name runs into another or off it. */
const markWide = (n) => (n + 1 < props.marks.length ? markAt(props.marks[n + 1]) - markAt(props.marks[n]) - 10 : falls.value.edgeAt(20) - markAt(props.marks[n]) - 10);
/** What is left gathers at the foot, in a block with its share in it. */
const pool = computed(() => Math.min(isListed.value ? 84 : 118, (falls.value.yFoot - falls.value.head) * 0.52));
/** The names of the sources beside their inlets, and never one on another. */
const inletAt = computed(() => falls.value.inlets.reduce((all, one) => [...all, Math.max(one.y + one.thick / 2 - 19, all.length ? all[all.length - 1] + 42 : 0)], []));
const leaves = computed(() => falls.value.lanes.filter(({ isUnsure, thick }) => isUnsure && thick > 0));
const { told, enter, on } = useParts({ near, parts: () => props.drops, mirrored: () => isRtl.value });
const quiet = (key) => near.value !== null && near.value !== key;
</script>

<template>
  <figure ref="host" class="falls" :style="isListed || slim ? { paddingBlockStart: `${height}px` } : { blockSize: `${height}px` }" :aria-label="label" role="group" tabindex="0" v-on="on">
    <svg v-if="falls" :viewBox="`0 0 ${width} ${height}`" :width="width" :height="height" aria-hidden="true">
      <defs>
        <linearGradient :id="`${id}t`" gradientUnits="userSpaceOnUse" :x1="falls.x0" y1="0" :x2="falls.xEnd" y2="0"><stop offset="0" style="stop-color: color-mix(in oklab, var(--trunk) 72%, var(--violet-deep))" /><stop offset="0.5" style="stop-color: var(--trunk)" /><stop offset="1" style="stop-color: var(--trunk)" /></linearGradient>
        <linearGradient v-for="lane in falls.lanes" :id="`${id}${lane.key}`" :key="lane.key" gradientUnits="userSpaceOnUse" x1="0" :y1="lane.y1" x2="0" :y2="falls.yFoot"><stop offset="0" style="stop-color: var(--trunk)" /><stop offset="0.16" :style="{ stopColor: `color-mix(in oklch, var(--trunk), var(--${lane.hue}-hue) 55%)` }" /><stop offset="0.34" :style="{ stopColor: `var(--${lane.hue}-hue)` }" /><stop offset="1" :style="{ stopColor: `var(--${lane.hue}-hue)` }" /></linearGradient>
        <!-- What is hatched leaves the water as water does, and is hatched from there on. -->
        <linearGradient v-for="lane in leaves" :id="`${id}${lane.key}l`" :key="`${lane.key}-l`" gradientUnits="userSpaceOnUse" x1="0" :y1="lane.y1" x2="0" :y2="falls.yFoot"><stop offset="0" style="stop-color: var(--trunk)" /><stop offset="0.12" style="stop-color: var(--trunk)" /><stop offset="0.45" style="stop-color: var(--trunk); stop-opacity: 0" /></linearGradient>
        <linearGradient :id="`${id}f`" gradientUnits="userSpaceOnUse" x1="0" :y1="falls.head + falls.whole * 0.75" x2="0" :y2="falls.head + falls.whole + 46"><stop offset="0" stop-color="white" stop-opacity="0" /><stop offset="1" stop-color="white" /></linearGradient>
        <mask :id="`${id}m`" maskUnits="userSpaceOnUse" x="0" y="0" :width="width" :height="height"><rect x="0" y="0" :width="width" :height="height" :fill="`url(#${id}f)`" /></mask>
      </defs>
      <g :transform="isRtl ? `translate(${width} 0) scale(-1 1)` : null">
        <g v-for="lane in falls.lanes" :key="lane.key" class="falls__lane" :class="{ 'is-quiet': quiet(lane.key) }" :style="{ '--n': lane.n }" @pointerenter="enter(lane.key)">
          <!-- The well: as wide for all of them, so that only what stands in it says how much. -->
          <rect v-if="!isListed" class="falls__well-ground" :x="lane.mid - wellOf(lane) / 2" :y="falls.yFoot - 7" :width="wellOf(lane)" height="14" rx="7" />
          <path v-if="lane.thick > 0" :d="lane.d" :fill="lane.isUnsure ? `url(#hatch-${lane.hue})` : `url(#${id}${lane.key})`" />
          <path v-if="lane.thick > 0 && lane.isUnsure" :d="lane.d" :fill="`url(#${id}${lane.key}l)`" />
          <rect v-if="lane.thick > 0" :x="lane.mid - Math.max(wellWide * 0.4, lane.thick) / 2" :y="falls.yFoot - 5" :width="Math.max(wellWide * 0.4, lane.thick)" height="10" rx="5" :style="{ fill: lane.isUnsure ? `url(#hatch-${lane.hue})` : `var(--${lane.hue}-hue)` }" />
          <rect :x="lane.mid - 48" :y="lane.y2" width="96" :height="height - lane.y2" fill="transparent" />
        </g>
        <path class="falls__body" :class="{ 'is-quiet': near !== null }" :d="falls.line" :fill="`url(#${id}t)`" />
        <g class="falls__streams" :mask="`url(#${id}m)`"><path v-for="one in falls.streams" :key="one.key" :d="one.d" :class="{ 'is-lit': near !== null && one.to === near }" /></g>
        <g class="falls__run"><path v-for="one in falls.streams.slice(-1)" :key="one.key" :d="one.d" pathLength="100" /></g>
        <rect v-if="falls.goal.thick > 34" class="falls__body" :class="{ 'is-quiet': near !== null }" :x="falls.goal.mid - falls.goal.thick / 2" :y="falls.yFoot - pool" :width="falls.goal.thick" :height="pool + 7" :rx="Math.min(24, falls.goal.thick / 3)" :style="{ fill: goalFill }" />
        <rect v-for="one in falls.inlets" :key="one.key" :x="falls.x0 - 14" :y="one.y" width="10" :height="one.thick > 0 ? Math.max(5, one.thick - 2) : 0" :rx="Math.min(5, Math.max(5, one.thick - 2) / 2)" :style="{ fill: `var(--${one.hue}-hue)` }" />
      </g>
    </svg>
    <template v-if="falls">
      <template v-if="!slim"><span v-for="(one, n) in falls.inlets" :key="one.key" class="falls__name" :style="{ inlineSize: `${start - 26}px`, insetBlockStart: `${inletAt[n]}px` }"><b dir="auto">{{ one.name }}</b><span class="num">{{ one.say }}</span></span></template>
      <span v-for="(mark, n) in slim ? marks.slice(0, 1) : marks" :key="mark.name" class="falls__mark" :class="{ 'is-quiet': near !== null, 'falls__mark--first': n === 0 }" :style="{ insetInlineStart: `${markAt(mark)}px`, maxInlineSize: slim ? null : `${markWide(n)}px`, insetBlockStart: `${falls.head + 14}px` }"><b>{{ mark.name }}</b><span class="num">{{ mark.say }}</span><em v-if="mark.note">{{ mark.note }}</em></span>
      <span class="falls__goal" :class="{ 'is-out': falls.goal.thick <= 84, 'is-listed': isListed }" :style="{ '--wide': `${falls.goal.thick}px`, insetInlineStart: `${falls.goal.mid}px`, insetBlockStart: falls.goal.thick > 84 ? `${falls.yFoot - pool / 2 + 3}px` : isListed ? null : `${falls.yFoot + 34}px`, color: falls.goal.thick > 84 ? (goalHue === 'violet' ? 'var(--on-trunk)' : `var(--${goalHue}-on)`) : null }"><span class="num">{{ goal.share }}</span><b>{{ goal.name }}</b><small v-if="goal.of && !(slim && isListed)">{{ goal.of }}</small></span>
      <span v-for="lane in isListed ? [] : falls.lanes" :key="lane.key" class="falls__well" :class="{ 'is-quiet': quiet(lane.key) }" :style="{ inlineSize: `${nameWide}px`, insetInlineStart: `${lane.mid}px`, insetBlockStart: `${falls.yFoot + 13 + (lane.n % rowsOf) * rowTall[0]}px` }"><b dir="auto">{{ lane.name }}</b><span class="num">{{ lane.say }}</span></span>
    </template>
    <ul v-if="falls && (isListed || slim)" class="falls__list" aria-hidden="true">
      <li v-for="one in slim ? falls.inlets : []" :key="one.key" class="falls__source"><svg width="12" height="12"><rect width="12" height="12" rx="4.5" :style="{ fill: `var(--${one.hue}-hue)` }" /></svg><span dir="auto">{{ one.name }}</span><b class="num">{{ one.say }}</b></li>
      <template v-if="isListed">
      <li v-for="lane in falls.lanes" :key="lane.key" :class="{ 'is-quiet': quiet(lane.key) }"><svg width="12" height="12"><rect width="12" height="12" rx="4.5" :style="{ fill: lane.isUnsure ? `url(#hatch-${lane.hue})` : `var(--${lane.hue}-hue)` }" /></svg><span dir="auto">{{ lane.name }}</span><b class="num">{{ lane.say }}</b></li>
      <li><svg width="12" height="12"><rect width="12" height="12" rx="4.5" :style="{ fill: goalFill }" /></svg><span dir="auto">{{ goal.name }} <b class="num">{{ goal.share }}</b> {{ goal.of }}</span><b class="num">{{ goal.say }}</b></li>
      </template>
    </ul>
    <span class="sr-only" aria-live="polite">{{ told ? `${told.name}: ${told.say}` : '' }}</span>
    <figcaption class="sr-only"><ul><li v-for="one in [...sources, ...drops, goal]" :key="one.key">{{ one.name }}: {{ one.say }}<template v-if="one.note">, {{ one.note }}</template><template v-if="one.share">, {{ one.share }} {{ one.of }}</template></li></ul></figcaption>
  </figure>
</template>

<style scoped>
.falls { position: relative; margin: 0; border-radius: var(--corner-inner); outline: 0; }
.falls:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 6px; }
.falls em { font-size: var(--type-0); font-style: normal; }
.falls > svg { position: absolute; inset-block-start: 0; inset-inline: 0; display: block; overflow: visible; }
.falls__lane, .falls__body, .falls span { transition: opacity var(--time-base) var(--spring); }
.is-quiet { opacity: 0.24; }
.falls__well-ground { fill: var(--rest); }
.falls__streams, .falls__run { pointer-events: none; }
.falls__streams path { fill: none; stroke: white; stroke-opacity: 0.3; stroke-width: 1.4; }
.falls__streams path:nth-child(3n) { stroke-opacity: 0.55; }
.falls__streams path.is-lit { stroke-opacity: 0.95; }
.falls__run { display: none; }
.falls__run path { fill: none; stroke: white; stroke-width: 3; stroke-linecap: round; stroke-dasharray: 5 200; stroke-dashoffset: 6; }
.falls > span { position: absolute; display: grid; line-height: var(--leading-head); }
.falls__name { inset-inline-start: 0; font-size: var(--type-0); color: var(--text-2); }
:is(.falls__name, .falls__well) b { font-weight: var(--weight-word); overflow-wrap: break-word; }
.falls__name .num { font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
.falls__mark { color: var(--on-trunk); font-size: var(--type-0); pointer-events: none; }
.falls__mark b { font-weight: var(--weight-word); }
.falls__mark .num { font-size: var(--type-4); font-weight: var(--weight-figure); }
.falls__mark--first .num { font-size: var(--type-5); }
.falls__goal { translate: -50% -50%; inline-size: 190px; text-align: center; justify-items: center; pointer-events: none; }
.falls__goal:dir(rtl) { translate: 50% -50%; }
.falls__goal .num { font-size: clamp(24px, calc(var(--wide) * 0.27), 36px); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.falls__goal small { font-size: var(--type-0); line-height: var(--leading-head); }
.falls__goal b { margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: var(--weight-name); }
/* What is left is too narrow to hold its own figure: it stands under it like the others. */
.falls__goal.is-out { inline-size: 92px; translate: -50% 0; color: var(--text); }
.falls__goal.is-out:dir(rtl) { translate: 50% 0; }
.falls__goal.is-out .num { font-size: var(--type-4); }
/* In a list under the water the share of what is left stands on its block. */
.falls__goal.is-out.is-listed { inset-block: auto; inset-block-start: 0; translate: none; display: none; }
.falls__list { display: grid; gap: var(--space-2); margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-2); }
.falls__list li { display: grid; grid-template-columns: 12px minmax(0, 1fr) auto; align-items: center; gap: var(--space-2); }
.falls__source + :not(.falls__source) { margin-block-start: var(--space-2); padding-block-start: var(--space-3); border-block-start: 1px solid var(--line); }
.falls__list svg { display: block; }
.falls__list b { font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); }
.falls__well b { text-align: center; }
.falls__well { justify-items: center; translate: -50% 0; font-size: var(--type-0); color: var(--text-2); text-align: center; }
.falls__well:dir(rtl) { translate: 50% 0; }
.falls__well .num { font-size: var(--type-2); font-weight: var(--weight-figure); color: var(--text); }
/* In a block of colour the water is the ink of the block, and what leaves it is the same ink, further off. What is left stays lime. */
.block .falls { --trunk: color-mix(in oklab, var(--on) 88%, var(--off)); --on-trunk: var(--off); --violet-hue: color-mix(in oklab, var(--on) 88%, var(--off)); --violet-lit: var(--on); --violet-on: var(--off); --amber-hue: color-mix(in oklab, var(--on) 62%, var(--off)); --amber-lit: color-mix(in oklab, var(--on) 74%, var(--off)); --coral-hue: color-mix(in oklab, var(--on) 42%, var(--off)); --coral-lit: color-mix(in oklab, var(--on) 54%, var(--off)); --orchid-hue: color-mix(in oklab, var(--on) 70%, var(--off)); --orchid-lit: color-mix(in oklab, var(--on) 82%, var(--off)); --azure-hue: color-mix(in oklab, var(--on) 54%, var(--off)); --azure-lit: color-mix(in oklab, var(--on) 66%, var(--off)); --rest: color-mix(in oklab, var(--on) 18%, transparent); }
.block .falls__streams path { stroke: var(--off); }
@media (prefers-reduced-motion: no-preference) {
    .falls__body { clip-path: inset(-20px 0 -20px 0); animation: falls-in var(--time-slow) cubic-bezier(0.3, 0.1, 0.2, 1) both; }
    .falls__lane { animation: falls-down var(--time-slow) cubic-bezier(0.5, 0, 0.7, 1) calc(var(--time-slow) + var(--n) * var(--time-quick)) both; }
    .falls__run { display: inline; animation: river-off var(--time-slow) var(--time-slow) both; }
    .falls__run path { animation: falls-run var(--time-slow) cubic-bezier(0.4, 0.1, 0.6, 1) var(--time-slow) both; }
}
@keyframes falls-in { from { clip-path: inset(-20px 100% -20px 0); } }
@keyframes falls-down { from { clip-path: inset(0 0 100% 0); } to { clip-path: inset(-20px -60px -20px -60px); } }
@keyframes falls-run { to { stroke-dashoffset: -100; } }
@keyframes river-off { to { opacity: 0; } }
</style>
