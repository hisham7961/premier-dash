<script setup>
/*
 * Everything the plans in force want. All key results stand on one way on black, those that are late apart; beside them the one farthest from
 * where it should be. Under them each goal has its line, one plan after the other.
 */
import { computed } from 'vue';
import FarthestBehind from '../../../components/strategy/plans/FarthestBehind.vue';
import GoalLines from '../../../components/strategy/plans/GoalLines.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import ResultsRun from '../../../components/strategy/plans/ResultsRun.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import { farthestBehind, planAt } from '../../../lib/strategy/plans.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t } = useI18n();
const word = (key, values) => t(`strategy.plans.goals.${key}`, values);
const read = useStrategyResource((ask) => ask('/objectives'));
const plans = computed(() => read.data.value?.data ?? []);
/** The same key can stand in two plans. */
const lines = computed(() => plans.value.flatMap(({ plan, scorecard }) => scorecard.lines.map((line) => ({ ...line, objective_key: `${plan.id}/${line.objective_key}` }))));
const farthest = computed(() => farthestBehind(lines.value));
</script>

<template>
  <StrategyPage :title="t('strategy.plans.pages.objectives')" :subtitle="word('pageSubtitle')">
    <ResourceState :resource="read" :rows="8">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" :rows="[320]" @retry="again" /></template>
      <div class="wants">
        <Tile v-if="plans.length === 0" rank="lead" :title="word('title')" :wide="12"><NothingYet :text="word('noPlans')" /><OpenableLink class="way" to="/strategy/plans">{{ t('strategy.plans.toPlans') }}</OpenableLink></Tile>
        <template v-else>
          <Gripping v-if="farthest" form="step" :rows="[300]">
            <template #lead="{ grips }"><Tile rank="lead" :title="word('title')" :wide="8" :grips="grips"><ResultsRun :lines="lines" /></Tile></template>
            <template #beside="{ grips }"><FarthestBehind :line="farthest" :grips="grips" /></template>
          </Gripping>
          <Tile v-else-if="lines.length > 0" rank="lead" :title="word('title')" :wide="12"><ResultsRun :lines="lines" /></Tile>
          <Tile v-for="one in plans" :key="one.plan.id" :title="one.plan.name" :wide="12">
            <template #acts><OpenableLink class="way" :to="planAt(one.plan.id, { tab: 'goals' })" :aria-label="t('strategy.plans.toPlanOf', { name: one.plan.name })">{{ t('strategy.plans.toPlan') }}</OpenableLink></template>
            <p v-if="one.scorecard.withheld > 0" class="wants__note">{{ t('strategy.parts.region.withheld') }}</p>
            <NothingYet v-if="one.objectives.length === 0" :text="word('none')" />
            <GoalLines v-else :objectives="one.objectives" :scorecard="one.scorecard" :evidence-at="(line) => `/plans/${one.plan.id}/evidence?key=${line.key}&version=${one.plan.version}`" />
          </Tile>
        </template>
      </div>
    </ResourceState>
  </StrategyPage>
</template>

<style scoped>
.wants { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.wants > :nth-child(n) { grid-column: 1 / -1; }
.wants__note { margin: 0 0 var(--space-3); font-size: var(--type-1); color: var(--text-3); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); text-decoration: underline; text-underline-offset: 0.3em; }
</style>
