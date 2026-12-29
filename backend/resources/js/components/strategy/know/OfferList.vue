<script setup>
/* What the company sells: products, families, services, packages, plans and apps. */
import { computed, useId } from 'vue';
import DataTable from '../../DataTable.vue';
import DecideChosen from './DecideChosen.vue';
import FilterBar from '../../legal/FilterBar.vue';
import NothingHere from '../NothingHere.vue';
import ResourceState from '../../ResourceState.vue';
import SearchField from '../../legal/SearchField.vue';
import TablePager from '../../TablePager.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { formatFacts, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { periodText } from '../../../lib/strategy/know.js';
import { useChosen, useDecisions } from '../../../composables/useDecisions.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow, useOpened } from '../../../composables/useKnow.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, locale } = useI18n();
const know = useKnow();
const ids = useId();
const opened = useOpened('offer');
const list = useStrategyList((ask, params) => ask('/offers', params), ['state', 'q', 'kind'], { opens: { state: 'all' } });
const { busy, refusals, decide } = useDecisions(() => list.resource.load());
const word = (key, more) => t(`strategy.know.offers.${key}`, more);

const filters = computed(() => [
    { key: 'kind', label: word('kind'), options: [{ value: '', label: word('everyKind') }, ...know.optionsOf('offer_kinds')] },
    { key: 'state', label: word('state'), options: [{ value: '', label: word('alive') }, ...know.optionsOf('states'), { value: 'all', label: word('all') }] },
]);
const { chosen, isAll, all, tick } = useChosen(() => list.rows.value, (one) => one.state === 'proposed');
const mayDecide = computed(() => know.may.value.profile && list.rows.value.some((one) => one.state === 'proposed'));
const columnsOf = (group) => [
    ...(group.key === 'waits' && mayDecide.value ? [{ key: 'chosen', label: word('choose'), pick: true, width: '64px' }] : []),
    { key: 'name', label: word('name'), primary: true, prose: true }, { key: 'kind', label: word('kind') }, { key: 'brand', label: word('brand'), nothing: (row) => !row.brand },
    { key: 'sku', label: word('sku'), mono: true, nothing: (row) => !row.sku }, { key: 'gtin', label: word('gtin'), mono: true, nothing: (row) => !row.gtin },
];
/** What the company stands behind and what only waits are two lists; how a row stands is said by its list. */
const groups = computed(() => {
    const states = [...new Set(list.rows.value.map(({ state }) => state))].sort((one, other) => (one !== 'proposed') - (other !== 'proposed') || (one !== 'confirmed') - (other !== 'confirmed'));

    return states.map((state) => ({ key: state === 'proposed' ? 'waits' : state, name: know.nameOf('states', state), rows: list.rows.value.filter((one) => one.state === state) }));
});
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
      <NothingHere v-if="list.rows.value.length === 0" :list="list" :none="word('none')" :none-so="word('noneSo')" :opens-with="word('alive')" />
      <template v-else>
        <DecideChosen v-if="mayDecide" :count="chosen.length" :waiting="list.rows.value.filter((one) => one.state === 'proposed').length" :is-all="isAll" :busy="busy" :refusals="refusals" @all="all" @confirm="decide('/offers', chosen, 'confirm', { is_public: $event })" @refuse="decide('/offers', chosen, 'refuse')" />
        <section v-for="group in groups" :key="group.key" class="group">
          <h3><i :class="`is-${group.key}`" aria-hidden="true" />{{ group.name }} <span class="num">{{ formatNumber(group.rows.length, { locale }) }}</span></h3>
          <DataTable framed :columns="columnsOf(group)" :rows="group.rows" :row-to="(row) => opened.at(row.id)">
            <template #cell-chosen="{ row }"><input v-if="row.state === 'proposed'" type="checkbox" class="tick" :aria-label="`${word('choose')}: ${inLocale(row, 'name', locale)}`" :checked="chosen.includes(row.id)" @click.stop @change="tick(row.id, $event.target.checked)" /></template>
            <template #cell-name="{ row }"><router-link class="name" :to="opened.at(row.id)" @click.stop><bdi>{{ inLocale(row, 'name', locale) }}</bdi></router-link><span v-if="more(row)" class="more">{{ isolateFigures(more(row)) }}</span></template>
            <template #cell-kind="{ row }">{{ know.nameOf('offer_kinds', row.kind) }}</template>
            <template #cell-brand="{ row }"><bdi>{{ row.brand ? inLocale(row.brand, 'name', locale) : '—' }}</bdi></template>
          </DataTable>
        </section>
      </template>
      <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
    </ResourceState>
  </div>
</template>

<style scoped>
.list { display: flex; flex-direction: column; gap: var(--space-3); min-width: 0; }
.tick { width: 18px; height: 18px; accent-color: var(--bone); }
.name { font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.more { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.group { min-width: 0; }
.group + .group { margin-block-start: var(--space-4); }
.group h3 { display: flex; align-items: center; gap: var(--space-2); margin: var(--space-2) 0; font-size: var(--type-3); font-weight: var(--weight-name); }
.group h3 span { color: var(--text-3); font-weight: var(--weight-text); }
.group i { inline-size: 14px; block-size: 14px; border-radius: 50%; box-shadow: inset 0 0 0 3px var(--amber-hue); }
.group .is-confirmed { box-shadow: none; background: var(--teal-hue); }
.group .is-refused, .group .is-archived { box-shadow: none; background: repeating-linear-gradient(135deg, var(--text-3) 0 1.5px, transparent 1.5px 4px); }
</style>
