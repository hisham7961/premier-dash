<script setup>
/*
 * How one closing stands, and the one thing this reader may do about it next.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import StandingLead from '../StandingLead.vue';
import UiButton from '../../UiButton.vue';
import { closing as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { coversTheFigures, someOf, STANDING_TONES, standingName, takenBackLast, undoneBy } from '../../../lib/closing.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { useClosingActs } from '../../../composables/useClosingActs.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    dialog: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const { nameOf, downName, sign, turnDown } = useClosingActs(computed(() => props.one));

const readiness = computed(() => props.one.readiness);
const waiting = computed(() => props.one.waiting);
const day = (value) => formatDate(value, locale.value);
const signedBy = (row) => ({ name: asWritten(row.decided_by), date: day(row.decided_at) });

/** What is asked now, or which name of two is there already. */
function askedNow({ stage, requested_by: by, requested_at: at, because, first_signed: first }) {
    const signed = { name: asWritten(first?.by), date: day(first?.at) };

    return {
        review: () => t('legal.closing.why.askedReview', { name: asWritten(by), date: day(at) }),
        approval: () => t('legal.closing.why.askedApproval', { name: asWritten(by), date: day(at) }),
        second_approval: () => t('legal.closing.why.askedSecond', signed),
        reopening: () => t('legal.closing.why.askedReopening', { name: asWritten(by), date: day(at), reason: asWritten(because) }),
        second_reopening: () => t('legal.closing.why.askedSecondReopening', signed),
    }[stage]();
}

/** Who approved it: one name, or the two a year takes. */
const approvedBy = (row) => (row.second
    ? t('legal.closing.why.approvedByTwo', { name: asWritten(row.decided_by), other: asWritten(row.second.decided_by), date: day(row.second.decided_at) })
    : t('legal.closing.why.approved', signedBy(row)));

/** Why it stands there, and what comes next, in one sentence. */
const why = computed(() => {
    const { state, holding_the_close: holds, approval } = readiness.value;

    if (waiting.value) return askedNow(waiting.value);

    return {
        blocked: () => tn('legal.closing.why.holding', holds.length),
        ready_for_review: () => t('legal.closing.why.ready'),
        review_recorded: () => t('legal.closing.why.reviewed', signedBy(approval.standing)),
        approval_recorded: () => approvedBy(approval.standing),
        approval_invalidated: () => t('legal.closing.why.invalidated', signedBy(undoneBy(readiness.value) ?? {})),
        review_invalidated: () => t('legal.closing.why.reviewInvalidated', signedBy(undoneBy(readiness.value))),
    }[standingName(readiness.value)]?.() ?? null;
});

/** Sent back since the last time it was asked about, and not asked about again. */
const sentBack = computed(() => {
    const [last] = readiness.value.approval.chain;

    return !waiting.value && last?.status === 'rejected' && coversTheFigures(last) ? last : null;
});

const takenBack = computed(() => (waiting.value ? null : takenBackLast(readiness.value)));
/** Why the last approval stopped standing, where that was neither a change in the books nor a reopening. */
const ended = computed(() => {
    const [last] = props.one.versions;

    return readiness.value.state === 'approval_invalidated' && last?.ended?.because === 'exception_ended' ? last.ended : null;
});

/** Requests to close it without something. They wait beside the period and not in place of its review. */
const asksToGoWithout = computed(() => readiness.value.exceptions.filter(({ state }) => state === 'asked').length);

const notes = computed(() => [
    waiting.value?.overtaken && t('legal.closing.why.overtaken'),
    // Why this one is not theirs. Whose it is stands beside it.
    waiting.value && !waiting.value.may_decide && waiting.value.why_not?.[locale.value],
    takenBack.value && t('legal.closing.why.takenBack', {
        name: asWritten(takenBack.value.taken_back.by), signer: asWritten(takenBack.value.decided_by), date: day(takenBack.value.taken_back.at), reason: asWritten(takenBack.value.taken_back.why),
    }),
    ended.value?.[locale.value],
    readiness.value.accepted_as_missing.length > 0 && tn('legal.closing.why.accepted', readiness.value.accepted_as_missing.length),
    asksToGoWithout.value > 0 && tn('legal.closing.why.exceptionWaits', asksToGoWithout.value),
    waiting.value && readiness.value.state === 'blocked' && tn('legal.closing.why.holding', readiness.value.holding_the_close.length),
    sentBack.value && t('legal.closing.why.sentBack', { ...signedBy(sentBack.value), reason: asWritten(sentBack.value.note) }),
    props.one.status !== 'approved' && props.one.reopened_at && t('legal.closing.why.reopened', { date: day(props.one.reopened_at), reason: asWritten(props.one.reopen_reason) }),
].filter(Boolean));

