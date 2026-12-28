<script setup>
/*
 * The months that hold something, each day of them in its place and darker the more falls on it. It is the way about the
 * list beside it: a press on a day goes to that day. On a phone the months stand side by side and are drawn along by a
 * finger, so that a day keeps the size one can press.
 */
import { computed } from 'vue';
import { formatBucket, formatDate, formatNumber } from '../../../lib/format.js';
import { weekdayName, weeksOf } from '../../../lib/legalCalendar.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    today: { type: String, default: null },
    /** Everything on show, dated. */
    entries: { type: Array, required: true },
});

const { t, tn, locale } = useI18n();

const SUNDAY_FIRST = [7, 1, 2, 3, 4, 5, 6];
const held = computed(() => props.entries.reduce((days, { on }) => ({ ...days, [on]: (days[on] ?? 0) + 1 }), {}));

const months = computed(() => [...new Set(props.entries.map(({ on }) => on.slice(0, 7)))].map((month) => ({
    month, name: formatBucket(`${month}-01`, 'month', locale.value, { long: true }), weeks: weeksOf(month),
})));
/** Three strengths, by how much falls on the day. */
const heat = (on) => `held--${held.value[on] >= 4 ? 3 : held.value[on] >= 2 ? 2 : 1}`;
const number = (on) => formatNumber(Number(on.slice(8)), { locale: locale.value });
const says = (on) => t('legal.calendar.onThatDay', { date: formatDate(on, locale.value), dates: tn('legal.calendar.dates', held.value[on]) });
</script>

<template>
  <div class="months" tabindex="0" role="group" :aria-label="t('legal.calendar.dated')">
    <table v-for="{ month, name, weeks } in months" :key="month" class="one">
      <caption>{{ name }}</caption>
      <thead>
        <tr><th v-for="day in SUNDAY_FIRST" :key="day" scope="col" :abbr="weekdayName(day, locale)">{{ weekdayName(day, locale, 'narrow') }}</th></tr>
      </thead>
      <tbody>
        <tr v-for="(week, row) in weeks" :key="row">
          <td v-for="(on, cell) in week" :key="cell">
            <router-link v-if="on && held[on]" :to="{ query: $route.query, hash: `#day-${on}` }" replace class="held num" :class="[heat(on), { now: on === today }]" :aria-label="says(on)">{{ number(on) }}</router-link>
            <span v-else-if="on" class="num" :class="{ now: on === today }">{{ number(on) }}</span>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.months { display: grid; gap: var(--space-5); }
.one { inline-size: 100%; border-collapse: collapse; table-layout: fixed; font-size: var(--type-0); }
.one caption { padding-block-end: var(--space-2); font-size: var(--type-1); text-align: start; color: var(--text-2); }
.one th { padding: var(--space-1) 0; font-weight: 400; color: var(--text-3); }
.one td { padding: 0; text-align: center; color: var(--text-3); }
.one td > * { display: grid; place-items: center; min-height: 32px; border: 1px solid transparent; background-clip: padding-box; border-radius: var(--corner-mark); }
.held { color: var(--text); text-decoration: none; }
.held--1 { background: var(--heat-1); }
.held--2 { background: var(--heat-2); }
.held--3 { background: var(--heat-4); color: var(--on-bone); }
.held:hover { border-color: var(--control); }
.one td > .now { outline: 1px solid var(--bone); outline-offset: 1px; }
.one td > .now:not(.held) { color: var(--text); }
@media (max-width: 959px) {
    .months { grid-auto-flow: column; grid-auto-columns: min(100%, 20rem); overflow-x: auto; scroll-snap-type: x proximity; }
    .one { scroll-snap-align: start; }
    .one td > * { min-height: 44px; }
}
</style>
