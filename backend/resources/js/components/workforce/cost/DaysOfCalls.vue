<script setup>
/*
 * The calls of one month under the days they were made on, the latest day first: the day is said once beside its calls, large as on a calendar, and a
 * row says only the hour, all of it on one line where there is room. The month itself is the one the page is of. A day is lit while one of its calls is pointed at in the drawing.
 */
import { computed } from 'vue';
import LineRows from '../shared/LineRows.vue';
import { daysIn } from '../../../lib/intl.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { todayIn } from '../../../lib/workforce/ops.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Lines of `GET costs/entries` that are in view, in the order the server gave them. */
    rows: { type: Array, required: true },
    /** `period` of the same answer: its zone says on which day a call was made. */
    period: { type: Object, required: true },
    /** The calls that are pointed at, by their numbers. */
    near: { type: Array, default: () => [] },
});
const { locale } = useI18n();

const days = computed(() => props.rows.reduce((all, row) => {
    const day = todayIn(props.period.zone, new Date(row.at));
    if (all.at(-1)?.day !== day) all.push({ day, rows: [] });
    all.at(-1).rows.push(row);

    return all;
}, []));
const weekday = (day) => daysIn(locale.value, { weekday: 'long', timeZone: 'UTC' }).format(new Date(`${day}T00:00:00Z`));
</script>

<template>
  <ol class="days">
    <li v-for="{ day, rows: calls } in days" :key="day" class="days__one" :class="{ 'is-lit': calls.some(({ id }) => near.includes(id)) }">
      <time :datetime="day" :aria-label="formatDate(day, locale)"><b>{{ formatNumber(Number(day.slice(8)), { locale }) }}</b> <span>{{ weekday(day) }}</span></time>
      <LineRows :label="formatDate(day, locale)"><slot v-for="row in calls" :key="row.id" :row="row" /></LineRows>
    </li>
  </ol>
</template>

<style scoped>
.days { container-type: inline-size; display: grid; gap: var(--space-2); margin: 0; padding: var(--space-3) var(--table-inset); list-style: none; }
.days__one { --day: var(--text-2); display: grid; gap: var(--space-1) var(--space-6); min-inline-size: 0; }
.days__one > :deep(*) { --table-inset: 0; }
.days__one time { display: flex; align-items: baseline; gap: var(--space-2); padding-block-start: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.days__one b { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-figure); font-variant-numeric: tabular-nums; color: var(--day); }
.is-lit { --day: var(--text); }
@container (min-width: 60rem) {
    .days__one { grid-template-columns: 88px minmax(0, 1fr); }
    .days__one time { flex-direction: column; gap: 0; }
}
</style>
