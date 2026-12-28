<script setup>
/*
 * The months that hold something, each day of them in its place and darker the more falls on it. It is the way about the
 * list under it: a press on a day goes to that day. On a phone the months stand side by side and are drawn along by a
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
.months { --heat-1: color-mix(in srgb, var(--sky-hue) 30%, var(--fill-b, var(--tile))); --heat-2: color-mix(in srgb, var(--sky-hue) 58%, var(--fill-b, var(--tile))); --heat-4: var(--sky-lit); display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); align-items: start; gap: var(--space-4) var(--space-5); }
.one { inline-size: 100%; border-collapse: separate; border-spacing: 3px; table-layout: fixed; font-size: var(--type-0); }
.one caption { padding: 0 var(--space-1) var(--space-1); color: var(--text); font-size: var(--type-1); font-weight: var(--weight-name); text-align: start; }
.one th { padding: 0; font-weight: 400; color: var(--text-3); }
.one td { padding: 0; text-align: center; color: var(--text-3); }
.one td > * { display: grid; place-items: center; min-block-size: 28px; border-radius: var(--corner-inner); }
.one td > span { background: var(--rest); }
.held { color: var(--text); font-weight: var(--weight-name); text-decoration: none; transition: scale var(--time-quick) var(--spring); }
.held--1 { background: var(--heat-1); }
.held--2 { background: var(--heat-2); }
.held--3 { background: var(--heat-4); color: var(--sky-on); }
.held:hover { scale: 1.14; }
.held:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
.one td > .now { background: var(--now); color: var(--on-now); }
@container (max-width: 800px) { .months { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 959px) {
    .months { grid-auto-flow: column; grid-template-columns: none; grid-auto-columns: min(88%, 20rem); overflow-x: auto; scroll-snap-type: x proximity; }
    .one { scroll-snap-align: start; }
    .one td > * { min-block-size: var(--frame-touch); }
}
</style>
