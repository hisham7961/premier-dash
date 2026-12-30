<script setup>
/* The analyses a company keeps, by kind: what each is for, how many points were kept and how many wait for somebody to look at them. */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingHere from '../../../components/strategy/NothingHere.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import RowList from '../../../components/legal/RowList.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { analysisAt, KINDS } from '../../../lib/strategy/plans.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime, formatFacts } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAnalysisForms } from '../../../composables/useAnalysisForms.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useRouter } from 'vue-router';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, tn, locale } = useI18n();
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

const rows = computed(() => list.rows.value.map((one) => ({
    key: one.id, name: one.name, to: analysisAt(one.id),
    state: one.suggested > 0 ? tn('strategy.plans.studies.wait', one.suggested) : null, tone: 'warning',
    about: [
        formatFacts([sentenceOf(one.kind.label, locale.value), tn('strategy.plans.studies.points', one.points), one.plan ? word('ofPlan', { name: asWritten(one.plan.name) }) : null], locale.value),
        word('begun', { name: asWritten(one.made_by), at: formatDateTime(one.made_at, locale.value) }),
    ],
})));
</script>

<template>
  <StrategyPage :title="t('strategy.plans.pages.analyses')" :subtitle="word('subtitle')">
    <template v-if="mayPrepare" #actions><UiButton variant="primary" @click="begin()">{{ word('begin') }}</UiButton></template>
    <NothingYet v-if="list.isFirst.value" :text="word('none')" :means="word('subtitle')" leads />
    <CenterRegion v-else quiet :title="word('title')" :resource="list.resource">
      <FilterBar class="filters">
        <UiField :label="word('kind')" for-id="analyses-kind"><UiSelect id="analyses-kind" :options="kinds" :model-value="list.filters.value.kind" @update:model-value="list.set({ kind: $event })" /></UiField>
        <UiField :label="word('state')" for-id="analyses-state"><UiSelect id="analyses-state" :options="states" :model-value="list.filters.value.state" @update:model-value="list.set({ state: $event })" /></UiField>
      </FilterBar>
      <RowList v-if="rows.length > 0" :rows="rows" />
      <NothingHere v-else :list="list" :none="word('none')" :none-so="word('noneFound')" :opens-with="word('live')" />
      <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
    </CenterRegion>
    <CenterRegion :title="word('which')">
      <dl class="kinds"><div v-for="kind in KINDS" :key="kind"><dt><button v-if="mayPrepare" type="button" :aria-label="`${word('begin')}: ${t(`strategy.plans.kinds.${kind}.name`)}`" @click="begin(kind)">{{ t(`strategy.plans.kinds.${kind}.name`) }}</button><template v-else>{{ t(`strategy.plans.kinds.${kind}.name`) }}</template></dt><dd>{{ t(`strategy.plans.kinds.${kind}.for`) }}</dd></div></dl>
    </CenterRegion>
    <LegalDialog :dialog="forms.dialog" />
  </StrategyPage>
</template>

<style scoped>
.filters { margin-block-end: var(--space-3); }
.kinds { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); gap: var(--space-3) var(--space-5); margin: 0; }
.kinds dt { font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.kinds dt button { min-height: 24px; padding: 0; border: 0; background: none; font: inherit; color: inherit; text-align: start; text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; cursor: pointer; }
.kinds dt button:hover { text-decoration-color: currentColor; }
@media (max-width: 899px) { .kinds dt button { min-height: 44px; } }
.kinds dd { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
