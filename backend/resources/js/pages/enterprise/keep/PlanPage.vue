<script setup>
/* One plan: what holds today, the draft of the next version, how trying it went, and what was before. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactsOf from '../../../components/enterprise/keep/FactsOf.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageSection from '../../../components/PageSection.vue';
import PapersOf from '../../../components/enterprise/keep/PapersOf.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import StepsOf from '../../../components/enterprise/keep/StepsOf.vue';
import UiButton from '../../../components/UiButton.vue';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useApprovalForm } from '../../../components/enterprise/keep/useApprovalForm.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { usePlanForm } from '../../../components/enterprise/keep/usePlanForm.js';
import { useSpans } from '../../../components/enterprise/keep/useSpans.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (on) => (on ? formatDate(on, locale.value) : null);
const { span } = useSpans();
const api = useEnterpriseApi();
const at = `/continuity/plans/${useRoute().params.plan}`;
const read = useEnterpriseResource((ask) => ask(at));
const one = computed(() => read.data.value?.data ?? null);
const standing = (which) => one.value.versions.find((its) => its.standing === which) ?? null;
const now = computed(() => standing('in_force'));
const draft = computed(() => standing('draft'));
const waiting = computed(() => standing('waiting'));
const others = computed(() => one.value.versions.filter((its) => its !== now.value && its !== draft.value).map((its) => ({
    key: its.id, name: word('version', { n: its.version }), quote: its.because, state: say(its.standing_title), tone: { waiting: 'warning', to_come: 'info', refused: 'danger' }[its.standing] ?? 'neutral',
    about: [its.from ? word('span', { from: day(its.from), to: its.to ? day(its.to) : word('openEnd') }) : null, its.written_by ? word('writtenBy', { name: its.written_by }) : null, its.decided_by ? word('decidedBy', { name: its.decided_by }) : null],
})));
const facts = computed(() => [
    ['for', word('planFor'), say(one.value.for)], ['owner', word('owner'), one.value.owner],
    ...(now.value ? [['back', word('backWithinIs'), span(now.value.back_within_minutes)], ['loses', word('losesIs'), span(now.value.loses_at_most_minutes)], ['since', word('since'), day(now.value.from)], ['review', word('reviewOn'), day(now.value.review_on)], ['by', word('approvedBy'), now.value.decided_by]] : []),
]);
const trials = computed(() => one.value.exercises.map((its) => ({
    key: its.id, its, name: `${say(its.kind_title)}, ${day(its.on_day)}`, state: say(its.outcome_title), tone: { held: 'positive', partly: 'warning', not_held: 'danger' }[its.outcome],
    about: [
        word('playedLine', { text: its.played }), word('foundLine', { text: its.found }), its.follows ? word('followsLine', { text: its.follows }) : null, its.took_minutes ? word('tookLine', { span: span(its.took_minutes) }) : null,
        word('byOfVersion', { name: its.recorded_by ?? word('somebody'), n: its.version }), its.decision ? word('decisionLine', { name: its.decided_by ?? word('somebody'), text: its.decision }) : null,
    ],
})));

const dialog = useDialog(() => read.load());
const { write, choices, people } = usePlanForm(dialog);
const askFor = useApprovalForm(dialog);
const ask = () => askFor(draft.value, one.value.today, (body) => api.post(`${at}/approval`, body));
const tried = () => dialog.ask(async () => {
    const { papers } = await choices();

    return {
        title: word('trialTitle'), action: word('trialDo'), body: word('trialMeans'), size: 'lg', held: { on_day: one.value.today },
        fields: [
            { key: 'kind', type: 'choice', label: word('trialKind'), required: true, options: ['tabletop', 'partly', 'whole', 'for_real'].map((value) => ({ value, label: word(`trialKinds.${value}`) })) }, { key: 'on_day', type: 'date', label: word('trialDay'), required: true },
            { key: 'played', type: 'long', label: word('played'), required: true, wide: true }, { key: 'found', type: 'long', label: word('foundOut'), required: true, wide: true }, { key: 'follows', type: 'long', label: word('follows'), wide: true },
            { key: 'outcome', type: 'choice', label: word('outcome'), required: true, options: ['held', 'partly', 'not_held'].map((value) => ({ value, label: word(`outcomes.${value}`) })) },
            { key: 'took_minutes', type: 'number', label: word('took'), hint: word('tookHint'), when: ({ kind }) => Boolean(kind) && kind !== 'tabletop' },
            ...(papers.length > 0 ? [{ key: 'papers', type: 'several', label: word('papers'), wide: true, options: papers.map(({ id, title }) => ({ value: id, label: title })) }] : []),
        ],
        send: (body) => api.post(`${at}/exercises`, body),
    };
});
const decide = (its) => dialog.ask({ title: word('decideTitle'), action: word('decideDo'), body: word('decideMeans'), fields: [{ key: 'decision', type: 'long', label: word('decision'), required: true, wide: true }], send: (body) => api.post(`/continuity/exercises/${its.id}/decision`, body) });
const handTo = () => dialog.ask(async () => ({ title: word('handTitle'), action: word('handDo'), held: { owner_id: one.value.owner_id }, fields: [{ key: 'owner_id', type: 'choice', label: word('owner'), required: true, options: people((await choices()).people) }], send: (body) => api.put(`${at}/owner`, body) }));
const end = () => dialog.ask({ title: word('endTitle'), action: word('endDo'), body: word('endMeans'), danger: true, fields: [{ key: 'why', type: 'text', label: word('why'), required: true, wide: true }], send: (body) => api.post(`${at}/end`, body) });
</script>

<template>
  <ResourceState v-if="one === null" :resource="read" page />
  <EnterprisePage v-else :title="one.name" :whose="one.name">
    <template v-if="one.may_keep && !one.is_over" #actions>
      <UiButton v-if="!draft && !waiting" @click="write(one.id, now, false)">{{ word('newVersion') }}</UiButton>
      <UiButton v-if="one.versions.some(({ from }) => from !== null)" variant="primary" @click="tried">{{ word('trialDo') }}</UiButton>
    </template>
    <AlertBanner v-if="one.is_over" tone="info" :body="word('planOver', { name: one.ended_by ?? word('somebody'), why: one.ended_why })" />
    <AlertBanner v-else-if="now && !one.is_tried" tone="warning" :body="word('neverTriedMeans')" />
    <AlertBanner v-if="one.is_due" tone="warning" :body="word('dueMeans')" />
    <AlertBanner v-if="waiting" tone="info">{{ word('versionWaits', { n: waiting.version }) }} <ApprovalsLink /></AlertBanner>
    <FactsOf :facts="facts" />

    <PageSection v-if="now" :title="word('holds', { n: now.version })" :subtitle="word('peopleDoIt')">
      <p v-if="now.says" class="says"><bdi>{{ now.says }}</bdi></p>
      <StepsOf :steps="now.steps" />
      <PapersOf v-if="now.papers.length > 0" :papers="now.papers" />
    </PageSection>
    <NothingYet v-else-if="!one.is_over" :text="word('noneHolds')" />

    <PageSection v-if="draft" :title="word('draftOf', { n: draft.version })" :subtitle="word('draftSays')">
      <template v-if="one.may_keep && !one.is_over" #actions><UiButton size="sm" variant="secondary" @click="write(one.id, draft, true)">{{ word('changeDraft') }}</UiButton><UiButton size="sm" variant="primary" @click="ask">{{ word('askDo') }}</UiButton></template>
      <p class="quiet">{{ word('becauseLine', { text: draft.because }) }} {{ word('aims', { back: span(draft.back_within_minutes), loses: span(draft.loses_at_most_minutes) }) }}</p>
      <p v-if="draft.says" class="says"><bdi>{{ draft.says }}</bdi></p>
      <StepsOf :steps="draft.steps" />
      <PapersOf v-if="draft.papers.length > 0" :papers="draft.papers" />
    </PageSection>

    <PageSection :title="word('trials')" :subtitle="word('trialsSay')">
      <NothingYet v-if="trials.length === 0" :text="word('neverTried')" />
      <RowList v-else :rows="trials"><template #acts="{ row }"><UiButton v-if="row.its.may_decide" size="sm" variant="secondary" @click="decide(row.its)">{{ word('decideDo') }}</UiButton></template></RowList>
    </PageSection>
    <FoldedPart v-if="others.length > 0" :label="word('otherVersions')"><RowList :rows="others" bare /></FoldedPart>
    <div v-if="one.may_keep && !one.is_over" class="acts"><UiButton size="sm" variant="ghost" @click="handTo">{{ word('handDo') }}</UiButton><UiButton size="sm" variant="danger-quiet" @click="end">{{ word('endDo') }}</UiButton></div>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.says { margin: 0 0 var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); white-space: pre-wrap; }
.quiet { margin: 0 0 var(--space-2); font-size: var(--type-1); color: var(--text-muted); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
