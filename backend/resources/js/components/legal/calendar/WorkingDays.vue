<script setup>
/*
 * What is on record about the days nobody works, for each place on the calendar, and recording it.
 *
 * Nothing here comes with the platform. A year nobody recorded is not a year without holidays, and
 * the page says which of the two it is.
 */
import { computed, shallowRef } from 'vue';
import ActForm from '../ActForm.vue';
import FirstFew from '../../FirstFew.vue';
import PageSection from '../../PageSection.vue';
import { legalCalendar as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { byPlace, weekdayName } from '../../../lib/legalCalendar.js';
import { refusalsOf } from '../../../lib/refusals.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useUiStore } from '../../../stores/ui.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `meta.working_days` of the calendar. */
    known: { type: Array, required: true },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const auth = useAuthStore();

const places = computed(() => byPlace(props.known));
const may = computed(() => auth.can('legal.manage_jurisdictions'));

const nameOf = (place) => inLocale(place, 'name', locale.value);
const weekendOf = (place) => (place.weekend === null
    ? t('legal.calendar.weekendUnknown')
    : t('legal.calendar.weekendIs', { days: formatList(place.weekend.map((day) => weekdayName(day, locale.value)), locale.value) }));
const yearOf = ({ year, whole, lacking }) => (lacking.length > 0
    ? t('legal.calendar.year.partAbove', { year, places: formatList(lacking.map(nameOf), locale.value) })
    : t(`legal.calendar.year.${whole === null ? 'none' : whole ? 'whole' : 'part'}`, { year }));

const actFor = (held) => (held === null ? t('legal.calendar.record') : t('legal.calendar.change'));
/** The same two words stand beside every line, so a reader who only hears the page is told of what. */
const actOn = (held, what) => t('legal.calendar.actOn', { act: actFor(held), what });

/* ── Recording them ────────────────────────────────────────────────────────────────────── */

const form = shallowRef(null);
const opening = shallowRef(null);

const source = () => ({ key: 'source_reference', type: 'text', label: t('legal.calendar.readWhere'), hint: t('legal.calendar.readWhereHint'), required: true, wide: true });

/** What is on record is fetched first: a list opens with its days in it, or saving it would lose them. */
async function ask(place, year, make) {
    if (opening.value !== null) return;
    opening.value = `${place.id}-${year ?? 'weekend'}`;
    try {
        const held = await api.holidays(place.id, year ?? props.known[0].year);
        form.value = make(held.data);
    } catch (error) {
        useUiStore().toast(refusalsOf(error, t, locale.value)[0], 'danger');
    } finally {
        opening.value = null;
    }
}

const askWeekend = (place) => ask(place, null, (held) => ({
    title: t('legal.calendar.weekendTitle', { place: nameOf(place) }),
    fields: [
        { key: 'days', type: 'several', label: t('legal.calendar.weekendDays'), options: [7, 1, 2, 3, 4, 5, 6].map((value) => ({ value, label: weekdayName(value, locale.value) })) },
        source(),
    ],
    held: { days: held.weekend.days ?? [], source_reference: held.weekend.source_reference },
    // Nothing ticked takes the record back: the weekend is then unknown again, and not "none".
    send: ({ days = [], ...rest }) => api.recordWeekend(place.id, days.length > 0 ? { ...rest, days } : { days: null }),
}));

const askYear = (place, year) => ask(place, year, (held) => ({
    title: t('legal.calendar.holidaysTitle', { place: nameOf(place), year }),
    body: t('legal.calendar.holidaysIntro'),
    size: 'lg',
    fields: [
        {
            key: 'days',
            type: 'rows',
            label: t('legal.calendar.holidays'),
            add: t('legal.calendar.addDay'),
            of: [
                { key: 'on', type: 'date', label: t('legal.calendar.day'), required: true },
                { key: 'name', type: 'both', label: t('legal.calendar.itsName'), required: true },
                { key: 'source_reference', type: 'text', label: t('legal.calendar.readElsewhere') },
            ],
        },
        { key: 'is_complete', type: 'yes_no', label: t('legal.calendar.isWhole'), hint: t('legal.calendar.isWholeHint'), required: true },
        source(),
    ],
    held: {
        // A day read in a notice of its own keeps it when the list is saved again.
        days: held.days.map((day) => ({ ...day, source_reference: day.source_reference === held.source_reference ? null : day.source_reference })),
        is_complete: held.is_complete,
        source_reference: held.source_reference,
    },
    send: ({ days = [], ...rest }) => api.recordHolidays(place.id, year, { days, ...rest }),
}));
</script>

<template>
  <PageSection v-if="places.length > 0" :title="t('legal.calendar.workingDays')" :subtitle="t('legal.calendar.workingDaysIntro')" framed>
    <FirstFew v-slot="{ rows: shown }" :rows="places" :most="3" inset><ul class="places">
      <li v-for="place in shown" :key="place.id" class="place">
        <p class="place__name">{{ nameOf(place) }}</p>
        <ul class="place__facts">
          <li class="fact">
            <span>{{ weekendOf(place) }}</span>
            <button v-if="may" type="button" class="fact__act" :aria-disabled="opening !== null || undefined" :aria-label="actOn(place.weekend, t('legal.calendar.weekendTitle', { place: nameOf(place) }))" @click="askWeekend(place)">{{ actFor(place.weekend) }}</button>
          </li>
          <li v-for="year in place.years" :key="year.year" class="fact">
            <span>{{ isolateFigures(yearOf(year)) }}</span>
            <button v-if="may" type="button" class="fact__act" :aria-disabled="opening !== null || undefined" :aria-label="actOn(year.whole, t('legal.calendar.holidaysTitle', { place: nameOf(place), year: year.year }))" @click="askYear(place, year.year)">{{ actFor(year.whole) }}</button>
          </li>
        </ul>
      </li>
    </ul></FirstFew>

    <ActForm
      :open="form !== null"
      :title="form?.title ?? ''"
      :body="form?.body"
      :size="form?.size"
      :action="t('legal.calendar.save')"
      :fields="form?.fields"
      :held="form?.held"
      :send="(body) => form.send(body)"
      :said="t('legal.calendar.saved')"
      @done="emit('changed')"
      @close="form = null"
    />
  </PageSection>
</template>

<style scoped>
.places, .place__facts { margin: 0; padding: 0; list-style: none; }
.places { padding-block: var(--space-2); }
.place { display: grid; gap: var(--space-1) var(--space-4); padding: var(--space-3) var(--space-5); font-size: var(--type-1); line-height: var(--leading-read); }
.place__name { margin: 0; font-size: var(--type-2); color: var(--text); }
.fact { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-4); color: var(--text-3); }
.fact__act { min-height: 32px; padding: 0; font: inherit; font-size: var(--type-1); color: var(--text-2); text-decoration: underline; text-decoration-color: var(--control); text-underline-offset: 4px; background: none; border: 0; cursor: pointer; }
.fact__act:hover { color: var(--text); }
.fact__act[aria-disabled] { color: var(--text-3); cursor: progress; }
@media (min-width: 720px) {
    .place { grid-template-columns: 11rem minmax(0, 1fr); }
}
@media (max-width: 719px) { .place { padding-inline: var(--space-4); } .fact__act { min-height: 44px; } }
</style>
