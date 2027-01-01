<script setup>
/*
 * The analyses a company keeps: the one that wants a hand on lime, the others by the shape of their kind with a dot for each point, and under them the
 * seven kinds as shapes that begin one.
 */
import { computed } from 'vue';
import AnalysisFirst from '../../../components/strategy/plans/AnalysisFirst.vue';
import AnalysisKinds from '../../../components/strategy/plans/AnalysisKinds.vue';
import AnalysisRows from '../../../components/strategy/plans/AnalysisRows.vue';
import BarField from '../../../components/frame/BarField.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingHere from '../../../components/strategy/NothingHere.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { analysisAt, KINDS } from '../../../lib/strategy/plans.js';
import { firstAnalysis } from '../../../lib/strategy/analyses.js';
import { useAnalysisForms } from '../../../composables/useAnalysisForms.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useRouter } from 'vue-router';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const word = (key, values) => t(`strategy.plans.studies.${key}`, values);
const mayPrepare = computed(() => auth.can('strategy.prepare'));

const list = useStrategyList((ask, params) => ask('/analyses', params), ['kind', 'state'], { opens: { state: 'all' } });
const plans = useStrategyResource((ask) => ask('/plans'), { ready: () => mayPrepare.value });
const kinds = computed(() => [{ value: '', label: word('anyKind') }, ...KINDS.map((value) => ({ value, label: t(`strategy.plans.kinds.${value}.name`) }))]);
const states = computed(() => [{ value: '', label: word('live') }, { value: 'ended', label: word('ended') }, { value: 'all', label: t('strategy.parts.region.everything') }]);
const forms = useAnalysisForms(() => list.resource.load());
/** Begun from the head it is of the kind the list shows, from a kind it is of that one. */
const begin = (kind = list.filters.value.kind) => forms.open((plans.data.value?.data ?? []).filter(({ state }) => ['draft', 'in_force'].includes(state.value)), (answer) => router.push(analysisAt(answer.data.id)), { kind });

/** An analysis that is still empty waits only for a reader who may write into it. */
const wants = computed(() => {
    const first = firstAnalysis(list.rows.value);

    return first && (mayPrepare.value || first.suggested > 0) ? first : null;
});
const others = computed(() => list.rows.value.filter((one) => one !== wants.value));
/** In a hand the bar holds three choices, so what begins an analysis stands in the head of the rows; while they come nothing keeps a row for it that would go again. */
const narrow = useNarrow('row');
const isInHead = computed(() => mayPrepare.value && narrow.value && !list.isFirst.value && ((list.resource.data.value === null && !list.resource.error.value) || others.value.length > 0));
const pages = computed(() => (list.meta.value?.last_page > 1 ? list.meta.value : null));
</script>

<template>
  <StrategyPage :title="t('strategy.plans.pages.analyses')" :subtitle="word('subtitle')">
    <template v-if="mayPrepare && !isInHead" #actions><UiButton variant="primary" @click="begin()">{{ word('begin') }}</UiButton></template>
    <template v-if="!list.isFirst.value">
      <BarField :label="word('kind')"><UiSelect id="analyses-kind" :options="kinds" :model-value="list.filters.value.kind" @update:model-value="list.set({ kind: $event })" /></BarField>
      <BarField :label="word('state')"><UiSelect id="analyses-state" :options="states" :model-value="list.filters.value.state" @update:model-value="list.set({ state: $event })" /></BarField>
    </template>
    <template v-if="list.isFirst.value">
      <NothingYet :text="word('none')" :means="word('subtitle')" leads />
      <AnalysisKinds :begin="mayPrepare ? begin : null" />
    </template>
    <ResourceState v-else :resource="list.resource" :rows="6">
      <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed ?? {}" form="lead" :rows="[288]" @retry="again" /></template>
      <Gripping v-if="wants" form="step" :beside-first="wants.suggested > 0" :wide="8" :rows="[200, 80]">
        <template #lead="{ grips }">
          <Tile v-if="others.length > 0" rank="lead" :title="word('others')" :wide="12" :grips="grips"><template v-if="isInHead" #acts><UiButton size="sm" @click="begin()">{{ word('begin') }}</UiButton></template><AnalysisRows :analyses="others" /></Tile>
          <AnalysisKinds v-else rank="lead" :begin="mayPrepare ? begin : null" :grips="grips" />
        </template>
        <template #beside="{ grips }"><AnalysisFirst :analysis="wants" :may-prepare="mayPrepare" :grips="grips" /></template>
      </Gripping>
      <Tile v-else-if="others.length > 0" rank="lead" :title="word('title')" :wide="12"><template v-if="isInHead" #acts><UiButton size="sm" @click="begin()">{{ word('begin') }}</UiButton></template><AnalysisRows :analyses="others" /></Tile>
      <NothingHere v-else :list="list" :none="word('none')" :none-so="word('noneFound')" :opens-with="word('live')" />
      <TablePager v-if="pages" :meta="pages" :per-page-options="[pages.per_page]" @page="list.set({ page: $event })" />
    </ResourceState>
    <!-- What each kind is for does not rest on the list: it stands where the list does not come as well. -->
    <AnalysisKinds v-if="!list.isFirst.value && (list.resource.error.value || (list.resource.data.value !== null && (!wants || others.length > 0)))" :begin="mayPrepare ? begin : null" />
    <LegalDialog :dialog="forms.dialog" />
  </StrategyPage>
</template>
