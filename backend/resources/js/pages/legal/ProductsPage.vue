<script setup>
/*
 * Every product against the markets it is sold in.
 *
 * A market nobody has opened a file for reads "Not recorded", in the lead and in every cell. That is
 * the answer for most products on most days, and it never reads as permission.
 */
import { computed, watch } from 'vue';
import DataTable from '../../components/DataTable.vue';
import FigureStrip from '../../components/FigureStrip.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ProductTabs from '../../components/legal/products/ProductTabs.vue';
import ResourceState from '../../components/ResourceState.vue';
import SearchField from '../../components/legal/SearchField.vue';
import SeeToFirst from '../../components/legal/products/SeeToFirst.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import UiSwitch from '../../components/UiSwitch.vue';
import { productFiles as api } from '../../api/endpoints.js';
import { useCompanyResource, useLegalView } from '../../composables/useLegalScope.js';
import { useListQuery } from '../../composables/useListQuery.js';
import { useI18n } from '../../i18n/index.js';
import { useTerminologyStore } from '../../stores/terminology.js';
import { isolateFigures } from '../../components/figureText.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';
import { inLocale } from '../../lib/bilingual.js';
import { counted } from '../../lib/legalRisk.js';
import { daysText, daysTone, fileCounts, paperName, stateTone } from '../../lib/legalProducts.js';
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

const figures = computed(() => [
    { key: 'supported', label: t('legal.products.supported'), metric: counted(counts.value.supported), kind: 'count' },
    { key: 'unfinished', label: t('legal.products.unfinished'), metric: counted(counts.value.unfinished), kind: 'count' },
    { key: 'troubled', label: t('legal.products.troubled'), metric: counted(counts.value.troubled), kind: 'count', tone: 'danger' },
    { key: 'recalls', label: t('legal.products.openRecalls'), metric: counted(about.value?.open_recalls), kind: 'count', tone: 'danger', to: '/legal/products/recalls' },
    { key: 'reports', label: t('legal.products.openReports'), metric: counted(about.value?.open_reports), kind: 'count', tone: 'warning', to: '/legal/products/reports' },
]);

const expiringColumns = computed(() => [
    { key: 'product', label: terminology.term('product', t('legal.products.product')), primary: true },
    { key: 'market', label: t('legal.products.market') },
    { key: 'what', label: t('legal.products.paper') },
    { key: 'on', label: t('legal.products.runsOut'), nowrap: true },
    { key: 'days', label: t('legal.products.left') },
]);

const columns = computed(() => [
    { key: 'name', label: terminology.term('product', t('legal.products.product')), sortable: true, defaultDirection: 'asc', primary: true, width: '34%' },
    ...markets.value.map((market) => ({ key: `market-${market.id}`, label: inLocale(market, 'name', locale.value), market })),
]);

/** The countries a product goes to with no file of it in force there. A country named by two companies is said once. */
const soldWithout = (row) => (row.sold_without?.length
    ? t('legal.products.trade.listed', { countries: formatList([...new Set(row.sold_without.map((line) => soldTo(line.country, locale.value)))], locale.value) })
    : null);
const stateIn = (row, market) => row.markets.find((square) => square.jurisdiction_id === market.id)?.state ?? 'not_recorded';
const expiring = computed(() => (about.value?.expiring ?? []).map((row) => ({ ...row, key: `${row.what}-${row.id}-${row.file_id}` })));
</script>

