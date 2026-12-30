<script setup>
/*
 * Every day of a stretch as one square, weeks across and weekdays down: for what a line cannot say, that Thursdays
 * carry the week. The day under the finger says its figure; the arrow keys go by a day and by a week.
 *
 *     <HeatCalendar :days="[{ date: '2026-12-01', value: '5306.289', to: '/orders?day=2026-12-01' }]" currency="KWD" />
 */
import { computed, ref } from 'vue';
import ChartFrame from './ChartFrame.vue';
import HeatScale from './HeatScale.vue';
import { isolateFigures } from '../figureText.js';
import { filled, stepsOf, weeksOf } from './heat.js';
import { toneOf } from './looks.js';
import { usePointer } from './pointer.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { known, slotAt, wideAs } from './scale.js';
import { useWidth } from './width.js';
import { formatDate, formatDateRange } from '../../lib/format.js';
import { daysIn } from '../../lib/intl.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /** `[{ date: 'YYYY-MM-DD', value, to? }]`, oldest first. A day that is left out is one nobody has a figure for. */
    days: { type: Array, required: true },
    /** The largest side a square may have. */
    size: { type: Number, default: 34 },
    /** `(day) => string`: the figure of a day, where the page says more than its size. */
    tell: { type: Function, default: null },
    /** The hue of the matter. */
    hue: { type: String, default: null },
    bare: { type: Boolean, default: false },
});
const at = defineModel('at', { type: Number, default: null });
const say = useSay(props);
const { t, locale } = say;
const host = ref(null);
const width = useWidth(host, 640);
const all = computed(() => filled(props.days));
const weeks = computed(() => weeksOf(all.value));
const stepOf = computed(() => stepsOf(all.value.map(({ value }) => value)));
/** Many weeks in a narrow place stand in two or more bands under one another, so that a square stays one a finger can find. */
const bands = computed(() => {
    const count = weeks.value.length;
    const per = Math.ceil(count / Math.max(1, Math.ceil((count * 11) / Math.max(11, width.value - side.value))));

    return Array.from({ length: Math.ceil(count / Math.max(1, per)) }, (_, index) => weeks.value.slice(index * per, (index + 1) * per));
});
const per = computed(() => Math.max(1, bands.value[0]?.length ?? 1));
const gap = computed(() => (per.value > 30 || width.value < 480 && per.value > 14 ? 2 : 4));
const cell = computed(() => Math.max(5, Math.min(props.size, Math.floor((width.value - side.value) / per.value - gap.value))));
const pitch = computed(() => cell.value + gap.value);
/** A band is the names of its months, seven days, and the room to the next. */
const NAMES = 20;
const tall = computed(() => NAMES + 7 * pitch.value + 8);
/** As wide as the longest name of a weekday. */
const side = computed(() => Math.ceil(Math.max(...weekdays.value.map((name) => wideAs(name, 7.6)))) + 10);
const formatter = (options) => daysIn(locale.value === 'ar' ? 'ar' : 'en', { timeZone: 'UTC', ...options });
const weekdays = computed(() => { const one = formatter({ weekday: 'short' }); return Array.from({ length: 7 }, (_, index) => one.format(new Date(Date.UTC(1970, 0, 4 + index)))); });
const monthOf = (week) => all.value[week.find((day) => day !== null)].date.slice(0, 7);
const months = computed(() => bands.value.map((band) => {
    const one = formatter({ month: 'short' });
    let [last, free] = [null, 0];

    return band.map((week, index) => {
        const date = all.value[week.find((day) => day !== null)].date;
        const month = monthOf(week);
        if (month === last) return '';
        // The first days of a stretch may be the end of a month: its name would run into the next one.
        const isStub = last === null && band[2] && monthOf(band[2]) !== month;
        last = month;
        const name = one.format(new Date(`${date}T00:00:00Z`));
        const needs = Math.ceil((wideAs(name) + 6) / pitch.value);
        if (isStub || index < free || (bands.value.length > 1 && index + needs > per.value + 1)) return '';
        free = index + needs;

        return name;
    });
}));
const told = (day) => (props.tell && known(day.value) !== null ? props.tell(day) : say.full(day.value));
const spoken = computed(() => (found.value === null ? undefined : `${formatDate(all.value[found.value].date, locale.value)}: ${told(all.value[found.value])}`));
const offset = computed(() => (all.value.length > 0 ? new Date(`${all.value[0].date}T00:00:00Z`).getUTCDay() : 0));
const { at: found, on } = usePointer({
    count: () => all.value.length, chosen: at, to: (index) => all.value[index]?.to ?? null,
    find: (event, box) => {
        const band = slotAt((event.clientY - box.top) / (tall.value * bands.value.length), bands.value.length);
        const row = slotAt((event.clientY - box.top - band * tall.value - NAMES) / (7 * pitch.value), 7);
        const index = (band * per.value + slotAt((event.clientX - box.left) / (per.value * pitch.value), per.value)) * 7 + row - offset.value;

        return index >= 0 && index < all.value.length ? index : null;
    },
});
/** Down and up go by a day, across by a week: the way the squares stand. */
function keys(event) {
    const step = { ArrowDown: 1, ArrowUp: -1, ArrowRight: 7, ArrowLeft: -7 }[event.key];
    if (!step) return on.keydown(event);
    event.preventDefault();
    at.value = Math.min(all.value.length - 1, Math.max(0, (found.value ?? all.value.length - 1 - step) + step));

    return undefined;
}
const table = computed(() => props.table ?? { head: [t('chart.table.period'), t('chart.kit.amount')], rows: all.value.map((day) => ({ key: day.date, cells: [formatDate(day.date, locale.value), told(day)] })) });
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :bare="bare" :notes="notes" :table="table" :height="tall * bands.length + 32" :state="state === 'ready' && days.length === 0 ? 'empty' : state">
    <div ref="host" class="cal" :style="{ '--cell': `${cell}px`, '--gap': `${gap}px`, '--side': `${side}px`, '--names': `${NAMES}px`, ...toneOf(hue) }">
      <div class="cal__field" dir="ltr">
        <div v-for="(band, order) in bands" :key="order" class="cal__band" aria-hidden="true">
          <p class="cal__months"><span v-for="(month, index) in months[order]" :key="index"><b v-if="month">{{ month }}</b></span></p>
          <p class="cal__days"><span v-for="(name, index) in weekdays" :key="index">{{ index % 2 === 1 || cell > 17 ? name : '' }}</span></p>
          <div class="cal__grid"><span v-for="(week, column) in band" :key="column"><i v-for="(day, row) in week" :key="row" :class="day === null ? 'is-out' : [`heat is-${stepOf(all[day].value).look}`, { 'is-at': day === found }]" :data-step="day === null ? undefined : stepOf(all[day].value).step" /></span></div>
        </div>
        <div class="cal__hold" tabindex="0" role="slider" :aria-label="label || title || ''" aria-valuemin="0" :aria-valuemax="all.length" :aria-valuenow="found === null ? 0 : found + 1" :aria-valuetext="spoken ?? formatDateRange(all[0]?.date, all.at(-1)?.date, locale)" @pointermove="on.pointermove" @pointerleave="on.pointerleave" @pointerdown="on.pointerdown" @click="on.click" @keydown="keys" />
      </div>
      <p class="cal__foot"><span aria-hidden="true">{{ spoken ? isolateFigures(spoken) : '' }}</span><HeatScale :has-under="all.some((day) => known(day.value) < 0)" :has-unknown="all.some((day) => known(day.value) === null)" /></p>
    </div>
  </ChartFrame>
