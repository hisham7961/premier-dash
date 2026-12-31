<script setup>
/*
 * Reviews on their days, a dot each: one that was given stands on the day of its verdict in the hue of what was said, one that waits is a ring on
 * the day it was asked for, the reader's own in the hue of now. Time runs from left to right in both languages. A day that is pointed at or
 * pressed is told under the drawing, and its rows light in the list.
 */
import { computed } from 'vue';
import { clockInView, formatDate, formatNumber } from '../../../lib/format.js';
import { alongKeys } from '../../../lib/alongKeys.js';
import { daysIn } from '../../../lib/intl.js';
import { inOneLine, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { todayIn } from '../../../lib/workforce/ops.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';

const props = defineProps({
    /** Lines of `GET quality/reviews`. */
    reviews: { type: Array, required: true },
    /** The number of the reader as a reviewer, `u1`. */
    reader: { type: String, required: true },
    now: { type: Date, default: () => new Date() },
});
/** The reviews that are pointed at, by their numbers. */
const near = defineModel('near', { type: Array, default: () => [] });
const { t, locale } = useI18n();
const isNarrow = useNarrow('row');

const HUES = { accepted: 'teal', this_one_holds: 'teal', came_true: 'teal', returned: 'amber', both_stand: 'amber', partly: 'amber', refused: 'coral', the_other_holds: 'coral', did_not: 'coral' };
const ORDER = ['teal', 'amber', 'coral', 'rest', 'waits', 'mine'];
/** Over so many days, which a finger still tells apart, each day has its place; over more only those with a review stand beside each other. */
const MOST_DAYS = computed(() => (isNarrow.value ? 11 : 35));
const markOf = (one) => (one.state.code === 'waiting' ? (one.reviewer?.id === props.reader ? 'mine' : 'waits') : HUES[one.verdict?.code] ?? 'rest');
const dayOf = (at) => todayIn(clockInView(), new Date(at));
const saidOf = (one) => (one.state.code === 'waiting' && one.reviewer?.id === props.reader ? t('workforce.quality.review.yours') : saidIn(one.verdict ?? one.state, locale.value));
const count = (value) => formatNumber(value, { locale: locale.value });
const today = computed(() => todayIn(clockInView(), props.now));
const nextOf = (day) => new Date(Date.parse(`${day}T00:00:00Z`) + 86400000).toISOString().slice(0, 10);
const days = computed(() => {
    const held = Map.groupBy(props.reviews.map((one) => ({ id: one.id, mark: markOf(one), said: saidOf(one), day: dayOf(one.given_at ?? one.asked_at) })), ({ day }) => day);
    const known = [...held.keys()].sort();
    if (known.length === 0) return [];
    const every = [];
    for (let day = known[0]; day <= today.value && every.length <= MOST_DAYS.value; day = nextOf(day)) every.push(day);
    const shown = every.length <= MOST_DAYS.value ? every : [...new Set([...known, today.value])];

    return shown.map((on) => ({ on, reviews: (held.get(on) ?? []).sort((one, other) => ORDER.indexOf(one.mark) - ORDER.indexOf(other.mark)) }));
});
const isNear = ({ reviews }) => reviews.some(({ id }) => near.value.includes(id));
const groupsOf = (some) => [...Map.groupBy(some, ({ said }) => said)].map(([said, its]) => ({ said, mark: its[0].mark, n: its.length }));
const says = ({ on, reviews }) => `${formatDate(on, locale.value)}: ${inOneLine(groupsOf(reviews).map(({ said, n }) => `${said} ${count(n)}`), locale.value)}`;
const told = computed(() => days.value.find((day) => day.reviews.length > 0 && isNear(day)) ?? null);
const key = computed(() => groupsOf(days.value.flatMap(({ reviews }) => reviews)).sort((one, other) => ORDER.indexOf(one.mark) - ORDER.indexOf(other.mark)));
/** Over days that do not follow one another each name is as short as it can be. */
const isApart = computed(() => days.value.some(({ on }, i) => i > 0 && nextOf(days.value[i - 1].on) !== on));
const isShort = computed(() => isNarrow.value && isApart.value);
const short = (on) => daysIn(locale.value === 'ar' && !isShort.value ? 'ar-u-nu-latn-ca-gregory' : 'en-GB', { day: 'numeric', month: isShort.value ? 'numeric' : 'short', timeZone: 'UTC' }).format(new Date(`${on}T00:00:00Z`));
/** Today and every so many days before it have their name, as many as have room. */
const isNamed = (i) => (days.value.length - 1 - i) % Math.max(1, Math.ceil(days.value.length / (isShort.value ? 8 : isNarrow.value ? 3 : 6))) === 0;
/** The one stop of the tab key: the day in hand, else the last with something on it. */
const stop = computed(() => told.value ?? days.value.findLast((day) => day.reviews.length > 0) ?? null);
const point = (day) => { near.value = day.reviews.map(({ id }) => id); };
</script>

<template>
  <div class="course" :class="{ 'is-pointed': told }" @mouseleave="near = []">
    <ol class="course__days" @keydown="alongKeys" :style="{ '--days': days.length }" :aria-label="t('workforce.quality.list.drawn')">
      <li v-for="(day, i) in days" :key="day.on" :class="{ 'is-now': day.on === today, 'is-on': day.reviews.length > 0 && isNear(day) }" @mouseenter="point(day)">
        <button v-if="day.reviews.length > 0" type="button" :tabindex="day === stop ? 0 : -1" :aria-label="isolateFigures(says(day))" @focus="point(day)" @blur="near = []" @click="point(day)"><i v-for="one in day.reviews" :key="one.id" :class="`is-${one.mark}`" /></button>
        <span class="course__foot" aria-hidden="true" />
        <small v-if="isNamed(i)" aria-hidden="true"><bdi>{{ day.on === today ? t('workforce.cost.limits.today') : short(day.on) }}</bdi></small>
      </li>
    </ol>
    <p v-if="told" class="course__told">{{ isolateFigures(says(told)) }}</p>
    <ul v-else class="course__key"><li v-for="one in key" :key="one.said"><i :class="`is-${one.mark}`" />{{ one.said }}</li></ul>
  </div>
</template>

<style scoped>
.course { --dot: 16px; display: grid; gap: var(--space-3); min-inline-size: 0; }
.course ol, .course ul { margin: 0; padding: 0; list-style: none; }
.course__days { direction: ltr; display: grid; grid-template-columns: repeat(var(--days), minmax(0, 1fr)); align-items: end; }
.course__days li { position: relative; display: grid; gap: var(--space-2); min-inline-size: 0; padding-block-end: var(--space-6); }
.course button { display: flex; flex-wrap: wrap-reverse; justify-content: center; align-content: flex-start; gap: var(--space-1); min-block-size: 44px; padding: 0; border: 0; border-radius: var(--corner-small); background: none; cursor: pointer; }
.course i { flex: none; display: block; inline-size: var(--dot); block-size: var(--dot); border-radius: var(--corner-pill); background: var(--dyed, var(--text-3)); }
.course .is-teal { --dyed: var(--teal-hue); }
.course .is-amber { --dyed: var(--amber-hue); }
.course .is-coral { --dyed: var(--coral-hue); }
.course .is-mine { --dyed: var(--signal); }
.course .is-waits { border: 2px solid var(--text-2); background: none; }
.course__foot { display: block; block-size: 4px; margin-inline: calc(var(--space-1) / 2); border-radius: var(--corner-pill); background: var(--up); }
.is-now .course__foot { background: var(--text); }
.course small { position: absolute; inset-block-end: 0; inset-inline-start: 50%; translate: -50% 0; font-size: var(--type-0); white-space: nowrap; color: var(--text-3); }
.course .is-now small { font-weight: var(--weight-name); color: var(--text); }
.course li:last-child small { inset-inline: auto 0; translate: none; }
.is-pointed li:not(.is-on) button { opacity: 0.35; }
.course__told, .course__key { min-block-size: 1.6em; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.course__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); }
.course__key li { display: flex; align-items: center; gap: var(--space-2); }
.course__key i { --dot: 12px; }
@media (max-width: 640px) { .course { --dot: 9px; } .course__days { grid-template-columns: repeat(var(--days), minmax(var(--space-6), 1fr)); overflow-x: auto; } .course button { gap: calc(var(--space-1) / 2); } }
</style>
