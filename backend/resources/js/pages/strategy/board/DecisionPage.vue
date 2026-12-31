<script setup>
/*
 * One question of the company: where it stands and what can be done, what is weighed and chosen, what the board
 * came to, the work and the outcome, its versions, and all that happened to it. Nothing handed in is ever changed.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import DecisionContent from '../../../components/strategy/board/DecisionContent.vue';
import DecisionHearings from '../../../components/strategy/board/DecisionHearings.vue';
import DecisionHistory from '../../../components/strategy/board/DecisionHistory.vue';
import DecisionStanding from '../../../components/strategy/board/DecisionStanding.vue';
import DecisionVersions from '../../../components/strategy/board/DecisionVersions.vue';
import DecisionWork from '../../../components/strategy/board/DecisionWork.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import WhoWorksOn from '../../../components/workforce/shared/WhoWorksOn.vue';
import { isUnderWay, mayBeWritten, titleOf, saidToTheReader } from '../../../lib/strategy/board.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useBoardForms, useBoardMaterial } from '../../../composables/useBoardForms.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const word = (key) => t(`strategy.board.decision.${key}`);

const id = computed((before) => (route.name === 'strategy.decision' || !before ? route.params.decision : before));
const read = useStrategyResource((ask) => ask(`/decisions/${id.value}`), { also: () => id.value });
const one = computed(() => saidToTheReader(read.data.value?.data ?? null, t('strategy.board.leaveIt')));
const again = () => read.load();
useWhileUnderWay(() => one.value?.sessions.some(isUnderWay) ?? false, again);

const mayPrepare = computed(() => auth.can('strategy.prepare'));
const mayWrite = computed(() => mayPrepare.value && one.value !== null && mayBeWritten(one.value));
const material = useBoardMaterial(() => mayPrepare.value);
const forms = useBoardForms(material);
const center = useStrategyApi();
const dialog = useDialog(again);

/** The form of a name about this one. An option that names evidence brings its words along. */
const ask = (name, ...about) => dialog.ask(async () => {
    if (name === 'task') return forms.task(`/decisions/${one.value.id}/tasks`);
    if (name !== 'option' || !(about[0]?.evidence_ids?.length > 0)) return forms[name](one.value, ...about);
    const known = (await center.get(`/decisions/${one.value.id}/evidence`)).data;

    return forms.option(one.value, about[0], known.rows);
}, name);
/** A meeting that was called is read where it is held. */
const done = (answer) => { if (answer?.data?.decision_id) router.push({ path: `/strategy/war-room/${answer.data.id}` }); else again(); };

/** Once it was sent for approval, the choice and why lead the page. */
const isSaidAbove = computed(() => !['open', 'draft', 'under_review', 'reopened'].includes(one.value.state) && Boolean(one.value.version?.chosen));
const TABS = ['question', 'board', 'work', 'versions', 'history'];
const tab = computed(() => (TABS.includes(route.query.tab) ? route.query.tab : 'question'));
const tabs = computed(() => TABS.map((value) => ({ value, label: word(`tabs.${value}`) })));
const at = (name) => ({ query: { ...(route.query.entity ? { entity: route.query.entity } : {}), ...(name === 'question' ? {} : { tab: name }) } });
</script>

<template>
  <RecordState page :resource="read" :title="word('missing')" :body="word('missingBody')">
    <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed" form="step" :wide="7" :rows="[205, 218]" words @retry="again" /></template>
    <StrategyPage v-if="one" :title="titleOf(one, locale)" :subtitle="sentenceOf(one.kind_name, locale)">
      <DecisionStanding :one="one" :may-prepare="mayPrepare" :forms="forms" @ask="ask" @done="done" />
      <WhoWorksOn kind="decision" :which="one.id" />
      <div class="tabs"><SegmentedTabs :options="tabs" :model-value="tab" :aria-label="word('view')" @update:model-value="router.replace(at($event))" /></div>
      <DecisionContent v-if="tab === 'question'" :is-led="isSaidAbove" :version="one.version" :evidence="`/decisions/${one.id}/evidence`" :material="material" :may-write="mayWrite" @ask="ask" />
      <DecisionHearings v-else-if="tab === 'board'" :one="one" />
      <DecisionWork v-else-if="tab === 'work'" :one="one" :may-prepare="mayPrepare" @ask="ask" @done="again" />
      <DecisionVersions v-else-if="tab === 'versions'" :one="one" />
      <DecisionHistory v-else :steps="one.steps" />
      <LegalDialog :dialog="dialog" />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.tabs { max-width: 100%; overflow-x: auto; }
</style>
