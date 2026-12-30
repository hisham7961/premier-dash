<script setup>
/*
 * What comes by itself in an office, on the day it comes on: each hour with the faces of those who have something then, the present hour, and when nothing
 * begins. Over it the hour that comes next, or the one that has come and was not begun. Who is pointed at says in the place of the clock what it does and when.
 */
import { computed, ref } from 'vue';
import { RouterLink } from 'vue-router';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import WhoFace from '../shared/WhoFace.vue';
import { alongTheDay, hourIn, nextOf, partsOf } from '../../../lib/workforce/alongTheDay.js';
import { asWritten, eachItsWay, saidIn } from '../../../lib/bilingual.js';
import { clockOf, rhythmOf, standsAs, todayIn } from '../../../lib/workforce/ops.js';
import { formatBucket, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Lines of `GET schedules`. */
    schedules: { type: Array, required: true },
    /** `{ zone, quiet_hours, off_days, may }` of the same answer. */
    meta: { type: Object, required: true },
    /** The one that is pointed at in the rows under it. */
    lit: { type: Number, default: null },
    /** What comes next is told beside it. */
    nextIsTold: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['quiet']);

const { t, locale } = useI18n();
const word = (key, words) => t(`workforce.ops.schedules.${key}`, words);
/** More than these at one hour are a number. */
const MOST = 12;
const hours = computed(() => [...Map.groupBy(props.schedules, ({ at }) => at)].sort(([a], [b]) => a.localeCompare(b)).map(([hour, some]) => ({ hour, faces: some.slice(0, some.length > MOST ? MOST - 1 : MOST), more: some.length > MOST ? some.length - MOST + 1 : 0 })));
/** The faces of an hour stand in rows of three from the ground up, on a phone of five. Where an hour stands is known for both widths. */
const [ROWS, ROWS_SMALL] = [3, 5];
const manyAt = computed(() => new Map(hours.value.map(({ hour, faces, more }) => [hour, faces.length + (more > 0 ? 1 : 0)])));
const place = computed(() => {
    const all = [...manyAt.value.keys()];
    const [wide, small] = [alongTheDay(all, (hour) => Math.max(1, Math.ceil(manyAt.value.get(hour) / ROWS)) * 7.6 + 1), alongTheDay(all, (hour) => Math.max(1.3, Math.ceil(manyAt.value.get(hour) / ROWS_SMALL)) * 12.5)];

    return (hour) => (wide(hour) === null ? null : { '--at': `${wide(hour)}%`, '--at-small': `${small(hour)}%` });
});
const now = computed(() => { const hour = hourIn(props.meta.zone); return { hour, at: place.value(hour) }; });
const today = computed(() => todayIn(props.meta.zone));

/** A mark for one whose last time was missed, that is paused or stopped, or that is only proposed. The usual one has none. */
const lookOf = (one) => (standsAs(one) !== 'on' ? standsAs(one) : one.last?.came_to === 'missed' ? 'missed' : one.last?.came_to === 'refused' ? 'refused' : null);
const MARKS = { missed: 'alert', refused: 'blocked', paused: 'pause', stopped: 'stop', proposed: 'definitions' };
const sayMark = (look) => t(`workforce.parts.states.${['missed', 'refused'].includes(look) ? 'turn' : 'schedule'}.${look}`);
const key = computed(() => Object.keys(MARKS).filter((look) => props.schedules.some((one) => lookOf(one) === look)));

const dayOf = (there) => { const { day } = partsOf(there); return day === today.value ? t('workforce.ops.day.today') : formatBucket(day, 'day', locale.value, { long: true }); };
const waits = computed(() => nextOf(props.schedules));
const first = computed(() => waits.value.due[0] ?? waits.value.next);
const after = computed(() => (waits.value.due.length > 0 ? waits.value.next : null));

const pointed = ref(null);
const told = computed(() => props.schedules.find(({ id }) => id === (pointed.value ?? props.lit)) ?? null);
const clock = computed(() => [word('clock', { clock: clockOf(props.meta.zone, locale.value) }), props.meta.off_days === null ? word('noWeekend') : null].filter(Boolean).join(' '));
</script>

