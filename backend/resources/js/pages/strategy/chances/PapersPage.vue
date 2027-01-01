<script setup>
/*
 * Every feasibility paper of the company, whatever it is about: on one scale of days, with what each needs at once, and beside them the one that
 * waits longest for an answer. One is begun on the page of its opportunity. The state they are narrowed to is chosen in the bar.
 */
import { computed } from 'vue';
import BarField from '../../../components/frame/BarField.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import NothingHere from '../../../components/strategy/NothingHere.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import PaperList from '../../../components/strategy/chances/PaperList.vue';
import PaperWaits from '../../../components/strategy/chances/PaperWaits.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { firstPaper } from '../../../lib/strategy/chances.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t } = useI18n();
const word = (key) => t(`strategy.chances.papers.${key}`);
const list = useStrategyList((ask, params) => ask('/opportunities/papers', params), ['state']);
/** One of those in view waits for an answer, or is a draft to go on with. */
const wants = computed(() => firstPaper(list.rows.value) !== null);
/** A second paper that is not approved stands under the first. */
const wantsMore = computed(() => firstPaper(list.rows.value.filter((one) => one !== firstPaper(list.rows.value))) !== null);
const states = computed(() => ['', 'draft', 'waiting', 'approved'].map((value) => ({ value, label: word(`states.${value || 'all'}`) })));
</script>

<template>
  <StrategyPage :title="t('strategy.chances.pages.papers')" :subtitle="word('subtitle')">
    <NothingYet v-if="list.isFirst.value" shape="paper" :text="word('none')"><OpenableLink class="way" to="/strategy/pipeline">{{ word('toPipeline') }}</OpenableLink></NothingYet>
    <template v-else>
      <BarField :label="word('state')"><UiSelect id="papers-state" :options="states" :model-value="list.filters.value.state" @update:model-value="list.set({ state: $event })" /></BarField>
      <ResourceState :resource="list.resource" :rows="6">
        <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed ?? {}" form="step" :wide="8" :rows="[480, 0]" @retry="again" /></template>
        <Gripping v-if="wants" form="step" beside-first stacked :wide="8" :rows="[250, 120]">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('lead')" :wide="12" :grips="grips">
              <p v-if="list.meta.value?.withheld" class="withheld">{{ t('strategy.parts.region.withheld') }}</p>
              <PaperList :papers="list.rows.value" />
            </Tile>
          </template>
          <template #beside="{ grips }"><PaperWaits :papers="list.rows.value" :grips="grips" /></template>
          <PaperWaits v-if="wantsMore" next :papers="list.rows.value" />
        </Gripping>
        <Tile v-else-if="list.rows.value.length > 0" rank="lead" :title="word('lead')" :wide="12"><p class="withheld">{{ word('noneWaits') }}</p><p v-if="list.meta.value?.withheld" class="withheld">{{ t('strategy.parts.region.withheld') }}</p><PaperList :papers="list.rows.value" /></Tile>
        <template v-else>
          <NothingHere :list="list" :none="word('none')"><OpenableLink class="way" to="/strategy/pipeline">{{ word('toPipeline') }}</OpenableLink></NothingHere>
          <p v-if="list.meta.value?.withheld" class="withheld">{{ t('strategy.parts.region.withheld') }}</p>
        </template>
      </ResourceState>
      <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" />
    </template>
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.withheld { margin: 0 0 var(--space-3); font-size: var(--type-1); color: var(--text-2); }
</style>
