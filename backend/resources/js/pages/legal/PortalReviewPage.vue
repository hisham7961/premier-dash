<script setup>
/*
 * One question to an adviser. The question leads, with its days and the record it is about; beside it, on lime, it is answered. Once it is
 * answered the answer takes that place and is read first, on the hue of what it says.
 *
 * What goes back with the answer is the fingerprint of the version on this page, so an answer to a
 * record that has moved meanwhile is refused and not kept under the wrong version. Accepting the
 * text of a rule or a report is a signature: it has an address of its own, asks for the password,
 * and rests on a professional standing that is on record and on somebody's word whose account it is.
 */
import { computed, ref, watch } from 'vue';
import AskedDays from '../../components/legal/portal/AskedDays.vue';
import ChoiceList from '../../components/legal/guardrails/ChoiceList.vue';
import DaysAway from '../../components/legal/DaysAway.vue';
import FactList from '../../components/legal/FactList.vue';
import Gripping from '../../components/layout/Gripping.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import PortalFrame from '../../components/legal/portal/PortalFrame.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import StateBlock from '../../components/StateBlock.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiTextArea from '../../components/UiTextArea.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../lib/format.js';
import { hueOfVerdict, standsBehind } from '../../components/legal/portal/verdicts.js';
import { isolateFigures } from '../../components/figureText.js';
import { myEngagement as api } from '../../api/endpoints.js';
import { raising } from '../../components/legal/portal/raising.js';
import { recordLine, recordName, recordPath } from '../../lib/advice.js';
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
const page = computed(() => opens(recordPath(review.value.subject, mine.entityId.value)));

const isAnswered = computed(() => review.value.verdict !== null);
/** Neither answered nor theirs to answer: what became of it stands over the question, and nothing beside it. */
const isTakenBack = computed(() => !isAnswered.value && review.value.state !== 'open');
/** What stands beside the question: the answer there is, the place for one, or why none can be given. */
const hasBeside = computed(() => isAnswered.value || review.value.may_answer || cannotAnswer.value.length > 0);
const asked = computed(() => isolateFigures(t('legal.adviser.askedBy', { who: asWritten(review.value.asked_by), date: day(review.value.asked_at) })));
const wanted = computed(() => (review.value.wanted_by ? isolateFigures(t('legal.adviser.wantedBy', { date: day(review.value.wanted_by) })) : null));

