<script setup>
/*
 * One adviser's engagement for one entity: until when it stands, what they were given to see, what they were
 * asked, what they ask for, the notes and papers between the two sides, and everything they did.
 *
 * Whose engagement it is stands in the address, so a link opens it whichever entity was read before.
 */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import ActivityList from '../../components/legal/advisors/ActivityList.vue';
import AssignedPart from '../../components/legal/advisors/AssignedPart.vue';
import AlertBanner from '../../components/AlertBanner.vue';
import DaysAway from '../../components/legal/DaysAway.vue';
import DocumentRows from '../../components/legal/documents/DocumentRows.vue';
import EngagementScope from '../../components/legal/advisors/EngagementScope.vue';
import FactList from '../../components/legal/FactList.vue';
import FoldedPart from '../../components/legal/FoldedPart.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NotesPart from '../../components/legal/advisors/NotesPart.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RequestRows from '../../components/legal/advisors/RequestRows.vue';
import ReviewRows from '../../components/legal/advisors/ReviewRows.vue';
import StandingLead from '../../components/legal/StandingLead.vue';
import UiButton from '../../components/UiButton.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { ENGAGEMENT_TONES, recordLine } from '../../lib/advice.js';
import { exportsApi, legalAdvisers as api, legalWorkspace } from '../../api/endpoints.js';
import { formatDate, formatDateTime } from '../../lib/format.js';
import { saveResponse, tokenOf } from '../../lib/download.js';
import { useAuthStore } from '../../stores/auth.js';
import { useChoices } from '../../composables/useChoices.js';
import { useCompanyResource, useRecordId } from '../../composables/useLegalScope.js';
import { useDialog } from '../../composables/useDialog.js';
import { useFilterStore } from '../../stores/filters.js';
import { useLegalVocabulary } from '../../stores/legalVocabulary.js';
import { useI18n } from '../../i18n/index.js';

/** What can be put to an adviser, and the part of the center each is in. */
const ASKED_ABOUT = { obligation: 'obligations', filing: 'filings', rule_version: 'rules', report: 'reports' };

const { t, tn, locale } = useI18n();
const route = useRoute();
const auth = useAuthStore();
const offered = useChoices();
useLegalVocabulary().ensure('documents');

const entity = computed((before) => (route.params.entity === undefined ? before : Number(route.params.entity)));
const id = useRecordId('engagement');
// The rest of the center follows the engagement that was opened.
watch(entity, (chosen) => useFilterStore().setEntity(chosen), { immediate: true });

const record = useCompanyResource((signal) => api.engagement(entity.value, id.value, signal), () => `${entity.value}/${id.value}`);
const held = computed(() => record.data.value?.data ?? null);
const meta = computed(() => record.data.value?.meta ?? null);
const dialog = useDialog(() => record.load());

const name = (row) => inLocale(row, 'name', locale.value);
const day = (value) => formatDate(value, locale.value);
const stands = computed(() => held.value.state === 'standing');
const mayEnd = computed(() => ['standing', 'not_begun'].includes(held.value?.state));

const why = computed(() => {
    const { state, from, until, ended_at: at, ended_by: by } = held.value;
    if (state === 'standing') return t('legal.adviser.lead.standing', { date: day(until) });
    if (state === 'not_begun') return t('legal.adviser.lead.notBegun', { date: day(from) });
    if (state === 'ended') return t('legal.adviser.ranOut', { date: day(until) });

    return t('legal.adviser.endedBy', { who: asWritten(by), at: formatDateTime(at, locale.value) });
});
const facts = computed(() => [
    { key: 'why', label: t('legal.adviser.why'), value: held.value.ended_because },
    { key: 'field', label: t('legal.adviser.engage.field'), value: name(held.value.discipline_label) },
    { key: 'purpose', label: t('legal.adviser.engage.purpose'), value: held.value.purpose },
    { key: 'from', label: t('legal.adviser.engage.from'), value: day(held.value.from) },
    // The last day is in the sentence beside this, unless it ended before that.
    { key: 'until', label: t('legal.adviser.engage.until'), value: ['standing', 'ended'].includes(held.value.state) ? null : day(held.value.until) },
    { key: 'by', label: t('legal.adviser.engagedBy'), value: held.value.given_by },
]);