const facts = computed(() => {
    const { next_filing: filing, opened_at: at, opened_by: by, next, version } = props.one;

    return [
        next && {
            key: 'turn',
            label: t('legal.closing.turn.label'),
            value: next.who.length > 0 ? someOf(next.who, { t, locale: locale.value }) : t('legal.closing.turn.nobody'),
            note: next.who.length > 0 ? t(`legal.closing.turn.${next.act}`) : t('legal.closing.turn.nobodyNote'),
            sentence: true,
        },
        filing && { key: 'filing', label: t('legal.closing.filing'), value: day(filing.due_on), note: inLocale(filing, 'title', locale.value) },
        version > 1 && { key: 'version', label: t('legal.closing.versions.label'), value: formatNumber(version, { locale: locale.value }) },
        { key: 'reviewer', label: t('legal.closing.signing.reviewer'), value: readiness.value.approval.reviewer?.name ?? t('legal.closing.signing.nobody') },
        { key: 'opened', label: t('legal.closing.opened'), value: by ? t('legal.closing.openedBy', { date: day(at), name: asWritten(by) }) : day(at), sentence: true },
    ].filter(Boolean);
});

/* ── What may be done next ─────────────────────────────────────────────────────────────── */

const mayDecide = computed(() => waiting.value?.may_decide);
/** Turning it down signs nothing, so it is open to somebody whose yes would not count. */
const mayAnswer = computed(() => mayDecide.value || waiting.value?.may_send_back);
const mayAsk = computed(() => ['review', 'approval'].find((stage) => props.one.may[`request_${stage}`]) ?? null);
/** A period is asked about once nothing holds it. Until then the page says what does. */
const readyToAsk = computed(() => mayAsk.value !== null && readiness.value.holding_the_close.length === 0);

const word = (stage) => t(`legal.closing.signing.ask${stage === 'review' ? 'Review' : 'Approval'}`);

const ask = (stage) => ({
    title: word(stage), action: word(stage), said: t('legal.closing.signing.askedSaid'),
    body: [t(`legal.closing.signing.${stage}Asked`), stage === 'approval' && props.one.scope === 'year' && t('legal.closing.signing.yearAsked')].filter(Boolean).join(' '),
    send: () => api.ask(props.one.id, stage),
});

const reopen = () => ({
    title: t('legal.closing.signing.reopen'),
    action: t('legal.closing.signing.reopen'),
    body: t('legal.closing.signing.reopenBody'),
    said: t('legal.closing.signing.reopenSaid'),
    danger: true,
    fields: [{ key: 'reason', type: 'long', label: t('legal.closing.signing.whyReopen'), required: true }],
    send: ({ reason }) => api.reopen(props.one.id, reason),
});
</script>

<template>
  <StandingLead :label="t('legal.closing.state.label')" :standing="t(`legal.closing.state.${standingName(readiness)}`)" :tone="STANDING_TONES[readiness.state]" :why="why">
    <template #answer>
      <p v-for="note in notes" :key="note" class="also">{{ isolateFigures(note) }}</p>
      <div v-if="mayAnswer || readyToAsk || one.may.reopen" class="next">
        <UiButton v-if="mayDecide && !waiting.overtaken" variant="primary" @click="dialog.ask(sign(waiting))">{{ nameOf(waiting.stage) }}</UiButton>
        <!-- One that was overtaken can be asked again as it stands: that replaces it. -->
        <UiButton v-else-if="readyToAsk" variant="primary" @click="dialog.ask(ask(mayAsk))">{{ word(mayAsk) }}</UiButton>
        <UiButton v-if="mayAnswer" variant="secondary" @click="dialog.ask(turnDown(waiting))">{{ downName(waiting.stage) }}</UiButton>
        <UiButton v-if="one.may.reopen" variant="secondary" @click="dialog.ask(reopen())">{{ t('legal.closing.signing.reopen') }}</UiButton>
      </div>
    </template>
    <FactList :facts="facts" />
  </StandingLead>
</template>

<style scoped>
.also { margin: var(--space-2) 0 0; max-width: 44rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); }
.next { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-4); }
</style>
