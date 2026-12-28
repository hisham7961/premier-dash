<script setup>
/*
 * One question to an adviser: the record as they are shown it, and what they say of it.
 *
 * What goes back with the answer is the fingerprint of the version on this page, so an answer to a
 * record that has moved meanwhile is refused and not kept under the wrong version. Accepting the
 * text of a rule or a report is a signature: it has an address of its own, asks for the password,
 * and rests on a professional standing that is on record and on somebody's word whose account it is.
 */
import { computed, ref, watch } from 'vue';
import AlertBanner from '../../components/AlertBanner.vue';
import ChoiceList from '../../components/legal/guardrails/ChoiceList.vue';
import DaysAway from '../../components/legal/DaysAway.vue';
import FactList from '../../components/legal/FactList.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import PageSection from '../../components/PageSection.vue';
import PortalFrame from '../../components/legal/portal/PortalFrame.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import StandingLead from '../../components/legal/StandingLead.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiTextArea from '../../components/UiTextArea.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../lib/format.js';
import { myEngagement as api } from '../../api/endpoints.js';
import { raising } from '../../components/legal/portal/raising.js';
import { recordLine, recordName, recordPath, reviewStanding } from '../../lib/advice.js';
import { useAct } from '../../composables/useAct.js';
import { useDialog } from '../../composables/useDialog.js';
import { useDownload } from '../../composables/useDownload.js';
import { useMyEngagement } from '../../composables/useMyEngagement.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useRecordId } from '../../composables/useLegalScope.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';

/** Where the answer that is a signature is sent, by what is signed. */
const SIGNED = { rule_version: 'rule-signature', report: 'report-approval' };

const { t, locale } = useI18n();
const ui = useUiStore();
const opens = useOpenable();
const mine = useMyEngagement();
const id = useRecordId('review');
const record = mine.asks((entity, signal) => api.review(entity, id.value, signal), () => id.value);
const review = computed(() => record.data.value?.data ?? null);
const meta = computed(() => record.data.value?.meta ?? null);
const missing = computed(() => record.error.value?.status === 404);
const { fetching, download } = useDownload();
const { busy, refusals, error, run, forget } = useAct();
const dialog = useDialog(() => {});

const day = (value) => formatDate(value, locale.value);
const when = (value) => formatDateTime(value, locale.value);
const title = computed(() => (review.value ? recordName(review.value.subject, { t, locale: locale.value }) : t('legal.portal.review.one')));
const standing = computed(() => reviewStanding(review.value, locale.value, t('legal.portal.reviews.yours')));
const page = computed(() => opens(recordPath(review.value.subject, mine.entityId.value)));

/** Once it is answered the answer is what stands here, and the question is one of the facts beside it. */
const isAnswered = computed(() => review.value.verdict !== null);
const notes = computed(() => (isAnswered.value
    ? [
        t('legal.portal.reviews.answered', { date: when(review.value.answered_at) }),
        review.value.signed_as && t('legal.adviser.signedAs', { as: asWritten(review.value.signed_as) }),
        review.value.vouched && t('legal.adviser.vouchedBy', { who: asWritten(review.value.vouched.by), date: day(review.value.vouched.at) }),
        inLocale(review.value.signed_before_vouching, 'text', locale.value),
        inLocale(review.value.given_outside, 'text', locale.value),
        inLocale(meta.value.verdicts, 'text', locale.value),
    ]
    : [inLocale(review.value.taken_back_because, 'text', locale.value)]).filter(Boolean));

const facts = computed(() => [
    { key: 'question', label: t('legal.portal.review.question'), value: isAnswered.value ? review.value.question : null },
    { key: 'what', label: t('legal.portal.review.what'), value: recordLine(review.value.subject, { t, locale: locale.value }), sentence: true },
    { key: 'by', label: t('legal.portal.review.askedBy'), value: t('legal.adviser.byOn', { who: asWritten(review.value.asked_by), at: day(review.value.asked_at) }), sentence: true },
    { key: 'wanted', label: t('legal.adviser.ask.wantedBy'), value: review.value.wanted_by && day(review.value.wanted_by) },
    // The first characters of the digest are enough to tell two versions apart by eye.
    review.value.state !== 'withdrawn' && { key: 'version', label: t(isAnswered.value ? 'legal.portal.review.answeredVersion' : 'legal.portal.review.seen'), value: (review.value.versions.answered ?? review.value.versions.now)?.slice(0, 12), note: t('legal.portal.review.seenNote'), mono: true },
].filter(Boolean));

/* ── The answer ────────────────────────────────────────────────────────────────────────── */

const verdict = ref(null);
const remarks = ref('');
watch(id, () => {
    verdict.value = null;
    remarks.value = '';
    forget();
});

