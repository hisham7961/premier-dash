<script setup>
/*
 * One record with a day on it: what it is and whose, and how far the day can be relied on. Why a day is not certain is said once under the list it stands in.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { comma, said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({
    /** An entry of `GET /legal/calendar`. */
    entry: { type: Object, required: true },
    /** More than one legal entity is on the page, so each entry says whose it is. */
    whose: { type: Boolean, default: false },
    /** How far its day can be relied on, where most of the list does not say the same. */
    says: { type: Boolean, default: true },
});

const { t, locale } = useI18n();
const opens = useOpenable();

/** An adviser is told of days in records whose own page is not among theirs. */
const page = computed(() => opens(props.entry.link));

const title = computed(() => (props.entry.is_title_withheld ? t('legal.calendar.withheld') : said(props.entry.title, locale.value) ?? said(props.entry.kind, locale.value)));

const isDated = computed(() => props.entry.on !== null);
const isUncertain = computed(() => props.entry.standing?.code === 'uncertain');
/** What the day is to it, "Due", then "Duty, Kuwait", and before the place the entity where there are several. */
const about = computed(() => [
    said(props.entry.moment, locale.value),
    said(props.entry.kind, locale.value),
    props.whose && inLocale(props.entry.entity, 'name', locale.value),
    inLocale(props.entry.jurisdiction, 'name', locale.value),
    props.entry.holder && t('legal.calendar.heldBy', { name: asWritten(props.entry.holder.name) }),
    props.says && isDated.value && !isUncertain.value && said(props.entry.standing, locale.value),
].filter(Boolean).map(asWritten).join(comma(locale.value)));

/** What became of it. How long there is stands with the day, once for all that falls on it. */
const over = computed(() => (props.entry.is_settled ? t('legal.calendar.settled') : props.entry.is_handed_in ? t('legal.calendar.handedIn') : null));

/** What the day is there, or the day off that its own rule moved it from. */
const fallsOn = computed(() => (props.entry.moved_from
    ? isolateFigures(t('legal.calendar.movedFrom', { date: formatDate(props.entry.moved_from, locale.value) }))
    : { weekend: t('legal.calendar.onWeekend'), holiday: t('legal.calendar.onHoliday') }[props.entry.day?.code] ?? null));
</script>

<template>
  <div class="dated">
    <p class="dated__title" :class="{ 'dated__title--withheld': entry.is_title_withheld }"><OpenableName :to="page">{{ title }}</OpenableName></p>
    <p>{{ about }}</p>
    <p v-if="entry.withheld_because">{{ said(entry.withheld_because, locale) }}</p>
    <p v-if="entry.on === null && entry.because">{{ isolateFigures(said(entry.because, locale)) }}</p>
    <p v-if="over" class="dated__over">{{ over }}</p>
    <p v-if="isDated && (isUncertain || !says)" :class="says ? 'dated__look' : 'sr-only'">{{ said(entry.standing, locale) }}</p>
    <p v-if="fallsOn" class="dated__day">
      <span>{{ fallsOn }}</span>
      <span v-if="entry.day_off?.needs_a_look" class="dated__look">{{ t('legal.calendar.needsALook') }}</span>
    </p>
  </div>
</template>

<style scoped>
.dated { min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); overflow-wrap: anywhere; }
.dated p { margin: 0; }
.dated .dated__title { font-size: var(--type-2); color: var(--text); }
.dated .dated__title--withheld { color: var(--text-3); }
.dated__day { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); }
.dated__look { color: var(--watch); }
.dated .dated__over { color: var(--text-2); }
</style>
