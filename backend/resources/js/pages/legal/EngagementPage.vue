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
import WorkFile from '../../components/legal/advisors/WorkFile.vue';
import AssignedPart from '../../components/legal/advisors/AssignedPart.vue';
import BetweenUs from '../../components/legal/advisors/BetweenUs.vue';
import DocumentRows from '../../components/legal/documents/DocumentRows.vue';
import EngagedBeside from '../../components/legal/advisors/EngagedBeside.vue';
import EngagementScope from '../../components/legal/advisors/EngagementScope.vue';
import FoldedPart from '../../components/legal/FoldedPart.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NotesPart from '../../components/legal/advisors/NotesPart.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageComing from '../../components/layout/PageComing.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RequestRows from '../../components/legal/advisors/RequestRows.vue';
import ReviewRows from '../../components/legal/advisors/ReviewRows.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiButton from '../../components/UiButton.vue';
import { asWritten, inLocale, inOneLine } from '../../lib/bilingual.js';
import { recordLine, recordName } from '../../lib/advice.js';
import { exportsApi, legalAdvisers as api, legalWorkspace } from '../../api/endpoints.js';
import { daysText } from '../../lib/legalProducts.js';
import { formatDate, formatDateTime } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';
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
/** How long is left of it, or in a word how it stands where that is no matter of days. */
const daysFrom = (on) => Math.round((Date.parse(`${on}T00:00:00Z`) - Date.parse(`${meta.value.today}T00:00:00Z`)) / 86_400_000);
const begins = computed(() => {
    const days = daysFrom(held.value.from);

    return days > 0 ? tn('legal.frame.dueIn', days) : null;
});
const left = computed(() => (stands.value
    ? daysText(daysFrom(held.value.until), { t, tn })
    : name(held.value.state_label)));
const facts = computed(() => [
    { key: 'from', label: t('legal.adviser.engage.from'), text: held.value.state === 'not_begun' ? inOneLine([day(held.value.from), begins.value], locale.value) : day(held.value.from), isWord: true },
    // The last day is in the sentence under the answer, unless it ended before that.
    !['standing', 'ended'].includes(held.value.state) && { key: 'until', label: t('legal.adviser.engage.until'), text: day(held.value.until), isWord: true },
    held.value.given_by && { key: 'by', label: t('legal.adviser.engagedBy'), text: held.value.given_by, isWord: true },
].filter(Boolean));

/** What a signature of theirs still waits for: a licence on record, and somebody's word whose account it is. */
const cannotSign = computed(() => meta.value.cannot_sign.map((one) => inLocale(one, 'text', locale.value)));

/** What is asked of us, the first day first. The first of them leads the page; what neither side has anything left to do about is folded away. */
const requests = computed(() => {
    const open = held.value.requests.filter(({ state }) => state === 'open').sort((a, b) => ((a.needed_on ?? '9') < (b.needed_on ?? '9') ? -1 : 1));

    return { first: open[0] ?? null, live: [...open.slice(1), ...held.value.requests.filter(({ state }) => state === 'answered')], over: held.value.requests.filter(({ state }) => !['open', 'answered'].includes(state)) };
});
/** What they still owe us a view on, the first day first. */
const owed = computed(() => held.value.reviews.filter(({ state }) => state === 'open').sort((a, b) => ((a.wanted_by ?? '9') < (b.wanted_by ?? '9') ? -1 : 1)).map((one) => ({
    key: `review-${one.id}`,
    name: recordName(one.subject, { t, locale: locale.value }),
    when: one.wanted_by && t('legal.adviser.wantedBy', { date: day(one.wanted_by) }),
})));
/** What stands beside how long is left: what is asked of us first, else the first of these. */
const pieces = computed(() => [{ piece: 'cannot', rows: cannotSign.value }, { piece: 'owed', rows: stands.value ? owed.value : [] }].filter(({ rows }) => rows.length > 0));
const others = computed(() => (requests.value.first ? pieces.value : pieces.value.slice(1)));
const hasRequests = computed(() => requests.value.live.length + requests.value.over.length > 0);
const hasReviews = computed(() => mayEnd.value || held.value.reviews.length > 0);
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
    about: recordName(review.subject, { t, locale: locale.value }),
    note: recordLine(review.subject, { t, locale: locale.value }),
    body: t('legal.adviser.ask.takeBackBody'),
    action: t('legal.adviser.ask.takeBack'),
    danger: true,
    size: 'sm',
    send: () => api.withdrawQuestion(entity.value, id.value, review.id),
});

