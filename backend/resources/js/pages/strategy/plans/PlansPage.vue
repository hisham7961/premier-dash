<script setup>
/*
 * The plans of a company: the one in force leads with how its key results stand and what of it waits for an answer, then all of them along the
 * same time, narrowed by a press. Two to four of them
 * are laid beside one another above the list, and one is begun or drafted from a question.
 */
import { computed } from 'vue';
import CenterRegister from '../../../components/strategy/CenterRegister.vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import PlansCompared from '../../../components/strategy/plans/PlansCompared.vue';
import PlansInTime from '../../../components/strategy/plans/PlansInTime.vue';
import ResultsBar from '../../../components/strategy/plans/ResultsBar.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import { PLAN_STATES, planAt } from '../../../lib/strategy/plans.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useComing } from '../../../composables/useComing.js';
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
const isComing = useComing(plans.resource);
const lenses = computed(() => [{ key: 'all', label: word('anyState') }, ...PLAN_STATES.map((key) => ({ key, label: t(`strategy.plans.list.states.${key}`) }))]);
const forms = usePlanForms(() => null, () => {});
const go = (answer) => router.push(planAt(answer.data.id));

/** The plan in force leads, while the list is not narrowed to others. What of it waits for an answer stands beside it. */
const running = computed(() => (chosen.value.length > 1 ? null : plans.rows.value.find((one) => one.state.value === 'in_force') ?? null));
const mayAnswer = computed(() => auth.can('strategy.approve'));
const asks = computed(() => {
    const { id, waiting_version: waiting, has_open_review: review } = running.value;
    const toReview = { to: planAt(id, { tab: 'reviews' }), says: word('toReview') };
    if (waiting) return { title: t('strategy.plans.top.forApproval', { n: waiting }), to: planAt(id, { version: waiting }), says: word('toWaiting'), also: review ? toReview : null };

    return review ? { title: word('review'), ...toReview } : null;
});

/** Which plans lie beside one another stands in the address, so that it can be sent to whoever decides. */
const chosen = computed(() => [...new Set(String(route.query.compare ?? '').split(',').filter((one) => /^\d+$/.test(one)))].slice(0, 4));
const compared = useStrategyResource((ask) => ask('/plan-comparison', { plans: chosen.value }), { ready: () => chosen.value.length > 1, also: () => chosen.value.join() });
const choice = useDialog(() => {});
const beside = () => choice.ask({
    title: word('compareTitle'), body: word('compareBody'), action: word('compare'), said: null, held: { plans: chosen.value },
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

    <Gripping v-if="running" form="step" :rows="[230]">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="word('running')" :to="planAt(running.id)" :wide="8" :grips="asks ? grips : {}">
          <p class="running__name"><bdi>{{ running.name }}</bdi></p>
          <p v-if="running.shown?.summary" class="running__for"><bdi>{{ running.shown.summary }}</bdi></p>
          <ResultsBar v-if="running.results?.length > 0" class="running__stands" tall :results="running.results" />
        </Tile>
      </template>
      <template v-if="asks" #beside="{ grips }">
        <Tile :rank="mayAnswer ? 'signal' : null" :hue="mayAnswer ? null : 'amber'" :title="asks.title" :wide="4" :grips="grips">
          <p class="running__asks"><bdi>{{ running.name }}</bdi></p>
          <OpenableLink class="running__way" :to="asks.to">{{ asks.says }}</OpenableLink>
          <OpenableLink v-if="asks.also" class="running__way" :to="asks.also.to">{{ asks.also.says }}</OpenableLink>
        </Tile>
      </template>
    </Gripping>
    <PageComing v-else-if="isComing && chosen.length < 2" state="loading" form="lead" :rows="[340]" />

    <CenterRegister opening="line" :label="word('title')" :list="plans" :lenses="lenses" :on="plans.filters.value.state || 'all'" :per-page="[plans.meta.value?.per_page ?? 25]" @lens="plans.set({ state: $event === 'all' ? '' : $event })">
      <template v-if="plans.rows.value.length > 1" #acts><UiButton size="sm" @click="beside">{{ word('compare') }}</UiButton></template>
      <template #bar><FilterBar><SearchField id="plans-words" :label="word('search')" :model-value="plans.filters.value.words" @update:model-value="plans.set({ words: $event })" /></FilterBar></template>
      <PlansInTime v-if="plans.rows.value.length > 0" :plans="plans.rows.value" />
      <NothingYet v-else :text="word(plans.isNarrowed.value ? 'noneFound' : 'none')" />
    </CenterRegister>
    <LegalDialog :dialog="forms.dialog" />
    <LegalDialog :dialog="choice" />
  </StrategyPage>
</template>

<style scoped>
.running__name { margin: 0; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-lead); overflow-wrap: anywhere; }
.running__for { margin: var(--space-2) 0 0; max-width: 60ch; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.running__stands { margin-block-start: auto; padding-block-start: var(--space-5); }
.running__asks { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-word); overflow-wrap: anywhere; }
.running__way { display: inline-flex; align-items: center; min-block-size: 44px; font-size: var(--type-2); font-weight: var(--weight-lead); color: inherit; text-decoration: underline; text-underline-offset: 0.3em; }
.running__asks + .running__way { margin-block-start: auto; }
</style>
