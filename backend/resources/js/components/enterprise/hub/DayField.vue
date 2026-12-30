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
        // Days nobody heard anything on lie between this one and the one before.
        isAfterGap: at > 0 && !isMonths.value && Date.parse(key) - Date.parse(keys[at - 1]) > 864e5,
    }));
});
const lanes = computed(() => {
    const by = new Map();
    for (const one of props.items) by.set(one.lane.key, { ...one.lane, all: [...(by.get(one.lane.key)?.all ?? []), one] });

    return [...by.values()].sort((one, other) => other.all.length - one.all.length).map((lane) => ({ ...lane, cells: cols.value.map((col) => ({ col, dots: lane.all.filter(({ at }) => binOf(at) === col.key).sort((one, other) => other.weight - one.weight) })) }));
});
/** A column is as wide as the fullest of its cells asks for, and none is thin or takes the whole. */
const template = computed(() => cols.value.map((_, at) => `minmax(0, ${Math.min(9, Math.max(3, ...lanes.value.map(({ cells }) => cells[at].dots.length)))}fr)`).join(' '));
const isLane = (lane) => String(props.chosen.lane ?? '') === String(lane.key) && props.chosen.lane !== '';
const isDay = (col) => props.chosen.from === col.from && props.chosen.to === col.to;
const isAway = (dot) => props.held !== null && !props.held.includes(dot.id);
/** The same press again lets go of it. */
const press = (lane, col) => {
    const isOn = (lane === null || isLane(lane)) && (col === null || isDay(col));
    emit('choose', { ...(lane ? { lane: isOn ? '' : lane.key } : {}), ...(col ? { from: isOn ? '' : col.from, to: isOn ? '' : col.to } : {}) });
};
</script>

<template>
  <div class="field" role="group" :aria-label="label" :style="{ '--days': template }">
    <div v-for="lane in lanes" :key="lane.key" class="lane">
      <button v-if="lane.key !== ''" type="button" class="lane__name" :aria-pressed="isLane(lane)" @click="press(lane, null)"><bdi>{{ lane.name }}</bdi><b class="num">{{ lane.all.length }}</b></button>
      <span v-else class="lane__name"><bdi>{{ lane.name }}</bdi><b class="num">{{ lane.all.length }}</b></span>
      <div class="lane__days">
        <template v-for="{ col, dots } in lane.cells" :key="col.key">
          <component
            :is="lane.key === '' ? 'span' : 'button'" v-if="dots.length > 0" class="cell" :class="{ 'cell--gap': col.isAfterGap }" :title="inOneLine([lane.name, col.name, say(dots.length)], locale)"
            v-bind="lane.key === '' ? {} : { type: 'button', 'aria-pressed': isLane(lane) && isDay(col), 'aria-label': inOneLine([lane.name, col.name, say(dots.length)], locale) }" @click="lane.key === '' ? null : press(lane, col)"
          ><i v-for="dot in dots" :key="dot.id" :class="[`hue-${dot.hue}`, { 'is-open': dot.isOpen, 'is-away': isAway(dot), 'is-near': near === dot.id }]" aria-hidden="true" /></component>
          <span v-else class="cell cell--none" :class="{ 'cell--gap': col.isAfterGap }" />
        </template>
      </div>
    </div>
    <div class="lane lane--foot">
      <div class="lane__days"><button v-for="col in cols" :key="col.key" type="button" class="day" :class="{ 'cell--gap': col.isAfterGap }" :aria-pressed="isDay(col)" :aria-label="col.name" @click="press(null, col)"><bdi>{{ col.short ?? col.name }}</bdi></button></div>
    </div>
  </div>
</template>

<style scoped>
.field { display: grid; gap: var(--space-1); }
.lane { display: grid; grid-template-columns: minmax(8rem, 12rem) minmax(0, 1fr); align-items: center; gap: var(--space-2) var(--space-4); }
.lane__name { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-3); min-inline-size: 0; padding: var(--space-1) var(--space-2); margin-inline-start: calc(-1 * var(--space-2)); border: 0; border-radius: var(--corner-small); background: none; color: var(--text-2); font: inherit; font-size: var(--type-1); line-height: var(--leading-head); text-align: start; overflow-wrap: anywhere; }
.lane__name b { color: var(--text); font-weight: var(--weight-figure); }
button:is(.lane__name, .cell, .day) { cursor: pointer; }
button.lane__name:hover, .lane__name[aria-pressed='true'], .day:hover, .day[aria-pressed='true'] { background: var(--up); color: var(--text); }
/* Time runs from left to right in both languages. */
.lane__days { direction: ltr; display: grid; grid-template-columns: var(--days); gap: var(--space-1); min-inline-size: 0; }
.cell { position: relative; display: flex; flex-wrap: wrap; align-items: center; align-content: center; gap: var(--space-1); min-block-size: 40px; padding: var(--space-2); border: 0; border-radius: var(--corner-small); background: color-mix(in srgb, var(--text) 7%, transparent); }
button.cell:hover, .cell[aria-pressed='true'] { background: color-mix(in srgb, var(--text) 17%, transparent); }
.cell--none { background: none; }
.cell--none::before { content: ''; flex: 1; block-size: 1px; background: color-mix(in srgb, var(--text) 13%, transparent); }
.cell i { inline-size: 12px; block-size: 12px; border-radius: var(--corner-pill); background: var(--hue); transition: opacity var(--time-quick), transform var(--time-quick); }
.cell i.is-open { background: none; box-shadow: inset 0 0 0 2.5px var(--hue); }
.cell i.is-away { opacity: 0.2; }
.cell i.is-near { transform: scale(1.4); box-shadow: 0 0 0 2px var(--text); }
.lane--foot .lane__days { grid-column: 2; }
.day { min-block-size: 28px; min-inline-size: 0; padding: 0 var(--space-1); border: 0; border-radius: var(--corner-small); background: none; color: var(--text-3); font: inherit; font-size: var(--type-0); line-height: var(--leading-head); }
:is(.lane__name, .cell, .day):focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 1px; }
@media (max-width: 720px) {
    .lane { grid-template-columns: minmax(0, 1fr); gap: 0; }
    .lane__name { padding-block: var(--space-2) var(--space-1); }
    .cell { min-block-size: 32px; }
    .cell i { inline-size: 9px; block-size: 9px; }
    .lane--foot .lane__days { grid-column: 1; }
}
@media (pointer: coarse) { .day { min-block-size: 40px; } .cell { min-block-size: 40px; } .lane__name { min-block-size: 40px; align-items: center; } }
</style>
