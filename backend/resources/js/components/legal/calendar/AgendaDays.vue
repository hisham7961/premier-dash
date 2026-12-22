<script setup>
/* Days in order under their months, and what falls on each. A day is named once, however much does. */
import DatedItem from './DatedItem.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatBucket, formatNumber } from '../../../lib/format.js';
import { weekdayOf } from '../../../lib/legalCalendar.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** From `byMonth()`. */
    months: { type: Array, required: true },
    today: { type: String, default: null },
    whose: { type: Boolean, default: false },
});

const { t, locale } = useI18n();

const nameOf = (month) => formatBucket(`${month}-01`, 'month', locale.value, { long: true });
const numberOf = (on) => formatNumber(Number(on.slice(8)), { locale: locale.value });
</script>

<template>
  <div class="agenda">
    <section v-for="{ month, days } in months" :key="month" class="month">
      <h3 class="month__name">{{ nameOf(month) }}</h3>
      <ol class="month__days">
        <li v-for="day in days" :id="`day-${day.on}`" :key="day.on" class="day" :class="{ 'day--named': $route.hash === `#day-${day.on}` }">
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
      </ol>
    </section>
  </div>
</template>

<style scoped>
.agenda {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
}
.month + .month { border-block-start: 1px solid var(--border); }
.month__name { margin: 0; padding: 12px 16px 4px; font-size: 13.5px; font-weight: 600; line-height: 1.6; color: var(--text-muted); }
.month__days, .day__what { margin: 0; padding: 0; list-style: none; }
.day {
    display: grid;
    grid-template-columns: 4.25rem minmax(0, 1fr);
    gap: 12px;
    padding: 12px 16px;
}
.day + .day { border-block-start: 1px solid var(--border); }
.day--named { background: var(--brand-50); }
.day__date { margin: 0; line-height: 1.4; }
.day__date time { display: block; }
.day__number { display: block; font-size: 20px; font-weight: 700; color: var(--text); }
.day__name { display: block; font-size: 12.5px; color: var(--text-muted); }
.day__today { display: block; margin-block-start: 2px; font-size: 12.5px; font-weight: 600; color: var(--brand-ink); }
.day__what { display: grid; gap: 14px; min-width: 0; }
.day__holiday { font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
@media (min-width: 720px) {
    .day { grid-template-columns: 6rem minmax(0, 1fr); gap: 20px; padding-inline: 20px; }
    .month__name { padding-inline: 20px; }
}
</style>
