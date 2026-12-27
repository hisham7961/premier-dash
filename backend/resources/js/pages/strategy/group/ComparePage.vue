<script setup>
/* How several companies did over the same days, what each expects, where each sells, and what finished reports of a group add up. */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AheadBeside from '../../../components/strategy/group/AheadBeside.vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import GroupHead from '../../../components/strategy/group/GroupHead.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageSection from '../../../components/PageSection.vue';
import PerformanceBeside from '../../../components/strategy/group/PerformanceBeside.vue';
import PlainForm from '../../../components/legal/PlainForm.vue';
import RegionsBeside from '../../../components/strategy/group/RegionsBeside.vue';
import ReportsOfTheGroup from '../../../components/strategy/group/ReportsOfTheGroup.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { SPANS, daysIn } from '../../../lib/strategy/group.js';
import { formatDateRange } from '../../../lib/format.js';
import { refusalsOf } from '../../../lib/refusals.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, tn, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const word = (key, values) => t(`strategy.group.compare.${key}`, values);
const set = (changes) => router.replace({ path: route.path, query: Object.fromEntries(Object.entries({ ...route.query, ...changes }).filter(([, value]) => value)) });

const mine = computed((before) => (route.name === 'strategy.portfolioCompare' || !before ? route.query : before));
const span = computed(() => (SPANS.includes(mine.value.span) ? mine.value.span : 'year'));
const days = computed(() => daysIn(mine.value));
const figure = computed(() => (mine.value.figure === 'net_profit' ? 'net_profit' : 'ledger_revenue'));
const months = computed(() => (['6', '12'].includes(mine.value.months) ? mine.value.months : '3'));

const performance = useStrategyResource((ask) => ask('/performance', days.value), { also: () => days.value });
const regions = useStrategyResource((ask) => ask('/regions', days.value), { also: () => days.value });
const ahead = useStrategyResource((ask) => ask('/ahead', { figure: figure.value, months: months.value }), { also: () => [figure.value, months.value] });
/** What each earns with, out of its profile. The figures stand without it as well. */
const ground = useStrategyResource((ask) => ask('/ground'));
const models = computed(() => ground.data.value?.data.groups.model ?? []);
const reports = useStrategyResource((ask) => ask('/reports'));
const scope = computed(() => [performance, regions, ahead, reports].map((one) => one.data.value?.scope).find(Boolean) ?? null);

const read = computed(() => performance.data.value?.data.find(({ state }) => state === 'told')?.days ?? null);
/** Days that are not over for every company are refused with a sentence, which is no failure of the page. */
const refused = computed(() => (performance.error.value?.status === 422 ? refusalsOf(performance.error.value, t, locale.value)[0] : null));
const spans = computed(() => SPANS.map((value) => ({ value, label: word(`spans.${value}`) })));
const figures = computed(() => ['ledger_revenue', 'net_profit'].map((value) => ({ value, label: word(`figures.${value}`) })));
const lengths = computed(() => ['3', '6', '12'].map((value) => ({ value, label: tn('strategy.group.compare.months', Number(value)) })));
const own = computed(() => [{ key: 'from', type: 'date', label: word('from'), required: true }, { key: 'to', type: 'date', label: word('to'), required: true }]);
</script>

<template>
  <StrategyPage :title="t('strategy.group.pages.portfolioCompare')" :subtitle="word('subtitle')">
    <GroupHead :scope="scope" />
    <FilterBar class="days">
      <UiField :label="word('days')" for-id="compare-span"><UiSelect id="compare-span" :options="spans" :model-value="span" @update:model-value="set({ span: $event === 'year' ? null : $event, from: null, to: null })" /></UiField>
    </FilterBar>
    <PlainForm v-if="span === 'own'" class="own" :fields="own" :held="{ from: mine.from, to: mine.to }" :action="word('show')" :send="(body) => set({ from: body.from, to: body.to })" />
    <PageSection v-if="refused" :title="word('did')"><NothingYet :text="refused" /></PageSection>
    <template v-else>
      <CenterRegion :title="word('did')" :subtitle="read ? formatDateRange(read.from, read.to, locale) : null" :resource="performance" :rows="6"><template #default="{ answer }"><PerformanceBeside :rows="answer.data" :scope="answer.scope" :models="models" /></template></CenterRegion>
      <CenterRegion :title="word('regions')" :subtitle="word('regionsNote')" :resource="regions"><template #default="{ answer }"><RegionsBeside :rows="answer.data" :scope="answer.scope" /></template></CenterRegion>
    </template>
    <CenterRegion :title="word('ahead')" :subtitle="word('aheadNote')" :resource="ahead" :rows="6">
      <FilterBar class="which">
        <UiField :label="word('figure')" for-id="compare-figure"><UiSelect id="compare-figure" :options="figures" :model-value="figure" @update:model-value="set({ figure: $event === 'ledger_revenue' ? null : $event })" /></UiField>
        <UiField :label="word('howFar')" for-id="compare-months"><UiSelect id="compare-months" :options="lengths" :model-value="months" @update:model-value="set({ months: $event === '3' ? null : $event })" /></UiField>
      </FilterBar>
      <AheadBeside :ahead="ahead.data.value.data" :scope="ahead.data.value.scope" />
    </CenterRegion>
    <CenterRegion :title="word('reports')" :resource="reports"><template #default="{ answer }"><ReportsOfTheGroup :told="answer.data" :scope="answer.scope" /></template></CenterRegion>
  </StrategyPage>
</template>

<style scoped>
.days { max-width: 22rem; }
.own { max-width: 34rem; }
.which { max-width: 48rem; margin-block-end: var(--space-3); }
</style>
