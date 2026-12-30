<script setup>
/*
 * The day a letter has to be answered by, or what stands in the way of saying which it is.
 *
 * Days are counted to a day somebody confirmed. One the platform read is shown as the day it read,
 * beside the words it was read from, with the button that settles it.
 */
import { computed, ref } from 'vue';
import DayDialog from '../documents/DayDialog.vue';
import RecordLead from '../RecordLead.vue';
import LifeSpan from '../LifeSpan.vue';
import QuoteText from '../QuoteText.vue';
import RefusalNote from '../RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import OpenableLink from '../OpenableLink.vue';
import { answerBy, counted, daysTo, nameOf } from '../../../lib/legalWords.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { mayChange } from '../../../lib/letterSteps.js';
import { useLetterActs } from './useLetterActs.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

defineOptions({ inheritAttrs: false });
const props = defineProps({ letter: { type: Object, required: true } });
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();
const { busy, refusals, act, forget, mayFile } = useLetterActs(props, emit);

const deadline = computed(() => props.letter.deadline);
const date = (value) => formatDate(value, locale.value);
const days = computed(() => daysTo(deadline.value.days_remaining));
const said = computed(() => answerBy(deadline.value, { t, tn }));
/** The day a letter that is answered or closed had, which is told once somebody confirmed it. */
const past = computed(() => (['answered', 'closed'].includes(deadline.value.position) && props.letter.response_due_reviewed_at ? deadline.value.on : null));

const lead = computed(() => {
    const { position, on } = deadline.value;

    if (past.value) return { label: t('legal.letter.deadline.title'), statement: said.value.text, note: t('legal.letter.deadline.was', { date: date(on) }) };
    if (days.value !== null && days.value !== 0) return { label: t(days.value < 0 ? 'legal.letter.deadline.late' : 'legal.letter.deadline.left'), metric: counted(Math.abs(days.value)) };
    if (position === 'unconfirmed') return { label: t('legal.letter.deadline.title'), statement: isolateFigures(date(on)), note: said.value.text };

    return { label: t('legal.letter.deadline.title'), statement: said.value.text };
});

/** Where a period runs in working days, what counting it passed over, or what nobody has on record yet. */
const working = computed(() => deadline.value.counted?.working ?? null);
const offDays = computed(() => {
    const { weekend_days: weekend, holidays, missing } = working.value;
    if (missing) return null;

    return formatList([
        weekend > 0 && tn('legal.letter.deadline.weekendDays', weekend),
        ...holidays.map((day) => `${inLocale(day, 'name', locale.value)} (${date(day.on)})`),
    ].filter(Boolean), locale.value);
});
const place = computed(() => nameOf(props.letter.jurisdiction, locale.value));
/** Whose list of holidays is known not to be all of them, which can be that of a place above the letter's own. */
const listsNotWhole = computed(() => (working.value?.missing?.what === 'holidays' && working.value.not_whole?.length
    ? formatList(working.value.not_whole.map((one) => nameOf(one, locale.value)), locale.value) : null));
/** Not where the letter names no country: that is put right on the letter itself. */
const mayRecordDaysOff = computed(() => ['weekend', 'holidays'].includes(working.value?.missing?.what) && useAuthStore().can('legal.manage_jurisdictions'));
/** The days off were put right after somebody confirmed the day, or the day was not the one they give. */
const countsOtherwise = computed(() => Boolean(working.value?.ends_on && deadline.value.on && working.value.ends_on !== deadline.value.on)
    && !['answered', 'closed'].includes(deadline.value.position));