<template>
  <Tile rank="lead" class="hours" :title="word('overDay')" :grips="grips">
    <div class="hours__head" :class="{ 'hours__head--told': nextIsTold }">
      <p v-if="first && !nextIsTold" class="hours__next" :class="{ 'is-due': waits.due.length > 0 }">
        <span>{{ waits.due.length > 0 ? t('workforce.ops.health.due') : word('next') }}</span>
        <strong class="num">{{ partsOf(first.next_there).hour }}</strong>
        <span>{{ isolateFigures(dayOf(first.next_there)) }}</span>
      </p>
      <p v-if="after && !nextIsTold" class="hours__after"><span>{{ word('next') }}</span><b class="num">{{ partsOf(after.next_there).hour }}</b><span>{{ isolateFigures(dayOf(after.next_there)) }}</span></p>
      <p class="hours__told" aria-hidden="true"><template v-if="told"><b><bdi>{{ eachItsWay(saidIn(told.names, locale)) }}</bdi></b> {{ isolateFigures(rhythmOf(told, t, locale)) }}</template></p>
    </div>
    <div class="hours__plot" :class="{ 'is-pointed': told }" @mouseleave="pointed = null">
      <span v-if="now.at !== null" class="hours__now" :class="{ 'is-late': now.hour >= '18:00' }" :style="now.at"><span>{{ word('nowWord') }}</span> <span class="num">{{ now.hour }}</span></span>
      <ul v-for="{ hour, faces, more } in hours" :key="hour" class="hours__one" :style="{ ...place(hour), '--high': manyAt.get(hour) }" :aria-label="hour">
        <li v-for="one in faces" :key="one.id">
          <RouterLink :to="`/workforce/schedules/${one.id}`" class="hours__face" :class="[lookOf(one) ? `is-${lookOf(one)}` : null, { 'is-told': told?.id === one.id }]" @mouseenter="pointed = one.id" @focus="pointed = one.id" @blur="pointed = null">
            <WhoFace v-if="one.who ?? one.for" :who="one.who ?? one.for" :size="56" /><span v-else class="hours__nobody" />
            <i v-if="lookOf(one)" class="hours__mark"><UiIcon :name="MARKS[lookOf(one)]" :size="12" /></i>
            <span class="sr-only">{{ asWritten(saidIn(one.names, locale)) }}: {{ rhythmOf(one, t, locale) }} {{ lookOf(one) ? sayMark(lookOf(one)) : '' }}</span>
          </RouterLink>
        </li>
        <li v-if="more > 0" class="hours__more num">+{{ formatNumber(more, { locale }) }}</li>
      </ul>
      <span v-for="{ hour } in hours" :key="hour" class="hours__hour num" :style="place(hour)" aria-hidden="true">{{ hour }}</span>
    </div>
    <p v-if="key.length > 0" class="hours__key"><span v-for="look in key" :key="look" :class="`is-${look}`"><i class="hours__mark"><UiIcon :name="MARKS[look]" :size="12" /></i>{{ sayMark(look) }}</span></p>
    <template #foot>
      <div class="hours__foot">
        <p>{{ isolateFigures(clock) }} {{ isolateFigures(meta.quiet_hours ? word('quiet', meta.quiet_hours) : word('noQuiet')) }}</p>
        <UiButton v-if="meta.may.includes('keep_quiet')" size="sm" variant="ghost" icon="dark" @click="$emit('quiet')">{{ word('setQuiet') }}</UiButton>
      </div>
    </template>
  </Tile>
</template>

