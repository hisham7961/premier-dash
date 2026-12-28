<script setup>
/*
 * Days in order under their months, and what falls on each. A day is named once, however much does.
 *
 * The nearest months are open, up to about a screen of dates. Each later one is a line with its name
 * and how many dates it holds, and opens by itself when an address or a day of the overview names a
 * day in it.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import FirstFew from '../../FirstFew.vue';
import DatedItem from './DatedItem.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatBucket, formatNumber } from '../../../lib/format.js';
import { weekdayOf } from '../../../lib/legalCalendar.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** From `byMonth()`. */
    months: { type: Array, required: true },
    today: { type: String, default: null },
    whose: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
const route = useRoute();

/** So many dates are open at once, and so many of one month before it is cut. */
const IN_VIEW = 10;
const named = computed(() => /^#day-(\d{4}-\d{2}-\d{2})$/.exec(route.hash)?.[1] ?? null);
const held = computed(() => {
    let before = 0;

    return props.months.map((one, index) => {
        const dates = one.days.reduce((sum, { entries }) => sum + entries.length, 0);
        before += dates;

        let sum = 0;
        const most = Math.max(3, one.days.filter(({ entries }) => (sum += entries.length) <= IN_VIEW).length);

        return { ...one, dates, most, open: index === 0 || before <= IN_VIEW || named.value?.slice(0, 7) === one.month };
    });
});

const nameOf = (month) => formatBucket(`${month}-01`, 'month', locale.value, { long: true });
const numberOf = (on) => formatNumber(Number(on.slice(8)), { locale: locale.value });
</script>

<template>
  <div class="agenda">
    <details v-for="{ month, days, dates, most, open } in held" :key="month" class="month" :open="open">
      <summary class="month__head">
        <h3 class="month__name">{{ nameOf(month) }}</h3>
        <span v-if="dates > 0" class="month__holds figures">{{ isolateFigures(tn('legal.calendar.dates', dates)) }}</span>
      </summary>
      <FirstFew v-slot="{ rows: shown }" :rows="days" :most="most" :named="days.findIndex(({ on }) => on === named)" inset><ol class="month__days">
        <li v-for="day in shown" :id="`day-${day.on}`" :key="day.on" class="day" :class="{ 'day--named': $route.hash === `#day-${day.on}` }">
          <p class="day__date">
            <time :datetime="day.on">
              <span class="day__number"><span class="num">{{ numberOf(day.on) }}</span></span>
              <span class="day__name">{{ weekdayOf(day.on, locale) }}</span>
            </time>
            <span v-if="day.on === today" class="day__today">{{ t('legal.when.today') }}</span>
          </p>
          <ul class="day__what">
            <li v-for="holiday in day.holidays" :key="holiday.name" class="day__holiday">
              {{ t('legal.calendar.holidayIn', { name: asWritten(inLocale(holiday, 'name', locale)), place: asWritten(inLocale(holiday.jurisdiction, 'name', locale)) }) }}
            </li>
            <li v-for="entry in day.entries" :key="entry.key"><DatedItem :entry="entry" :whose="whose" /></li>
          </ul>
        </li>
      </ol></FirstFew>
    </details>
  </div>
</template>

<style scoped>
.agenda {
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.month + .month { border-block-start: 1px solid var(--border); }
.month__head { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); padding: var(--space-3) var(--space-4); cursor: pointer; }
.month__head:hover .month__name { color: var(--brand-ink); }
.month__head:focus-visible { outline: 2px solid var(--brand-ink); outline-offset: -2px; border-radius: var(--radius-lg); }
.month[open] > .month__head { padding-block-end: var(--space-1); }
.month__name { margin: 0; font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.month__holds { font-size: var(--type-1); color: var(--text-muted); }
.month__days, .day__what { margin: 0; padding: 0; list-style: none; }
.day {
    display: grid;
    grid-template-columns: 4.25rem minmax(0, 1fr);
    gap: var(--space-3);
    padding: var(--space-3) var(--space-4);
}
.day + .day { border-block-start: 1px solid var(--border); }
.day--named { background: var(--brand-50); }
.day__date { margin: 0; line-height: var(--leading-head); }
.day__date time { display: block; }
.day__number { display: block; font-size: var(--type-4); font-weight: 500; color: var(--text); }
.day__name { display: block; font-size: var(--type-0); color: var(--text-muted); }
.day__today { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: 500; color: var(--brand-ink); }
.day__what { display: grid; gap: var(--space-3); min-width: 0; }
.day__holiday { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (min-width: 720px) {
    .day { grid-template-columns: 6rem minmax(0, 1fr); gap: var(--space-4); padding-inline: var(--space-5); }
    .month__head { padding-inline: var(--space-5); }
}
</style>
