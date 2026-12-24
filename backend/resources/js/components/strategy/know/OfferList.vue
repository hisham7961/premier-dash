<script setup>
/* What the company sells: products, families, services, packages, plans and apps. */
import { computed, useId } from 'vue';
import DataTable from '../../DataTable.vue';
import DecideChosen from './DecideChosen.vue';
import FilterBar from '../../legal/FilterBar.vue';
import NothingYet from '../../legal/NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import SearchField from '../../legal/SearchField.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { formatFacts } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { periodText } from '../../../lib/strategy/know.js';
import { useChosen, useDecisions } from '../../../composables/useDecisions.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow, useOpened } from '../../../composables/useKnow.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useStrategyView } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const know = useKnow();
const ids = useId();
const opened = useOpened('offer');
const { isNarrowed } = useStrategyView();
const list = useStrategyList((ask, params) => ask('/offers', params), ['state', 'q', 'kind']);
const { busy, refusals, decide } = useDecisions(() => list.resource.load());
const word = (key, more) => t(`strategy.know.offers.${key}`, more);

const filters = computed(() => [
    { key: 'kind', label: word('kind'), options: [{ value: '', label: word('everyKind') }, ...know.optionsOf('offer_kinds')] },
    { key: 'state', label: word('state'), options: [{ value: '', label: word('alive') }, ...know.optionsOf('states'), { value: 'all', label: word('all') }] },
]);
const { chosen, isAll, all, tick } = useChosen(() => list.rows.value, (one) => one.state === 'proposed');
const mayDecide = computed(() => know.may.value.profile && list.rows.value.some((one) => one.state === 'proposed'));
const columns = computed(() => [
    ...(mayDecide.value ? [{ key: 'chosen', label: word('choose'), width: '64px' }] : []),
    { key: 'name', label: word('name'), primary: true, prose: true }, { key: 'kind', label: word('kind') }, { key: 'brand', label: word('brand') },
    { key: 'sku', label: word('sku'), mono: true }, { key: 'gtin', label: word('gtin'), mono: true }, { key: 'state', label: word('state') },
]);
const TONES = { proposed: 'warning', confirmed: 'positive' };
const words = computed(() => ({ t, locale: locale.value, nameOf: know.nameOf }));
const more = (row) => formatFacts([row.family, row.category, row.pack, periodText(row.period, words.value)], locale.value);

defineExpose({ reload: () => list.resource.load() });
</script>

<template>
  <div class="list">
    <FilterBar>
      <SearchField :id="`${ids}-q`" :label="word('search')" :model-value="list.filters.value.q" @update:model-value="list.set({ q: $event })" />
      <UiField v-for="one in filters" :key="one.key" :label="one.label" :for-id="`${ids}-${one.key}`"><UiSelect :id="`${ids}-${one.key}`" :options="one.options" :model-value="list.filters.value[one.key]" @update:model-value="list.set({ [one.key]: $event })" /></UiField>
    </FilterBar>
    <ResourceState :resource="list.resource">
      <NothingYet v-if="list.rows.value.length === 0" :text="word(list.isNarrowed.value || isNarrowed ? 'noneSo' : 'none')"><UiButton v-if="list.isNarrowed.value" size="sm" @click="list.clear()">{{ word('clear') }}</UiButton></NothingYet>
      <template v-else>
        <DecideChosen v-if="mayDecide" :count="chosen.length" :is-all="isAll" :busy="busy" :refusals="refusals" @all="all" @confirm="decide('/offers', chosen, 'confirm', { is_public: $event })" @refuse="decide('/offers', chosen, 'refuse')" />
        <DataTable :columns="columns" :rows="list.rows.value" :row-to="(row) => opened.at(row.id)">
          <template #cell-chosen="{ row }"><input v-if="row.state === 'proposed'" type="checkbox" class="tick" :aria-label="`${word('choose')}: ${row.name}`" :checked="chosen.includes(row.id)" @click.stop @change="tick(row.id, $event.target.checked)" /></template>
          <template #cell-name="{ row }"><router-link class="name" :to="opened.at(row.id)" @click.stop><bdi>{{ inLocale(row, 'name', locale) }}</bdi></router-link><span v-if="more(row)" class="more">{{ isolateFigures(more(row)) }}</span></template>
          <template #cell-kind="{ row }">{{ know.nameOf('offer_kinds', row.kind) }}</template>
          <template #cell-brand="{ row }"><bdi>{{ row.brand ? inLocale(row.brand, 'name', locale) : '—' }}</bdi></template>
          <template #cell-state="{ row }"><StatusChip :tone="TONES[row.state] ?? 'neutral'" :label="know.nameOf('states', row.state)" /></template>
        </DataTable>
      </template>
      <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
    </ResourceState>
  </div>
</template>

<style scoped>
.list { display: grid; gap: 14px; min-width: 0; }
.tick { width: 18px; height: 18px; accent-color: var(--brand-600); }
.name { font-weight: 600; color: var(--text); overflow-wrap: anywhere; }
.more { display: block; font-size: 13px; line-height: 1.6; color: var(--text-muted); }
</style>
