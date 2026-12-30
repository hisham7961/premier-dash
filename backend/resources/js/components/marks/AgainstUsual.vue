<script setup>
/*
 * What was told on a day against what is usual, a lane for each thing, all of them over the same days: up to the usual a column is quiet, what
 * stands over it has its hue, and what is missing up to it is hatched. A change that is no figure is a ring on its day.
 *
 *     <AgainstUsual :groups="[{ key, name, lanes: [{ key, name, items: [{ id, day, found, usual }] }] }]" :until="today" v-model:near="ids" @choose="…" />
 *
 * Each lane has its own height from nought, for no two of them are counted in one unit. The rows of the page say the same in words.
 */
import { computed, ref } from 'vue';
import { useWidth } from '../charts/width.js';
import { fillOf } from '../charts/looks.js';

const props = defineProps({
    groups: { type: Array, required: true },
    /** The day the drawing ends on, as `2026-12-30`. */
    until: { type: String, required: true },
    /** The words of a day on the scale. */
    dayName: { type: Function, required: true },
});
const near = defineModel('near', { type: Array, default: () => [] });
defineEmits(['choose']);
const track = ref(null);
const width = useWidth(track, 520);
/** On a hand the lanes stand closer, so that all of them are nearer to one window. */
const HIGH = (globalThis.innerWidth ?? 1440) <= 640 ? 26 : 38;
const DAY = 86400000;
const at = (day) => Math.round(Date.parse(`${day}T00:00:00Z`) / DAY);
const all = computed(() => props.groups.flatMap(({ lanes }) => lanes.flatMap(({ items }) => items)));
const last = computed(() => Math.max(at(props.until), ...all.value.map(({ day }) => at(day))));
const first = computed(() => Math.min(last.value - 13, ...all.value.map(({ day }) => at(day))));
const slot = computed(() => width.value / (last.value - first.value + 1));
const wide = computed(() => Math.max(4, Math.min(16, slot.value - 3)));
const middle = (day) => (at(day) - first.value + 0.5) * slot.value;
function drawn({ items }) {
    const known = items.filter(({ found }) => found !== null);
    const most = Math.max(...known.flatMap(({ found, usual }) => [Number(found), Number(usual)]), 0) || 1;
    const y = (value) => HIGH - (Number(value) / most) * (HIGH - 4);
    const order = [...known].sort((a, b) => at(a.day) - at(b.day));

    return {
        bars: known.map((one) => ({ id: one.id, x: middle(one.day) - wide.value / 2, top: y(one.found), usual: y(one.usual), isOver: Number(one.found) > Number(one.usual) })),
        rings: items.filter(({ found }) => found === null).map((one) => ({ id: one.id, x: middle(one.day) })),
        line: order.length === 0 ? null : `M0 ${y(order[0].usual)}${order.map((one) => `L${middle(one.day)} ${y(one.usual)}`).join('')}L${width.value} ${y(order.at(-1).usual)}`,
    };
}
const rows = computed(() => props.groups.map((group) => ({ ...group, lanes: group.lanes.map((lane) => ({ ...lane, ...drawn(lane) })) })));
const marks = computed(() => {
    const span = last.value - first.value;
    const step = [7, 14, 28, 56, 91, 182, 364].find((one) => span / one <= (width.value < 420 ? 2 : 5)) ?? 728;

    return Array.from({ length: Math.floor(span / step) + 1 }, (_, n) => last.value - n * step).map((day) => ({ day, x: (day - first.value + 0.5) * slot.value, name: props.dayName(new Date(day * DAY).toISOString().slice(0, 10)) })).filter(({ x }) => x > 26);
});
const isBack = (id) => near.value.length > 0 && !near.value.includes(id);
</script>

<template>
  <div class="against" aria-hidden="true" @pointerleave="near = []">
    <div v-for="(group, nth) in rows" :key="group.key" class="against__group">
      <p class="against__source"><bdi>{{ group.name }}</bdi></p>
      <div v-for="(lane, index) in group.lanes" :key="lane.key" class="against__lane" @click="$emit('choose', group.key)">
        <span class="against__name">{{ lane.name }}</span>
        <span :ref="(el) => { if (nth === 0 && index === 0) track = el; }" class="against__track" dir="ltr">
          <svg :width="width" :height="HIGH + 2">
            <line x1="0" :x2="width" :y1="HIGH + 1" :y2="HIGH + 1" />
            <g v-for="bar in lane.bars" :key="bar.id" :class="[bar.isOver ? 'hue-amber' : 'hue-coral', { 'is-back': isBack(bar.id) }]" @pointerenter="near = [bar.id]">
              <rect class="against__reach" :x="bar.x - 2" y="0" :width="wide + 4" :height="HIGH" />
              <rect class="against__usual" :x="bar.x" :y="Math.max(bar.top, bar.usual)" :width="wide" :height="HIGH - Math.max(bar.top, bar.usual)" />
              <rect :x="bar.x" :y="Math.min(bar.top, bar.usual)" :width="wide" :height="Math.max(1, Math.abs(bar.top - bar.usual))" rx="2" :fill="bar.isOver ? 'var(--hue)' : fillOf('hatch', 'coral')" />
            </g>
            <path v-if="lane.line" :d="lane.line" />
            <circle v-for="ring in lane.rings" :key="ring.id" class="hue-amber" :class="{ 'is-back': isBack(ring.id) }" :cx="ring.x" :cy="HIGH / 2" r="6" @pointerenter="near = [ring.id]" />
          </svg>
        </span>
      </div>
    </div>
    <div class="against__lane against__scale"><span class="against__name" /><span class="against__track" dir="ltr"><svg :width="width" height="18"><text v-for="mark in marks" :key="mark.day" :x="Math.min(mark.x, width - 1)" y="13" :text-anchor="mark.x > width - 30 ? 'end' : 'middle'">{{ mark.name }}</text></svg></span></div>
  </div>
</template>

<style scoped>
.against { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); min-inline-size: 0; }
.against__group { display: grid; gap: var(--space-1); min-inline-size: 0; }
.against__source { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.against__lane { display: grid; grid-template-columns: 200px minmax(0, 1fr); align-items: end; gap: var(--space-4); min-inline-size: 0; }
.against__name { font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); }
.against__track { display: block; min-inline-size: 0; overflow: hidden; }
.against svg { display: block; }
.against line { stroke: var(--line); }
.against path { fill: none; stroke: var(--text-2); stroke-width: 1; stroke-dasharray: 3 4; pointer-events: none; }
.against text { font-size: var(--type-1); fill: var(--text-2); }
.against g, .against circle { transition: opacity var(--time-quick); }
.against circle { fill: none; stroke: var(--hue); stroke-width: 3; }
.against__usual { fill: var(--text-3); }
.against__reach { fill: transparent; }
.is-back { opacity: 0.35; }
/* On a hand the name of a lane stands over it, and the days have the whole width. */
@media (max-width: 640px) { .against__lane { grid-template-columns: minmax(0, 1fr); gap: 0; } .against__name:empty { display: none; } }
</style>
