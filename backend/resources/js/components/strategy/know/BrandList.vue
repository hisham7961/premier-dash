<script setup>
/* The brands of the company and what it is to each, where somebody said so. */
import { computed, useId } from 'vue';
import BrandField from './BrandField.vue';
import DataTable from '../../DataTable.vue';
import DecideChosen from './DecideChosen.vue';
import FilterBar from '../../legal/FilterBar.vue';
import Gripping from '../../layout/Gripping.vue';
import ListNotes from '../../legal/ListNotes.vue';
import NeedsYou from '../../layout/NeedsYou.vue';
import NothingHere from '../NothingHere.vue';
import ResourceState from '../../ResourceState.vue';
import SearchField from '../../legal/SearchField.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import Tile from '../../layout/Tile.vue';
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
import { useUsualState } from '../../../composables/useUsualState.js';

const { t, tn, locale } = useI18n();
const know = useKnow();
const ids = useId();
const list = useStrategyList((ask, params) => ask('/brands', params), ['state', 'q'], { opens: { state: 'all' } });
const { busy, refusals, decide } = useDecisions(() => list.resource.load());
const word = (key, more) => t(`strategy.know.brands.${key}`, more);

const states = computed(() => [{ value: '', label: word('alive') }, ...know.optionsOf('states'), { value: 'all', label: word('all') }]);
const { chosen, isAll, all, tick } = useChosen(() => list.rows.value, (one) => one.state === 'proposed');
const mayDecide = computed(() => know.may.value.profile && list.rows.value.some((one) => one.state === 'proposed'));
const columns = computed(() => [
    ...(mayDecide.value ? [{ key: 'chosen', label: word('choose'), pick: true, width: '64px' }] : []),
    { key: 'name', label: word('name'), primary: true }, { key: 'role', label: word('role'), prose: true }, { key: 'offers', label: t('strategy.know.brands.offers'), numeric: true }, { key: 'assets', label: word('assets'), numeric: true },
]);
const TONES = { proposed: 'warning', confirmed: 'positive' };
/** Most are confirmed: that is said once under the table, and only another state stands beside the name. */
const { isSaid, usual } = useUsualState(() => list.rows.value.map((one) => ({ state: know.nameOf('states', one.state), tone: TONES[one.state] ?? 'neutral' })));
const stateOf = (row) => ({ state: know.nameOf('states', row.state), tone: TONES[row.state] ?? 'neutral' });
const roles = (row) => formatList(row.roles.map((one) => `${know.nameOf('roles', one.role)} (${one.country ? countryName(one.country, locale.value) : word('everywhere')})`), locale.value);
const isUnproven = (row) => row.roles.some((one) => !one.is_proven);

const nameOf = (one) => inLocale(one, 'name', locale.value);
const placeOf = (country) => (country ? countryName(country, locale.value) : word('everywhere'));
const field = computed(() => list.rows.value.map((one) => ({
    id: one.id, name: nameOf(one), to: `/strategy/brands/${one.id}`, role: one.role, roleName: one.role ? know.nameOf('roles', one.role) : word('noRole'),
    where: formatList([...new Set(one.roles.map(({ country }) => placeOf(country)))], locale.value), offers: one.offers, isProven: one.roles.length > 0 && !isUnproven(one),
    says: `${tn('strategy.know.brands.offersOf', one.offers)}. ${tn('strategy.know.brands.assetsOf', one.assets)}`,
})));
/** What is not settled about them: a role nobody said, and then a role no document proves. */
const open = computed(() => {
    const [unsaid, unproven] = [list.rows.value.filter(({ roles: some }) => some.length === 0), list.rows.value.filter(isUnproven)];
    const asOne = (key, some, kind) => (some.length === 0 ? null : { key, kind, figure: { metric: { state: 'ok', value: some.length }, kind: 'count' }, title: isolateFigures(formatList(some.slice(0, 3).map(nameOf), locale.value)), to: `/strategy/brands/${some[0].id}` });

    return [asOne('unsaid', unsaid, word('roleUnsaid')), asOne('unproven', unproven, word('unproven'))].filter(Boolean);
});
/** Country by country, the whole world last. */
const countries = computed(() => {
    const held = new Map();
    list.rows.value.forEach((one) => one.roles.forEach(({ country }) => held.set(country, [...(held.get(country) ?? []), one])));

    return [...held].sort(([one, some], [other, others]) => (one === null) - (other === null) || others.length - some.length).map(([country, some]) => ({ key: country ?? 'all', name: placeOf(country), brands: [...new Set(some)].map((one) => ({ id: one.id, name: nameOf(one) })) }));
});

