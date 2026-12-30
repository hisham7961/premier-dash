<script setup>
/*
 * Things that end on a day, laid along the days: today is the line everything is measured from, what is past stands behind it in
 * coral and what is still good before it in amber, each a bead on a stem with its name over it. The way that is past is whole: those
 * days happened. Names take a step higher where two would touch, and a second line where one is long. It answers one question: how
 * close is it. Time runs from left to right in both languages, on this line too. `items`: { key, name, days, note }. Whatever has no room for its name on the line is named in a list under it, so
 * that none is a bead alone.
 *
 * Without `names` it stands low under a record: how long each has been open, and the one that is read.
 *
 *     <DayLine :items="lots" :label="…" :today="…" :write="daysLeft" />
 */
import { computed, ref } from 'vue';
import { turned } from './marks/words.js';
import { useWidth } from './charts/width.js';
import { useI18n } from '../i18n/index.js';
import { runs } from '../lib/bilingual.js';

const props = defineProps({
    items: { type: Array, required: true },
    label: { type: String, required: true },
    today: { type: String, required: true },
    /** How far off a day is, in words. */
    write: { type: Function, default: (days) => String(days) },
    /** Without names it is the days alone, low, under somebody else's words. */
    names: { type: Boolean, default: true },
    height: { type: Number, default: 230 },
    /** The one that is read elsewhere on the page: it has a ring round it, and the others keep their light. */
    chosen: { type: String, default: null },
});
const near = defineModel('near', { type: String, default: null });
const emit = defineEmits(['choose']);
const { locale } = useI18n();
const host = ref(null);
const width = useWidth(host, 760);
const EDGE = 20, FOOT = 40;
const first = computed(() => Math.min(0, ...props.items.map((one) => one.days)));
const last = computed(() => Math.max(props.names ? 7 : 0, ...props.items.map((one) => one.days)));
const at = (day) => EDGE + ((day - first.value) / (last.value - first.value)) * (width.value - EDGE * 2);
const floor = computed(() => props.height - FOOT);
const lanes = computed(() => Math.max(1, Math.floor((floor.value - 14) / pitch.value)));
/** The room a name takes, near enough, and the lines it turns over in it. */
const most = computed(() => Math.min(216, width.value * 0.46));
const wideOf = (one) => Math.min(most.value, 16 + Math.max(one.name.length * 6.9, 86));
const linesOf = (one) => turned(one.name, wideOf(one) - 12, { each: 6.9, most: 4 })?.length ?? 4;
/** From one step to the next: as high as the highest name with its days under it. */
const pitch = computed(() => 28 + 16 * Math.max(1, ...props.items.map(linesOf)));
const stations = computed(() => {
    const ends = Array.from({ length: lanes.value }, () => -Infinity);

    return [...props.items].sort((a, b) => a.days - b.days).map((one, i) => {
        const along = at(one.days), wide = wideOf(one);
        const flips = along + wide > width.value, from = flips ? along - wide : along;
        // The highest step from which nothing under it is still being read: a later stem never runs through an earlier name.
        const free = lanes.value - 1 - [...ends].reverse().findIndex((end) => from <= end + 10), lane = !props.names ? -1 : free === lanes.value ? 0 : free + 1 < lanes.value ? free + 1 : -1;
        if (lane >= 0) for (let k = lane; k < ends.length; k += 1) ends[k] = Math.max(ends[k], k === lane ? from + wide : along + 4);

        return { ...one, i, x: at(one.days), y: floor.value - pitch.value + 14 - (lanes.value - 1 - Math.max(0, lane)) * pitch.value, wide, flips, isNamed: lane >= 0, look: one.days < 0 ? 'coral' : 'amber' };
    });
});
const unnamed = computed(() => (props.names ? stations.value.filter((one) => !one.isNamed) : []));
/** Weeks, or months and quarters where the days reach further. */
const step = computed(() => [7, 30, 90, 180].find((days) => (last.value - first.value) / days <= width.value / 60) ?? 365);
const weeks = computed(() => { const all = []; for (let day = Math.ceil(first.value / step.value) * step.value; day <= last.value; day += step.value) all.push(day); return all; });
</script>

