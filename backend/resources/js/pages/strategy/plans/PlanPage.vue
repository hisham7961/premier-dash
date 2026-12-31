<script setup>
/*
 * One plan: the version that is shown with how it stands and what can be done with it, and beneath it what it is
 * about, its goals, its work, what it takes for granted, what was found since, what hangs on it, its versions.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PageBody from '../../../components/PageBody.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import WhoWorksOn from '../../../components/workforce/shared/WhoWorksOn.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PlanDoubts from '../../../components/strategy/plans/PlanDoubts.vue';
import PlanFrame from '../../../components/strategy/plans/PlanFrame.vue';
import PlanGoals from '../../../components/strategy/plans/PlanGoals.vue';
import PlanLinks from '../../../components/strategy/plans/PlanLinks.vue';
import PlanReviews from '../../../components/strategy/plans/PlanReviews.vue';
import PlanTop from '../../../components/strategy/plans/PlanTop.vue';
import PlanVersions from '../../../components/strategy/plans/PlanVersions.vue';
import PlanWork from '../../../components/strategy/plans/PlanWork.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StateBlock from '../../../components/StateBlock.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { usePlanForms } from '../../../composables/usePlanForms.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const id = computed((before) => route.params.plan ?? before);
const asked = computed((before) => (route.params.plan ? { version: /^\d+$/.test(route.query.version ?? '') ? route.query.version : undefined } : before));
const read = useStrategyResource((ask) => ask(`/plans/${id.value}`, asked.value), { also: () => [id.value, asked.value.version] });
const one = computed(() => read.data.value?.data ?? null);

/** Counts what was done here, so that what is asked for beside the plan is asked again as well. */
const turn = ref(0);
const again = () => { turn.value += 1; read.load(); };
/** How its goals stand leads the page and stands again in the part that is about them: it is asked for once. */
const scorecard = useStrategyResource((ask) => ask(`/plans/${one.value.id}/scorecard`, { version: one.value.version.version }), { ready: () => one.value !== null, also: () => [one.value?.id, one.value?.version.version, one.value?.version.revision, turn.value] });
const forms = usePlanForms(() => one.value, again);

const writes = computed(() => one.value.version.may.write);
const isInForce = computed(() => one.value.state.value === 'in_force' && one.value.version.state.value === 'in_force');
const notes = computed(() => isInForce.value && auth.can('strategy.prepare'));

const TABS = ['about', 'goals', 'work', 'doubts', 'reviews', 'links', 'versions'];
const tabs = computed(() => TABS.map((value) => ({ value, label: t(`strategy.plans.tabs.${value}`) })));
const tab = computed(() => (TABS.includes(route.query.tab) ? route.query.tab : 'about'));
const open = (value) => router.replace({ path: route.path, query: { ...route.query, tab: value === 'about' ? undefined : value } });
</script>

<template>
  <StateBlock v-if="read.error.value?.status === 404" state="empty" page :title="t('strategy.plans.missing')" :body="t('strategy.plans.missingBody')" :retryable="false" />
  <ResourceState v-else page :resource="read">
    <template #coming="{ state: comes, closed, again }"><PageBody><PageComing :state="comes" :told="closed" form="step" :wide="8" :rows="[300, 150]" words @retry="again" /></PageBody></template>
    <StrategyPage v-if="one" :title="one.version.name">
      <PlanTop :plan="one" :scorecard="scorecard" :leads="['about', 'goals'].includes(tab)" @done="again" />
      <WhoWorksOn kind="plan" :which="one.id" />
      <SegmentedTabs :model-value="tab" :options="tabs" :aria-label="t('strategy.plans.tabs.label')" @update:model-value="open" />
      <PlanFrame v-if="tab === 'about'" :plan="one" :forms="writes ? forms : null" />
      <PlanGoals v-else-if="tab === 'goals'" :plan="one" :forms="forms" :writes="writes" :notes="notes" :scorecard="scorecard" />
      <PlanWork v-else-if="tab === 'work'" :plan="one" :forms="forms" :writes="writes" :notes="notes" :gives="notes" :turn="turn" />
      <PlanDoubts v-else-if="tab === 'doubts'" :plan="one" :forms="writes ? forms : null" />
      <PlanReviews v-else-if="tab === 'reviews'" :plan="one" @done="again" />
      <PlanLinks v-else-if="tab === 'links'" :plan="one" :forms="forms" :turn="turn" />
      <PlanVersions v-else :plan="one" />
      <LegalDialog :dialog="forms.dialog" />
    </StrategyPage>
  </ResourceState>
</template>
