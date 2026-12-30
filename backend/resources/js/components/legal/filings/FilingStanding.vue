<script setup>
/*
 * How one filing stands, over the steps it has taken with who took each and when; and on the signal the next thing this reader may do
 * about it. Where nothing is left for them, the day or the authority's own number stands in its place.
 */
import { computed } from 'vue';
import DaysAway from '../DaysAway.vue';
import FilingStairs from './FilingStairs.vue';
import LeadArea from '../../layout/LeadArea.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import OpenableLink from '../OpenableLink.vue';
import { isolateFigures } from '../../figureText.js';
import { useFilingActs } from '../../../composables/useFilingActs.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { APPROVAL, nextOf, REVIEW, signed, stageOf, standingOf, stepsOf } from '../../../lib/filings.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    dialog: { type: Object, required: true },
});
/** `paper` opens the form that may take the authority's own paper: `handIn` or `outcome`. */
const emit = defineEmits(['make', 'paper']);

const { t, tn, locale } = useI18n();
const acts = useFilingActs(() => props.one);

const readiness = computed(() => props.one.readiness);
const waiting = computed(() => props.one.waiting);
const standing = computed(() => standingOf(props.one));
const last = computed(() => props.one.submissions[0] ?? null);
const filed = computed(() => readiness.value.state === 'handed_in');

const day = (value) => formatDate(value, locale.value);
const signature = (operation) => {
    const row = signed(props.one, operation) ?? props.one.requests.find((asked) => asked.operation === operation && asked.status === 'approved');

    return { name: asWritten(row?.decided_by), date: day(row?.decided_at) };
};

/** Who took each step, and on which day. A signature that no longer covers the document took none. */
const steps = computed(() => {
    const by = ({ name, date }) => [date, name].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');
    const on = {
        prepare: { name: asWritten(props.one.opened_by), date: day(props.one.opened_at) },
        review: signed(props.one, REVIEW) && signature(REVIEW),
        approve: (signed(props.one, APPROVAL) || filed.value) && signature(APPROVAL),
        hand_in: last.value && { name: asWritten(last.value.submitted_by), date: day(last.value.submitted_on) },
        answer: last.value?.outcome && { date: day(last.value.outcome_on) },
    };

    return stepsOf(standing.value).map((step) => ({ ...step, said: ['done', 'bad'].includes(step.at) && on[step.key] ? by(on[step.key]) : null }));
});

/** The register's own word for what is with the authority, so that the list and the page agree. */
const word = computed(() => (filed.value || standing.value === 'approved' ? inLocale(props.one, 'status_label', locale.value) : t(`legal.filing.standing.${standing.value}`)));

const why = computed(() => ({
    notReady: () => tn('legal.filing.why.open', readiness.value.holding.length),
    ready: () => t(readiness.value.holding.includes('closes') ? 'legal.filing.why.readyBooksOpen' : 'legal.filing.why.ready'),
    askedReview: () => t('legal.filing.why.askedReview', { name: asWritten(waiting.value.requested_by), date: day(waiting.value.requested_at) }),
    askedApproval: () => t('legal.filing.why.askedApproval', { name: asWritten(waiting.value.requested_by), date: day(waiting.value.requested_at) }),
    reviewedHeld: () => t('legal.filing.why.reviewedHeld', signature(REVIEW)),
    reviewed: () => t('legal.filing.why.reviewed', signature(REVIEW)),
    approved: () => t('legal.filing.why.approved', signature(APPROVAL)),
    invalidated: () => t('legal.filing.why.invalidated', signature(APPROVAL)),
    submitted: () => t('legal.filing.why.submitted', { name: asWritten(last.value?.submitted_by), date: day(last.value?.submitted_on) }),
    accepted: () => t('legal.filing.why.accepted', { date: day(last.value?.outcome_on) }),
    rejected: () => t('legal.filing.why.rejected', { date: day(last.value?.outcome_on), reason: asWritten(last.value?.outcome_reason) }),
}[standing.value]()));

/** Sent back since the last time it was asked about, and not asked about again. */
const sentBack = computed(() => {
    const [latest] = props.one.requests;

    return !filed.value && !waiting.value && latest?.status === 'rejected' ? latest : null;
});

const notes = computed(() => [
    waiting.value?.you_prepared_it && t('legal.approval.youPreparedIt'),
    sentBack.value && t('legal.filing.why.sentBack', { name: asWritten(sentBack.value.decided_by), date: day(sentBack.value.decided_at), reason: asWritten(sentBack.value.note) }),
    filed.value && readiness.value.figures_moved && t('legal.filing.why.movedSince'),
    filed.value && readiness.value.holding.includes('closes') && t('legal.filing.why.booksOpenAgain'),
    props.one.supersedes_id && t('legal.filing.why.amends', { reason: asWritten(props.one.amendment_reason) }),
].filter(Boolean));

/** The date was for the original. An amendment has none of its own. */
const due = computed(() => (props.one.version === 1 ? props.one.due_on : null));

