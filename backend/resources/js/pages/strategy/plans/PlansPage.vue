<script setup>
/* The plans of a company: what is in force and what is being written, beginning one or having one drafted from a question, and laying ways beside one another. */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PlanRows from '../../../components/strategy/plans/PlanRows.vue';
import PlansCompared from '../../../components/strategy/plans/PlansCompared.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { PLAN_STATES, planAt } from '../../../lib/strategy/plans.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { usePlanForms } from '../../../composables/usePlanForms.js';
import { useRoute, useRouter } from 'vue-router';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const word = (key, values) => t(`strategy.plans.list.${key}`, values);
const mayPrepare = computed(() => auth.can('strategy.prepare'));

const plans = useStrategyList((ask, params) => ask('/plans', params), ['state', 'words']);
const states = computed(() => [{ value: '', label: word('anyState') }, ...PLAN_STATES.map((value) => ({ value, label: t(`strategy.plans.list.states.${value}`) }))]);
const forms = usePlanForms(() => null, () => {});
const go = (answer) => router.push(planAt(answer.data.id));

/** Which plans lie beside one another stands in the address, so that it can be sent to whoever decides. */
const chosen = computed(() => [...new Set(String(route.query.compare ?? '').split(',').filter((one) => /^\d+$/.test(one)))].slice(0, 4));
const compared = useStrategyResource((ask) => ask('/plan-comparison', { plans: chosen.value }), { ready: () => chosen.value.length > 1, also: () => chosen.value.join() });
const choice = useDialog(() => {});
const beside = () => choice.ask({
    title: word('compareTitle'), body: word('compareBody'), action: word('compare'), held: { plans: chosen.value },
    fields: [{ key: 'plans', type: 'several', label: word('which'), required: true, options: plans.rows.value.map(({ id, name }) => ({ value: String(id), label: name })) }],
    send: async (body) => { await router.replace({ path: route.path, query: { ...route.query, compare: body.plans.slice(0, 4).join() } }); return {}; },
});
const alone = () => router.replace({ path: route.path, query: { ...route.query, compare: undefined } });
</script>

<template>
  <StrategyPage :title="t('strategy.plans.pages.plans')" :subtitle="word('subtitle')">
    <template v-if="mayPrepare" #actions>
      <UiButton :loading="forms.dialog.opening.value === 'question'" @click="forms.question(go)">{{ word('question') }}</UiButton>
      <UiButton variant="primary" :loading="forms.dialog.opening.value === 'begin'" @click="forms.begin(plans.rows.value.filter((one) => one.state.value !== 'ended'), go)">{{ word('begin') }}</UiButton>
    </template>

    <CenterRegion v-if="chosen.length > 1" :title="t('strategy.plans.compare.title')" :resource="compared">
      <template #actions><UiButton size="sm" @click="alone">{{ word('closeCompare') }}</UiButton></template>
      <PlansCompared :compared="compared.data.value.data" />
    </CenterRegion>

    <CenterRegion quiet :title="word('title')" :resource="plans.resource">
      <template v-if="plans.rows.value.length > 1" #actions><UiButton size="sm" @click="beside">{{ word('compare') }}</UiButton></template>
      <FilterBar class="filters">
        <SearchField id="plans-words" :label="word('search')" :model-value="plans.filters.value.words" @update:model-value="plans.set({ words: $event })" />
        <UiField :label="word('state')" for-id="plans-state"><UiSelect id="plans-state" :options="states" :model-value="plans.filters.value.state" @update:model-value="plans.set({ state: $event })" /></UiField>
      </FilterBar>
      <PlanRows v-if="plans.rows.value.length > 0" :plans="plans.rows.value" />
      <NothingYet v-else :text="word(plans.isNarrowed.value ? 'noneFound' : 'none')" />
      <TablePager v-if="plans.meta.value?.last_page > 1" :meta="plans.meta.value" :per-page-options="[plans.meta.value.per_page]" @page="plans.set({ page: $event })" />
    </CenterRegion>
    <LegalDialog :dialog="forms.dialog" />
    <LegalDialog :dialog="choice" />
  </StrategyPage>
</template>

<style scoped>
.filters { margin-block-end: var(--space-3); }
</style>