const facts = computed(() => [
    { key: 'what', label: t('legal.portal.review.what'), value: recordLine(review.value.subject, { t, locale: locale.value }), sentence: true },
    // The first characters of the digest are enough to tell two versions apart by eye.
    review.value.state !== 'withdrawn' && { key: 'version', label: t(isAnswered.value ? 'legal.portal.review.answeredVersion' : 'legal.portal.review.seen'), value: (review.value.versions.answered ?? review.value.versions.now)?.slice(0, 12), note: t('legal.portal.review.seenNote'), mono: true },
].filter(Boolean));
/** The record is no longer the one that was asked about, or that was answered. */
const movedOn = computed(() => {
    const { versions, state, needs_a_signature: signs } = review.value;
    if (versions.moved_since_answered) return { name: t('legal.portal.review.movedAnswered'), says: t('legal.portal.review.movedAnsweredBody') };

    return state === 'open' && versions.moved_since_asked ? { name: t('legal.portal.review.movedAsked'), says: t(signs ? 'legal.portal.review.movedAskedSigned' : 'legal.portal.review.movedAskedBody') } : null;
});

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
  <PortalFrame v-else :title="title" :mine="mine" :resource="record" form="step">
    <template #actions>
      <UiButton v-if="review?.has_a_file && mine.engagement.value.copies" variant="secondary" :loading="fetching !== null" @click="download(() => api.reviewFile(mine.entityId.value, id), 'report')">{{ t('legal.portal.review.file') }}</UiButton>
      <UiButton v-if="review?.state === 'open'" variant="secondary" :loading="dialog.opening.value !== null" @click="dialog.ask(raising({ t, locale, entity: mine.entityId.value, about: review.subject }))">{{ t('legal.portal.ask.title') }}</UiButton>
    </template>

    <Gripping form="step" :wide="review.may_answer ? 6 : 7" :beside-first="isAnswered">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="t('legal.portal.review.one')" :wide="12" :grips="grips" class="question">
          <p v-if="review.state === 'open' && review.wanted_by" class="question__when"><DaysAway :on="review.wanted_by" /></p>
          <template v-if="isTakenBack">
            <p class="question__over">{{ inLocale(review.state_label, 'name', locale) }}</p>
            <p v-if="review.taken_back_because" class="question__because">{{ inLocale(review.taken_back_because, 'text', locale) }}</p>
          </template>
          <p v-if="review.question" class="question__words"><bdi>{{ review.question }}</bdi></p>
          <p v-else class="question__words">{{ title }}</p>
          <AskedDays :from="review.asked_at" :begins="asked" :until="review.wanted_by" :ends="wanted" :settled="review.answered_at" :is-over="review.state !== 'open'" class="question__days" />
          <FactList :facts="facts" />
          <div v-if="movedOn" class="question__moved">
            <p class="question__changed">{{ movedOn.name }}</p>
            <p>{{ movedOn.says }}</p>
          </div>
          <template v-if="page" #foot><UiButton variant="secondary" :to="page">{{ t('legal.portal.review.read') }}</UiButton></template>
        </Tile>
      </template>

      <template v-if="hasBeside" #beside="{ grips }">
        <Tile v-if="isAnswered" :hue="hueOfVerdict(review.verdict)" :title="t('legal.portal.review.yourAnswer')" :wide="12" :grips="grips" class="given">
          <p class="given__word">{{ inLocale(review.verdict_label, 'name', locale) }}</p>
          <p v-if="review.remarks" class="given__said"><bdi>{{ review.remarks }}</bdi></p>
          <template #foot>
            <div class="given__notes">
              <p>{{ isolateFigures(t('legal.portal.reviews.answered', { date: when(review.answered_at) })) }}</p>
              <p v-for="line in standsBehind(review, { t, locale })" :key="line">{{ isolateFigures(line) }}</p>
              <p>{{ inLocale(meta.verdicts, 'text', locale) }}</p>
            </div>
          </template>
        </Tile>

        <Tile v-else-if="review.may_answer" rank="signal" :title="t('legal.portal.reviews.open')" :wide="12" :grips="grips">
          <form class="answer" @submit.prevent="answer">
            <ChoiceList v-model="verdict" :legend="t('legal.portal.review.verdicts')" :options="verdicts" class="answer__choices" />
            <UiField :label="t('legal.portal.review.remarks')" for-id="review-remarks" :required="verdict === 'queried'" :hint="t('legal.portal.review.remarksHint')">
              <UiTextArea id="review-remarks" v-model="remarks" :rows="4" />
            </UiField>
            <RefusalNote :reasons="refusals" />
            <div class="answer__acts">
              <UiButton type="submit" variant="primary" :loading="busy" :disabled="verdict === null">{{ t(signing ? 'legal.portal.review.signIt' : 'legal.portal.review.send') }}</UiButton>
              <UiButton v-if="moved" variant="secondary" @click="readAgain">{{ t('legal.portal.review.readAgain') }}</UiButton>
              <p><template v-if="signing">{{ t('legal.portal.review.signNote') }} </template>{{ inLocale(meta.verdicts, 'text', locale) }}</p>
            </div>
          </form>
        </Tile>

        <Tile v-else hue="amber" :title="t('legal.portal.review.closed')" :wide="12" :grips="grips" class="given">
          <p v-for="line in cannotAnswer" :key="line" class="given__said">{{ line }}</p>
        </Tile>
      </template>
    </Gripping>

    <LegalDialog :dialog="dialog" />
  </PortalFrame>
</template>

<style scoped>
.question p, .given p, .answer p { margin: 0; overflow-wrap: anywhere; }
.question .question__words { max-inline-size: 30ch; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); text-wrap: pretty; }
.question .question__when { margin-block-end: var(--space-2); }
.question__when :deep(*) { font-size: var(--type-3); }
.question .question__over { margin-block-start: var(--space-3); font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.question .question__because { margin-block-start: var(--space-2); font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.question__over ~ .question__words { margin-block-start: var(--space-5); font-size: var(--type-4); font-weight: var(--weight-name); }
.question__days { margin-block: var(--space-6) var(--space-5); }
.question__moved { display: grid; gap: var(--space-1); margin-block-start: var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.question .question__changed { font-weight: var(--weight-name); color: var(--amber-ink); }
.given .given__word { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-head); text-wrap: balance; }
.given .given__said { margin-block-start: var(--space-4); max-inline-size: 46rem; font-size: var(--type-3); line-height: var(--leading-body); white-space: pre-line; }
.given__notes { display: grid; gap: var(--space-1); max-inline-size: 46rem; font-size: var(--type-1); line-height: var(--leading-body); }
.answer { display: grid; gap: var(--space-4); }
.answer__choices { --card: 100%; }
.answer__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3) var(--space-4); }
.answer__acts p { flex: 1 1 14rem; font-size: var(--type-1); line-height: var(--leading-body); }
@media (max-width: 640px) { .question .question__words { font-size: var(--type-4); } .given .given__word { font-size: var(--type-5); } }
</style>