/** What stands large beside it: the day it is due until it is handed in, and the number the authority gave it from then on. */
const beside = computed(() => {
    if (!filed.value && due.value) return { key: 'due', label: t('legal.filing.dueOn'), value: day(due.value) };
    if (last.value?.reference) return { key: 'reference', label: t('legal.filing.reference'), value: last.value.reference };

    return { key: 'authority', label: t('legal.filing.authority'), value: inLocale(props.one, 'authority', locale.value), note: inLocale(props.one, 'jurisdiction_name', locale.value) };
});

const facts = computed(() => [
    filed.value && due.value && { key: 'due', label: t('legal.filing.due'), value: day(due.value) },
    { key: 'authority', label: t('legal.filing.authority'), value: inLocale(props.one, 'authority', locale.value), note: inLocale(props.one, 'jurisdiction_name', locale.value) },
    { key: 'form', label: t('legal.filing.form'), value: inLocale(props.one, 'form', locale.value) ?? props.one.form_code ?? t('legal.filing.noForm') },
    { key: 'reference', label: t('legal.filing.reference'), value: last.value?.reference },
    { key: 'books', label: t('legal.filing.books'), value: inLocale(props.one, 'company', locale.value) },
    // Nobody is named where the legal officer opened it. Its mark stands beside this.
    { key: 'opened', label: t('legal.filing.opened'), value: props.one.opened_by ? t('legal.filing.openedBy', { date: day(props.one.opened_at), name: asWritten(props.one.opened_by) }) : day(props.one.opened_at), sentence: true },
].filter((fact) => fact && fact.value && fact.key !== beside.value.key));

/** Its system answered something this platform could not take for a decision, and nobody has recorded what it says. */
const toRead = computed(() => filed.value && Boolean(last.value?.asking?.heard));

const next = computed(() => nextOf(props.one));
</script>

<template>
  <LeadArea form="step" :label="t('legal.filing.stage')" :statement="word" :finding="isolateFigures(why)">
    <div class="also">
      <p v-for="note in notes" :key="note">{{ isolateFigures(note) }}</p>
      <p v-if="toRead">{{ t('legal.filing.why.toRead') }} <router-link :to="{ query: { ...$route.query, view: 'authority' } }">{{ t('legal.filing.why.readIt') }}</router-link></p>
      <p v-if="one.amended_by_id">{{ t('legal.filing.why.amended') }} <OpenableLink :to="{ name: 'legal.filing', params: { filing: one.amended_by_id } }">{{ t('legal.filing.why.openLater') }}</OpenableLink></p>
    </div>
    <FilingStairs :steps="steps" />
    <template #beside="{ grips }">
      <Tile :rank="next ? 'signal' : null" :hue="next ? null : 'graphite'" :title="beside.label" :grips="grips">
        <p class="large"><bdi>{{ beside.value }}</bdi></p>
        <p v-if="beside.note" class="says">{{ beside.note }}</p>
        <p v-if="beside.key === 'due'" class="says"><DaysAway :on="due" /></p>
        <div v-if="next" class="next">
          <template v-if="next === 'decide'">
            <UiButton variant="primary" size="sm" @click="dialog.ask(acts.sign(stageOf(waiting.operation)))">{{ acts.word(stageOf(waiting.operation), 'do') }}</UiButton>
            <UiButton size="sm" @click="dialog.ask(acts.sendBack(stageOf(waiting.operation)))">{{ t('legal.filing.signing.sendBack') }}</UiButton>
          </template>
          <UiButton v-else-if="next === 'review' || next === 'approval'" variant="primary" size="sm" @click="dialog.ask(acts.ask(next))">{{ acts.word(next, 'ask') }}</UiButton>
          <UiButton v-else-if="next === 'fill'" variant="primary" size="sm" @click="dialog.ask(acts.fill)">{{ t('legal.filing.lines.fill') }}</UiButton>
          <UiButton v-else-if="next === 'make'" variant="primary" size="sm" @click="emit('make')">{{ t('legal.filing.documents.make') }}</UiButton>
          <UiButton v-else variant="primary" size="sm" @click="emit('paper', next)">{{ t(next === 'outcome' ? 'legal.filing.authorityPart.outcome.record' : 'legal.filing.authorityPart.handIn') }}</UiButton>
        </div>
      </Tile>
    </template>
    <template #others>
      <Tile :title="t('legal.filing.one')" hue="sky">
        <dl class="facts"><div v-for="fact in facts" :key="fact.key"><dt>{{ fact.label }}</dt> <dd><bdi>{{ fact.value }}</bdi><span v-if="fact.note">{{ ' ' }}<bdi>{{ fact.note }}</bdi></span></dd></div></dl>
      </Tile>
    </template>
  </LeadArea>
</template>

<style scoped>
.also { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.also:empty { display: none; }
.also p { margin: 0; max-width: 44rem; }
.also a { font-weight: var(--weight-name); color: inherit; }
.large { margin: 0; font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.says { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.next { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-3); }
.facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: var(--space-3) var(--space-5); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.facts dt { font-weight: var(--weight-text); }
.facts dd { margin: 0; font-weight: var(--weight-name); overflow-wrap: anywhere; }
.facts dd span { font-weight: var(--weight-text); }
</style>