/** What a signature of theirs still waits for: a licence on record, and somebody's word whose account it is. */
const cannotSign = computed(() => meta.value.cannot_sign.map((one) => inLocale(one, 'text', locale.value)));

/** What waits for the business comes first. What neither side has anything left to do about is folded away. */
const requests = computed(() => ({
    live: ['open', 'answered'].flatMap((state) => held.value.requests.filter((one) => one.state === state)),
    over: held.value.requests.filter(({ state }) => !['open', 'answered'].includes(state)),
}));
/** The answers are what this page is read for, so what waits and the last of them stay in sight. */
const LATEST = 5;
const reviews = computed(() => {
    const kept = ['open', 'answered'].flatMap((state) => held.value.reviews.filter((one) => one.state === state));

    return { live: kept.slice(0, LATEST), over: [...kept.slice(LATEST), ...held.value.reviews.filter((one) => !kept.includes(one))] };
});

/* ── The forms ─────────────────────────────────────────────────────────────────────────── */

/** A report is a file, and a file is given only where copies may be taken. */
const kinds = computed(() => Object.entries(ASKED_ABOUT)
    .filter(([kind, area]) => held.value.areas.includes(area) && (kind !== 'report' || held.value.copies))
    .map(([kind]) => kind));

const find = (kind) => async (words) => (words.length < 2 ? [] : (await api.askable(entity.value, id.value, { kind, q: words })).data)
    .map((row) => ({ value: row.id, label: inLocale(row, 'title', locale.value), note: recordLine(row, { t, locale: locale.value }) }));

const ask = () => ({
    title: t('legal.adviser.ask.title'),
    body: inLocale(meta.value.verdicts, 'text', locale.value),
    action: t('legal.adviser.ask.act'),
    said: t('legal.adviser.ask.said'),
    fields: [
        { key: 'kind', type: 'choice', label: t('legal.adviser.ask.kind'), options: kinds.value.map((kind) => ({ value: kind, label: t(`legal.adviser.ask.kinds.${kind}`) })), start: kinds.value.length === 1 ? kinds.value[0] : '', required: true, wide: true },
        ...kinds.value.map((kind) => ({ key: `of_${kind}`, as: 'subject_id', type: 'pick', label: t('legal.adviser.ask.which'), hint: t(kind === 'report' ? 'legal.adviser.ask.ownReports' : 'legal.adviser.ask.whichHint'), search: find(kind), when: (values) => values.kind === kind, required: true })),
        { key: 'question', type: 'long', label: t('legal.adviser.ask.question'), hint: t('legal.adviser.ask.questionHint') },
        { key: 'wanted_by', type: 'date', label: t('legal.adviser.ask.wantedBy') },
    ],
    send: ({ kind, question, wanted_by: wantedBy, ...of }) => api.ask(entity.value, id.value, { kind, subject_id: of[`of_${kind}`], question, wanted_by: wantedBy }),
});

const takeBack = (review) => ({
    title: t('legal.adviser.ask.takeBack'),
    body: t('legal.adviser.ask.takeBackBody'),
    action: t('legal.adviser.ask.takeBack'),
    danger: true,
    size: 'sm',
    send: () => api.withdrawQuestion(entity.value, id.value, review.id),
});

