<script setup>
/*
 * Every product against the markets it is sold in.
 *
 * What ended and what ends soon leads, a line each along its days; beside it what is open against a product, and how few of the
 * products of the books have a file at all. In the list a product names the markets it has a file in. The others are not recorded,
 * which is said once under the list with their names: it is the answer for most products, and it never reads as permission.
 */
import { computed, ref, watch } from 'vue';
import DataTable from '../../components/DataTable.vue';
import DotCount from '../../components/layout/DotCount.vue';
import EndsAlong from '../../components/legal/products/EndsAlong.vue';
import FigureText from '../../components/ui/FigureText.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NameCell from '../../components/legal/NameCell.vue';
import PageComing from '../../components/layout/PageComing.vue';
import ProductTabs from '../../components/legal/products/ProductTabs.vue';
import Register from '../../components/layout/Register.vue';
import ResourceState from '../../components/ResourceState.vue';
import SearchField from '../../components/legal/SearchField.vue';
import SeeToFirst from '../../components/legal/products/SeeToFirst.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import Tile from '../../components/layout/Tile.vue';
import { productFiles as api } from '../../api/endpoints.js';
import { useCompanyResource, useLegalView } from '../../composables/useLegalScope.js';
import { useListQuery } from '../../composables/useListQuery.js';
import { useI18n } from '../../i18n/index.js';
import { useTerminologyStore } from '../../stores/terminology.js';
import { isolateFigures } from '../../components/figureText.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';
import { inLocale, inOneLine } from '../../lib/bilingual.js';
import { counted } from '../../lib/legalRisk.js';
import { fileCounts, paperName, stateTone } from '../../lib/legalProducts.js';
import { salesNotes, soldTo } from '../../lib/productTrade.js';

const { t, tn, locale } = useI18n();
const terminology = useTerminologyStore();
terminology.load();

const { view, viewed } = useLegalView(['place', 'day']);
const summary = useCompanyResource((signal) => api.summary(view.value, signal), () => JSON.stringify(view.value));
const about = computed(() => summary.data.value?.data ?? null);
const counts = computed(() => fileCounts(about.value?.statuses));

const { query, params, setPage, setPerPage, setSort, setFilter } = useListQuery({
    defaults: { per_page: 10, search: null, on_file: null, sort: 'name', direction: 'asc' },
    onChange: () => list.load(),
});
const list = useCompanyResource((signal) => api.products({ ...view.value, ...params() }, signal), () => JSON.stringify(view.value));
watch(view, () => { if (query.page > 1) setPage(1); });

const rows = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? null);
const markets = computed(() => meta.value?.markets ?? []);

const near = ref(null);
const expiring = computed(() => (about.value?.expiring ?? []).map((row) => ({
    key: `${row.what}-${row.id}-${row.file_id}`, name: row.product, under: inOneLine([paperName(row, t), inLocale(row, 'market', locale.value)], locale.value),
    days: row.days, on: row.on, to: `/legal/products/files/${row.file_id}`,
})));
/** How many ended is known where the soonest that were sent reach past today, or are all there are. */
const ended = computed(() => {
    const gone = expiring.value.filter(({ days }) => days < 0).length;

    return gone < expiring.value.length || gone === about.value?.expiring_total ? gone : null;
});
/** Where nothing ends, how few of the products have a file leads, and the words that nothing does stand under it. */
const isCalm = computed(() => about.value.expiring_total === 0);
const nothingEnds = computed(() => (viewed.value ? t('legal.view.nothing') : t('legal.products.expiringNone', { n: about.value.expiring_within_days })));
/** What leads: what ended; where nothing has, what ends soon. */
const lead = computed(() => {
    const { expiring_total: total } = about.value;
    if (isCalm.value) return { label: t('legal.products.onFile'), metric: counted(about.value.products_on_file) };
    if (!ended.value) return { label: t('legal.products.expiring'), metric: counted(total) };

    return { label: t('legal.products.ended'), metric: counted(ended.value) };
});
const beside = computed(() => {
    const { expiring_total: total, expiring_within_days: within } = about.value;

    return [
        ...(isCalm.value ? standing.value.map(({ count, ...one }) => ({ ...one, metric: counted(count), kind: 'count' })) : []),
        ended.value && total > ended.value && { key: 'soon', label: t('legal.products.endsWithin', { n: within }), metric: counted(total - ended.value), kind: 'count' },
        { key: 'troubled', label: t('legal.products.troubled'), metric: counted(counts.value.troubled), kind: 'count', tone: counts.value.troubled > 0 ? 'danger' : undefined },
        ...(isStill.value ? open.value.map(({ count, ...one }) => ({ ...one, metric: counted(count), kind: 'count' })) : []),
    ].filter(Boolean);
});

