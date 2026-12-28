<script setup>
/* All the work of the plans in force on its months and in its order: what is late, what is held up, what waits for what. */
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RoadmapBars from '../../../components/strategy/plans/RoadmapBars.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import WorkLines from '../../../components/strategy/plans/WorkLines.vue';
import { computed } from 'vue';
import { planAt } from '../../../lib/strategy/plans.js';
import { useI18n } from '../../../i18n/index.js';
import { useRoute, useRouter } from 'vue-router';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const word = (key, values) => t(`strategy.plans.work.${key}`, values);
const read = useStrategyResource((ask) => ask('/initiatives'));

const IS = {
    all: () => true,
    late: (one) => one.is_late || one.milestones.some(({ is_late: late }) => late),
    held: (one) => one.step.state.value === 'held_up' || one.conflicts.length > 0,
    open: (one) => !['done', 'dropped'].includes(one.step.state.value),
};
const which = computed(() => (IS[route.query.which] ? route.query.which : 'all'));
const choices = computed(() => Object.keys(IS).map((value) => ({ value, label: word(`which.${value}`) })));
const choose = (value) => router.replace({ path: route.path, query: { ...route.query, which: value === 'all' ? undefined : value } });
const plans = computed(() => (read.data.value?.data ?? []).map((one) => ({ ...one, shown: one.roadmap.lines.filter(IS[which.value]) })));
</script>

<template>
  <StrategyPage :title="t('strategy.plans.pages.initiatives')" :subtitle="word('pageSubtitle')">
    <CenterRegion v-if="read.data.value === null || plans.length === 0" :title="word('title')" :resource="read">
      <NothingYet :text="word('noPlans')" /><OpenableLink class="way" to="/strategy/plans">{{ t('strategy.plans.toPlans') }}</OpenableLink>
    </CenterRegion>
    <template v-else>
      <SegmentedTabs :model-value="which" :options="choices" :aria-label="word('which.label')" @update:model-value="choose" />
      <CenterRegion v-for="one in plans" :key="one.plan.id" :title="one.plan.name" :is-empty="() => one.shown.length === 0" :empty="word(which === 'all' ? 'none' : 'noneOfThese')" :withheld="one.roadmap.withheld > 0">
        <template #actions><OpenableLink class="way" :to="planAt(one.plan.id, { tab: 'work' })" :aria-label="t('strategy.plans.toPlanOf', { name: one.plan.name })">{{ t('strategy.plans.toPlan') }}</OpenableLink></template>
        <div class="work">
          <RoadmapBars :lines="one.shown" :today="one.roadmap.today" />
          <WorkLines :lines="one.shown" :themes="one.themes" />
        </div>
      </CenterRegion>
    </template>
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.work { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
</style>
