<script setup>
/*
 * How one closing stands, and the one thing this reader may do about it next.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import Gripping from '../../layout/Gripping.vue';
import TheWay from './TheWay.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { closing as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { coversTheFigures, heldByTheBooks, someOf, standingName, takenBackLast, undoneBy } from '../../../lib/closing.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { useClosingActs } from '../../../composables/useClosingActs.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    dialog: { type: Object, required: true },
});

/** How many open steps the lead names. The checklist has them all. */
const MOST = 4;
const { t, tn, locale } = useI18n();
const { nameOf, downName, its, sign, turnDown } = useClosingActs(computed(() => props.one));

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
    // Where nobody here has to answer first, the block beside the lead says how many.
    waiting.value && !isHeld.value && readiness.value.state === 'blocked' && tn('legal.closing.why.holding', readiness.value.holding_the_close.length),
    sentBack.value && t('legal.closing.why.sentBack', { ...signedBy(sentBack.value), reason: asWritten(sentBack.value.note) }),
    props.one.status !== 'approved' && props.one.reopened_at && t('legal.closing.why.reopened', { date: day(props.one.reopened_at), reason: asWritten(props.one.reopen_reason) }),
].filter(Boolean));

/** Whose turn it is, by name, and what for. */
const turn = computed(() => {
    const { next } = props.one;
    if (!next) return null;

    return next.who.length > 0
        ? { value: someOf(next.who, { t, locale: locale.value }), note: t(`legal.closing.turn.${next.act}`) }
        : { value: t('legal.closing.turn.nobody'), note: t('legal.closing.turn.nobodyNote') };
});

/** What holds it, counted by its kind: a step, somebody who has not answered, and the books. */
const holds = computed(() => {
    const count = (...reasons) => readiness.value.holding_the_close.filter(({ reason }) => reasons.includes(reason)).length;

    return [
        { key: 'steps', n: count('checklist_item_outstanding'), name: t('legal.closing.work.checklist') },
        { key: 'answers', n: count('missing_data_unanswered', 'adviser_request_unanswered'), name: t('legal.closing.missing.title') },
        { key: 'books', n: heldByTheBooks(readiness.value).length, name: t('legal.closing.work.books') },
    ].filter(({ n }) => n > 0);
});

