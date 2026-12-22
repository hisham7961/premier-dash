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
import { STANDING_TONES, standingName, undoneBy } from '../../../lib/closing.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    dialog: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();

const readiness = computed(() => props.one.readiness);
const waiting = computed(() => props.one.waiting);
const day = (value) => formatDate(value, locale.value);
const signedBy = (row) => ({ name: asWritten(row.decided_by), date: day(row.decided_at) });

/** Why it stands there, and what comes next, in one sentence. */
const why = computed(() => {
    const { state, holding_the_close: holds, approval } = readiness.value;

    if (waiting.value) {
        return t(waiting.value.stage === 'review' ? 'legal.closing.why.askedReview' : 'legal.closing.why.askedApproval', {
            name: asWritten(waiting.value.requested_by), date: day(waiting.value.requested_at),
        });
    }

    return {
        blocked: () => tn('legal.closing.why.holding', holds.length),
        ready_for_review: () => t('legal.closing.why.ready'),
        review_recorded: () => t('legal.closing.why.reviewed', signedBy(approval.standing)),
        approval_recorded: () => t('legal.closing.why.approved', signedBy(approval.standing)),
        approval_invalidated: () => t('legal.closing.why.invalidated', signedBy(undoneBy(readiness.value) ?? {})),
        review_invalidated: () => t('legal.closing.why.reviewInvalidated', signedBy(undoneBy(readiness.value))),
    }[standingName(readiness.value)]?.() ?? null;
});

/** Sent back since the last time it was asked about, and not asked about again. */
const sentBack = computed(() => {
    const [last] = readiness.value.approval.chain;

    return !waiting.value && last?.status === 'rejected' ? last : null;
});

const notes = computed(() => [
    waiting.value?.overtaken && t('legal.closing.why.overtaken'),
    waiting.value && readiness.value.state === 'blocked' && tn('legal.closing.why.holding', readiness.value.holding_the_close.length),
    sentBack.value && t('legal.closing.why.sentBack', { ...signedBy(sentBack.value), reason: asWritten(sentBack.value.note) }),
    props.one.status !== 'approved' && props.one.reopened_at && t('legal.closing.why.reopened', { date: day(props.one.reopened_at), reason: asWritten(props.one.reopen_reason) }),
].filter(Boolean));

const facts = computed(() => {
    const { next_filing: filing, opened_at: at, opened_by: by } = props.one;

    return [
        filing && { key: 'filing', label: t('legal.closing.filing'), value: day(filing.due_on), note: inLocale(filing, 'title', locale.value) },
        { key: 'reviewer', label: t('legal.closing.signing.reviewer'), value: readiness.value.approval.reviewer?.name ?? t('legal.closing.signing.nobody') },
        { key: 'opened', label: t('legal.closing.opened'), value: by ? t('legal.closing.openedBy', { date: day(at), name: asWritten(by) }) : day(at), sentence: true },
    ].filter(Boolean);
});

/* ── What may be done next ─────────────────────────────────────────────────────────────── */

const mayDecide = computed(() => waiting.value?.may_decide);
const mayAsk = computed(() => ['review', 'approval'].find((stage) => props.one.may[`request_${stage}`]) ?? null);
/** A period is asked about once nothing holds it. Until then the page says what does. */
const readyToAsk = computed(() => mayAsk.value !== null && readiness.value.holding_the_close.length === 0);

const word = (stage, act) => t(`legal.closing.signing.${act}${stage === 'review' ? 'Review' : 'Approval'}`);

const ask = (stage) => ({
    title: word(stage, 'ask'), action: word(stage, 'ask'), said: t('legal.closing.signing.askedSaid'),
    body: t(`legal.closing.signing.${stage}Asked`),
    send: () => api.ask(props.one.id, stage),
});

const sign = (stage) => ({
    title: word(stage, 'do'),
    action: word(stage, 'do'),
    body: t(`legal.closing.signing.${stage}Body`),
    fields: [
        { key: 'qualification', type: 'text', label: t('legal.closing.signing.standing'), hint: t('legal.closing.signing.standingHint'), required: true, wide: true },
        { key: 'note', type: 'long', label: t('legal.closing.signing.note') },
    ],
    send: (body) => api.decide(props.one.id, stage, { decision: 'approve', seen_digest: waiting.value.digest, ...body }),
});

const sendBack = (stage) => ({
    title: t('legal.closing.signing.sendBack'),
    action: t('legal.closing.signing.sendBack'),
    body: t('legal.closing.signing.sendBackBody'),
    fields: [{ key: 'note', type: 'long', label: t('legal.closing.signing.whyBack'), required: true }],
    send: (body) => api.decide(props.one.id, stage, { decision: 'refuse', seen_digest: waiting.value.digest, ...body }),
});

const reopen = () => ({
    title: t('legal.closing.signing.reopen'),
    action: t('legal.closing.signing.reopen'),
    body: t('legal.closing.signing.reopenBody'),
    danger: true,
    fields: [{ key: 'reason', type: 'long', label: t('legal.closing.signing.whyReopen'), required: true }],
    send: ({ reason }) => api.reopen(props.one.id, reason),
});
</script>

<template>
  <StandingLead :label="t('legal.closing.state.label')" :standing="t(`legal.closing.state.${standingName(readiness)}`)" :tone="STANDING_TONES[readiness.state]" :why="why">
    <template #answer>
      <p v-for="note in notes" :key="note" class="also">{{ isolateFigures(note) }}</p>
      <div v-if="mayDecide || readyToAsk || one.may.reopen" class="next">
        <template v-if="mayDecide">
          <UiButton v-if="!waiting.overtaken" variant="primary" @click="dialog.ask(sign(waiting.stage))">{{ word(waiting.stage, 'do') }}</UiButton>
          <UiButton variant="secondary" @click="dialog.ask(sendBack(waiting.stage))">{{ t('legal.closing.signing.sendBack') }}</UiButton>
        </template>
        <UiButton v-else-if="readyToAsk" variant="primary" @click="dialog.ask(ask(mayAsk))">{{ word(mayAsk, 'ask') }}</UiButton>
        <UiButton v-else-if="one.may.reopen" variant="secondary" @click="dialog.ask(reopen())">{{ t('legal.closing.signing.reopen') }}</UiButton>
      </div>
    </template>
    <FactList :facts="facts" />
  </StandingLead>
</template>

<style scoped>
.also { margin: 6px 0 0; max-width: 44rem; font-size: 13.5px; line-height: 1.75; color: var(--text-muted); }
.next { display: flex; flex-wrap: wrap; gap: 8px; margin-block-start: 16px; }
</style>
