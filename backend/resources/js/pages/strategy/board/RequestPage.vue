<script setup>
/*
 * One request for a yes, in full before anybody answers it: what is asked leads, and beside it stand who asks, until when
 * it holds and the answer. What has changed under it since is said above both. The answer is bound to what was read here; if that moved, the gate refuses.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import FactList from '../../../components/legal/FactList.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RequestSummary from '../../../components/legal/RequestSummary.vue';
import RowList from '../../../components/legal/RowList.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { REQUEST_TONES } from '../../../lib/strategy/board.js';
import { sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const route = useRoute();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.board.request.${key}`, values);
const id = computed((before) => (route.name === 'strategy.request' || !before ? route.params.request : before));
const read = useStrategyResource((ask) => ask(`/requests/${id.value}`), { also: () => id.value });
const one = computed(() => read.data.value?.data ?? null);
const when = (value) => (value ? formatDateTime(value, locale.value) : null);

const facts = computed(() => {
    const { requested_by: by, decided_by: decider } = one.value;

    return [
        { key: 'by', label: word('by'), value: by ? asWritten(by.name) : word('itself'), note: when(one.value.requested_at) },
        { key: 'note', label: word('withNote'), value: one.value.request_note ? asWritten(one.value.request_note) : null },
        { key: 'decided', label: word('decidedBy'), value: decider ? asWritten(decider.name) : null, note: when(one.value.decided_at) },
        { key: 'answer', label: word('answer'), value: one.value.decision_note ? asWritten(one.value.decision_note) : null },
        { key: 'expires', label: word('expires'), value: when(one.value.expires_at) },
        { key: 'used', label: word('used'), value: when(one.value.consumed_at) },
    ].map((fact) => ({ sentence: true, ...fact }));
});
/** Whoever lacks something for it is told what, in place of a button that would be refused. */
const why = computed(() => (one.value.status !== 'pending' || one.value.may_answer ? null : one.value.why_not_yours ?? (one.value.takes ? { text: one.value.takes.en, text_ar: one.value.takes.ar } : null)));
const since = computed(() => one.value.changed_since);
const note = (required) => [{ key: 'note', type: 'long', label: word('noteOf'), required }];
const acts = computed(() => [
    ...(one.value.may_answer ? [
        { key: 'approve', label: word('approve'), main: true, body: word('approveNote'), fields: note(false), said: word('approved') },
        { key: 'refuse', label: word('refuse'), danger: true, body: word('refuseNote'), fields: note(true), said: word('refused') },
    ] : []),
    ...(one.value.may_withdraw ? [{ key: 'withdraw', label: word('withdraw'), body: word('withdrawNote'), fields: note(false), said: word('withdrawn') }] : []),
]);
const act = (key, body) => center.post(`/requests/${one.value.id}/${key}`, key === 'withdraw' ? body : { ...body, seen_digest: one.value.digest });
const steps = computed(() => one.value.steps.map((step, index) => ({
    key: index, name: t(`legal.approval.event.${step.action}`, {}, step.action), quote: step.note,
    about: [[step.by ? asWritten(step.by) : word('itself'), when(step.at)].filter(Boolean).join(' '), ...sentencesOf(step.because ?? [], locale.value)],
})));
</script>

<template>
  <RecordState page :resource="read" :title="word('missing')" :body="word('missingBody')">
    <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed" form="step" :wide="7" :rows="[270, 270]" words @retry="again" /></template>
    <StrategyPage v-if="one" :title="saidIn(one.operation_name, locale)">
      <template v-if="since">
        <AlertBanner v-if="since.changed.length > 0" tone="danger" :title="word('changed')" :body="word('changedBody')" />
        <AlertBanner v-else-if="since.cannot_be_checked.length > 0" :title="word('unchecked')" :body="word('uncheckedBody')" />
        <AlertBanner v-else-if="since.withheld && since.is_the_same === null" :title="word('changedWithheld')" />
        <SaidLines :said="[...since.changed, ...since.cannot_be_checked]" />
      </template>
      <div class="request">
        <Tile class="asked" :title="word('asked')" :rank="one.withheld ? null : 'lead'" :wide="7" :tall="one.withheld ? 1 : 2">
          <template v-if="one.record" #acts><OpenableLink class="way" :to="one.record.link">{{ word('toDecision') }}</OpenableLink></template>
          <template v-if="one.withheld"><p v-if="inLocale(one, 'title', locale)" class="asked__name"><bdi>{{ inLocale(one, 'title', locale) }}</bdi></p><NothingYet :text="word('withheld')" /></template>
          <RequestSummary v-else :lines="one.asked ?? []" />
          <template v-if="one.digest" #foot><FoldedPart :label="word('digest')"><p class="note">{{ word('digestNote') }}</p><bdi class="mono digest">{{ one.digest }}</bdi></FoldedPart></template>
        </Tile>
        <Tile :title="word('answers')" :rank="one.may_answer ? 'signal' : null" :wide="5">
          <template #acts><StatusChip :tone="REQUEST_TONES[one.status]" :label="t(`strategy.board.requests.states.${one.status}`)" /></template>
          <div class="answers">
            <p v-if="one.may_answer" class="answers__yours">{{ word('yours') }}</p>
            <SaidLines :said="why" />
            <FactList :facts="facts" />
            <p v-if="since?.is_the_same" class="note">{{ word('theSame') }}</p>
            <DecisionBar :acts="acts" :act="act" :about="inLocale(one, 'title', locale)" @done="read.load()" />
          </div>
        </Tile>
        <Tile class="steps" :title="word('steps')" :wide="one.withheld ? 12 : 5"><RowList :rows="steps" /></Tile>
      </div>
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.request { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
@media (min-width: 1100px) { .request { grid-template-columns: repeat(12, minmax(0, 1fr)); grid-template-rows: auto 1fr; } }
/* The first line names what the yes is about, and is read before all others. */
.asked__name, .asked :deep(.about__row:first-child dd) { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); text-wrap: balance; }
.asked :deep(.about__row:first-child) { grid-template-columns: minmax(0, 1fr); padding-block-end: var(--space-3); }
/* No box in the box. */
.asked, .steps { --box-inset: 0px; --box-ground: transparent; --table-ground: transparent; }
.steps :deep(.rows) { background: none; }
.answers { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.answers__yours { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.digest { font-size: var(--type-1); overflow-wrap: anywhere; }
.way { display: inline-flex; align-items: center; min-height: 40px; padding-inline: var(--space-3); font-size: var(--type-1); font-weight: 500; color: var(--text); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
</style>