/** What is open against a product, each with its own register. */
const open = computed(() => [
    { key: 'recalls', label: t('legal.products.openRecalls'), count: about.value?.open_recalls ?? null, to: '/legal/products/recalls' },
    { key: 'reports', label: t('legal.products.openReports'), count: about.value?.open_reports ?? null, to: '/legal/products/reports' },
].filter(({ count }) => count !== null));
const isAnyOpen = computed(() => open.value.some(({ count }) => count > 0));
/** Nothing ends and nothing is open: the two counts of what is open stand among the others, and no piece of its own is needed for them. */
const isStill = computed(() => isCalm.value && !isAnyOpen.value);
const standing = computed(() => ['supported', 'unfinished'].map((key) => ({ key, label: t(`legal.products.${key}`), count: counts.value[key] })));

const lenses = computed(() => [
    { key: 'all', label: t('legal.products.all') },
    { key: 'on_file', label: t('legal.products.onlyOnFile') },
]);
const columns = computed(() => [
    { key: 'name', label: terminology.term('product', t('legal.products.product')), sortable: true, defaultDirection: 'asc', primary: true, width: '40%' },
    { key: 'files', label: t('legal.products.file.standing') },
    { key: 'without', label: t('legal.products.trade.flagged'), prose: true },
]);

/** The countries a product goes to with no file of it in force there. A country named by two companies is said once. */
const soldWithout = (row) => formatList([...new Set((row.sold_without ?? []).map((line) => soldTo(line.country, locale.value)))], locale.value);
/** The markets it has a file in, each with where it stands. A market that is not among them has none, and the line under the list says so. */
const onFile = (row) => row.markets.filter(({ state }) => state !== 'not_recorded').map((square) => ({
    ...square, name: inLocale(markets.value.find(({ id }) => id === square.jurisdiction_id), 'name', locale.value),
}));
</script>

