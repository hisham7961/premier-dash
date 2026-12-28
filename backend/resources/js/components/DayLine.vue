<script setup>
/*
 * Things that end on a day, laid along the days: today is the line everything is measured from, what is past stands behind it in
 * coral and what is still good before it in amber, each a bead on a stem with its name over it. Names take a step higher where two
 * would touch. It answers one question: how close is it. `items`: { key, name, days, note }, as many as have room are named.
 *
 * Without `names` it stands low under a record: how long each has been open, and the one that is read.
 *
 *     <DayLine :items="lots" :label="…" :today="…" :write="daysLeft" />
 */
import { computed, ref } from 'vue';
import { useWidth } from './charts/width.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    items: { type: Array, required: true },
    label: { type: String, required: true },
    today: { type: String, required: true },
    /** How far off a day is, in words. */
    write: { type: Function, default: (days) => String(days) },
    /** Without names it is the days alone, low, under somebody else's words. */
    names: { type: Boolean, default: true },
    height: { type: Number, default: 230 },
});
const near = defineModel('near', { type: String, default: null });
const emit = defineEmits(['choose']);
const { locale } = useI18n();
const host = ref(null);
const width = useWidth(host, 760);
const rtl = computed(() => locale.value === 'ar');
const EDGE = 20, STEP = 44, FOOT = 40;
const first = computed(() => Math.min(0, ...props.items.map((one) => one.days)));
const last = computed(() => Math.max(props.names ? 7 : 0, ...props.items.map((one) => one.days)));
const at = (day) => { const x = EDGE + ((day - first.value) / (last.value - first.value)) * (width.value - EDGE * 2); return rtl.value ? width.value - x : x; };
const floor = computed(() => props.height - FOOT);
const lanes = computed(() => Math.max(1, Math.floor((floor.value - 26) / STEP)));
/** The room a name takes, near enough: it is cut with a line of dots beyond that, and said whole under the pointer. */
const wideOf = (one) => Math.min(Math.min(180, width.value * 0.44), 14 + Math.max(one.name.length * 6.6, 86));
const stations = computed(() => {
    const ends = Array.from({ length: lanes.value }, () => -Infinity);

    return [...props.items].sort((a, b) => a.days - b.days).map((one, i) => {
        const along = rtl.value ? width.value - at(one.days) : at(one.days), wide = wideOf(one);
        const flips = along + wide > width.value, from = flips ? along - wide : along;
        // The highest step from which nothing under it is still being read: a later stem never runs through an earlier name.
        const free = lanes.value - 1 - [...ends].reverse().findIndex((end) => from <= end + 10), lane = !props.names ? -1 : free === lanes.value ? 0 : free + 1 < lanes.value ? free + 1 : -1;
        if (lane >= 0) for (let k = lane; k < ends.length; k += 1) ends[k] = Math.max(ends[k], k === lane ? from + wide : along + 4);

        return { ...one, i, x: at(one.days), y: floor.value - 30 - (lanes.value - 1 - Math.max(0, lane)) * STEP, wide, flips, isNamed: lane >= 0, look: one.days < 0 ? 'coral' : 'amber' };
    });
});
/** Weeks, or months and quarters where the days reach further. */
const step = computed(() => [7, 30, 90, 180].find((days) => (last.value - first.value) / days <= width.value / 60) ?? 365);
const weeks = computed(() => { const all = []; for (let day = Math.ceil(first.value / step.value) * step.value; day <= last.value; day += step.value) all.push(day); return all; });
</script>

<template>
  <div ref="host" class="line" :style="{ blockSize: `${height}px` }">
    <svg :width="width" :height="height" role="img" :aria-label="label">
      <path :d="`M${at(first)} ${floor}H${at(0)}`" class="line__gone" :class="{ 'line__gone--open': !names }" /><path :d="`M${at(0)} ${floor}H${at(last)}`" class="line__ahead" />
      <g v-for="day in weeks" :key="day"><path v-if="day !== 0" :d="`M${at(day)} ${floor + 7}v5`" class="line__week" /><text v-if="day !== 0" :x="at(day)" :y="floor + 28" class="line__day num">{{ Math.abs(day) }}</text></g>
      <g v-for="one in stations" :key="one.key" :class="[`hue-${one.look}`, 'line__one', { 'is-quiet': near !== null && near !== one.key }]" :style="{ '--i': one.i }" @pointerenter="near = one.key" @pointerleave="near = null" @click="emit('choose', one.key)">
        <path :d="`M${one.x} ${floor - 9}V${one.isNamed ? one.y - 24 : floor - 22}`" class="line__stem" />
        <circle :cx="one.x" :cy="floor" r="9" class="line__bead" /><circle :cx="one.x" :cy="floor" r="3" class="line__eye" />
        <title>{{ one.name }}: {{ write(one.days) }}</title>
      </g>
      <g class="line__today"><rect :x="at(0) - 30" :y="floor + 12" width="60" height="24" rx="12" /><text :x="at(0)" :y="floor + 28">{{ today }}</text><circle :cx="at(0)" :cy="floor" r="5" /></g>
    </svg>
    <p v-for="one in stations.filter((each) => each.isNamed)" :key="one.key" class="line__name" :class="{ 'is-quiet': near !== null && near !== one.key, 'line__name--before': one.flips }" :style="{ insetBlockStart: `${one.y - 28}px`, insetInlineStart: `${(rtl ? width - one.x : one.x) - (one.flips ? one.wide : 0)}px`, inlineSize: `${one.wide}px` }" aria-hidden="true"><b dir="auto">{{ one.name }}</b><span>{{ write(one.days) }}</span></p>
  </div>
</template>

<style scoped>
.line { position: relative; min-width: 0; overflow: clip; overflow-clip-margin: 12px; }
.line svg { display: block; direction: ltr; overflow: visible; font-family: var(--face); }
.line path { fill: none; stroke-linecap: round; }
.line__gone { stroke: url(#hatch-coral); stroke-width: 10; }
.line__gone--open { stroke: color-mix(in srgb, var(--coral-hue) 40%, transparent); }
.line__ahead { stroke: var(--rest-lit); stroke-width: 10; }
.line__week { stroke: var(--text-3); stroke-width: 1.5; }
.line__day { text-anchor: middle; font-size: var(--type-0); fill: var(--text-3); }
.line__stem { stroke: var(--hue); stroke-width: 2; }
.line__bead { fill: var(--hue); stroke: var(--fill-b, var(--tile)); stroke-width: 3; }
.line__eye { fill: var(--fill-b, var(--tile)); }
.line__one { transition: opacity var(--time-quick) var(--spring); animation: mark-appear var(--time-slow) var(--spring) both; animation-delay: calc(var(--i) * 45ms); }
.line__today rect { fill: var(--signal); }
.line__today text { text-anchor: middle; font-size: var(--type-0); font-weight: var(--weight-name); fill: var(--on-signal); }
.line__today circle { fill: var(--signal); }
.line__name { position: absolute; display: flex; flex-direction: column; margin: 0; padding-inline-start: var(--space-2); font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-2); pointer-events: none; transition: opacity var(--time-quick) var(--spring); }
.line__name b { overflow: hidden; color: var(--text); font-weight: var(--weight-name); text-overflow: ellipsis; white-space: nowrap; }
.line__name--before { padding-inline: 0 var(--space-2); text-align: end; }
.is-quiet { opacity: 0.35; }
</style>
