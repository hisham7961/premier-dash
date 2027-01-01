<script setup>
/*
 * Products.
 *
 * The cost column exists only when the API says `meta.cost_visible`. Not greyed out, not
 * shown as dashes — absent, so the table does not disclose that there is a cost to see.
 *
 * It is a register of things and not of papers, so it keeps its table: a catalogue is read down the price and cost
 * columns, which a list of two-line rows cannot be. What it takes from the register pattern is the lead — how many
 * there are — and the row of narrowings.
 *
 * Nothing stands on the signal beside that count. Everything in a catalogue is ordinary; there is no row here that
 * somebody has to do something about, and a figure put there to fill the place would be the opposite of what the
 * signal is for.
 */
import { computed, onMounted, watch } from 'vue';
import ColumnsMenu from '../components/records/ColumnsMenu.vue';
import NothingFound from '../components/records/NothingFound.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import FilterBar from '../components/legal/FilterBar.vue';
import UiField from '../components/UiField.vue';
import UiInput from '../components/UiInput.vue';
import UiSwitch from '../components/UiSwitch.vue';
import Register from '../components/layout/Register.vue';
import HeadFigure from '../components/records/HeadFigure.vue';
import Lanes from '../components/records/Lanes.vue';
import DotCount from '../components/layout/DotCount.vue';
import Party from '../components/records/Party.vue';
import DataTable from '../components/DataTable.vue';
import TablePager from '../components/TablePager.vue';
import StatusChip from '../components/StatusChip.vue';
import CompanyChip from '../components/CompanyChip.vue';
import MoneyText from '../components/MoneyText.vue';
import { formatDecimal, moneyDecimals } from '../lib/money.js';
import { inView } from '../lib/share.js';
import { analytics, records } from '../api/endpoints.js';
import { sameForAll } from '../lib/sameForAll.js';
import { useShownColumns } from '../composables/useShownColumns.js';
import { useResource } from '../composables/useResource.js';
import { useComing } from '../composables/useComing.js';
import { useListQuery } from '../composables/useListQuery.js';
import { useCounts } from '../composables/useCounts.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { isAvailable } from '../lib/metric.js';
import { sharedCurrency } from '../lib/columns.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const filters = useFilterStore();

/*
 * What this business calls what it sells — V3 §15. A services company sells Services, not
 * Products; every other activity in the registry says nothing about the word, and for those
 * the default stands.
 *
 * The heading takes the plural and the name column the singular, from the same table: a
 * heading reading "الخدمات" over a column reading "المنتج" is the half-translation §15 is not
 * worth having.
 */
const terminology = useTerminologyStore();
terminology.load();

const { query, params, setPage, setPerPage, setSort, setFilter, isNarrowed, letAll } = useListQuery({
    defaults: { sort: 'sku', direction: 'asc' },
    onChange: () => load(),
});

const { data, state, load, blocked } = useResource((signal) => records.products(params(), signal));

const rows = computed(() => data.value?.data ?? []);
const meta = computed(() => data.value?.meta ?? null);
const costVisible = computed(() => Boolean(meta.value?.cost_visible));

/*
 * What sold most this year, drawn over the list for whoever may see the sales; each lane is the way to that product. How many of them are on
 * the shelf stands beside it for whoever may see the stock, and in the corner how many carry no brand.
 */
const sold = useResource((signal) => analytics.sales({ ...filters.query, range: 'this_year' }, signal));
const shelf = useResource((signal) => analytics.inventory({ ...filters.query, range: 'this_year' }, signal));
const soldIn = computed(() => sold.data.value?.meta?.reporting_currency ?? sold.data.value?.data?.meta?.reporting_currency ?? '');
const best = computed(() => (sold.data.value?.data?.top_products ?? []).filter((one) => one.state === 'ok' && one.kind === 'product').slice(0, 5).map((one) => ({ key: one.key, name: one.name, value: one.value, to: `/products/${one.key}` })));
const inStock = computed(() => shelf.data.value?.data?.position?.products_in_stock ?? null);
const { counts, load: count } = useCounts(records.products, { all: {}, unbranded: { unbranded: 1 } });
/** Some without a brand among others that have one are worth finding. Where no product has one, the line under the count says it for all. */
const unbranded = computed(() => (counts.value.unbranded !== null && counts.value.unbranded === counts.value.all ? null : { key: 'unbranded', label: t('products.lenses.unbranded'), held: counts.value.unbranded, lens: 'unbranded' }));
const short = (value) => formatDecimal(String(value), { compact: true, decimals: 0, locale: locale.value });
const isComing = useComing(sold, shelf);
const ask = () => {
    if (auth.can('sales.view')) sold.load();
    if (auth.can('inventory.view')) shelf.load();
};
const priced = computed(() => inView(rows.value, (row) => row.list_price, (row) => row.currency));

// One currency across the page goes in the heading; a mixed page says it on every row.
const pageCurrency = computed(() => sharedCurrency(rows.value));
const inCurrency = (label) => (pageCurrency.value
    ? t('app.inCurrency', { label, currency: pageCurrency.value })
    : label);

