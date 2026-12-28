<script setup>
/* Which of theirs belongs to which of ours, those nobody has looked at first. */
import CenterRegion from '../CenterRegion.vue';
import FilterBar from '../../legal/FilterBar.vue';
import MatchRows from './MatchRows.vue';
import NothingYet from '../../legal/NothingYet.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { useI18n } from '../../../i18n/index.js';
import { useRivalForms } from '../../../composables/useRivalForms.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t } = useI18n();
const { choices } = useRivalForms();
const word = (key) => t(`strategy.rivals.match.${key}`);
const { resource, rows, meta, filters, set, clear, isNarrowed } = useStrategyList((ask, params) => ask('/rival-matches', params), ['state', 'verdict']);
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('note')" :resource="resource" :rows="6">
    <FilterBar class="narrow">
      <UiField :label="word('state')" for-id="match-state"><UiSelect id="match-state" :options="choices('match_states', ['suggested', 'confirmed', 'refused'])" :model-value="filters.state" @update:model-value="set({ state: $event })" /></UiField>
      <UiField :label="word('verdict')" for-id="match-verdict"><UiSelect id="match-verdict" :options="choices('verdicts', ['exact', 'substitute', 'refused'])" :model-value="filters.verdict" @update:model-value="set({ verdict: $event })" /></UiField>
    </FilterBar>
    <MatchRows v-if="rows.length > 0" :matches="rows" @done="resource.load()" />
    <NothingYet v-else :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')"><UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.rivals.showAll') }}</UiButton></NothingYet>
    <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
  </CenterRegion>
</template>

<style scoped>
.narrow { margin-block-end: var(--space-3); }
</style>