<template>
  <div>
  <div ref="host" class="line" :style="{ blockSize: `${height}px` }">
    <svg class="fits" :width="width" :height="height" role="img" :aria-label="label">
      <path :d="`M${at(first)} ${floor}H${at(0)}`" class="line__gone" /><path :d="`M${at(0)} ${floor}H${at(last)}`" class="line__ahead" />
      <g v-for="day in weeks" :key="day"><path v-if="day !== 0" :d="`M${at(day)} ${floor + 7}v5`" class="line__week" /><text v-if="day !== 0" :x="at(day)" :y="floor + 28" class="line__day num">{{ Math.abs(day) }}</text></g>
      <g v-for="one in stations" :key="one.key" :class="[`hue-${one.look}`, 'line__one', { 'is-quiet': near !== null && near !== one.key }]" :style="{ '--i': one.i }" @pointerenter="near = one.key" @pointerleave="near = null" @click="emit('choose', one.key)">
        <path :d="`M${one.x} ${floor - 9}V${one.isNamed ? one.y - 24 : floor - 16}`" class="line__stem" />
        <circle v-if="chosen === one.key" :cx="one.x" :cy="floor" r="14" class="line__ring" /><circle :cx="one.x" :cy="floor" r="9" class="line__bead" /><circle :cx="one.x" :cy="floor" r="3" class="line__eye" />
        <title>{{ one.name }}: {{ write(one.days) }}</title>
      </g>
      <g class="line__today"><rect :x="at(0) - 30" :y="floor + 12" width="60" height="24" rx="12" /><text :x="at(0)" :y="floor + 28">{{ today }}</text><circle :cx="at(0)" :cy="floor" r="5" /></g>
    </svg>
    <p v-for="one in stations.filter((each) => each.isNamed)" :key="one.key" class="line__name" :class="{ 'is-quiet': near !== null && near !== one.key, 'line__name--before': one.flips }" :style="{ insetBlockStart: `${one.y - 28}px`, insetInlineStart: `${one.x - (one.flips ? one.wide : 0)}px`, inlineSize: `${one.wide}px` }" aria-hidden="true"><b :dir="runs(one.name, locale)">{{ one.name }}</b><span>{{ write(one.days) }}</span></p>
  </div>
  <ul v-if="unnamed.length" class="line__rest" aria-hidden="true"><li v-for="one in unnamed" :key="one.key" :class="[`hue-${one.look}`, { 'is-quiet': near !== null && near !== one.key }]" @pointerenter="near = one.key" @pointerleave="near = null"><i /><b :dir="runs(one.name, locale)">{{ one.name }}</b><span>{{ write(one.days) }}</span></li></ul>
  </div>
</template>

<style scoped>
.line { position: relative; direction: ltr; min-width: 0; overflow: clip; overflow-clip-margin: 12px; }
.line svg { display: block; overflow: visible; font-family: var(--face); }
.line path { fill: none; stroke-linecap: round; }
.line__gone { stroke: color-mix(in srgb, var(--coral-hue) 58%, var(--fill-b, var(--tile))); stroke-width: 10; }
.line__ahead { stroke: var(--rest-lit); stroke-width: 10; }
.line__week { stroke: var(--text-3); stroke-width: 1.5; }
.line__day { text-anchor: middle; font-size: var(--type-0); fill: var(--text-3); }
.line__stem { stroke: var(--hue); stroke-width: 2; }
.line__bead { fill: var(--hue); stroke: var(--fill-b, var(--tile)); stroke-width: 3; }
.line__ring { fill: none; stroke: var(--text); stroke-width: 2; }
.line__eye { fill: var(--fill-b, var(--tile)); }
.line__one { transition: opacity var(--time-quick) var(--spring); animation: mark-appear var(--time-slow) var(--spring) backwards; animation-delay: calc(var(--i) * 45ms); }
.line__today rect { fill: var(--signal); }
.line__today text { text-anchor: middle; font-size: var(--type-0); font-weight: var(--weight-name); fill: var(--on-signal); }
.line__today circle { fill: var(--signal); }
.line__name { position: absolute; display: flex; flex-direction: column; margin: 0; padding-inline-start: var(--space-2); font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-2); pointer-events: none; transition: opacity var(--time-quick) var(--spring); }
/* What is written stands at its stem, whichever way it is read. */
.line__name > * { text-align: -webkit-match-parent; text-align: match-parent; }
.line__name b { color: var(--text); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.line__name--before { padding-inline: 0 var(--space-2); text-align: end; }
.line__rest { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr)); gap: var(--space-1) var(--space-5); margin: var(--space-3) 0; padding: 0; list-style: none; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }
.line__rest li { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-2); }
.line__rest i { inline-size: 9px; block-size: 9px; border-radius: var(--corner-pill); background: var(--hue); }
.line__rest b { font-weight: var(--weight-name); color: var(--text); text-align: -webkit-match-parent; text-align: match-parent; }
/* The mark steps back, its name stays to be read. */
.line__one.is-quiet, .is-quiet i { opacity: 0.35; }
:is(.line__name, li).is-quiet, :is(.line__name, li).is-quiet b { color: var(--text-3); }
</style>