const answer = (request) => ({
    title: t('legal.adviser.answer.title'),
    body: request.title,
    action: t('legal.adviser.answer.act'),
    said: t('legal.adviser.answer.said'),
    fields: [
        { key: 'answer', type: 'long', label: t('legal.adviser.answer.words'), hint: request.is_for_a_closing ? t('legal.adviser.answer.forClosing') : null },
        offered.paper(entity.value, { key: 'document_id', label: t('legal.adviser.answer.paper'), hint: t('legal.adviser.answer.paperHint') }),
    ],
    send: (body) => api.answer(entity.value, id.value, request.id, body),
});

const end = () => ({
    title: t('legal.adviser.end.title'),
    body: t('legal.adviser.end.body', { name: asWritten(held.value.adviser.name) }),
    action: t('legal.adviser.end.title'),
    danger: true,
    said: t('legal.adviser.end.said'),
    fields: [{ key: 'reason', type: 'long', label: t('legal.adviser.why'), required: true }],
    send: (body) => api.end(entity.value, id.value, body),
});

/* ── The pack: one file with the year's work in it, for whoever carries it out ─────────── */

const mayPack = computed(() => ['reports.view', 'reports.export', 'legal.view_sensitive_parties', 'legal.view_financial_exposure', 'finance.view_tax', 'tax.view_exposure', 'tax.export'].every((permission) => auth.can(permission)));
const PURPOSES = { tax: 'tax_review', audit: 'audit', accounting: 'audit' };

const pack = () => ({
    title: t('legal.adviser.pack.title'),
    body: t('legal.adviser.pack.body'),
    action: t('legal.adviser.pack.act'),
    said: t('legal.adviser.pack.said'),
    fields: [
        { key: 'purpose', type: 'choice', label: t('legal.adviser.pack.for'), options: ['tax_review', 'audit', 'legal_review'].map((value) => ({ value, label: t(`legal.adviser.pack.purposes.${value}`) })), start: PURPOSES[held.value.discipline] ?? 'legal_review', required: true, wide: true },
        { key: 'from', type: 'date', label: t('legal.adviser.pack.from'), start: `${meta.value.today.slice(0, 4)}-01-01`, required: true },
        { key: 'to', type: 'date', label: t('legal.adviser.pack.to'), start: meta.value.today, required: true },
    ],
    send: async (body) => {
        const { data } = await legalWorkspace.advisorPack(entity.value, body);
        const token = tokenOf(data.download_url);
        if (token === null) throw Object.assign(new Error(), { payload: { message: t('assistant.offer.failed'), message_ar: t('assistant.offer.failed') } });
        await saveResponse(await exportsApi.download(token), `advisor-pack.${data.format}`);
    },
    after: () => {},
});

/** The log is long and rarely read, so it is asked for when somebody opens it. */
const looking = ref(false);
</script>

