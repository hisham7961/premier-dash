<script setup>
/*
 * One thing that waits for the reader: what it is, whose, by when, and how far along they say it is.
 *
 * A decision and a request to step in are answered on their own pages, where what they are about
 * can be read. A piece of work is started, stopped and finished from here. On the list of
 * everybody's work it says who has it, and it is only given to somebody else from there.
 */
import { computed } from 'vue';
import DaysAway from '../DaysAway.vue';
import HandOn from './HandOn.vue';
import OfficerMark from '../officer/OfficerMark.vue';
import OpenableName from '../../OpenableName.vue';
import RefusalNote from '../RefusalNote.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine, periodName, said } from '../../../lib/legalDuty.js';
import { noDeadlineOf, stepsFor, WORK_TONES } from '../../../lib/legalWork.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({
    /** A row of `GET /legal/inbox`, or of everybody's work. */
    item: { type: Object, required: true },
    /** More than one legal entity is on the page, so each row says whose it is. */
    whose: { type: Boolean, default: false },
    /** It is on the list of everybody's work, so the row says who has it. */
    everybodys: { type: Boolean, default: false },
    /** The one an address asked for. */
    named: { type: Boolean, default: false },
    /** How far along it is, where most of the list does not say the same. */
    state: { type: Boolean, default: true },
    busy: { type: Boolean, default: false },
    /** Why the last thing said about it was refused. */
    refusals: { type: Array, default: () => [] },
});
defineEmits(['step', 'changed']);

const { t, locale } = useI18n();
const openable = useOpenable();

/** What a decision is about, on its own page. The title opens the request, where it is decided. */
const record = computed(() => openable(props.item.record));

const title = computed(() => (props.item.is_title_withheld ? t('legal.calendar.withheld') : said(props.item.title, locale.value)));

/** What is asked, then which duty and for when, then whose. */
const about = computed(() => {
    const { what, kind, about: duty, period_key: period, entity } = props.item;
    const name = said(duty, locale.value);

    return inOneLine([
        said(what ?? kind, locale.value),
        name && t('legal.inbox.forDuty', { duty: asWritten(name) }),
        period && periodName(period, { t, locale: locale.value }),
        props.whose && asWritten(inLocale(entity, 'name', locale.value) ?? ''),
    ], locale.value);
});

/** Who gave it, and when. What the legal officer put there says both by its mark, unless somebody handed it on since. */
const cameFrom = computed(() => {
    const { from, since, from_the_officer: mark } = props.item;
    const date = since ? formatDate(since, locale.value) : null;

    if (from) return t('legal.inbox.from', { name: asWritten(from.name), date });

    return date && !mark ? t('legal.inbox.since', { date }) : null;
});

/** The law's day, where the work was given for an earlier one. */
const law = computed(() => {
    const { statutory_due_on: day, on } = props.item;

    return day && day !== on ? t('legal.inbox.lawSays', { date: formatDate(day, locale.value) }) : null;
});

const noDeadline = computed(() => noDeadlineOf(props.item));
const steps = computed(() => (props.everybodys ? [] : stepsFor(props.item)));

/** Who has it, and on work nobody will do because its holder has left, that too. */
const holder = computed(() => {
    const { holder: person } = props.item;
    if (!person) return t('legal.duty.work.unheld');

    return t(person.has_left ? 'legal.everybody.withSomebodyGone' : 'legal.everybody.with', { name: asWritten(person.name) });
});
/** Finished or called off: how far away its day was no longer matters. */
const isOver = computed(() => ['done', 'cancelled'].includes(props.item.state.code));
/** Work that is still to do and that nobody is doing. */
const adrift = computed(() => !isOver.value && (!props.item.holder || props.item.holder.has_left));

const finished = computed(() => {
    const { finished: end } = props.item;
    if (!end) return null;
    const date = formatDate(end.at, locale.value);

    return end.by ? t('legal.workOn.doneBy', { name: asWritten(end.by), date }) : t('legal.workOn.doneOn', { date });
});
</script>