/** What the letter itself says about the day, and more than one of them is for a person to choose from. */
const passages = computed(() => props.letter.paper?.deadlines ?? []);
/** Once the day is settled, a passage that is also what the letter asks for is read there, word for word, and here only its place is named. */
const asked = computed(() => (props.letter.response_due_reviewed_at && !props.letter.masked ? props.letter.requested_action ?? '' : '').split('\n').map((line) => line.trim()));
const grounds = computed(() => passages.value.map((passage) => (passage.quote && asked.value.includes(passage.quote.trim()) ? { ...passage, quote: null } : passage)));
const why = computed(() => {
    const { counted: period, on, position, zone } = deadline.value;
    const reviewed = props.letter.response_due_reviewed_at;

    // A day nobody confirmed says nothing once the letter is finished with, nor does how it was reached.
    if (on && days.value === null && position !== 'unconfirmed' && !past.value) return [];

    return [
        passages.value.length > 1 && t('legal.letter.deadline.several'),
        period && t(period.from ? 'legal.letter.deadline.countedFrom' : 'legal.letter.deadline.counted', {
            period: tn(`legal.document.period.${period.day_type}`, period.days),
            from: t(`legal.document.runsFrom.${period.runs_from}`),
            date: date(period.from),
        }),
        period?.day_type === 'unstated' && t('legal.letter.deadline.unsure'),
        working.value && offDays.value && t('legal.letter.deadline.passedOver', { days: offDays.value }),
        working.value?.missing && t(`legal.letter.deadline.missing.${working.value.missing.what}`, { place: listsNotWhole.value ?? place.value, year: working.value.missing.year }),
        countsOtherwise.value && t('legal.letter.deadline.countsOtherwise', { date: date(working.value.ends_on) }),
        on && zone && t('legal.letter.deadline.zone', { zone: nameOf(props.letter.jurisdiction, locale.value) ?? zone }),
        reviewed && t('legal.letter.deadline.confirmed', { when: date(reviewed) }),
    ].filter(Boolean);
});

const mayDecide = computed(() => mayFile.value && !props.letter.masked && !props.letter.answered && mayChange(props.letter));
const review = (answer) => act('extraction-review', { field: 'response_due_at', saw_value: props.letter.response_due_at, ...answer });

const choosing = ref(false);
function choose() {
    forget();
    choosing.value = true;
}
async function chosen(value) {
    if (await review({ value })) choosing.value = false;
}
</script>

<template>
  <RecordLead :label="lead.label" :metric="lead.metric" :statement="lead.statement ?? null" kind="count" v-bind="$attrs">
    <template #answer>
      <p v-if="days !== null" class="line figures">{{ isolateFigures(t('legal.letter.deadline.by', { date: date(deadline.on) })) }}</p>
      <p v-else-if="lead.note" class="line">{{ isolateFigures(lead.note) }}</p>
      <div v-if="mayDecide" class="acts">
        <UiButton v-if="deadline.position === 'unconfirmed'" variant="secondary" :loading="busy && !choosing" @click="review({})">{{ t('legal.letter.deadline.confirm') }}</UiButton>
        <UiButton :variant="deadline.on ? 'ghost' : 'secondary'" @click="choose">{{ t(deadline.on ? 'legal.letter.deadline.change' : 'legal.letter.deadline.set') }}</UiButton>
        <UiButton v-if="!letter.response_due_reviewed_at" variant="ghost" @click="review({ none: true })">{{ t('legal.letter.deadline.none') }}</UiButton>
      </div>
      <RefusalNote v-if="!choosing" :reasons="refusals" />
    </template>

    <template v-if="passages.length > 0 || why.length > 0" #facts>
      <QuoteText v-for="passage in grounds" :key="passage.id" class="passage" :passage="passage" />
      <p v-for="line in why" :key="line" class="line">{{ isolateFigures(line) }}</p>
      <p v-if="mayRecordDaysOff" class="line">
        <OpenableLink :to="{ name: 'legal.calendar', query: { entity: letter.legal_entity_id } }">{{ t('legal.letter.deadline.recordDaysOff') }}</OpenableLink>
      </p>
    </template>
    <template v-if="days !== null" #default><LifeSpan :from="letter.received_on ?? letter.sent_on" :to="deadline.on" :near="14" :first-name="t('legal.folder.arrived')" :last-name="t('legal.folder.answerDue')" /></template>
    <template v-if="$slots.standing" #standing><slot name="standing" /></template>
  </RecordLead>

  <DayDialog
    :open="choosing"
    :title="t(deadline.on ? 'legal.letter.deadline.change' : 'legal.letter.deadline.set')"
    :action="t('app.save')"
    :label="t('legal.letter.deadline.day')"
    :day="deadline.on"
    :busy="busy"
    :refusals="refusals"
    @close="choosing = false"
    @chosen="chosen"
  >
    <QuoteText v-for="passage in passages" :key="passage.id" :passage="passage" />
  </DayDialog>
</template>

<style scoped>
.line { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.passage { margin-block-end: var(--space-2); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-3); }
/* A button without an edge starts where the lines above it start. */
.acts > .btn--ghost:first-child { margin-inline-start: calc(-1 * var(--space-4)); }
</style>
