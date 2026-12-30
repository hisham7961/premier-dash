<script setup>
/*
 * Open work by the day it is due: a disc a piece of work on its day, late ones in coral, those ahead in amber, with today between them.
 * Only days that hold work stand here, and today; how much has no day is said under them. Time runs from left to right in both languages.
 */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `open` of `GET day`: `[{ order, title, due_on, is_overdue }]` */
    open: { type: Array, required: true },
    today: { type: String, required: true },
});
const { t, tn, locale } = useI18n();
const word = (key, words) => t(`workforce.ops.day.${key}`, words);
const dated = computed(() => props.open.filter(({ due_on: on }) => on));
const days = computed(() => [...new Set([props.today, ...dated.value.map(({ due_on: on }) => on)])].sort().map((day) => ({ day, isToday: day === props.today, held: dated.value.filter(({ due_on: on }) => on === day) })));
const part = (day, how) => new Intl.DateTimeFormat(locale.value, { ...how, timeZone: 'UTC' }).format(new Date(`${day}T00:00:00Z`));
const high = computed(() => Math.max(2, ...days.value.map(({ held }) => held.length)));
</script>

<template>
  <figure v-if="dated.length > 0" class="due">
    <figcaption>{{ word('byDue') }}</figcaption>
    <ol class="due__days" :style="{ '--high': high }">
      <li v-for="({ day, isToday, held }, at) in days" :key="day" :class="{ 'is-today': isToday }">
        <span class="due__discs" aria-hidden="true"><i v-for="one in held" :key="one.order" :class="one.is_overdue ? 'hue-coral' : 'hue-amber'" /></span>
        <span class="due__day" aria-hidden="true"><strong class="num">{{ isToday ? word('today') : part(day, { day: 'numeric' }) }}</strong><span>{{ at === 0 || days[at - 1].day.slice(0, 7) !== day.slice(0, 7) ? part(day, { month: 'short' }) : ' ' }}</span></span>
        <span class="sr-only">{{ formatDate(day, locale) }}: {{ held.length }}</span>
      </li>
    </ol>
    <p v-if="open.length > dated.length" class="due__none">{{ isolateFigures(tn('workforce.ops.day.noDay', open.length - dated.length)) }}</p>
  </figure>
</template>

<style scoped>
.due { margin: 0; }
.due figcaption, .due__none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.due__days { display: flex; gap: var(--space-1); margin: var(--space-3) 0 var(--space-2); padding: 0; list-style: none; direction: ltr; }
.due__days li { display: grid; flex: 1 1 0; min-width: 0; justify-items: center; align-content: end; }
.due__discs { display: flex; flex-direction: column-reverse; gap: var(--space-1); min-block-size: calc(var(--high) * 20px); padding-block-end: var(--space-2); }
.due__discs i { inline-size: 16px; block-size: 16px; border-radius: var(--corner-pill); background: linear-gradient(var(--hue-lit), var(--hue)); }
.due__day { display: grid; justify-self: stretch; justify-items: center; padding-block-start: var(--space-2); border-block-start: 2px solid var(--line); font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-3); }
.due__day > span { white-space: pre; }
.due__day strong { font-size: var(--type-2); font-weight: var(--weight-figure); color: var(--text); }
.due__days .is-today { flex: 1.6 1 0; }
.is-today .due__day { border-color: var(--text); }
.is-today .due__day strong { padding-inline: var(--space-2); border-radius: var(--corner-pill); background: var(--text); color: var(--tile); font-size: var(--type-0); line-height: var(--leading-body); }
</style>