const facts = computed(() => {
    const { next_filing: filing, opened_at: at, opened_by: by, version } = props.one;

    return [
        filing && !filingLeads.value && { key: 'filing', label: t('legal.closing.filing'), value: day(filing.due_on), note: inLocale(filing, 'title', locale.value) },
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

/** What holds it stands on a block of its own beside it, wherever this reader has nothing to answer first. */
const isHeld = computed(() => !mayAnswer.value && !readyToAsk.value && readiness.value.holding_the_close.length > 0);
/** That it is held is said on that block. What was asked, by whom, or what a later change undid is said nowhere else. */
const saysOnlyHeld = computed(() => isHeld.value && !waiting.value && standingName(readiness.value) === 'blocked');
/** Nothing waits and nothing holds it: the next filing has the piece beside the lead, and is not said again among the facts. */
const filingLeads = computed(() => !mayAnswer.value && !readyToAsk.value && !isHeld.value);
/** The steps that are still open, by name, those the books themselves hold first: what stands between today and the review. */
const openSteps = computed(() => (isHeld.value ? readiness.value.checklist.items.filter(({ complete }) => !complete)
    .sort((a, b) => Number(Boolean(b.held_by)) - Number(Boolean(a.held_by))) : []));
/** The act on the signal by its name: signing what waits, asking for it again where it has moved since, or sending it back. */
const act = computed(() => {
    if (mayDecide.value && !waiting.value.overtaken) return nameOf(waiting.value.stage);
    if (readyToAsk.value) return word(mayAsk.value);

    return downName(waiting.value.stage);
});

const word = (stage) => t(`legal.closing.signing.ask${stage === 'review' ? 'Review' : 'Approval'}`);

const ask = (stage) => ({
    title: word(stage), about: its(), action: word(stage), said: t('legal.closing.signing.askedSaid'),
    body: [t(`legal.closing.signing.${stage}Asked`), stage === 'approval' && props.one.scope === 'year' && t('legal.closing.signing.yearAsked')].filter(Boolean).join(' '),
    send: () => api.ask(props.one.id, stage),
});

const reopen = () => ({
    title: t('legal.closing.signing.reopen'),
    about: its(),
    action: t('legal.closing.signing.reopen'),
    body: t('legal.closing.signing.reopenBody'),
    said: t('legal.closing.signing.reopenSaid'),
    danger: true,
    fields: [{ key: 'reason', type: 'long', label: t('legal.closing.signing.whyReopen'), required: true }],
    send: ({ reason }) => api.reopen(props.one.id, reason),
});
</script>

<template>
  <Gripping form="step" :wide="8" :reach="120" :rows="[190, 190]">
    <template #lead="{ grips }">
      <Tile rank="lead" :grips="grips" :title="t('legal.closing.state.label')">
        <p class="stands big">{{ t(`legal.closing.state.${standingName(readiness)}`) }}</p>
        <p v-if="why && !saysOnlyHeld" class="why"><bdi>{{ isolateFigures(why) }}</bdi></p>
        <p v-for="note in notes" :key="note" class="also">{{ isolateFigures(note) }}</p>
        <ul v-if="openSteps.length" class="open">
          <li v-for="step in openSteps.slice(0, MOST)" :key="step.key" :class="{ 'is-held': step.held_by }"><bdi>{{ isolateFigures(inLocale(step, 'label', locale)) }}</bdi></li>
          <li v-if="openSteps.length > MOST" class="open__rest">{{ t('look.others') }} {{ formatNumber(openSteps.length - MOST, { locale }) }}</li>
        </ul>
        <TheWay class="push way" :parts="one.steps ?? []" :steps="readiness.checklist.items" :reviewer="readiness.approval.reviewer?.name ?? null" />
      </Tile>
    </template>
    <template #beside="{ grips }">
      <!-- What this reader may do next, with what follows from it; or else what holds the period; or the day it is needed by. -->
      <Tile v-if="mayAnswer || readyToAsk" rank="signal" :grips="grips" :title="act">
        <p v-if="readyToAsk && (!mayAnswer || waiting.overtaken)" class="follows">{{ t(`legal.closing.signing.${mayAsk}Asked`) }}</p>
        <div class="next push">
          <UiButton v-if="mayDecide && !waiting.overtaken" variant="primary" @click="dialog.ask(sign(waiting))">{{ nameOf(waiting.stage) }}</UiButton>
          <!-- One that was overtaken can be asked again as it stands: that replaces it. -->
          <UiButton v-else-if="readyToAsk" variant="primary" @click="dialog.ask(ask(mayAsk))">{{ word(mayAsk) }}</UiButton>
          <UiButton v-if="mayAnswer" variant="secondary" @click="dialog.ask(turnDown(waiting))">{{ downName(waiting.stage) }}</UiButton>
        </div>
      </Tile>
      <Tile v-else-if="isHeld" hue="coral" :grips="grips" :title="t('legal.closing.why.holds')">
        <p class="follows">{{ isolateFigures(tn('legal.closing.why.holding', readiness.holding_the_close.length)) }}</p>
        <ul class="holds push"><li v-for="kind in holds" :key="kind.key"><b>{{ formatNumber(kind.n, { locale }) }}</b>{{ kind.name }}</li></ul>
      </Tile>
      <Tile v-else-if="one.next_filing" hue="sky" :grips="grips" :title="t('legal.closing.filing')">
        <p class="day big"><bdi>{{ day(one.next_filing.due_on) }}</bdi></p>
        <p class="follows">{{ inLocale(one.next_filing, 'title', locale) }}</p>
      </Tile>
      <Tile v-else :grips="grips" :title="t('legal.closing.filing')"><p class="follows">{{ t('legal.closing.noFiling') }}</p></Tile>
    </template>
    <Tile :title="turn ? t('legal.closing.turn.label') : t('legal.closing.opened')" class="facts-tile">
      <template v-if="turn">
        <p class="turn">{{ turn.value }}</p>
        <p class="follows">{{ turn.note }}</p>
      </template>
      <FactList class="push" :facts="facts" />
      <template v-if="one.may.reopen" #foot>
        <p class="follows">{{ t('legal.closing.signing.reopenBody') }}</p>
        <UiButton variant="secondary" size="sm" @click="dialog.ask(reopen())">{{ t('legal.closing.signing.reopen') }}</UiButton>
      </template>
    </Tile>
  </Gripping>
</template>

<style scoped>
.stands { margin: 0; font-size: clamp(30px, 3.6vw, var(--type-6)); line-height: var(--leading-head); }
.why { margin: var(--space-2) 0 0; font-size: var(--type-3); line-height: var(--leading-body); }
.also { max-inline-size: 72ch; margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
/* The same marks as the cells of the way under them. */
.open { display: grid; gap: var(--space-1); margin: var(--space-2) 0 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); }
.open li { display: grid; grid-template-columns: 10px minmax(0, 1fr); align-items: baseline; gap: var(--space-3); }
.open li::before { content: ''; inline-size: 10px; block-size: 10px; border: 2px solid var(--lime-hue); border-radius: var(--corner-pill); }
.open li.is-held::before { border-color: var(--coral-hue); background: var(--coral-hue); }
.open .open__rest { color: var(--text-2); }
.open .open__rest::before { visibility: hidden; }
.push { margin-block-start: auto; padding-block-start: var(--space-5); }
.push.way { flex: 1 0 auto; margin-block-start: 0; }
.follows { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.next { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.holds { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin-block-end: 0; padding-inline: 0; list-style: none; font-size: var(--type-1); }
.holds b { display: block; font-size: var(--type-6); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.day { margin: 0; font-size: var(--type-5); line-height: var(--leading-tight); }
.turn { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
.facts-tile .follows { color: var(--text-2); }
.facts-tile :deep(.tile__foot) { display: grid; justify-items: start; gap: var(--space-2); }
</style>