defineExpose({ reload: () => list.resource.load() });
</script>

<template>
  <div class="list">
    <Gripping v-if="field.length > 0" form="step" :rows="[196, 170]" :wide="8">
      <template #lead="{ grips }"><Tile rank="lead" :title="word('field')" :wide="12" :grips="grips"><BrandField :brands="field" :label="word('field')" /></Tile></template>
      <template v-if="!mayDecide" #beside="{ grips }"><NeedsYou :title="word('open')" :items="open" :nothing="word('allProven')" :grips="grips" /></template>
      <template v-else #beside><DecideChosen :count="chosen.length" :waiting="list.rows.value.filter((one) => one.state === 'proposed').length" :is-all="isAll" :busy="busy" :refusals="refusals" @all="all" @confirm="decide('/brands', chosen, 'confirm', { is_public: $event })" @refuse="decide('/brands', chosen, 'refuse')" /></template>
      <Tile :title="word('where')" :wide="12"><ul class="where"><li v-for="one in countries" :key="one.key"><b>{{ one.name }}</b><span><RouterLink v-for="brand in one.brands" :key="brand.id" :to="`/strategy/brands/${brand.id}`"><bdi>{{ brand.name }}</bdi></RouterLink></span></li></ul></Tile>
    </Gripping>
    <FilterBar>
      <SearchField :id="`${ids}-q`" :label="word('search')" :model-value="list.filters.value.q" @update:model-value="list.set({ q: $event })" />
      <UiField :label="word('state')" :for-id="`${ids}-state`"><UiSelect :id="`${ids}-state`" :options="states" :model-value="list.filters.value.state" @update:model-value="list.set({ state: $event })" /></UiField>
    </FilterBar>
    <ResourceState :resource="list.resource">
      <NothingHere v-if="list.rows.value.length === 0" :list="list" :none="word('none')" :none-so="word('noneSo')" :opens-with="word('alive')" />
      <template v-else>
        <DataTable framed :columns="columns" :rows="list.rows.value" :row-to="(row) => `/strategy/brands/${row.id}`">
          <template #cell-chosen="{ row }"><input v-if="row.state === 'proposed'" type="checkbox" class="tick" :aria-label="`${word('choose')}: ${inLocale(row, 'name', locale)}`" :checked="chosen.includes(row.id)" @click.stop @change="tick(row.id, $event.target.checked)" /></template>
          <template #cell-name="{ row }"><router-link class="name" :to="`/strategy/brands/${row.id}`" @click.stop><bdi>{{ inLocale(row, 'name', locale) }}</bdi></router-link><StatusChip v-if="isSaid(stateOf(row))" class="how" :tone="stateOf(row).tone" :label="stateOf(row).state" /></template>
          <template #cell-role="{ row }">
            <template v-if="row.roles.length > 0">{{ isolateFigures(roles(row)) }}<span v-if="isUnproven(row)" class="more">{{ word('unproven') }}</span></template>
            <span v-else class="more">{{ word('noRole') }}</span>
          </template>
          <template #cell-offers="{ row }">{{ formatNumber(row.offers, { locale }) }}</template>
          <template #cell-assets="{ row }">{{ formatNumber(row.assets, { locale }) }}</template>
        </DataTable>
        <ListNotes v-if="usual.length > 0" :notes="usual" />
      </template>
      <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
    </ResourceState>
  </div>
</template>

<style scoped>
.list { display: grid; gap: var(--space-3); min-width: 0; }
.tick { width: 18px; height: 18px; accent-color: var(--bone); }
.name { font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.more { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.how { margin-inline-start: var(--space-2); }
.where { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-head); }
.where li { display: grid; grid-template-columns: minmax(0, 7rem) minmax(0, 1fr); gap: var(--space-3); }
.where b { font-size: var(--type-2); font-weight: var(--weight-name); }
.where span { display: grid; gap: var(--space-1); min-width: 0; }
.where a { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--text-2); text-decoration: none; }
.where a:hover { text-decoration: underline; }
</style>
