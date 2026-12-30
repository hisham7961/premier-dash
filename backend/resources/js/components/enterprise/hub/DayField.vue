<script setup>
/*
 * What came, one dot each, by where it came from and on which day: the lanes are the sources, the days run from left to
 * right, and only days on which something came have a column. A dot has the hue of its matter; it is a ring as long as
 * nothing came of it. The cells narrow the list under it, and the row pointed at there lights its dot here.
 */
import { computed } from 'vue';
import { dayIn, formatBucket, formatDay, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ id, at, lane: { key, name }, hue, weight, isOpen }]`: the heaviest of a cell stand first. */
    items: { type: Array, required: true },
    /** What the list is narrowed to: `{ lane, from, to }`. */
    chosen: { type: Object, default: () => ({}) },
    /** Those the list holds now, where it was narrowed after they came. The others step back. */
    held: { type: Array, default: null },
    near: { type: [Number, String], default: null },
    label: { type: String, required: true },
    /** Lanes that stand though nothing came on them, in this order: `[{ key, name, isShut }]`. Slots `mark`, `act` and `under` say more of each. */
    lanes: { type: Array, default: () => [] },
    /** False where the list can be narrowed by where it came from and not by day. */
    byDay: { type: Boolean, default: true },
    /** How a cell is told: `(n) => '3 events'`. */
    say: { type: Function, required: true },
});
const emit = defineEmits(['choose']);
const { locale } = useI18n();

/** More days than this and a column is a month. */
const MOST = 10;
const days = computed(() => [...new Set(props.items.map(({ at }) => dayIn(at)))].sort());
const isMonths = computed(() => days.value.length > MOST);
const binOf = (at) => (isMonths.value ? dayIn(at).slice(0, 7) : dayIn(at));
const lastOf = (key) => new Date(Date.UTC(Number(key.slice(0, 4)), Number(key.slice(5, 7)), 0)).toISOString().slice(0, 10);
const cols = computed(() => {
    const keys = [...new Set(days.value.map((day) => (isMonths.value ? day.slice(0, 7) : day)))];

    return keys.map((key, at) => ({
        key, from: isMonths.value ? `${key}-01` : key, to: isMonths.value ? lastOf(key) : key,
        // The month is said once, over the first of its days.
        short: !isMonths.value && at > 0 && key.slice(0, 7) === keys[at - 1].slice(0, 7) ? formatNumber(Number(key.slice(8)), { locale: locale.value }) : null,
        name: isMonths.value ? formatBucket(`${key}-01`, 'month', locale.value) : formatDay(key, locale.value),
    }));
});
const all = computed(() => {
    const by = new Map(props.lanes.map((lane) => [lane.key, { ...lane, all: [] }]));
    for (const one of props.items) by.set(one.lane.key, { ...one.lane, ...by.get(one.lane.key), all: [...(by.get(one.lane.key)?.all ?? []), one] });

    return [...by.values()].sort((one, other) => (props.lanes.length > 0 ? 0 : other.all.length - one.all.length)).map((lane) => ({ ...lane, cells: cols.value.map((col) => ({ col, dots: lane.all.filter(({ at }) => binOf(at) === col.key).sort((one, other) => other.weight - one.weight) })) }));
});
/** A column is as wide as the fullest of its cells asks for, and none is thin or takes the whole. The day that names its month has room for the name. */
const template = computed(() => cols.value.map(({ short }, at) => `minmax(${short === null && !isMonths.value ? '44px' : '0'}, ${Math.min(9, Math.max(3, ...all.value.map(({ cells }) => cells[at].dots.length)))}fr)`).join(' '));
const isLane = (lane) => String(props.chosen.lane ?? '') === String(lane.key) && props.chosen.lane !== '';
const isDay = (col) => props.chosen.from === col.from && props.chosen.to === col.to;
const isAway = (dot) => props.held !== null && !props.held.includes(dot.id);
const told = (lane, col, dots) => inOneLine([lane.name, col.name, props.say(dots.length)], locale.value);
/** The same press again lets go of it. */
const press = (lane, given) => {
    const col = props.byDay ? given : null;
    const isOn = (lane === null || isLane(lane)) && (col === null || isDay(col));
    emit('choose', { ...(lane ? { lane: isOn ? '' : lane.key } : {}), ...(col ? { from: isOn ? '' : col.from, to: isOn ? '' : col.to } : {}) });
};
</script>

<template>
  <div class="field" role="group" :aria-label="label" :style="{ '--days': template }">
    <div v-for="lane in all" :key="lane.key" class="lane" :class="{ 'lane--act': $slots.act }">
      <button v-if="lane.key !== '' && lane.all.length > 0" type="button" class="lane__name" :aria-pressed="isLane(lane)" @click="press(lane, null)"><slot name="mark" :lane="lane" /><bdi>{{ lane.name }}</bdi><b class="num">{{ lane.all.length }}</b></button>
      <span v-else class="lane__name"><slot name="mark" :lane="lane" /><bdi>{{ lane.name }}</bdi><b v-if="lane.all.length > 0" class="num">{{ lane.all.length }}</b></span>
      <div class="lane__days" :class="{ 'lane__days--none': lane.all.length === 0, 'lane__days--shut': lane.isShut }">
        <span v-if="cols.length === 0" class="cell cell--none" />
        <template v-for="{ col, dots } in lane.cells" :key="col.key">
          <span v-if="dots.length > 0 && lane.key === ''" class="cell" :title="told(lane, col, dots)"><i v-for="dot in dots" :key="dot.id" :class="[`hue-${dot.hue}`, { 'is-open': dot.isOpen, 'is-away': isAway(dot), 'is-near': near === dot.id }]" aria-hidden="true" /></span>
          <button
            v-else-if="dots.length > 0" type="button" class="cell" :title="told(lane, col, dots)" :aria-label="told(lane, col, dots)" :aria-pressed="isLane(lane) && (!byDay || isDay(col))" @click="press(lane, col)"
          ><i v-for="dot in dots" :key="dot.id" :class="[`hue-${dot.hue}`, { 'is-open': dot.isOpen, 'is-away': isAway(dot), 'is-near': near === dot.id }]" aria-hidden="true" /></button>
          <span v-else class="cell cell--none" />
        </template>
      </div>
      <div v-if="$slots.act" class="lane__act"><slot name="act" :lane="lane" /></div>
      <div v-if="$slots.under" class="lane__under"><slot name="under" :lane="lane" /></div>
    </div>
    <div v-if="cols.length > 0" class="lane lane--foot" :class="{ 'lane--act': $slots.act }">
      <div class="lane__days">
        <template v-for="col in cols" :key="col.key"><button v-if="byDay" type="button" class="day" :aria-pressed="isDay(col)" :aria-label="col.name" @click="press(null, col)"><bdi>{{ col.short ?? col.name }}</bdi></button><span v-else class="day"><bdi>{{ col.short ?? col.name }}</bdi></span></template>
      </div>
    </div>
  </div>
</template>

<style scoped>
.field { display: grid; gap: var(--space-1); }
.lane { display: grid; grid-template-columns: minmax(8rem, 12rem) minmax(0, 1fr); align-items: center; gap: var(--space-2) var(--space-4); }
.lane__name { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-3); min-inline-size: 0; padding: var(--space-1) var(--space-2); margin-inline-start: calc(-1 * var(--space-2)); border: 0; border-radius: var(--corner-small); background: none; color: var(--text-2); font: inherit; font-size: var(--type-1); line-height: var(--leading-head); text-align: start; overflow-wrap: anywhere; }
.lane__name > bdi { flex: 1; }
.lane__name b { color: var(--text); font-weight: var(--weight-figure); }
.lane--act { grid-template-columns: minmax(8rem, 12rem) minmax(0, 1fr) auto; }
.lane--act.lane--foot { grid-template-columns: minmax(8rem, 12rem) minmax(0, 1fr) 40px; }
.lane__name :deep(svg), .lane__name > bdi { min-inline-size: 0; }
.lane__under { grid-column: 1 / -1; min-inline-size: 0; }
.lane__under:empty { display: none; }
button:is(.lane__name, .cell, .day) { cursor: pointer; }
button.lane__name:hover, .lane__name[aria-pressed='true'], button.day:hover, .day[aria-pressed='true'] { background: var(--up); color: var(--text); }
/* Time runs from left to right in both languages. */
.lane__days { direction: ltr; display: grid; grid-template-columns: var(--days); gap: var(--space-1); min-inline-size: 0; }
.cell { position: relative; display: flex; flex-wrap: wrap; align-items: center; align-content: center; gap: var(--space-1); min-block-size: 40px; padding: var(--space-2); border: 0; border-radius: var(--corner-small); background: color-mix(in srgb, var(--text) 7%, transparent); }
button.cell:hover, .cell[aria-pressed='true'] { background: color-mix(in srgb, var(--text) 17%, transparent); }
.cell--none { background: none; }
.cell--none::before { content: ''; flex: 1; block-size: 1px; background: color-mix(in srgb, var(--text) 13%, transparent); }
.lane__days--none .cell--none::before { background: none; block-size: 0; border-block-start: 2px solid color-mix(in srgb, var(--text) 26%, transparent); }
.lane__days--none.lane__days--shut .cell--none::before { border-block-start-style: dashed; }
.cell i { inline-size: 12px; block-size: 12px; border-radius: var(--corner-pill); background: var(--hue); transition: opacity var(--time-quick), transform var(--time-quick); }
.cell i.is-open { background: none; box-shadow: inset 0 0 0 2.5px var(--hue); }
.cell i.is-away { opacity: 0.2; }
.cell i.is-near { transform: scale(1.4); box-shadow: 0 0 0 2px var(--text); }
.lane--foot .lane__days { grid-column: 2; }
.day { display: grid; place-items: center; min-block-size: 28px; min-inline-size: 0; padding: 0 var(--space-1); border: 0; border-radius: var(--corner-small); background: none; color: var(--text-3); font: inherit; font-size: var(--type-0); line-height: var(--leading-head); }
:is(.lane__name, .cell, .day):focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 1px; }
@media (max-width: 720px) {
    .lane { grid-template-columns: minmax(0, 1fr); gap: 0; }
    .lane--act, .lane--act.lane--foot { grid-template-columns: minmax(0, 1fr) auto; }
    .lane--act .lane__days { grid-area: 2 / 1 / 3 / -1; }
    .lane__name { padding-block: var(--space-2) var(--space-1); }
    .cell { min-block-size: 32px; }
    .lane__days--none .cell--none::before { background: none; block-size: 0; border-block-start: 2px solid color-mix(in srgb, var(--text) 26%, transparent); }
.lane__days--none.lane__days--shut .cell--none::before { border-block-start-style: dashed; }
.cell i { inline-size: 9px; block-size: 9px; }
    .lane--foot .lane__days { grid-column: 1; }
}
@media (pointer: coarse) { .day { min-block-size: 40px; } .cell { min-block-size: 40px; } .lane__name { min-block-size: 40px; align-items: center; } }
</style>
