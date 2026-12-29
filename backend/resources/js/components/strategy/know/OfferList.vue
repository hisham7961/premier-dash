<script setup>
/*
 * What the company sells: products, families, services, packages, plans and apps. What waits for a word and what the company stands behind
 * are two pieces, and in each the goods lie together by what they are, so that a whole kind is ticked in one press.
 */
import { computed, useId } from 'vue';
import DecideChosen from './DecideChosen.vue';
import FilterBar from '../../legal/FilterBar.vue';
import ListNotes from '../../legal/ListNotes.vue';
import NothingHere from '../NothingHere.vue';
import ResourceState from '../../ResourceState.vue';
import SearchField from '../../legal/SearchField.vue';
import TablePager from '../../TablePager.vue';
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
/** Most are products: that is said once, and only another kind stands in the line under a name. */
const kindOf = (row) => ({ state: know.nameOf('offer_kinds', row.kind), tone: 'neutral' });
const { isSaid, usual } = useUsualState(() => list.rows.value.map(kindOf));
/** What the company stands behind and what only waits are two lists; how a row stands is said by its list. */
const groups = computed(() => {
    const states = [...new Set(list.rows.value.map(({ state }) => state))].sort((one, other) => (one !== 'proposed') - (other !== 'proposed') || (one !== 'confirmed') - (other !== 'confirmed'));

    return states.map((state) => {
        const rows = list.rows.value.filter((one) => one.state === state);
        const shelves = [...new Set(rows.map(({ category }) => category || null))].map((category) => ({ key: category ?? '', name: category ?? word('noCategory'), rows: rows.filter((one) => (one.category || null) === category) }));

        return { key: state === 'proposed' ? 'waits' : state, name: know.nameOf('states', state), count: rows.length, shelves: shelves.sort((one, other) => (one.key === '') - (other.key === '') || other.rows.length - one.rows.length) };
    });
});
const words = computed(() => ({ t, locale: locale.value, nameOf: know.nameOf }));
const about = (row) => formatFacts([isSaid(kindOf(row)) ? kindOf(row).state : null, row.brand ? inLocale(row.brand, 'name', locale.value) : null, row.sku, row.gtin ? `${word('gtin')} ${row.gtin}` : null, row.family, row.pack, periodText(row.period, words.value)], locale.value);
const isWhole = (shelf) => shelf.rows.every(({ id }) => chosen.value.includes(id));
const tickAll = (shelf, on) => shelf.rows.forEach(({ id }) => { if (chosen.value.includes(id) !== on) tick(id, on); });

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
        <Tile v-for="group in groups" :key="group.key" :title="group.name" :wide="12">
          <template v-if="group.key !== 'waits'" #acts><span class="many num">{{ formatNumber(group.count, { locale }) }}</span></template>
          <div class="shelves">
            <section v-for="shelf in group.shelves" :key="shelf.key">
              <h3>
                <label v-if="group.key === 'waits' && mayDecide"><input type="checkbox" class="tick" :aria-label="`${word('choose')}: ${shelf.name}`" :checked="isWhole(shelf)" @change="tickAll(shelf, $event.target.checked)" /><bdi>{{ shelf.name }}</bdi></label>
                <bdi v-else>{{ shelf.name }}</bdi>
                <span class="num">{{ formatNumber(shelf.rows.length, { locale }) }}</span>
              </h3>
              <ul>
                <li v-for="row in shelf.rows" :key="row.id">
                  <input v-if="group.key === 'waits' && mayDecide" type="checkbox" class="tick" :aria-label="`${word('choose')}: ${inLocale(row, 'name', locale)}`" :checked="chosen.includes(row.id)" @change="tick(row.id, $event.target.checked)" />
                  <router-link :to="opened.at(row.id)"><b><bdi>{{ inLocale(row, 'name', locale) }}</bdi></b><span v-if="about(row)">{{ isolateFigures(about(row)) }}</span></router-link>
                </li>
              </ul>
            </section>
          </div>
        </Tile>
        <ListNotes v-if="usual.length > 0" :notes="usual" />
      </template>
      <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
    </ResourceState>
  </div>
</template>

<style scoped>
.list { display: flex; flex-direction: column; gap: var(--space-3); min-width: 0; }
.many { font-size: var(--type-4); font-weight: var(--weight-figure); }
.shelves { display: grid; gap: var(--space-5); min-width: 0; }
.shelves section { display: grid; grid-template-columns: minmax(0, 11rem) minmax(0, 1fr); gap: var(--space-3) var(--space-5); min-width: 0; }
.shelves h3 { display: flex; align-items: baseline; justify-content: space-between; align-self: start; gap: var(--space-2); margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.shelves h3 label { display: flex; align-items: center; gap: var(--space-2); min-width: 0; cursor: pointer; }
.shelves h3 .num { color: var(--text-3); font-weight: var(--weight-text); }
.shelves ul { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 14rem), 1fr)); gap: var(--space-3) var(--space-5); margin: 0; padding: 0; list-style: none; }
.shelves li { display: flex; align-items: start; gap: var(--space-2); min-width: 0; }
.shelves a { display: grid; gap: var(--space-1); min-width: 0; color: var(--text); text-decoration: none; font-size: var(--type-1); line-height: var(--leading-head); }
.shelves a b { font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.shelves a:hover b, .shelves a:focus-visible b { text-decoration: underline; }
.shelves a span { color: var(--text-3); overflow-wrap: anywhere; }
.tick { flex: none; inline-size: 18px; block-size: 18px; margin: 0; accent-color: var(--bone); }
@media (max-width: 640px) { .shelves section { grid-template-columns: minmax(0, 1fr); } }
@media (pointer: coarse) { .tick { inline-size: 24px; block-size: 24px; } .shelves li { min-block-size: 44px; } }
</style>