<template>
  <LegalPage :title="t('legal.products.title')" :subtitle="t('legal.products.subtitle')" :follows="['place', 'day']">
    <ProductTabs />

    <ResourceState :resource="summary">
      <template #coming="{ state, closed }"><PageComing :state="state" :told="closed" form="step" @retry="summary.load()" /></template>
      <LeadArea form="step" :label="lead.label" :metric="lead.metric" kind="count" :facts="beside">
        <div v-if="isCalm">
          <p class="told">{{ isolateFigures(t('legal.products.ofBooks', { n: formatNumber(about.products, { locale }) })) }}</p>
          <DotCount v-if="about.products > 0" class="held__dots" :count="about.products_on_file" :of="about.products" :lines="6" />
          <p v-if="about.products > about.products_on_file" class="told">{{ isolateFigures(tn('legal.products.notOnFile', about.products - about.products_on_file)) }}</p>
          <p class="told">{{ nothingEnds }}</p>
        </div>
        <EndsAlong v-else v-model:near="near" :items="expiring" :label="t('legal.products.expiring')" :ahead="about.expiring_within_days" />
        <template v-if="about.expiring_total > expiring.length" #foot>
          <p class="told">{{ isolateFigures(t('legal.products.expiringMore', { n: expiring.length, total: about.expiring_total })) }}</p>
        </template>
        <template v-if="!isStill" #beside="{ grips }">
          <Tile :title="t('legal.products.openNow')" :hue="isAnyOpen ? 'coral' : null" :grips="grips" :wide="12">
            <ul class="open">
              <li v-for="one in open" :key="one.key">
                <FigureText class="open__count" :value="one.count" kind="count" />
                <router-link :to="one.to" class="open__to">{{ one.label }}</router-link>
                <DotCount v-if="one.count > 0" :count="one.count" :lines="1" large />
              </li>
            </ul>
          </Tile>
        </template>
        <template v-if="!isCalm" #others>
          <Tile :title="t('legal.products.onFile')" hue="teal" :wide="12">
            <div class="held">
              <FigureText class="held__count" :value="about.products_on_file" kind="count" />
              <ul class="held__files">
                <li v-for="one in standing" :key="one.key"><b class="num">{{ formatNumber(one.count, { locale }) }}</b> {{ one.label }}</li>
              </ul>
            </div>
            <p class="told held__of">{{ isolateFigures(t('legal.products.ofBooks', { n: formatNumber(about.products, { locale }) })) }}</p>
            <DotCount v-if="about.products > 0" class="held__dots" :count="about.products_on_file" :of="about.products" :lines="6" />
            <p v-if="about.products > about.products_on_file" class="told">{{ isolateFigures(tn('legal.products.notOnFile', about.products - about.products_on_file)) }}</p>
          </Tile>
        </template>
      </LeadArea>
    </ResourceState>

    <SeeToFirst />

    <Register
      :label="t('legal.products.all')" :noun="t('legal.products.all')" :held="meta?.total ?? null" opening="line"
      :lenses="lenses" :on="query.on_file === null ? 'all' : 'on_file'" @lens="(key) => setFilter('on_file', key === 'on_file' ? 1 : null)"
    >
      <template #bar>
        <FilterBar>
          <SearchField id="products-search" :model-value="query.search" :label="t('app.search')" :placeholder="t('legal.products.search')" @update:model-value="setFilter('search', $event)" />
        </FilterBar>
      </template>
      <ResourceState :resource="list" :rows="6">
        <DataTable
          :columns="columns"
          :rows="rows"
          :sort="meta.sort"
          :direction="meta.direction"
          :empty-text="t('legal.products.noneFound')"
          :row-to="(row) => `/legal/products/${row.id}`"
          @sort="setSort"
        >
          <template #cell-name="{ row }"><NameCell :to="`/legal/products/${row.id}`" :name="row.name" :under="[row.reference]" /></template>
          <template #cell-files="{ row }">
            <ul v-if="onFile(row).length > 0" class="squares">
              <li v-for="square in onFile(row)" :key="square.jurisdiction_id">{{ square.name }} <StatusChip :tone="stateTone(square.state)" :label="t(`legal.products.state.${square.state}`)" /></li>
            </ul>
          </template>
          <template #cell-without="{ row }"><span v-if="row.sold_without?.length" class="without">{{ soldWithout(row) }}</span></template>
        </DataTable>
        <TablePager v-if="meta.total > 0" :meta="meta" @page="setPage" @per-page="setPerPage" />
        <ListNotes
          class="notes"
          :notes="[
            rows.length > 0 && markets.length > 0 && t('legal.products.unnamed', { markets: formatList(markets.map((market) => inLocale(market, 'name', locale)), locale) }),
            meta.markets_total > markets.length && t('legal.products.marketsLeftOut', { shown: markets.length, total: meta.markets_total }),
            ...salesNotes(meta.sales, { t, locale }),
          ].filter(Boolean)"
        />
      </ResourceState>
    </Register>
  </LegalPage>
</template>

<style scoped>
.told { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.open { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.open li { display: grid; align-content: start; justify-items: start; gap: var(--space-2); }
.open__count { font-size: var(--type-6); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.open__to { font-size: var(--type-1); font-weight: var(--weight-name); color: inherit; text-decoration: none; }
.open__to:hover { text-decoration: underline; text-underline-offset: 3px; }
.held { display: flex; flex-wrap: wrap; align-items: end; justify-content: space-between; gap: var(--space-3) var(--space-5); }
.held__count { font-size: var(--type-6); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.held__files { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); }
.held__of { margin-block-start: var(--space-2); }
.held__dots { margin-block: var(--space-4) var(--space-3); }
.squares { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); }
.squares li { display: inline-flex; align-items: center; gap: var(--space-2); }
.notes { margin-block-end: var(--space-4); }
.without { font-size: var(--type-1); color: var(--text-2); }
</style>