</template>

<style scoped>
.cal { min-inline-size: 0; font-size: var(--type-0); color: var(--text-3); }
.cal__field { position: relative; }
.cal__band { display: grid; grid-template-columns: var(--side) max-content; margin-block-end: calc(8px + var(--gap)); }
.cal__months { grid-column: 2; display: flex; gap: var(--gap); block-size: var(--names); margin: 0; }
.cal__months span { flex: none; inline-size: var(--cell); white-space: nowrap; }
.cal__months b { font-weight: 400; }
.cal__days { display: grid; grid-auto-rows: var(--cell); gap: var(--gap); margin: 0; align-items: center; line-height: var(--leading-tight); white-space: nowrap; }
.cal__grid { display: flex; gap: var(--gap); }
.cal__grid > span { display: grid; grid-auto-rows: var(--cell); gap: var(--gap); }
.cal__grid i { inline-size: var(--cell); block-size: var(--cell); border-radius: min(var(--corner-mark), calc(var(--cell) * 0.32)); }
.cal__grid i.is-at { position: relative; z-index: 1; box-shadow: 0 0 0 2px var(--behind), 0 0 0 4px var(--now); }
.cal__hold { position: absolute; inset-block: 0; inset-inline: var(--side) 0; cursor: crosshair; touch-action: pan-y; }
.cal__hold:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 4px; border-radius: var(--corner-mark); }
.cal__foot { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 4px var(--space-4); min-block-size: 20px; margin: var(--space-3) 0 0; color: var(--text-2); }
</style>
