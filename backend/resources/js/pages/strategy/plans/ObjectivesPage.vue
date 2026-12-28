<script setup>
/* Everything the plans in force want, one plan after the other: each goal with where it stands today, on its way to what is wanted. */
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import GoalLines from '../../../components/strategy/plans/GoalLines.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import { computed } from 'vue';
import { planAt } from '../../../lib/strategy/plans.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t } = useI18n();
const word = (key, values) => t(`strategy.plans.goals.${key}`, values);
const read = useStrategyResource((ask) => ask('/objectives'));
const plans = computed(() => read.data.value?.data ?? []);
</script>

<template>
  <StrategyPage :title="t('strategy.plans.pages.objectives')" :subtitle="word('pageSubtitle')">
    <CenterRegion v-if="read.data.value === null || plans.length === 0" :title="word('title')" :resource="read">
      <NothingYet :text="word('noPlans')" /><OpenableLink class="way" to="/strategy/plans">{{ t('strategy.plans.toPlans') }}</OpenableLink>
    </CenterRegion>
    <CenterRegion v-for="one in plans" v-else :key="one.plan.id" :title="one.plan.name" :is-empty="() => one.objectives.length === 0" :empty="word('none')" :withheld="one.scorecard.withheld > 0">
      <template #actions><OpenableLink class="way" :to="planAt(one.plan.id, { tab: 'goals' })" :aria-label="t('strategy.plans.toPlanOf', { name: one.plan.name })">{{ t('strategy.plans.toPlan') }}</OpenableLink></template>
      <GoalLines :objectives="one.objectives" :scorecard="one.scorecard" :evidence-at="(line) => `/plans/${one.plan.id}/evidence?key=${line.key}&version=${one.plan.version}`" />
    </CenterRegion>
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
</style>
