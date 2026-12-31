<script setup>
/*
 * The seven days of a week in the order of time, each by its letter, and those a schedule comes on whole. It is drawn beside the sentence that says the same,
 * where no time of it has come yet. What comes once a month or a quarter has no days of a week, and nothing is drawn of it.
 */
import { computed } from 'vue';
import { daysIn } from '../../../lib/intl.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ every, on_day }` of a schedule, Monday being the first day. */
    schedule: { type: Object, required: true },
    /** The days its office rests. An empty list where it rests on none; left out where this page does not know them. */
    offDays: { type: Array, default: null },
});

const { locale } = useI18n();
const week = computed(() => {
    const { every, on_day: on } = props.schedule;
    if (!['day', 'week'].includes(every) && !(every === 'workday' && props.offDays)) return [];
    const starts = locale.value === 'ar' ? 7 : 1;

    return Array.from({ length: 7 }, (_, at) => ((starts - 1 + at) % 7) + 1).map((day) => ({
        day, letter: daysIn(locale.value, { weekday: 'narrow', timeZone: 'UTC' }).format(new Date(Date.UTC(2024, 0, day))),
        comes: every === 'day' || (every === 'week' ? day === on : !props.offDays.includes(day)),
    }));
});
</script>

<template>
  <ol v-if="week.length > 0" class="days" aria-hidden="true"><li v-for="one in week" :key="one.day" :class="{ 'is-on': one.comes }">{{ one.letter }}</li></ol>
</template>

<style scoped>
/* Time runs from left to right in both languages. */
.days { direction: ltr; display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.days li { display: grid; place-items: center; block-size: var(--day-high, 48px); border: 2px solid var(--day-edge, currentColor); border-radius: var(--corner-small); font-size: var(--type-2); font-weight: var(--weight-name); }
.days .is-on { border-color: transparent; background: var(--day-ground, var(--sky-hue)); color: var(--day-ink, var(--sky-on)); }
</style>
