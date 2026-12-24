<script setup>
/* The brands of the company and what it is to each, where somebody said so. */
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
import { countryName } from '../../../lib/countries.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useChosen, useDecisions } from '../../../composables/useDecisions.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow } from '../../../composables/useKnow.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useStrategyView } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const know = useKnow();
const ids = useId();
const { isNarrowed } = useStrategyView();
const list = useStrategyList((ask, params) => ask('/brands', params), ['state', 'q']);
const { busy, refusals, decide } = useDecisions(() => list.resource.load());
const word = (key, more) => t(`strategy.know.brands.${key}`, more);

const states = computed(() => [{ value: '', label: word('alive') }, ...know.optionsOf('states'), { value: 'all', label: word('all') }]);
const { chosen, isAll, all, tick } = useChosen(() => list.rows.value, (one) => one.state === 'proposed');
const mayDecide = computed(() => know.may.value.profile && list.rows.value.some((one) => one.state === 'proposed'));
const columns = computed(() => [
    ...(mayDecide.value ? [{ key: 'chosen', label: word('choose'), width: '64px' }] : []),
    { key: 'name', label: word('name'), primary: true }, { key: 'role', label: word('role'), prose: true }, { key: 'offers', label: t('strategy.know.brands.offers'), numeric: true }, { key: 'assets', label: word('assets'), numeric: true }, { key: 'state', label: word('state') },
]);
const TONES = { proposed: 'warning', confirmed: 'positive' };
const roles = (row) => formatList(row.roles.map((one) => `${know.nameOf('roles', one.role)} (${one.country ? countryName(one.country, locale.value) : word('everywhere')})`), locale.value);
const isUnproven = (row) => row.roles.some((one) => !one.is_proven);

defineExpose({ reload: () => list.resource.load() });
</script>

<template>
  <div class="list">
    <FilterBar>
      <SearchField :id="`${ids}-q`" :label="word('search')" :model-value="list.filters.value.q" @update:model-value="list.set({ q: $event })" />
      <UiField :label="word('state')" :for-id="`${ids}-state`"><UiSelect :id="`${ids}-state`" :options="states" :model-value="list.filters.value.state" @update:model-value="list.set({ state: $event })" /></UiField>
    </FilterBar>
    <ResourceState :resource="list.resource">
      <NothingYet v-if="list.rows.value.length === 0" :text="word(list.isNarrowed.value || isNarrowed ? 'noneSo' : 'none')"><UiButton v-if="list.isNarrowed.value" size="sm" @click="list.clear()">{{ word('clear') }}</UiButton></NothingYet>
      <template v-else>
        <DecideChosen v-if="mayDecide" :count="chosen.length" :is-all="isAll" :busy="busy" :refusals="refusals" @all="all" @confirm="decide('/brands', chosen, 'confirm', { is_public: $event })" @refuse="decide('/brands', chosen, 'refuse')" />
        <DataTable :columns="columns" :rows="list.rows.value" :row-to="(row) => `/strategy/brands/${row.id}`">
          <template #cell-chosen="{ row }"><input v-if="row.state === 'proposed'" type="checkbox" class="tick" :aria-label="`${word('choose')}: ${row.name}`" :checked="chosen.includes(row.id)" @click.stop @change="tick(row.id, $event.target.checked)" /></template>
          <template #cell-name="{ row }"><router-link class="name" :to="`/strategy/brands/${row.id}`" @click.stop><bdi>{{ inLocale(row, 'name', locale) }}</bdi></router-link></template>
          <template #cell-role="{ row }">
            <template v-if="row.roles.length > 0">{{ isolateFigures(roles(row)) }}<span v-if="isUnproven(row)" class="more">{{ word('unproven') }}</span></template>
            <span v-else class="more">{{ word('noRole') }}</span>
          </template>
          <template #cell-offers="{ row }">{{ formatNumber(row.offers, { locale }) }}</template>
          <template #cell-assets="{ row }">{{ formatNumber(row.assets, { locale }) }}</template>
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