<template>
  <div class="work" :class="{ 'work--named': named }">
    <div class="work__what">
      <p class="work__title" :class="{ 'work__title--withheld': item.is_title_withheld }"><OpenableName :to="item.link"><bdi>{{ title }}</bdi></OpenableName></p>
      <p class="work__line">{{ isolateFigures(about) }}</p>
      <p v-if="everybodys" class="work__holder" :class="{ 'work__holder--none': adrift }">{{ holder }}</p>
      <p v-if="item.detail" class="work__detail"><bdi>{{ item.detail }}</bdi></p>
      <p v-if="item.blocked_reason" class="work__detail">{{ t('legal.inbox.stopped', { reason: asWritten(item.blocked_reason) }) }}</p>
      <OfficerMark :trace="item.from_the_officer" />
      <p v-if="cameFrom" class="work__line">{{ isolateFigures(cameFrom) }}</p>
      <p v-if="finished" class="work__line">{{ isolateFigures(finished) }}</p>
      <p v-if="item.finished?.note" class="work__detail"><bdi>{{ item.finished.note }}</bdi></p>
      <p v-if="noDeadline && !finished" class="work__line">{{ t(`legal.shared.noDeadline.${noDeadline}`) }}</p>
      <p v-if="record" class="work__line">
        <router-link :to="record" :aria-label="t('legal.inbox.stepOn', { step: t('legal.approval.openRecord'), what: title })">{{ t('legal.approval.openRecord') }}</router-link>
      </p>
    </div>
    <div class="work__when">
      <p v-if="item.on" class="figures">{{ formatDate(item.on, locale) }}</p>
      <p v-if="item.on && !isOver" class="work__line"><DaysAway :on="item.on" :left="item.days_left" :soon="7" /></p>
      <p v-if="law" class="work__line">{{ isolateFigures(law) }}</p>
      <template v-if="WORK_TONES[item.state.code]">
        <StatusChip v-if="state" :tone="WORK_TONES[item.state.code]" :label="said(item.state, locale)" />
        <span v-else class="sr-only">{{ said(item.state, locale) }}</span>
      </template>
    </div>
    <HandOn v-if="everybodys" class="work__steps" :work="item.hand_on" :title="title" @done="$emit('changed')" />
    <div v-if="steps.length > 0" class="work__steps">
      <UiButton
        v-for="(step, at) in steps"
        :key="step"
        size="sm"
        :variant="at === 0 ? 'secondary' : 'ghost'"
        :disabled="busy"
        :aria-label="t('legal.inbox.stepOn', { step: t(`legal.inbox.step.${step}`), what: title })"
        @click="$emit('step', step)"
      >{{ t(`legal.inbox.step.${step}`) }}</UiButton>
    </div>
    <RefusalNote class="work__refused" :reasons="refusals" />
  </div>
</template>

<style scoped>
.work { display: grid; gap: var(--space-2) var(--space-4); min-width: 0; padding: var(--space-3) var(--table-inset, var(--space-5)); }
.work--named { background: var(--up); box-shadow: inset 3px 0 0 var(--bone); }
[dir='rtl'] .work--named { box-shadow: inset -3px 0 0 var(--bone); }
.work__what, .work__when { min-width: 0; }
.work p { margin: 0; overflow-wrap: anywhere; }
.work__title { font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); }
.work__title--withheld { color: var(--text-3); }
.work__line { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.work__line a { color: var(--text-2); }
.work__holder { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.work__holder--none { color: var(--watch); }
.work__detail { max-width: 46rem; text-wrap: pretty; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.work__when { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.work__steps { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
@media (max-width: 719px) {
    .work__when { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); }
}
@media (min-width: 720px) {
    /* The day stands at the end edge of every row, and what can be done about it between the two. */
    .work { grid-template-columns: minmax(0, 1fr) minmax(0, auto) 9.5rem; }
    .work__what { grid-area: 1 / 1; }
    .work__when { grid-area: 1 / 3; display: grid; align-content: start; justify-items: end; text-align: end; }
    .work__steps { grid-area: 1 / 2; align-self: start; justify-content: flex-end; }
    .work__refused { grid-column: 1 / -1; }
}
</style>
