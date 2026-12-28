<script setup>
/*
 * One record with a day on it: what it is and whose, how far off the day is, and how far the day
 * can be relied on. Why a day is not certain is said once under the list it stands in.
 */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { comma, howFar, said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({
    /** An entry of `GET /legal/calendar`. */
    entry: { type: Object, required: true },
    /** More than one legal entity is on the page, so each entry says whose it is. */
    whose: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
const opens = useOpenable();

/** An adviser is told of days in records whose own page is not among theirs. */
const page = computed(() => opens(props.entry.link));

const title = computed(() => (props.entry.is_title_withheld ? t('legal.calendar.withheld') : said(props.entry.title, locale.value) ?? said(props.entry.kind, locale.value)));

/** "Duty, Kuwait", and before the place the entity where there are several. */
const about = computed(() => [
    said(props.entry.kind, locale.value),
    props.whose && inLocale(props.entry.entity, 'name', locale.value),
    inLocale(props.entry.jurisdiction, 'name', locale.value),
].filter(Boolean).map(asWritten).join(comma(locale.value)));

/** What became of it, or how long there is. */
const distance = computed(() => {
    if (props.entry.is_settled) return t('legal.calendar.settled');
    if (props.entry.is_handed_in) return t('legal.calendar.handedIn');

    return props.entry.days_left === null ? null : howFar(props.entry.days_left, { t, tn });
});

/** What the day is there, or the day off that its own rule moved it from. */
const fallsOn = computed(() => (props.entry.moved_from
    ? isolateFigures(t('legal.calendar.movedFrom', { date: formatDate(props.entry.moved_from, locale.value) }))
    : { weekend: t('legal.calendar.onWeekend'), holiday: t('legal.calendar.onHoliday') }[props.entry.day?.code] ?? null));
</script>

<template>
  <div class="dated">
    <div class="dated__what">
      <p class="dated__title" :class="{ 'dated__title--withheld': entry.is_title_withheld }">
        <router-link v-if="page" :to="page">{{ title }}</router-link>
        <template v-else>{{ title }}</template>
      </p>
      <p class="dated__line">{{ about }}</p>
      <p v-if="entry.withheld_because" class="dated__line">{{ said(entry.withheld_because, locale) }}</p>
      <p v-if="entry.on === null && entry.because" class="dated__line">{{ isolateFigures(said(entry.because, locale)) }}</p>
      <p v-if="entry.holder" class="dated__line">{{ t('legal.calendar.heldBy', { name: asWritten(entry.holder.name) }) }}</p>
      <p v-if="fallsOn" class="dated__line dated__day">
        <span>{{ fallsOn }}</span>
        <span v-if="entry.day_off?.needs_a_look" class="dated__look">{{ t('legal.calendar.needsALook') }}</span>
      </p>
    </div>
    <div class="dated__when">
      <p v-if="distance" class="dated__far figures" :class="{ 'dated__far--passed': entry.is_missed }">{{ distance }}</p>
      <p class="dated__line">{{ said(entry.moment, locale) }}</p>
      <p v-if="entry.on !== null" class="dated__line">{{ said(entry.standing, locale) }}</p>
    </div>
  </div>
</template>

<style scoped>
.dated { display: grid; gap: var(--space-2) var(--space-4); min-width: 0; }
.dated__what, .dated__when { min-width: 0; }
.dated__title { margin: 0; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.dated__title a { color: inherit; text-decoration: none; }
.dated__title a:hover { color: var(--brand-ink); text-decoration: underline; }
.dated__title--withheld { font-weight: 500; font-style: normal; color: var(--text-muted); }
.dated__line { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.dated__day { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); }
.dated__look { font-weight: 500; color: var(--warning-text); }
.dated__far { margin: 0; font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.dated__far--passed { color: var(--danger-text); }
@media (min-width: 720px) {
    .dated { grid-template-columns: minmax(0, 1fr) 11rem; }
}
@media (max-width: 719px) {
    .dated__when { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); }
}
</style>