const signing = computed(() => verdict.value === 'accepted' && review.value.needs_a_signature);
const cannotSign = computed(() => meta.value.cannot_sign.map((one) => inLocale(one, 'text', locale.value)));
/** Why it is no longer theirs to answer, in the hour before it is taken back by itself. */
const cannotAnswer = computed(() => review.value.cannot_answer.map((one) => inLocale(one, 'text', locale.value)));
const verdicts = computed(() => {
    const kind = review.value.subject.kind;
    const signed = review.value.needs_a_signature;

    return [
        { value: 'reviewed', label: t('legal.portal.review.verdict.reviewed'), body: t('legal.portal.review.means.reviewed') },
        { value: 'queried', label: t('legal.portal.review.verdict.queried'), body: t('legal.portal.review.means.queried') },
        {
            value: 'accepted',
            label: signed ? t(`legal.portal.review.sign.${kind}`) : t('legal.portal.review.verdict.accepted'),
            body: signed && cannotSign.value.length > 0 ? cannotSign.value.join(' ') : t(signed ? 'legal.portal.review.means.signed' : 'legal.portal.review.means.accepted'),
            disabled: signed && cannotSign.value.length > 0,
        },
    ];
});

async function answer() {
    if (verdict.value === 'queried' && remarks.value.trim() === '') {
        refusals.value = [t('legal.portal.review.sayWhat')];

        return;
    }

    const said = { remarks: remarks.value.trim() || null, seen: review.value.versions.now };
    const how = signing.value ? SIGNED[review.value.subject.kind] : 'verdict';
    let answered = null;
    if (!await run(async () => { answered = await api.answer(mine.entityId.value, id.value, how, signing.value ? said : { ...said, verdict: verdict.value }); })) return;

    record.data.value = { ...record.data.value, data: answered.data };
    ui.toast(t('legal.portal.review.said'), 'success');
}

const moved = computed(() => (error.value?.payload?.problems ?? []).includes('record_moved'));
async function readAgain() {
    forget();
    await record.load();
}
</script>

<template>
  <PortalFrame v-if="missing" :title="t('legal.portal.review.one')" :mine="mine">
    <StateBlock state="empty" :title="t('legal.portal.review.notFound')" :body="t('legal.portal.review.notFoundBody')" :retryable="false" />
  </PortalFrame>
  <PortalFrame v-else :title="title" :mine="mine" :resource="record">
    <template #actions>
      <UiButton v-if="review?.has_a_file && mine.engagement.value.copies" variant="secondary" :loading="fetching !== null" @click="download(() => api.reviewFile(mine.entityId.value, id), 'report')">{{ t('legal.portal.review.file') }}</UiButton>
      <UiButton v-if="review?.state === 'open'" variant="secondary" :loading="dialog.opening.value !== null" @click="dialog.ask(raising({ t, locale, entity: mine.entityId.value, about: review.subject }))">{{ t('legal.portal.ask.title') }}</UiButton>
    </template>

    <StandingLead
      :label="t(isAnswered ? 'legal.portal.review.yourAnswer' : 'legal.portal.review.one')"
      :standing="standing.state"
      :tone="standing.tone"
      :why="isAnswered ? review.remarks : review.question"
      :notes="notes"
    >
      <template #answer>
        <div class="under">
          <DaysAway v-if="review.state === 'open' && review.wanted_by" :on="review.wanted_by" />
          <router-link v-if="page" :to="page" class="under__link">{{ t('legal.portal.review.read') }}</router-link>
        </div>
      </template>
      <FactList :facts="facts" />
    </StandingLead>

    <AlertBanner v-if="review.versions.moved_since_answered" tone="warning" :title="t('legal.portal.review.movedAnswered')" :body="t('legal.portal.review.movedAnsweredBody')" />
    <AlertBanner v-else-if="review.state === 'open' && review.versions.moved_since_asked" tone="warning" :title="t('legal.portal.review.movedAsked')" :body="t(review.needs_a_signature ? 'legal.portal.review.movedAskedSigned' : 'legal.portal.review.movedAskedBody')" />

    <AlertBanner v-if="cannotAnswer.length > 0" tone="warning" :title="t('legal.portal.review.closed')" :body="cannotAnswer.join(' ')" />
    <PageSection v-if="review.may_answer" :title="t('legal.portal.review.answer')" :subtitle="inLocale(meta.verdicts, 'text', locale)">
      <form class="answer" @submit.prevent="answer">
        <ChoiceList v-model="verdict" :legend="t('legal.portal.review.verdicts')" :options="verdicts" />
        <UiField :label="t('legal.portal.review.remarks')" for-id="review-remarks" :required="verdict === 'queried'" :hint="t('legal.portal.review.remarksHint')">
          <UiTextArea id="review-remarks" v-model="remarks" :rows="4" />
        </UiField>
        <p v-if="signing" class="answer__note">{{ t('legal.portal.review.signNote') }}</p>
        <RefusalNote :reasons="refusals" />
        <div class="answer__acts">
          <UiButton type="submit" variant="primary" :loading="busy" :disabled="verdict === null">{{ t(signing ? 'legal.portal.review.signIt' : 'legal.portal.review.send') }}</UiButton>
          <UiButton v-if="moved" variant="secondary" @click="readAgain">{{ t('legal.portal.review.readAgain') }}</UiButton>
        </div>
      </form>
    </PageSection>

    <LegalDialog :dialog="dialog" />
  </PortalFrame>
</template>

<style scoped>
.under { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); margin-block-start: var(--space-2); }
.under:empty { display: none; }
.under__link { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.answer { display: grid; gap: var(--space-4); padding: var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.answer__note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.answer__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