/*
 * A cost of zero is Odoo's way of saying nobody has entered one, not that the goods were
 * free, and the inventory valuation excludes those products for exactly that reason. The
 * column says so rather than printing 0.000, which reads as a real price.
 */
const hasCost = (row) => row.cost != null && Number(row.cost) > 0;

/*
 * The price as one bar and the cost as its beginning, equally long in every row: which product leaves much over its cost and which leaves
 * nothing is seen down the column. No share is written, because none was sent. Without a cost, or in two currencies, the bar is open.
 */
function within(row) {
    const [price, cost] = [Number(row.list_price), Number(row.cost)];
    if (!hasCost(row) || !(price > 0) || (row.cost_currency ?? row.currency) !== row.currency) return null;

    return Math.min(1, cost / price);
}

/*
 * Note 6's company label, beside the name rather than in a column of its own — the one list
 * where that is the right shape.
 *
 * Odoo shares a product between the companies of one database, so `products.company_id` is
 * null for most of them and the row is honestly company-less: a column of its own would be a
 * column of dashes, and the suppliers list already states the rule that a column of dashes
 * invites the owner to ask why the screen is broken. A product that IS pinned to one company
 * is the exception worth marking, so the chip rides in the name cell and appears only on those
 * rows. "Which of my companies sell this" is a different question, derived from the order
 * lines, and the product's own page answers it in words.
 */
const { showCompanyChips } = useCompanyChips();

const asText = (value) => (value === null || value === undefined || value === '' ? null : String(value));
/** Whether the archived ones are in the list as well. */
const withArchived = computed(() => asText(query.include_archived) !== null);

const allColumns = computed(() => {
    const list = [
        { key: 'name', label: terminology.term('product', t('products.name')), sortable: true, primary: true, defaultDirection: 'asc' },
        { key: 'sku', label: t('products.sku'), sortable: true, mono: true, defaultDirection: 'asc' },
        { key: 'brand', label: t('products.brand') },
        { key: 'unit', label: t('products.uom') },
        { key: 'price', label: inCurrency(t('products.price')), sortable: true, align: 'end', numeric: true, ...(costVisible.value ? {} : { share: priced.value, hue: 'amber' }) },
    ];
    if (costVisible.value) {
        list.push({ key: 'cost', label: inCurrency(t('products.cost')), sortable: true, align: 'end', numeric: true });
        list.push({ key: 'within', label: t('products.within'), width: '24%', beside: true });
    }
    /*
     * Whether a product is in use is a column only while the archived ones are in the list. Without that narrowing the
     * server sends active products alone, so the column would say the same word on every row — and a word repeated on
     * every row hides the one that differs.
     */
    if (withArchived.value) list.push({ key: 'active', label: t('products.active'), align: 'center' });
    return list;
});
/*
 * A brand or a unit that every product on the page shares is said once under the count, and the columns that are left
 * tell the products apart. A page of products without a brand says so in the same place.
 */
const SAID_ONCE = ['brand', 'unit'];
const cellOf = (row, key) => (key === 'brand' ? row.brand?.name : row[key]) ?? '';
const shared = computed(() => sameForAll(allColumns.value, rows.value, {
    of: cellOf,
    keep: ({ key }) => !SAID_ONCE.includes(key),
    said: ({ key, label }, value, isUsual) => (isUsual ? null : t('enterprise.ground.everyRow', { label, value: value === '' ? t(`products.without.${key}`) : value })),
}));
const columns = computed(() => shared.value.columns);
const choice = useShownColumns('products', columns, () => meta.value?.sort);

/*
 * The narrowings worth a press, each one a filter the endpoint already takes: one of them stands at a time. Whether the archived ones are
 * in the list goes with any of them, so it is a switch of its own beside the search. They were two switches before, labelled with the name
 * of the thing they filter rather than with what they do, so the one that let archived products in read "Active" and the one that kept
 * only products without a brand read "Brands".
 */
const LENSES = [
    { key: 'all', set: { storable_only: null, unbranded: null } },
    { key: 'storable', set: { storable_only: 1, unbranded: null } },
    { key: 'unbranded', set: { storable_only: null, unbranded: 1 } },
];

const on = computed(() => LENSES.find((lens) => Object.entries(lens.set)
    .every(([key, value]) => asText(query[key]) === asText(value)))?.key ?? null);

const lenses = computed(() => LENSES.map((lens) => ({ key: lens.key, label: t(`products.lenses.${lens.key}`), held: null })));

function choose(key) {
    const lens = LENSES.find((one) => one.key === key);
    if (!lens) return;
    Object.entries(lens.set).forEach(([field, value]) => setFilter(field, value));
}

