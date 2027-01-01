<script setup>
/*
 * One incident from the first sign to its result. What was found leads, with its figure and its own days; beside it on lime what it waits for and
 * the act that moves it on. Then the ways, or the chosen one at work; what speaks for it and against it; and folded, with how much there is of it,
 * what is looked up.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import HangsOnPlans from '../../../components/strategy/HangsOnPlans.vue';
import IncidentBeside from '../../../components/strategy/guard/IncidentBeside.vue';
import IncidentFindings from '../../../components/strategy/guard/IncidentFindings.vue';
import IncidentHistory from '../../../components/strategy/guard/IncidentHistory.vue';
import IncidentLead from '../../../components/strategy/guard/IncidentLead.vue';
import IncidentNext from '../../../components/strategy/guard/IncidentNext.vue';
import IncidentParts from '../../../components/strategy/guard/IncidentParts.vue';
import IncidentTold from '../../../components/strategy/guard/IncidentTold.vue';
import IncidentWays from '../../../components/strategy/guard/IncidentWays.vue';
import IncidentWhy from '../../../components/strategy/guard/IncidentWhy.vue';
import PageBody from '../../../components/PageBody.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import RemedyWork from '../../../components/strategy/guard/RemedyWork.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StateBlock from '../../../components/StateBlock.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import { chosenOf, isLive, nextWay } from '../../../lib/strategy/incidents.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useIncidentActs } from '../../../composables/useIncidentActs.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, tn, locale } = useI18n();
const route = useRoute();
const word = (key, values) => t(`strategy.guard.incident.${key}`, values);
const id = computed((before) => (route.name === 'strategy.incident' || !before ? Number(route.params.incident) : before));
const read = useStrategyResource((ask) => ask(`/guard/incidents/${id.value}`), { also: () => id.value });
const incident = computed(() => read.data.value?.data ?? null);
const can = useIncidentActs(() => incident.value);
const quiet = computed(() => can.acts.value.filter(({ main }) => !main));
const isNarrow = useNarrow('row');

const chosen = computed(() => chosenOf(incident.value));
/** Beside each other in full where one is to be chosen now and there is room for them; in a hand they are named on lime already. */
const waysAreFolded = computed(() => incident.value.remedies.length > 0 && (chosen.value.length > 0 || !isLive(incident.value) || isNarrow.value));
const told = computed(() => (isLive(incident.value) ? nextWay(incident.value)?.id ?? null : null));
const hasBeside = computed(() => incident.value.connected.length > 0);
const hasClues = computed(() => incident.value.diagnosis.clues.length > 0 || incident.value.diagnosis.withheld > 0);
const isSeenByOthers = computed(() => incident.value.also_seen_by?.length > 0 || incident.value.parts_withheld > 0);
const about = computed(() => [
    sentenceOf(incident.value.guardian_name, locale.value),
    incident.value.holder ? word('heldBy', { name: incident.value.holder.name }) : isLive(incident.value) ? word('heldByNobody') : null,
    incident.value.state === 'taken' ? `${word('urgency')}: ${sentenceOf(incident.value.urgency_said, locale.value)}` : null,
].filter(Boolean));
</script>

<template>
  <StateBlock v-if="read.error.value?.status === 404" state="empty" page :title="word('missing')" :body="word('missingBody')" :retryable="false" />
  <ResourceState v-else page :resource="read" :rows="8">
    <template #coming="{ state: comes, closed, again }"><PageBody><PageComing :state="comes" :told="closed" form="step" :wide="8" :rows="[200, 200]" words @retry="again" /></PageBody></template>
    <StrategyPage v-if="incident" :title="sentenceOf(incident.title, locale)" :subtitle="about">
      <template v-if="quiet.length > 0 && !isNarrow" #actions><DecisionBar :acts="quiet" :act="can.act" @done="read.load()" /></template>
      <Gripping form="step" :wide="8" :rows="[200, 200]">
        <template #lead="{ grips }"><IncidentLead :incident="incident" :grips="grips" /></template>
        <template #beside="{ grips }"><IncidentNext :incident="incident" :can="can" :grips="grips" @done="read.load()" /></template>
      </Gripping>
      <RemedyWork v-if="chosen.length > 0" :remedies="chosen" :told="told" @done="read.load()" />
      <IncidentWays v-else-if="!waysAreFolded" :incident="incident" :can="can" @done="read.load()" />
      <div class="reasons" :class="{ 'is-alone': !hasBeside || !hasClues }">
        <IncidentWhy v-if="hasClues || !hasBeside" :diagnosis="incident.diagnosis" />
        <IncidentBeside v-if="hasBeside" :incident="incident" :note="hasClues ? null : word('whyNone')" />
      </div>
      <IncidentParts v-if="isSeenByOthers" :incident="incident" />
      <div class="more">
        <FoldedPart v-if="waysAreFolded" :label="word('otherWays')" :says="tn('strategy.guard.incident.waysBeside', incident.remedies.length)"><IncidentWays bare :incident="incident" :can="can" @done="read.load()" /></FoldedPart>
        <FoldedPart :label="word('findings')" :says="tn('strategy.guard.incident.findingsKept', incident.findings.length)"><IncidentFindings :incident="incident" /></FoldedPart>
        <FoldedPart :label="word('history')" :says="tn('strategy.guard.incident.stepsKept', incident.history.length)"><IncidentHistory :incident="incident" /></FoldedPart>
        <FoldedPart :label="word('told')" :says="word('toldSays')"><IncidentTold :incident="incident" /></FoldedPart>
      </div>
      <HangsOnPlans
        kind="guard.incident" :record="incident.id" :plans="incident.plans" :withheld="incident.plans_withheld"
        :note="word('plansNote')" @done="read.load()"
      />
      <DecisionBar v-if="quiet.length > 0 && isNarrow" :acts="quiet" :act="can.act" @done="read.load()" />
    </StrategyPage>
  </ResourceState>
</template>

<style scoped>
.reasons, .more { display: grid; gap: var(--space-2); min-width: 0; }
@media (min-width: 1180px) { .reasons:not(.is-alone) { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); align-items: start; } }
</style>