const answer = (request) => ({
    title: t('legal.adviser.answer.title'),
    about: request.title,
    note: request.needed_on ? t('legal.adviser.neededOn', { date: day(request.needed_on) }) : null,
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
    about: held.value.adviser.name,
    note: inOneLine([name(held.value.discipline_label), name(held.value.entity)], locale.value),
    body: t('legal.adviser.end.body', { name: asWritten(held.value.adviser.name) }),
    action: t('legal.adviser.end.title'),
    danger: true,
    said: t('legal.adviser.end.said'),
    fields: [{ key: 'reason', type: 'long', label: t('legal.adviser.why'), required: true }],
    send: (body) => api.end(entity.value, id.value, body),
});

/* ── The pack: one file with the year's work in it, for whoever carries it out ─────────── */

const mayPack = computed(() => ['reports.view', 'reports.export', 'legal.view_sensitive_parties', 'legal.view_financial_exposure', 'finance.view_tax', 'tax.view_exposure', 'tax.export'].every((permission) => auth.can(permission)));
const packs = computed(() => mayPack.value && mayEnd.value);
/** How many records the adviser was given, once that is known: what stands beside them takes the room they leave. */
const given = ref(null);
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
    :whose="held ? t('legal.adviser.engagedAs', { field: name(held.discipline_label), entity: asWritten(name(held.entity)) }) : false"
    :within="{ query: { entity } }"
  >
    <template v-if="held" #actions>
      <UiButton v-if="mayEnd" variant="secondary" @click="dialog.ask(end)">{{ t('legal.adviser.end.title') }}</UiButton>
      <UiButton v-if="stands && kinds.length > 0" :variant="requests.first ? 'secondary' : 'primary'" @click="dialog.ask(ask)">{{ t('legal.adviser.ask.title') }}</UiButton>
    </template>

    <RecordState :resource="record" :title="t('legal.adviser.engagementNotFound')" :body="t('legal.adviser.engagementNotFoundBody')">
      <template #coming="{ state, closed }"><PageComing :state="state" :told="closed" form="step" @retry="record.load()" /></template>
      <LeadArea form="step" stacked :label="t(stands ? 'legal.adviser.left' : 'legal.adviser.engagement')" :statement="left" :finding="why" :facts="facts" class="engaged">
        <template #change>
          <p v-if="held.purpose" class="purpose"><bdi>{{ held.purpose }}</bdi></p>
          <p v-if="held.ended_because" class="purpose"><bdi>{{ held.ended_because }}</bdi></p>
        </template>
        <BetweenUs :engagement="held" :today="meta.today" />
        <template v-if="requests.first" #beside="{ grips }">
          <Tile :rank="stands ? 'signal' : null" :title="t('legal.adviser.askFirst')" :grips="grips" :wide="12">
            <p v-if="!hasRequests && stands" class="says says--quiet">{{ t('legal.adviser.requestsBody') }}</p>
            <div class="flat first"><RequestRows :requests="[requests.first]" :entity="entity" @changed="record.load()" /></div>
            <template v-if="stands" #foot><UiButton variant="primary" @click="dialog.ask(() => answer(requests.first))">{{ t('legal.adviser.answer.act') }}</UiButton></template>
          </Tile>
        </template>
        <template v-else-if="pieces.length > 0" #beside="{ grips }"><EngagedBeside v-bind="pieces[0]" :adviser="held.adviser.id" :grips="grips" /></template>
        <template v-if="others.length > 0" #others><EngagedBeside v-for="one in others" :key="one.piece" v-bind="one" :adviser="held.adviser.id" /></template>
      </LeadArea>

      <TileGrid class="flat">
        <Tile v-if="hasRequests" :title="t('legal.adviser.requests')" :wide="hasReviews ? 6 : 12">
          <p class="says says--quiet">{{ t('legal.adviser.requestsBody') }}</p>
          <RequestRows v-if="requests.live.length > 0" :requests="requests.live" :entity="entity" @changed="record.load()">
            <template #acts="{ request }">
              <UiButton v-if="request.state === 'open' && stands" size="sm" variant="secondary" @click="dialog.ask(() => answer(request))">{{ t('legal.adviser.answer.act') }}</UiButton>
            </template>
          </RequestRows>
          <FoldedPart v-if="requests.over.length > 0" :label="tn('legal.adviser.closedRequests', requests.over.length)">
            <RequestRows :requests="requests.over" :entity="entity" />
          </FoldedPart>
        </Tile>

        <Tile v-if="hasReviews" :title="t('legal.adviser.reviews')" :wide="hasRequests ? 6 : 12">
          <p class="says says--quiet">{{ inLocale(meta.verdicts, 'text', locale) }}</p>
          <NothingYet v-if="held.reviews.length === 0" stays :text="t('legal.adviser.ask.none')" />
          <ReviewRows v-if="reviews.live.length > 0" :reviews="reviews.live" :entity="entity">
            <template #acts="{ review }">
              <UiButton v-if="review.state === 'open'" size="sm" variant="ghost" @click="dialog.ask(() => takeBack(review))">{{ t('legal.adviser.ask.takeBack') }}</UiButton>
            </template>
          </ReviewRows>
          <FoldedPart v-if="reviews.over.length > 0" :label="tn('legal.adviser.moreReviews', reviews.over.length)">
            <ReviewRows :reviews="reviews.over" :entity="entity" />
          </FoldedPart>
        </Tile>

        <!-- Where it is over and nothing is open to them any more, that is one line and no half of the row. -->
        <AssignedPart :entity="entity" :engagement="Number(id)" :open="mayEnd" :wide="given > 0 ? 8 : mayEnd ? 5 : 12" :tall="given > 0 && packs ? 2 : 1" @held="given = $event" @changed="record.load()" />

        <Tile :title="t(mayEnd ? 'legal.adviser.scope' : 'legal.adviser.scopeWas')" :wide="given > 0 ? 4 : mayEnd ? 7 : 12">
          <EngagementScope :terms="held" :choices="meta.choices" :over="!mayEnd" />
        </Tile>
        <WorkFile v-if="packs && given > 0" @make="dialog.ask(pack)" />

        <Tile v-if="mayEnd || held.notes.length > 0" :title="t('legal.adviser.notes')" :wide="packs && !given && held.documents.length === 0 ? 8 : 12">
          <p class="says says--quiet">{{ t('legal.adviser.notesBody') }}</p>
          <NotesPart
            :notes="held.notes"
            :may-mark="auth.can('legal.view_privileged')"
            :about="inLocale(meta.privileged_notes, 'text', locale)"
            :write="stands ? (body) => api.writeNote(entity, id, body) : null"
            @changed="record.load()"
          />
        </Tile>

        <Tile v-if="held.documents.length > 0" :title="t('legal.adviser.papers')" :wide="packs && !given ? 8 : 12"><DocumentRows :rows="held.documents" /></Tile>
        <WorkFile v-if="packs && !given" :wide="4" @make="dialog.ask(pack)" />
      </TileGrid>

      <details class="log" @toggle="looking ||= $event.target.open">
        <summary>{{ t('legal.adviser.log.title') }}</summary>
        <Tile v-if="looking" :title="t('legal.adviser.log.title')" :wide="12"><ActivityList :load="(params, signal) => api.activity(entity, id, params, signal)" /></Tile>
      </details>
    </RecordState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.flat { --table-ground: transparent; --table-inset: 0px; }
.engaged :deep(.area__figure--words) { padding-block-start: var(--space-3); font-size: var(--type-6); line-height: var(--leading-head); }
.purpose { flex-basis: 100%; max-inline-size: 46ch; margin: 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); }
.first :deep(.rows__name) { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.first :deep(.rows__state) { display: none; }
.says { max-width: 46rem; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.says--quiet { margin-block-end: var(--space-3); color: var(--text-2); }
.log summary { width: fit-content; min-block-size: 44px; padding-block: var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); cursor: pointer; }
</style>
