<script setup>
/*
 * The months that hold something, side by side, with their days marked.
 *
 * It is a way about the list beneath it, for a wide screen. A phone has the list alone: a month
 * squeezed into its width would mark days nobody could read or press.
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
const number = (on) => formatNumber(Number(on.slice(8)), { locale: locale.value });
const says = (on) => t('legal.calendar.onThatDay', { date: formatDate(on, locale.value), dates: tn('legal.calendar.dates', held.value[on]) });
</script>

<template>
  <div class="months">
    <table v-for="{ month, name, weeks } in months" :key="month" class="one">
      <caption>{{ name }}</caption>
      <thead>
        <tr><th v-for="day in SUNDAY_FIRST" :key="day" scope="col" :abbr="weekdayName(day, locale)">{{ weekdayName(day, locale, 'narrow') }}</th></tr>
      </thead>
      <tbody>
        <tr v-for="(week, row) in weeks" :key="row">
          <td v-for="(on, cell) in week" :key="cell">
            <router-link v-if="on && held[on]" :to="{ query: $route.query, hash: `#day-${on}` }" replace class="held num" :class="{ now: on === today }" :aria-label="says(on)">{{ number(on) }}</router-link>
            <span v-else-if="on" class="num" :class="{ now: on === today }">{{ number(on) }}</span>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.months {
    display: none;
    grid-template-columns: repeat(auto-fill, minmax(11.5rem, 1fr));
    gap: var(--space-4) var(--space-5);
    margin-block-end: var(--space-3);
    padding: var(--space-4) var(--space-5);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
@media (min-width: 900px) {
    .months { display: grid; }
}
.one { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: var(--type-0); }
.one caption { padding-block-end: var(--space-2); font-weight: 500; text-align: start; color: var(--text); }
.one th { padding: var(--space-1) 0; font-weight: 500; color: var(--text-muted); }
.one td { padding: var(--space-1); text-align: center; color: var(--text-muted); }
.one td > * {
    display: grid;
    place-items: center;
    min-height: 28px;
    border: 1px solid transparent;
    border-radius: var(--radius-sm);
}
.held { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; background: var(--brand-50); }
.held:hover { text-decoration: underline; }
.one td > .now { border-color: var(--text-muted); color: var(--text); }
</style>
