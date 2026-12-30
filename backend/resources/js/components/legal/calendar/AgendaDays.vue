<script setup>
/*
 * Days in order under their months, and what falls on each. A day is named once, however much does. Where several companies are on the
 * page each has its own days in the month under its name, which is said there and not on every line.
 *
 * The nearest months are open, up to about a screen of dates. Each later one is a line with its name
 * and how many dates it holds, and opens by itself when an address or a day of the overview names a
 * day in it.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import DatedItem from './DatedItem.vue';
import FirstFew from '../../FirstFew.vue';
import ListNotes from '../ListNotes.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { howFar, said } from '../../../lib/legalDuty.js';
import { formatBucket, formatNumber } from '../../../lib/format.js';
import { byCompany, weekdayOf } from '../../../lib/legalCalendar.js';
import { useI18n } from '../../../i18n/index.js';
import { useUsualState } from '../../../composables/useUsualState.js';

const props = defineProps({
    /** From `byMonth()`. */
    months: { type: Array, required: true },
    today: { type: String, default: null },
    whose: { type: Boolean, default: false },
    /** What is said once under the days, for all that share it. */
    notes: { type: Array, default: () => [] },
});

const { t, tn, locale } = useI18n();
const route = useRoute();

/** So many dates are open at once, and so many of one month before it is cut. */
const IN_VIEW = 8;
const named = computed(() => /^#day-(\d{4}-\d{2}-\d{2})$/.exec(route.hash)?.[1] ?? null);
/** The one company all of it is about: it is named once over the months, and not in each. */
const only = computed(() => {
    const all = props.months.flatMap(({ days }) => days.flatMap(({ entries }) => entries.map(({ entity }) => entity ?? null)));

    return props.whose && all.length > 0 && all[0] !== null && all.every((entity) => entity?.id === all[0].id) ? all[0] : null;
});
const spread = computed(() => {
    let before = 0;

    return props.months.map((one, index) => {
        const dates = one.days.reduce((sum, { entries }) => sum + entries.length, 0);
        before += dates;

        let sum = 0;
        const parts = props.whose && only.value === null ? byCompany(one.days) : [{ key: 'all', entity: null, days: one.days }];
        // As many days as make a screen, shared by the companies in the order they stand in, and never fewer than three of one.
        parts.forEach((part) => { part.most = Math.max(3, part.days.filter(({ entries }) => (sum += entries.length) <= IN_VIEW).length); });
        const seen = new Set();
        parts.forEach((part) => { part.first = new Set(part.days.map(({ on }) => on).filter((on) => !seen.has(on) && seen.add(on))); });

        return { ...one, dates, parts, open: index === 0 || before <= IN_VIEW || named.value?.slice(0, 7) === one.month };
    });
});

/** How sure most of the days are, once under them all. */
const stateOf = (entry) => ({ state: said(entry.standing, locale.value) });
/** How far off a day is, and whether something was missed on it. What is over by then has no more time left. */
function awayOf({ entries }) {
    const open = entries.filter((entry) => !entry.is_settled && !entry.is_handed_in && entry.days_left !== null);

    return open.length === 0 ? null : { said: howFar(open[0].days_left, { t, tn }), missed: open.some((entry) => entry.is_missed) };
}
const { isSaid, usual } = useUsualState(() => props.months.flatMap(({ days }) => days.flatMap(({ entries }) => entries.map(stateOf))));

const nameOf = (month) => formatBucket(`${month}-01`, 'month', locale.value, { long: true });
const numberOf = (on) => formatNumber(Number(on.slice(8)), { locale: locale.value });
</script>

<template>
  <div class="agenda">
    <p v-if="only" class="part__whose"><bdi>{{ asWritten(inLocale(only, 'name', locale)) }}</bdi></p>
    <details v-for="{ month, dates, parts, open } in spread" :key="month" class="month" :open="open">
      <summary class="month__head">
        <h3 class="month__name">{{ nameOf(month) }}</h3>
        <span v-if="dates > 0" class="month__holds figures">{{ isolateFigures(tn('legal.calendar.dates', dates)) }}</span>
      </summary>
      <section v-for="part in parts" :key="part.key" class="part">
      <h4 v-if="part.entity" class="part__whose"><bdi>{{ asWritten(inLocale(part.entity, 'name', locale)) }}</bdi></h4>
      <FirstFew v-slot="{ rows: shown }" :rows="part.days" :most="part.most" :named="part.days.findIndex(({ on }) => on === named)" inset><ol class="month__days">
        <li v-for="day in shown" :id="part.first.has(day.on) ? `day-${day.on}` : null" :key="day.on" class="day" :class="{ 'day--named': $route.hash === `#day-${day.on}` }">
          <p class="day__date">
            <time :datetime="day.on">
              <span class="day__number"><span class="num">{{ numberOf(day.on) }}</span></span>
              <span class="day__name">{{ weekdayOf(day.on, locale) }}</span>
            </time>
            <span v-if="awayOf(day)" class="day__away" :class="{ 'day__away--missed': awayOf(day).missed }">{{ isolateFigures(awayOf(day).said) }}</span>
            <span v-else-if="day.on === today" class="day__away">{{ t('legal.when.today') }}</span>
          </p>
          <FirstFew v-slot="{ rows: held }" :rows="day.entries" :most="6"><ul class="day__what">
            <li v-for="holiday in day.holidays" :key="holiday.name" class="day__holiday">
              {{ t('legal.calendar.holidayIn', { name: asWritten(inLocale(holiday, 'name', locale)), place: asWritten(inLocale(holiday.jurisdiction, 'name', locale)) }) }}
            </li>
            <li v-for="entry in held" :key="entry.key"><DatedItem :entry="entry" :says="isSaid(stateOf(entry))" /></li>
          </ul></FirstFew>
        </li>
      </ol></FirstFew>
      </section>
    </details>
    <ListNotes :notes="[...usual, ...notes]" class="agenda__notes" />
  </div>
</template>

<style scoped>
.month__head { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); min-height: 44px; padding: var(--space-3) var(--table-inset, var(--space-5)) var(--space-2); cursor: pointer; }
.month__head:hover .month__name { color: var(--text); }
.month__head:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: -2px; border-radius: var(--corner-inner); }
.month__name { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); color: var(--text-2); }
.month__holds { font-size: var(--type-1); color: var(--text-3); }
.part__whose { margin: 0; padding: var(--space-2) var(--table-inset, var(--space-5)) 0; color: var(--text); font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-body); }
.part + .part { border-block-start: 1px solid var(--line); margin-block-start: var(--space-2); padding-block-start: var(--space-2); }
.month__days, .day__what { margin: 0; padding: 0; list-style: none; }
.month__days { padding-block-end: var(--space-3); }
.day { display: grid; grid-template-columns: 4rem minmax(0, 1fr); gap: var(--space-3); padding: var(--space-3) var(--table-inset, var(--space-5)); scroll-margin-block-start: var(--space-8); }
/* The day an address names is the chosen one. */
.day--named { border-radius: var(--corner-inner); background: color-mix(in srgb, var(--signal) 24%, transparent); padding-inline: var(--space-3); }
.day__date { margin: 0; line-height: var(--leading-head); }
.day__date time { display: block; }
.day__number { display: block; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-tight); font-variant-numeric: tabular-nums; color: var(--text); }
.day__name { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); }
.day__away { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }
.day__away--missed { color: var(--critical); }
.day > div, .day > ul { min-width: 0; }
.day > :deep(.more-rows) { grid-column: 2; }
.agenda__notes { padding-block-end: var(--space-5); }
.day__what { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr)); align-content: start; gap: var(--space-3) var(--space-6); min-width: 0; }
.day__holiday { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
@media (min-width: 720px) { .day { grid-template-columns: 5.5rem minmax(0, 1fr); gap: var(--space-4); } }
</style>
