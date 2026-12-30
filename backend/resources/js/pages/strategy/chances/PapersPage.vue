<script setup>
/* Every feasibility paper of the company, whatever it is about. One that lacks something recommends nothing. */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PaperList from '../../../components/strategy/chances/PaperList.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t } = useI18n();
const word = (key) => t(`strategy.chances.papers.${key}`);
const { resource, rows, meta, filters, set, isNarrowed, isFirst } = useStrategyList((ask, params) => ask('/opportunities/papers', params), ['state']);
const tabs = computed(() => ['', 'draft', 'waiting', 'approved'].map((value) => ({ value, label: word(`states.${value || 'all'}`) })));
</script>

<template>
  <StrategyPage :title="t('strategy.chances.pages.papers')" :subtitle="word('subtitle')">
    <NothingYet v-if="isFirst" shape="paper" :text="word('none')"><OpenableLink class="way" to="/strategy/pipeline">{{ word('toPipeline') }}</OpenableLink></NothingYet>
    <template v-else><div class="tabs"><SegmentedTabs :options="tabs" :model-value="filters.state" :aria-label="word('state')" @update:model-value="set({ state: $event })" /></div>
    <CenterRegion framed quiet :title="word('title')" :resource="resource" :rows="6" :withheld="(answer) => answer.meta.withheld ?? false">
      <PaperList v-if="rows.length > 0" :papers="rows" />
      <NothingYet v-else :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')"><OpenableLink v-if="!isNarrowed" class="way" to="/strategy/pipeline">{{ word('toPipeline') }}</OpenableLink></NothingYet>
      <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
    </CenterRegion></template>
  </StrategyPage>
</template>

<style scoped>
.tabs { margin-block-end: var(--space-3); max-width: 100%; overflow-x: auto; }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
</style>
