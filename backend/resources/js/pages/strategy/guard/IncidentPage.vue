<script setup>
/*
 * One incident from the first sign to its result: what was found, what moved with it, what can be done
 * and what came of it, on one page.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import HangsOnPlans from '../../../components/strategy/HangsOnPlans.vue';
import IncidentCourse from '../../../components/strategy/guard/IncidentCourse.vue';
import IncidentFacts from '../../../components/strategy/guard/IncidentFacts.vue';
import IncidentFindings from '../../../components/strategy/guard/IncidentFindings.vue';
import IncidentHistory from '../../../components/strategy/guard/IncidentHistory.vue';
import IncidentParts from '../../../components/strategy/guard/IncidentParts.vue';
import IncidentWays from '../../../components/strategy/guard/IncidentWays.vue';
import IncidentWhy from '../../../components/strategy/guard/IncidentWhy.vue';
import RemedyWork from '../../../components/strategy/guard/RemedyWork.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StateBlock from '../../../components/StateBlock.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const route = useRoute();
const id = computed((before) => (route.name === 'strategy.incident' || !before ? Number(route.params.incident) : before));
const read = useStrategyResource((ask) => ask(`/guard/incidents/${id.value}`), { also: () => id.value });
const incident = computed(() => read.data.value?.data ?? null);
const chosen = computed(() => incident.value.remedies.filter(({ state, weight }) => state !== 'offered' && weight !== 'nothing'));
</script>

<template>
  <StateBlock v-if="read.error.value?.status === 404" state="empty" page :title="t('strategy.guard.incident.missing')" :body="t('strategy.guard.incident.missingBody')" :retryable="false" />
  <ResourceState v-else page :resource="read" :rows="8">
    <StrategyPage v-if="incident" :title="sentenceOf(incident.title, locale)">
      <IncidentFacts :incident="incident" @done="read.load()" />
      <IncidentParts v-if="incident.also_seen_by?.length > 0 || incident.parts_withheld > 0" :incident="incident" />
      <RemedyWork v-if="chosen.length > 0" :remedies="chosen" @done="read.load()" />
      <IncidentCourse :incident="incident.id" />
      <IncidentWhy :diagnosis="incident.diagnosis" />
      <IncidentWays :incident="incident" @done="read.load()" />
      <HangsOnPlans
        kind="guard.incident" :record="incident.id" :plans="incident.plans" :withheld="incident.plans_withheld"
        :note="t('strategy.guard.incident.plansNote')" @done="read.load()"
      />
      <IncidentFindings :incident="incident" />
      <IncidentHistory :incident="incident" />
    </StrategyPage>
  </ResourceState>
</template>
