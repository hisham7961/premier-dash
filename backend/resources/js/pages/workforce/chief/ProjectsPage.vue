<script setup>
/* The projects of an office: what is open in the order of what comes first and why, and what is over, the latest first. */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LineRows from '../../../components/workforce/shared/LineRows.vue';
import ProjectRow from '../../../components/workforce/plan/ProjectRow.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { OPEN_STATES, OVER_STATES } from '../../../lib/workforce/plans.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.chief.list.${key}`, values);
const list = useWorkforceList(async (ask, { q, state, who, page, per_page: size }) => {
    const { data, meta } = await ask('/projects', { state: state || 'open', ...(who ? { who: 'me' } : {}), ...(q ? { search: q } : {}), ...(page ? { page } : {}), ...(size ? { per_page: size } : {}) });

    return { data, meta: { ...meta, last_page: meta.pages, per_page: Number(size ?? 25) } };
}, ['q', 'state', 'who'], { among: { state: ['over', ...OPEN_STATES, ...OVER_STATES], who: ['me'] } });
const { filters, rows, meta, resource, set } = list;

const counts = computed(() => Object.fromEntries((meta.value?.counts ?? []).map((one) => [one.state, one])));
const many = (states) => states.reduce((all, state) => all + (counts.value[state]?.count ?? 0), 0);
const isOver = computed(() => filters.value.state === 'over' || OVER_STATES.includes(filters.value.state));
/** How many there are is said once it is known; that nothing could be read is no nought. */
const tabs = computed(() => [['', 'open', OPEN_STATES], ['over', 'over', OVER_STATES]].map(([value, key, states]) => ({ value, label: meta.value ? `${word(key)} (${formatNumber(many(states), { locale: locale.value })})` : word(key) })));
/** The states of the tab that is open, those there are none of as well: that there are none is an answer. */
const states = computed(() => [{ value: isOver.value ? 'over' : '', label: word('anyState') }, ...(isOver.value ? OVER_STATES : OPEN_STATES).filter((state) => counts.value[state]).map((state) => ({ value: state, label: `${inLocale(counts.value[state], 'text', locale.value)} (${formatNumber(counts.value[state].count, { locale: locale.value })})` }))]);
const mine = computed(() => [{ value: '', label: word('all') }, { value: 'me', label: word('mine') }]);

const isNarrowed = computed(() => filters.value.q !== '' || filters.value.who !== '' || !['', 'over'].includes(filters.value.state));
const nothingAtAll = computed(() => meta.value !== null && many([...OPEN_STATES, ...OVER_STATES]) === 0 && !isNarrowed.value);
/** Nothing was ever asked for: there is nothing to choose between and nothing to search. */
const isFirst = computed(() => list.isFirst.value && nothingAtAll.value);
/** The way to ask, for whoever may. */
const opens = useOpenable();
const router = useRouter();
const toAsk = computed(() => (meta.value?.may.includes('ask') ? opens('/workforce/ask') : null));
useWhileUnderWay(() => rows.value.some(({ state }) => state === 'running'), () => resource.again(), 20000);
</script>

<template>
  <WorkforcePage :title="t('workforce.chief.pages.projects')" :subtitle="word('subtitle')">
    <template v-if="toAsk" #actions><UiButton variant="primary" @click="router.push(toAsk)">{{ word('ask') }}</UiButton></template>
    <SegmentedTabs v-if="!isFirst" :options="tabs" :model-value="isOver ? 'over' : ''" :aria-label="word('which')" @update:model-value="set({ state: $event || null })" />
    <FilterBar v-if="!isFirst">
      <SearchField id="projects-q" :model-value="filters.q" :label="word('find')" @update:model-value="set({ q: $event })" />
      <UiField :label="word('state')" for-id="projects-state"><UiSelect id="projects-state" :model-value="filters.state" :options="states" @update:model-value="set({ state: $event || null })" /></UiField>
      <UiField :label="word('which')" for-id="projects-who"><UiSelect id="projects-who" :model-value="filters.who" :options="mine" @update:model-value="set({ who: $event || null })" /></UiField>
    </FilterBar>
    <WorkforceRegion quiet :title="word('title')" :resource="resource" :rows="6" :is-empty="(answer) => answer.data.length === 0" :empty="nothingAtAll ? `${word('none')} ${word('noneSays')}` : word('nothing')">
      <LineRows><ProjectRow v-for="one in rows" :key="one.id" :project="one" /></LineRows>
      <TablePager v-if="meta && meta.total > 25" :meta="meta" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" />
      <template #empty>
        <UiButton v-if="isNarrowed" size="sm" @click="set({ q: null, state: null, who: null })">{{ word('showAll') }}</UiButton>
        <UiButton v-else-if="toAsk && nothingAtAll" size="sm" @click="router.push(toAsk)">{{ word('ask') }}</UiButton>
      </template>
    </WorkforceRegion>
  </WorkforcePage>
</template>

<style scoped>
</style>