<style scoped>
.hours { container: hours / inline-size; }
.hours p { margin: 0; }
.hours__head { display: grid; grid-template-columns: auto auto minmax(0, 1fr); gap: var(--space-3) var(--space-6); align-items: end; }
.hours__head--told { grid-template-columns: minmax(0, 1fr); }
.hours__next, .hours__after { display: grid; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.hours__next strong { font-size: var(--type-7); line-height: var(--leading-tight); font-weight: var(--weight-lead); color: var(--text); }
.hours__next.is-due > span:first-child { color: var(--amber-ink); }
.hours__after b { font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-figure); color: var(--text-2); }
.hours__told { align-self: end; min-block-size: 64px; max-inline-size: 46ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.hours__told b { display: block; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); overflow-wrap: anywhere; }
.hours__plot { position: relative; block-size: 248px; margin-block-start: auto; direction: ltr; }
.hours__plot::before { content: ''; position: absolute; inset-inline: 0; inset-block-end: 34px; block-size: 2px; background: var(--line); }
.hours__one, .hours__hour, .hours__now { left: var(--at); }
.hours__one { position: absolute; inset-block-end: 46px; display: grid; grid-auto-flow: column; grid-template-rows: repeat(min(var(--high), 3), auto); gap: var(--space-1); margin: 0; padding: 0; list-style: none; transform: translateX(-50%); }
.hours__one::after { content: ''; position: absolute; inset-block-start: 100%; inset-inline-start: calc(50% - 5px); inline-size: 10px; block-size: 10px; margin-block-start: var(--space-1); border-radius: var(--corner-pill); background: var(--sky-hue); }
.hours__hour { position: absolute; inset-block-end: 0; transform: translateX(-50%); font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.hours__face { position: relative; display: block; border-radius: var(--corner-small); transition: opacity var(--time-quick); }
.is-pointed .hours__face:not(.is-told) { opacity: 0.35; }
.hours__face.is-proposed :deep(.face), .hours__face.is-paused :deep(.face), .hours__face.is-stopped :deep(.face) { opacity: 0.45; }
.hours__nobody { display: block; inline-size: 56px; block-size: 56px; border: 2px dashed var(--edge); border-radius: var(--corner-small); }
.hours__mark { display: grid; place-items: center; inline-size: 20px; block-size: 20px; border-radius: var(--corner-pill); background: var(--amber-hue); color: var(--amber-on); }
.is-missed > .hours__mark, .is-refused > .hours__mark, .is-stopped > .hours__mark { background: var(--coral-hue); color: var(--coral-on); }
.is-proposed > .hours__mark { background: var(--sky-hue); color: var(--sky-on); }
.hours__face > .hours__mark { position: absolute; inset-block-start: -4px; inset-inline-end: -4px; }
.hours__more { display: grid; place-items: center; block-size: 56px; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text-2); }
.hours__now { position: absolute; inset-block: 0 34px; display: flex; align-items: flex-start; gap: var(--space-1); padding-inline-start: var(--space-2); transform: translateX(-1px); font-size: var(--type-1); font-weight: var(--weight-name); color: var(--lime-ink); white-space: nowrap; }
.hours__now::before { content: ''; position: absolute; inset-block: 0; inset-inline-start: 0; inline-size: 2px; background: var(--lime-hue); }
.hours__now.is-late { padding-inline: 0 var(--space-2); transform: translateX(calc(1px - 100%)); }
.hours__now.is-late::before { inset-inline: auto 0; }
.hours__key { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-4); padding-block-start: var(--space-4); font-size: var(--type-1); color: var(--text-2); }
.hours__key > span { display: inline-flex; align-items: center; gap: var(--space-2); }
.hours__foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); inline-size: 100%; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.hours__foot p { flex: 1 1 280px; }
@container hours (max-width: 619px) {
    .hours__head { grid-template-columns: auto minmax(0, 1fr); }
    .hours__told { grid-column: 1 / -1; min-block-size: 0; }
    .hours__told:empty { display: none; }
    .hours__plot { block-size: 244px; margin-block-start: var(--space-6); }
    .hours__one, .hours__hour, .hours__now { left: var(--at-small); }
    .hours__one { grid-template-rows: repeat(min(var(--high), 5), auto); }
    .hours__face :deep(.face), .hours__nobody { inline-size: 32px !important; block-size: 32px !important; }
    .hours__face > .hours__mark { inline-size: 16px; block-size: 16px; }
    .hours__more { block-size: 32px; }
}
</style>