<template>
  <LegalPage :title="t('legal.products.title')" :subtitle="t('legal.products.subtitle')" :follows="['place', 'day']">
    <ProductTabs />

    <ResourceState :resource="summary">
      <LeadFigure :label="t('legal.products.onFile')" :metric="counted(about.products_on_file)" kind="count">
        <p class="scope">{{ isolateFigures(t('legal.products.ofBooks', { n: formatNumber(about.products, { locale }) })) }}</p>
        <p v-if="about.products > about.products_on_file" class="scope">
          {{ isolateFigures(tn('legal.products.notOnFile', about.products - about.products_on_file)) }}
        </p>
      </LeadFigure>

      <FigureStrip :figures="figures" />

      <PageSection :title="t('legal.products.expiring')" :subtitle="t('legal.products.expiringNote', { n: about.expiring_within_days })" :framed="expiring.length > 0">
        <DataTable v-if="expiring.length > 0" :columns="expiringColumns" :rows="expiring" row-key="key" :row-to="(row) => `/legal/products/files/${row.file_id}`">
          <template #cell-product="{ row }">
            <router-link :to="`/legal/products/files/${row.file_id}`" class="record" @click.stop><bdi>{{ row.product }}</bdi></router-link>
          </template>
          <template #cell-market="{ row }">{{ inLocale(row, 'market', locale) }}</template>
          <template #cell-what="{ row }">{{ paperName(row, t) }}</template>
          <template #cell-on="{ value }">{{ formatDate(value, locale) }}</template>
          <template #cell-days="{ value }"><StatusChip :tone="daysTone(value)" :label="daysText(value, { t, tn })" /></template>
        </DataTable>
        <NothingYet v-else :text="viewed ? t('legal.view.nothing') : t('legal.products.expiringNone', { n: about.expiring_within_days })" />
        <p v-if="about.expiring_total > expiring.length" class="more">
          {{ isolateFigures(t('legal.products.expiringMore', { n: expiring.length, total: about.expiring_total })) }}
        </p>
      </PageSection>
    </ResourceState>

    <SeeToFirst />

    <PageSection :title="t('legal.products.all')" :subtitle="t('legal.products.allNote')">
      <FilterBar class="filters">
        <SearchField id="products-search" :model-value="query.search" :label="t('app.search')" :placeholder="t('legal.products.search')" @update:model-value="setFilter('search', $event)" />
        <UiSwitch
          :model-value="query.on_file !== null"
          :label="t('legal.products.onlyOnFile')"
          @update:model-value="setFilter('on_file', $event ? 1 : null)"
        />
      </FilterBar>

      <ResourceState :resource="list" :rows="6">
        <div class="framed">
          <DataTable
            :columns="columns"
            :rows="rows"
            :sort="meta.sort"
            :direction="meta.direction"
            :empty-text="t('legal.products.noneFound')"
            :row-to="(row) => `/legal/products/${row.id}`"
            @sort="setSort"
          >
            <template #cell-name="{ row }">
              <router-link :to="`/legal/products/${row.id}`" class="record" @click.stop><bdi>{{ row.name }}</bdi></router-link>
              <span v-if="row.reference" class="code"><bdi>{{ row.reference }}</bdi></span>
              <span v-if="soldWithout(row)" class="without">{{ soldWithout(row) }}</span>
            </template>
            <template v-for="market in markets" :key="market.id" #[`cell-market-${market.id}`]="{ row }">
              <span v-if="stateIn(row, market) === 'not_recorded'" class="quiet">{{ t('legal.products.state.not_recorded') }}</span>
              <StatusChip v-else :tone="stateTone(stateIn(row, market))" :label="t(`legal.products.state.${stateIn(row, market)}`)" />
            </template>
          </DataTable>
        </div>
        <p v-if="meta.markets_total > markets.length" class="more">
          {{ isolateFigures(t('legal.products.marketsLeftOut', { shown: markets.length, total: meta.markets_total })) }}
        </p>
        <TablePager v-if="meta.total > 0" :meta="meta" @page="setPage" @per-page="setPerPage" />
        <ListNotes :notes="salesNotes(meta.sales, { t, locale })" />
      </ResourceState>
    </PageSection>
  </LegalPage>
</template>

<style scoped>
.scope { margin: 0 0 var(--space-2); }
.filters { margin-block-end: var(--space-3); }
.record { color: var(--text); font-weight: 500; text-decoration: none; }
.record:hover { color: var(--brand-ink); text-decoration: underline; }
.code { display: block; font-size: var(--type-0); color: var(--text-muted); }
.without { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); line-height: var(--leading-body); color: var(--warning-text); }
.quiet { font-size: var(--type-1); color: var(--text-muted); }
.more { margin: var(--space-2) 0 0; font-size: var(--type-1); color: var(--text-muted); }
@media (min-width: 641px) {
    .framed {
        overflow: hidden;
        background: var(--surface);
        border-radius: var(--radius-lg);
    }
}
</style>