<template>
  <LegalPage
    :title="held?.adviser.name ?? t('legal.adviser.engagement')"
    :subtitle="held ? t('legal.adviser.engagedAs', { field: name(held.discipline_label), entity: asWritten(name(held.entity)) }) : null"
    :within="{ query: { entity } }"
  >
    <template v-if="held" #actions>
      <UiButton v-if="mayEnd" variant="secondary" @click="dialog.ask(end)">{{ t('legal.adviser.end.title') }}</UiButton>
      <UiButton v-if="stands && kinds.length > 0" variant="primary" @click="dialog.ask(ask)">{{ t('legal.adviser.ask.title') }}</UiButton>
    </template>

    <RecordState :resource="record" :title="t('legal.adviser.engagementNotFound')" :body="t('legal.adviser.engagementNotFoundBody')">
      <StandingLead :label="t('legal.adviser.engagement')" :standing="name(held.state_label)" :tone="ENGAGEMENT_TONES[held.state] === 'positive' ? 'positive' : 'neutral'" :why="why">
        <template v-if="mayEnd" #answer><DaysAway :on="stands ? held.until : held.from" /></template>
        <FactList :facts="facts" />
      </StandingLead>

      <AlertBanner v-if="cannotSign.length > 0" tone="warning" :title="t('legal.adviser.vouch.cannotSign')" :body="cannotSign.join(' ')">
        <template #actions>
          <router-link :to="{ name: 'legal.advisor', params: { advisor: held.adviser.id } }" class="to-adviser">{{ t('legal.adviser.vouch.open') }}</router-link>
        </template>
      </AlertBanner>

      <PageSection v-if="held.requests.length > 0" :title="t('legal.adviser.requests')" :subtitle="t('legal.adviser.requestsBody')">
        <RequestRows v-if="requests.live.length > 0" :requests="requests.live" :entity="entity" @changed="record.load()">
          <template #acts="{ request }">
            <UiButton v-if="request.state === 'open' && stands" size="sm" variant="secondary" @click="dialog.ask(() => answer(request))">{{ t('legal.adviser.answer.act') }}</UiButton>
          </template>
        </RequestRows>
        <FoldedPart v-if="requests.over.length > 0" :label="tn('legal.adviser.closedRequests', requests.over.length)">
          <RequestRows :requests="requests.over" :entity="entity" />
        </FoldedPart>
      </PageSection>

      <PageSection v-if="mayEnd || held.reviews.length > 0" :title="t('legal.adviser.reviews')" :subtitle="inLocale(meta.verdicts, 'text', locale)">
        <NothingYet v-if="held.reviews.length === 0" :text="t('legal.adviser.ask.none')" />
        <ReviewRows v-if="reviews.live.length > 0" :reviews="reviews.live" :entity="entity">
          <template #acts="{ review }">
            <UiButton v-if="review.state === 'open'" size="sm" variant="ghost" @click="dialog.ask(() => takeBack(review))">{{ t('legal.adviser.ask.takeBack') }}</UiButton>
          </template>
        </ReviewRows>
        <FoldedPart v-if="reviews.over.length > 0" :label="tn('legal.adviser.moreReviews', reviews.over.length)">
          <ReviewRows :reviews="reviews.over" :entity="entity" />
        </FoldedPart>
      </PageSection>

      <AssignedPart :entity="entity" :engagement="Number(id)" :open="mayEnd" @changed="record.load()" />

      <PageSection :title="t(mayEnd ? 'legal.adviser.scope' : 'legal.adviser.scopeWas')">
        <EngagementScope :terms="held" :choices="meta.choices" :over="!mayEnd" />
      </PageSection>

      <PageSection v-if="mayEnd || held.notes.length > 0" :title="t('legal.adviser.notes')" :subtitle="t('legal.adviser.notesBody')">
        <NotesPart
          :notes="held.notes"
          :may-mark="auth.can('legal.view_privileged')"
          :about="inLocale(meta.privileged_notes, 'text', locale)"
          :write="stands ? (body) => api.writeNote(entity, id, body) : null"
          @changed="record.load()"
        />
      </PageSection>

      <PageSection v-if="held.documents.length > 0" :title="t('legal.adviser.papers')" framed>
        <DocumentRows :rows="held.documents" />
      </PageSection>

      <PageSection v-if="mayPack && mayEnd" :title="t('legal.adviser.pack.title')">
        <NothingYet :text="t('legal.adviser.pack.body')">
          <UiButton size="sm" variant="secondary" @click="dialog.ask(pack)">{{ t('legal.adviser.pack.act') }}</UiButton>
        </NothingYet>
      </PageSection>

      <details class="log" @toggle="looking ||= $event.target.open">
        <summary>{{ t('legal.adviser.log.title') }}</summary>
        <ActivityList v-if="looking" :load="(params, signal) => api.activity(entity, id, params, signal)" />
      </details>
    </RecordState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.to-adviser { font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--brand-ink); text-decoration-line: underline; }
.log summary { width: fit-content; padding-block: var(--space-1); font-size: var(--type-2); font-weight: 500; color: var(--text); cursor: pointer; }
.log[open] summary { margin-block-end: var(--space-2); }
</style>