onMounted(() => {
    load();
    count();
    ask();
});
watch(() => filters.query, ask, { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader :title="terminology.term('products', t('products.title'))" />

        <Register
            :label="terminology.term('products', t('products.title'))"
            :noun="terminology.term('products', t('products.title'))"
            :held="meta?.total ?? null"
            :notes="shared.forAll"
            :lenses="lenses"
            :on="on"
            hue="amber"
            :coming="isComing"
            :exception="unbranded"
            :drawn="best.length ? t('records.soldMost', { currency: soldIn }) : null"
            @lens="choose"
        >
            <template v-if="best.length" #drawing><Lanes class="best" :label="t('records.soldMost', { currency: soldIn })" :items="best" :say="short" hue="amber" /></template>
            <template v-if="best.length && inStock" #second><HeadFigure :label="t('records.onTheShelf')" :metric="inStock" kind="count" /><DotCount v-if="isAvailable(inStock) && on === 'all' && !withArchived && counts.all >= Number(inStock.value)" class="shelf" :count="Number(inStock.value)" :of="counts.all" :lines="6" /></template>
            <template #bar>
                <FilterBar>
                    <UiField :label="t('app.search')">
                        <UiInput
                            :model-value="query.search ?? ''"
                            :placeholder="t('app.search')"
                            type="search"
                            @update:model-value="setFilter('search', $event)"
                        />
                    </UiField>
                    <UiSwitch
                        :model-value="withArchived"
                        :label="t('products.lenses.archived')"
                        @update:model-value="setFilter('include_archived', $event ? 1 : null)"
                    />
                    <ColumnsMenu :choice="choice" />
                </FilterBar>
            </template>

            <DataTable
                :columns="choice.shown.value"
                :rows="rows"
                :sort="meta?.sort"
                :direction="meta?.direction"
                :loading="state === 'loading' && !rows.length"
                :state="state"
                :empty-text="t('products.empty')"
                :row-to="(row) => `/products/${row.id}`"
                @sort="setSort"
                @retry="load"
            >
                <template #nothing><NothingFound :narrowed="isNarrowed" :nothing="t('products.empty')" @all="letAll" /></template>
                <template #cell-name="{ row }">
                    <span class="product">
                        <Party :name="row.name ?? '—'" plain />
                        <!-- `labelled` left on: unlike the other lists this chip has no column
                             heading above it, so it has to name itself to a screen reader. -->
                        <CompanyChip v-if="showCompanyChips && row.company_id" :company-id="row.company_id" size="sm" />
                    </span>
                </template>
                <template #cell-brand="{ row }"><bdi>{{ row.brand?.name ?? '—' }}</bdi></template>
                <template #cell-price="{ row }">
                    <MoneyText :value="row.list_price" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" :show-currency="!pageCurrency" />
                </template>
                <template #cell-cost="{ row }">
                    <span v-if="!hasCost(row)" class="no-cost" :title="t('products.costNotRecorded')">—</span>
                    <MoneyText
                        v-else
                        :value="row.cost"
                        :currency="row.cost_currency ?? row.currency"
                        :decimals="moneyDecimals(row.cost_currency_decimals, row.currency_decimals)"
                        :show-currency="!pageCurrency || row.cost_currency !== row.currency"
                    />
                </template>
                <template #cell-within="{ row }">
                    <span class="within" :class="{ hatched: within(row) === null, 'within--over': within(row) === 1 }"><i v-if="within(row) !== null" :style="{ inlineSize: `${within(row) * 100}%` }" /><span class="sr-only">{{ within(row) === null ? t('products.costNotRecorded') : t(within(row) === 1 ? 'products.withinOver' : 'products.withinUnder') }}</span></span>
                </template>
                <template #cell-active="{ row }">
                    <StatusChip :tone="row.active ? 'positive' : 'neutral'" :label="row.active ? t('app.yes') : t('app.no')" />
                </template>
            </DataTable>

            <template #foot>
                <TablePager rows :meta="meta" @page="setPage" @per-page="setPerPage" />
            </template>
        </Register>
    </PageBody>
</template>

<style scoped>
/* The chip wraps under a long product name rather than stretching the column. */
.product {
    display: inline-flex;
    align-items: center;
    flex-wrap: wrap;
    gap: var(--space-2);
}
.shelf { margin-block-start: var(--space-4); }
@media (max-width: 640px) { .shelf { display: none; } }
/* On the block of goods the lanes are of the ink that stands on it. */
.best :deep([class*='hue-']) { --hue: var(--on); --hue-lit: var(--on); --hue-deep: var(--on); }
.best :deep(.lanes__mark)::after { border-color: var(--on); background: var(--fill-a); }
/* Goods cost amber, what the price leaves over them violet; a price nobody knows the cost of is hatched. */
.within { display: block; overflow: hidden; block-size: 14px; min-inline-size: 96px; border-radius: var(--corner-pill); }
.within:not(.hatched) { background: var(--violet-hue); }
.within i { display: block; block-size: 100%; border-inline-end: 3px solid var(--tile); background: var(--amber-hue); }
.within--over i { border: 0; background: var(--coral-hue); }
.no-cost {
    color: var(--text-muted);
}

</style>
