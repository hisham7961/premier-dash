<script setup>
/*
 * One meeting: the question in view of everybody it concerns. While it is asked or held the page reads again by
 * itself; one that could not be held says so and can be called again.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import BoardAnswer from '../../../components/strategy/board/BoardAnswer.vue';
import BoardFacts from '../../../components/strategy/board/BoardFacts.vue';
import BoardOpenPoints from '../../../components/strategy/board/BoardOpenPoints.vue';
import BoardVoices from '../../../components/strategy/board/BoardVoices.vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import DecisionContent from '../../../components/strategy/board/DecisionContent.vue';
import FactList from '../../../components/legal/FactList.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { decisionAt, isUnderWay, sessionAt, SESSION_TONES, titleOf, saidToTheReader } from '../../../lib/strategy/board.js';
import { formatDateTime } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useBoardForms, useBoardMaterial } from '../../../composables/useBoardForms.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.board.session.${key}`, values);

const id = computed((before) => (route.name === 'strategy.boardSession' || !before ? route.params.session : before));
const read = useStrategyResource((ask) => ask(`/board-sessions/${id.value}`), { also: () => id.value });
const one = computed(() => saidToTheReader(read.data.value?.data ?? null, t('strategy.board.leaveIt')));
const again = () => read.load();
useWhileUnderWay(() => isUnderWay(one.value), again);

const mayPrepare = computed(() => auth.can('strategy.prepare'));
const material = useBoardMaterial(() => mayPrepare.value);
const forms = useBoardForms(material);
const when = (value) => (value ? formatDateTime(value, locale.value) : null);
const facts = computed(() => [
    { key: 'decision', label: word('decision'), value: titleOf(one.value.decision, locale.value), to: decisionAt(one.value.decision_id) },
    { key: 'because', label: word('because'), value: sentenceOf(one.value.because_name, locale.value), sentence: true },
    { key: 'called', label: word('called'), value: one.value.called_by ? word('calledBy', { who: asWritten(one.value.called_by.name), when: when(one.value.called_at) }) : when(one.value.called_at), sentence: true },
    { key: 'finished', label: word('finished'), value: one.value.state === 'heard' ? when(one.value.finished_at) : null, sentence: true },
]);
/** One that failed, or that was about other words than stand there now, is called once more. */
const acts = computed(() => (mayPrepare.value && one.value.decision.state === 'under_review' && (one.value.state === 'failed' || (one.value.state === 'heard' && !one.value.asks_the_same_still))
    ? [{ key: 'sessions', label: t('strategy.board.decision.convokeAgain'), main: true, said: t('strategy.board.decision.convoked') }] : []));
const act = () => center.post(`/decisions/${one.value.decision_id}/sessions`);
const done = (answer) => (answer?.data?.id ? router.push(sessionAt(answer.data.id)) : again());

const TABS = ['answer', 'voices', 'facts', 'open', 'question'];
const tab = computed(() => (TABS.includes(route.query.tab) ? route.query.tab : 'answer'));
const tabs = computed(() => TABS.map((value) => ({ value, label: word(`tabs.${value}`) })));
const at = (name) => ({ query: { ...(route.query.entity ? { entity: route.query.entity } : {}), ...(name === 'answer' ? {} : { tab: name }) } });
</script>

<template>
  <RecordState page :resource="read" :title="word('missing')" :body="word('missingBody')">
    <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed" form="step" :wide="7" :rows="[332, 243]" words @retry="again" /></template>
    <StrategyPage v-if="one" :title="titleOf(one.decision, locale)" :subtitle="sentenceOf(one.decision.kind_name, locale)">
      <template #actions><StatusChip :tone="SESSION_TONES[one.state]" :label="sentenceOf(one.state_name, locale)" /></template>
      <AlertBanner v-if="isUnderWay(one)" tone="info" :title="word('underWay')" :body="word('underWayBody')" />
      <AlertBanner v-else-if="one.state === 'failed'" :title="word('failed')" :body="word('failedBody')" />
      <AlertBanner v-else-if="!one.asks_the_same_still" :title="word('older')" :body="word('olderBody')" />
      <DecisionBar v-if="one.state !== 'heard' || tab !== 'answer'" :acts="acts" :act="act" :about="titleOf(one.decision, locale)" @done="done" />
      <template v-if="one.state === 'heard'">
        <div class="tabs"><SegmentedTabs :options="tabs" :model-value="tab" :aria-label="word('view')" @update:model-value="router.replace(at($event))" /></div>
        <BoardAnswer v-if="tab === 'answer'" :session="one" :may-prepare="mayPrepare" @done="again" @open="router.replace(at($event))"><template #acts><DecisionBar :acts="acts" :act="act" :about="titleOf(one.decision, locale)" @done="done" /></template><template #about><FactList :facts="facts" /></template></BoardAnswer>
        <BoardVoices v-else-if="tab === 'voices'" :session="one" @done="again" />
        <BoardFacts v-else-if="tab === 'facts'" :session="one" />
        <BoardOpenPoints v-else-if="tab === 'open'" :session="one" :forms="forms" :may-prepare="mayPrepare" @done="again" />
        <DecisionContent v-else :version="one.version" :material="material" />
      </template>
      <DecisionContent v-else :version="one.version" :material="material" />
      <!-- What it came to is read first, and who called it when below. Beside the answer it stands with what comes next. -->
      <CenterRegion v-if="one.state !== 'heard' || tab !== 'answer' || !one.result" :title="word('about')"><FactList :facts="facts" /></CenterRegion>
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.tabs { max-width: 100%; overflow-x: auto; }
</style>
