<script setup>
/*
 * What the company sells: products, families, services, packages, plans and apps. What waits for a word and what the company stands behind
 * are two pieces, and in each the goods lie together by what they are, so that a whole kind is ticked in one press.
 */
import { computed, useId } from 'vue';
import DecideBeside from './DecideBeside.vue';
import DecideChosen from './DecideChosen.vue';
import FilterBar from '../../legal/FilterBar.vue';
import ListNotes from '../../legal/ListNotes.vue';
import NothingHere from '../NothingHere.vue';
import ResourceState from '../../ResourceState.vue';
import SearchField from '../../legal/SearchField.vue';
import TablePager from '../../TablePager.vue';
import TickShelves from './TickShelves.vue';
import Tile from '../../layout/Tile.vue';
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
import { useUsualState } from '../../../composables/useUsualState.js';

/** Whether what narrows the list stands over it. Where it is narrowed already it always does. */
defineProps({ narrows: { type: Boolean, default: true } });
const { t, locale } = useI18n();
const know = useKnow();
const ids = useId();
const opened = useOpened('offer');
const list = useStrategyList((ask, params) => ask('/offers', params), ['state', 'q', 'kind'], { opens: { state: 'all' } });
const { busy, refusals, decide } = useDecisions(() => list.resource.load());
const isNarrowed = computed(() => Object.entries(list.filters.value).some(([key, value]) => value && !(key === 'state' && value === 'all')));
const word = (key, more) => t(`strategy.know.offers.${key}`, more);

const filters = computed(() => [
    { key: 'kind', label: word('kind'), options: [{ value: '', label: word('everyKind') }, ...know.optionsOf('offer_kinds')] },
    { key: 'state', label: word('state'), options: [{ value: '', label: word('alive') }, ...know.optionsOf('states'), { value: 'all', label: word('all') }] },
]);
const { chosen, isAll, all, tick } = useChosen(() => list.rows.value, (one) => one.state === 'proposed');
const mayDecide = computed(() => know.may.value.profile && list.rows.value.some((one) => one.state === 'proposed'));
/** Most are products: that is said once, and only another kind stands in the line under a name. */
const kindOf = (row) => ({ state: know.nameOf('offer_kinds', row.kind), tone: 'neutral' });
const { isSaid, usual } = useUsualState(() => list.rows.value.map(kindOf));
/** What the company stands behind and what only waits are two lists; how a row stands is said by its list. */
const groups = computed(() => {
    const states = [...new Set(list.rows.value.map(({ state }) => state))].sort((one, other) => (one !== 'proposed') - (other !== 'proposed') || (one !== 'confirmed') - (other !== 'confirmed'));

    return states.map((state) => {
        const rows = list.rows.value.filter((one) => one.state === state);
        const shelves = [...new Set(rows.map(({ category }) => category || null))].map((category) => ({ key: category ?? '', name: category ?? word('noCategory'), rows: rows.filter((one) => (one.category || null) === category).map((one) => ({ id: one.id, name: inLocale(one, 'name', locale.value), about: about(one), to: opened.at(one.id), isWaiting: one.state === 'proposed' })) }));

        return { key: state === 'proposed' ? 'waits' : state, name: know.nameOf('states', state), count: rows.length, shelves: shelves.sort((one, other) => (one.key === '') - (other.key === '') || other.rows.length - one.rows.length) };
    });
});
const words = computed(() => ({ t, locale: locale.value, nameOf: know.nameOf }));
const about = (row) => formatFacts([isSaid(kindOf(row)) ? kindOf(row).state : null, row.brand ? inLocale(row.brand, 'name', locale.value) : null, row.sku, row.gtin ? `${word('gtin')} ${row.gtin}` : null, row.family, row.pack, periodText(row.period, words.value)], locale.value);

defineExpose({ reload: () => list.resource.load() });
</script>

<template>
  <div class="list">
    <FilterBar v-if="narrows || isNarrowed">
      <SearchField :id="`${ids}-q`" :label="word('search')" :model-value="list.filters.value.q" @update:model-value="list.set({ q: $event })" />
      <UiField v-for="one in filters" :key="one.key" :label="one.label" :for-id="`${ids}-${one.key}`"><UiSelect :id="`${ids}-${one.key}`" :options="one.options" :model-value="list.filters.value[one.key]" @update:model-value="list.set({ [one.key]: $event })" /></UiField>
    </FilterBar>
    <ResourceState :resource="list.resource">
      <NothingHere v-if="list.rows.value.length === 0" :list="list" :none="word('none')" :none-so="word('noneSo')" :opens-with="word('alive')" />
      <template v-else>
        <DecideBeside>
          <template v-if="mayDecide" #word><DecideChosen :is-part="list.meta.value?.last_page > 1" :count="chosen.length" :waiting="list.rows.value.filter((one) => one.state === 'proposed').length" :is-all="isAll" :busy="busy" :refusals="refusals" @all="all" @confirm="decide('/offers', chosen, 'confirm', { is_public: $event })" @refuse="decide('/offers', chosen, 'refuse')" /></template>
          <Tile v-for="group in groups" :key="group.key" :title="group.name" :wide="12">
            <template v-if="group.key !== 'waits' || !mayDecide" #acts><span class="many num">{{ formatNumber(group.count, { locale }) }}</span></template>
            <TickShelves :shelves="group.shelves" :choose="word('choose')" :chosen="chosen" :may="mayDecide" @tick="tick" />
          </Tile>
        </DecideBeside>
        <ListNotes v-if="usual.length > 0" :notes="usual" />
      </template>
      <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
    </ResourceState>
  </div>
</template>

<style scoped>
.list { display: flex; flex-direction: column; gap: var(--space-3); min-width: 0; }
.many { font-size: var(--type-4); font-weight: var(--weight-figure); }
</style>
