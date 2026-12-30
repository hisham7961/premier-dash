<script setup>
/*
 * Stock: by item, by location, and batches by expiry.
 *
 * Internal locations only — stock sitting in a customer or supplier location has
 * already moved and counting it would overstate what is actually on the shelf. The API
 * says so in its meta and this page repeats it rather than leaving the reader to wonder.
 *
 * ## Three tabs, because they are three questions
 *
 * **By item** is the one the owner's note of this round asked for: *"المخازن والمجموع من
 * الصنف … لازم يكون عارفين هذا الصنف وين وكم باقي."* One row per item, its total across every
 * place it is held in, and the warehouses and shelves beneath it. It is the default, because
 * it is the question somebody opening a stock screen is usually asking.
 *
 * **By location** is the quant list this page used to be, kept unchanged. It is the right
 * answer to "what is on this shelf" — a stock-take reads down it — and it is what the lot and
 * valuation columns belong to. Folding the two together would have given one list that
 * answers neither.
 *
 * **Batches** is expiry, which is a property of the lot rather than of where the lot sits.
 *
 * ## What leads, and the figure that is not here
 *
 * The register's count: how many items the present narrowing holds, as the server counted them. There is deliberately
 * **no quantity above the list**. A lead figure here would have to add 5,141 units to 4,561 kilograms to 2,866 hours,
 * and the sum of those three is not a number — so the notes under the count say that each quantity is in the item's own
 * unit and that nothing is added across them. What could honestly be added is money, and the endpoint serves a
 * valuation per item and none for the register; where the server grows one, it belongs in the lead.
 *
 * What stands on the signal is the batches past their date, counted by the server under the filter its batches take.
 * Everything else in a stock list is ordinary, whichever of the three views is read.
 *
 * The narrowing that was a switch labelled with the thing it filters ("Quantity on hand") is now two lenses that say
 * what they do. It also said the wrong thing: the server leaves out items with nothing on the shelf unless it is asked
 * otherwise, so the switch stood unpressed over a list that was already narrowed.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import NothingFound from '../components/records/NothingFound.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import FilterBar from '../components/legal/FilterBar.vue';
import UiField from '../components/UiField.vue';
import UiInput from '../components/UiInput.vue';
import UiSelect from '../components/UiSelect.vue';
import SegmentedTabs from '../components/SegmentedTabs.vue';
import Shelves from '../components/records/Shelves.vue';
import HeadFigure from '../components/records/HeadFigure.vue';
import Party from '../components/records/Party.vue';
import DataTable from '../components/DataTable.vue';
import ColumnsMenu from '../components/records/ColumnsMenu.vue';
import TablePager from '../components/TablePager.vue';
import StatusChip from '../components/StatusChip.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import MoneyText from '../components/MoneyText.vue';
import CompanyChip from '../components/CompanyChip.vue';
import StateBlock from '../components/StateBlock.vue';
import MetricNotes from '../components/MetricNotes.vue';
import Register from '../components/layout/Register.vue';
import StockItemRow from '../components/inventory/StockItemRow.vue';
import { analytics, records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useShownColumns } from '../composables/useShownColumns.js';
import { useComing } from '../composables/useComing.js';
import { useFilterStore } from '../stores/filters.js';
import { useCounts } from '../composables/useCounts.js';
import { useListQuery } from '../composables/useListQuery.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useNarrow } from '../composables/useNarrow.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useI18n } from '../i18n/index.js';
import { formatNumber, formatDate } from '../lib/format.js';
/*
 * Imported rather than assumed. This page has printed a valuation through `moneyDecimals()`
 * since the server began publishing a precision per amount, and the import was never added —
 * so the one column that needed it threw as it rendered, for exactly the readers who hold
 * `inventory.view_valuation` and nobody else. Found while adding the item view, which prints
 * the same figure the same way.
 */
import { moneyDecimals } from '../lib/money.js';
import { sharedCurrency } from '../lib/columns.js';
import { inView } from '../lib/share.js';
import { useAuthStore } from '../stores/auth.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const filters = useFilterStore();
/** Under this the columns of an item stand under its name (`StockItemRow`), and each figure carries its own code. */
const isNarrow = useNarrow();

/*
 * What this business calls the thing on the shelf — V3 §15. `services` is the one activity
 * that renames a product, and the order, invoice and delivery lines already read its word, so
 * a stock list still headed "المنتج" would disagree with the line the stock was moved against.
 */
const terminology = useTerminologyStore();
terminology.load();

/*
 * `items` first: it answers the question a stock screen is usually opened with. The other two
 * are reached by name, and `tab` is not in the URL — `useListQuery` keeps page, sort and the
 * filters there, and a tab that also lived in the query string would have to agree with a sort
 * key that only one of the three accepts.
 */
const route = useRoute();
// An address that asks for the batches past their day is about batches.
const tab = ref(route.query.expired_only === undefined ? 'items' : 'lots');

const { query, params, setPage, setPerPage, setSort, setFilter, isNarrowed, letAll } = useListQuery({
    defaults: { sort: 'quantity', direction: 'desc' },
    onChange: () => load(),
});

const ENDPOINTS = {
    items: (params, signal) => records.stockByItem(params, signal),
    balances: (params, signal) => records.balances(params, signal),
    lots: (params, signal) => records.lots(params, signal),
};

const { data, state, load, clear, blocked } = useResource((signal) => ENDPOINTS[tab.value](params(), signal));

const rows = computed(() => data.value?.data ?? []);
const meta = computed(() => data.value?.meta ?? null);
const valuationVisible = computed(() => Boolean(meta.value?.valuation_visible));

/* The server writes the scope sentence in both languages; show the reader's own. */
const scopeNote = computed(() => (locale.value === 'ar' ? meta.value?.scope_note_ar : meta.value?.scope_note));

/*
 * The warehouse picker is fed by the API rather than by the rows on screen: a filter built
 * from the current page would only ever offer the warehouses already visible, which is the
 * one thing a filter is for getting past. The endpoint returns only warehouses that hold a
 * position, so the list cannot offer a choice that is certain to come back empty.
 *
 * It appears on balances only. A lot's expiry is a property of the batch, not of where the
 * batch is sitting, and `/inventory/lots` has no warehouse to filter on — a picker there
 * would show a selection the list had quietly ignored.
 */
const warehouses = useResource((signal) => records.warehouses({}, signal));
const warehouseRows = computed(() => warehouses.data.value?.data ?? []);

/*
 * Two companies can hold the same product in a warehouse of the same name, and the rows then
 * read as duplicates of one another. Where that happens the table says which company each row
 * belongs to; with one company in view the column would be dead weight.
 *
 * The cell is a `CompanyChip` — the company's name in the colour the owner chose for it —
 * rather than plain text. The colour is the point: scanning a mixed list for "which of these is
 * the other company's" is a different act from reading a name on every line, and the owner
 * picked a colour per company for exactly this. The warehouse picker below still uses the plain
 * name, because an option in a `<select>` is text and cannot carry a chip.
 *
 * The decision of whether to show them at all comes from `useCompanyChips`, not from the rows
 * on the page. This used to count the distinct companies in `rows`, which is a narrower rule
 * and a worse one: the column appeared and vanished as the reader paged or filtered, because
 * page 3 of a two-company list can easily hold one company's rows only. Every surface that
 * shows a chip now asks the same question in the same place.
 */
const companyName = (id) => auth.companies.find((company) => company.id === id)?.name ?? '—';
const { showCompanyChips } = useCompanyChips();

/*
 * Two companies can own a warehouse of the same name, so the label names the company where
 * the list would otherwise read as the same warehouse twice.
 */
const warehouseOptions = computed(() => {
    const names = warehouseRows.value.map((row) => row.name);
    const ambiguous = new Set(names.filter((name, index) => names.indexOf(name) !== index));

    return [
        { value: '', label: t('stock.allWarehouses') },
        ...warehouseRows.value.map((row) => ({
            value: String(row.id),
            label: ambiguous.has(row.name) ? `${row.name} — ${companyName(row.company_id)}` : row.name,
        })),
    ];
});

// One currency across the page goes in the heading; a mixed page says it on every row.
const pageCurrency = computed(() => sharedCurrency(rows.value, 'value_currency'));
const inCurrency = (label) => (pageCurrency.value
    ? t('app.inCurrency', { label, currency: pageCurrency.value })
    : label);

/* The head of the items: whether they are valued for this reader at all, and the one currency they are valued in. */
const valued = computed(() => tab.value === 'items' && rows.value.some((row) => row.value));
const itemCurrency = computed(() => sharedCurrency(rows.value.map((row) => ({ currency: row.value?.amount === null ? null : row.value?.currency }))));
/** How many of the items on this page Odoo gives no value for: said once, and a dash in their rows. */
const unvalued = computed(() => (tab.value === 'items' ? rows.value.filter((row) => row.value?.unavailable_reason === 'not_recorded').length : 0));

const tabs = computed(() => [
    { value: 'items', label: t('stock.byItem') },
    { value: 'balances', label: t('stock.byLocation') },
    { value: 'lots', label: t('nav.lots') },
]);

/*
 * The item view's own sorts, which are the three figures the list is read for. `places` is
 * offered because "which items are spread across the most branches" is a real question here and
 * the server answers it in the same aggregate. `lot` and `expiry` are not, because an item is
 * not a batch; the endpoint also sorts by name and SKU and this does not offer them, because
 * the search box beside it is the faster way to reach a product you can already name.
 */
const itemSorts = computed(() => [
    { value: 'quantity', label: t('stock.onHand') },
    { value: 'available', label: t('stock.freeToUse') },
    { value: 'places', label: t('stock.placesSort') },
]);

const balanceColumns = computed(() => {
    const list = [
        /*
         * `primary` is pinned rather than inferred. `DataTable` picks the phone card's heading
         * as the first column that is neither a reference nor a figure, and the company column
         * spliced in below is also neither — so a change of order would quietly promote the
         * company name to the heading of every card and demote the item to a label-and-value
         * line beneath it.
         */
        { key: 'product', label: terminology.term('product', t('products.name')), primary: true },
        { key: 'warehouse', label: t('stock.warehouse') },
        { key: 'lot', label: t('inventory.batch'), mono: true },
        { key: 'quantity', label: t('stock.quantity'), sortable: true, align: 'end', numeric: true },
        { key: 'reserved', label: t('stock.reserved'), align: 'end', numeric: true },
        /*
         * Headed "free to use", not "available". The old heading is the word that produced the
         * owner's question — *"الكمية المتوفرة شو هي؟"* — because "available" is also how the
         * tile above this screen labels stock ON HAND, so the same word named two different
         * figures on two screens of the same module. The registry has called this one
         * `available_quantity`, "stock on hand less what is reserved against orders", all
         * along; the heading now says that and the notes beneath the table print the sentence.
         */
        { key: 'available', label: t('stock.freeToUse'), align: 'end', numeric: true },
    ];
    if (showCompanyChips.value) {
        list.splice(1, 0, { key: 'company', label: t('stock.company') });
    }
    if (valuationVisible.value) {
        list.push({ key: 'value', label: inCurrency(t('stock.value')), align: 'end', numeric: true, hue: 'amber', share: inView(rows.value, (row) => row.value, (row) => row.value_currency) });
    }
    return list;
});

const lotColumns = computed(() => [
    { key: 'lot', label: t('inventory.batch'), sortable: true, mono: true, defaultDirection: 'asc' },
    // Pinned for the same reason as the balance table's: see the note there.
    { key: 'product', label: terminology.term('product', t('products.name')), primary: true },
    ...(showCompanyChips.value ? [{ key: 'company', label: t('stock.company') }] : []),
    { key: 'expiry', label: t('inventory.expiry'), sortable: true, defaultDirection: 'asc', nowrap: true },
    { key: 'days_remaining', label: t('inventory.daysRemaining'), figure: true },
    { key: 'quantity', label: t('stock.quantity'), sortable: true, align: 'end', numeric: true },
]);

/** The columns of the two tables; the list of items is not one. */
const tableColumns = computed(() => (tab.value === 'lots' ? lotColumns.value : balanceColumns.value));
const choice = useShownColumns(() => `stock.${tab.value}`, tableColumns, () => meta.value?.sort);

const DEFAULT_SORT = {
    items: { sort: 'quantity', direction: 'desc' },
    balances: { sort: 'quantity', direction: 'desc' },
    lots: { sort: 'expiry', direction: 'asc' },
};

function switchTab(next) {
    tab.value = next;
    // The rows of one view say nothing true under the columns of another.
    clear();
    /*
     * The warehouse filter survives the move between the two stock views and is dropped on the
     * way to batches. Both stock views honour it — in the item view it narrows which items are
     * listed AND what their totals cover, which the server states in `meta.warehouse_id` — so
     * carrying it is carrying the reader's question. `/inventory/lots` has no warehouse to
     * filter on, and a picker showing a warehouse over a list that ignored it is worse than no
     * picker.
     */
    if (next === 'lots' && query.warehouse_id) setFilter('warehouse_id', null);
    /*
     * A lens of one view is not a lens of another. Batches are not narrowed by what is on the shelf and the two stock
     * views do not know what an expired batch is, so a lens left behind would be a narrowing the row of lenses no
     * longer shows and the endpoint would quietly keep honouring.
     */
    if (next === 'lots' && query.in_stock_only !== undefined) setFilter('in_stock_only', null);
    if (next !== 'lots' && query.expired_only !== undefined) setFilter('expired_only', null);
    setSort(DEFAULT_SORT[next]);
    // Two of the views begin in the same order, and then nothing else tells the list to ask.
    load();
}

/*
 * The narrowings worth a press, each one a filter the endpoint already takes. The two stock views are narrowed to what
 * is on the shelf, which is the server's own default when it is not asked — so the lens for it sets nothing, and the
 * one that widens the list says 0 out loud. Batches have the other question: all of them, or the ones already past.
 */
const LENSES = computed(() => (tab.value === 'lots'
    ? [{ key: 'all', set: { expired_only: null } }, { key: 'expired', set: { expired_only: 1 } }]
    : [{ key: 'held', set: { in_stock_only: null } }, { key: 'every', set: { in_stock_only: 0 } }]));

const asText = (value) => (value === null || value === undefined || value === '' ? null : String(value));
const on = computed(() => LENSES.value.find((lens) => Object.entries(lens.set)
    .every(([key, value]) => asText(query[key]) === asText(value)))?.key ?? null);

const lenses = computed(() => LENSES.value.map((lens) => ({ key: lens.key, label: t(`stock.lenses.${lens.key}`), held: null })));

/** Batches past their date: the one thing in a stock list that wants somebody, on whichever of the three views is read. */
const expired = useResource((signal) => records.lots({ expired_only: 1, per_page: 1, sort: 'expiry', direction: 'asc' }, signal));
const expiredCount = computed(() => expired.data.value?.meta?.total ?? null);

/*
 * What lies in each warehouse, drawn as its shelves: a box for a line of stock, by the server's own count of the lines there. A shelf is
 * pressed to read that warehouse; the batches have no warehouse to be asked by, so there the press goes on to the places. How many rows each
 * of the three views holds stands in its name.
 */
const MOST_PLACES = 8;
/** A place has one hue on this page, on its shelf and in every row: the first of them is told apart, the others share the grey of the rest. */
const HUES = ['amber', 'teal', 'sky', 'orchid', 'violet'];
const inOrder = computed(() => warehouseRows.value.map(({ id }) => Number(id)).sort((a, b) => a - b));
const hueOf = (place) => HUES[inOrder.value.indexOf(Number(place?.warehouse?.id))] ?? null;
const all = { items: useCounts(records.stockByItem, { n: {} }), balances: useCounts(records.balances, { n: {} }), lots: useCounts(records.lots, { n: {} }) };
const views = computed(() => tabs.value.map(({ value, label }) => { const n = all[value].counts.value.n; return { value, label: n === null ? label : `${label} \u2068${formatNumber(n, { locale: locale.value, decimals: 0 })}\u2069` }; }));
const lies = useResource((signal) => Promise.all(warehouseRows.value.slice(0, MOST_PLACES).map(async ({ id }) => ({ id: String(id), held: (await records.balances({ warehouse_id: id, per_page: 1 }, signal)).meta?.total ?? null }))));
watch(warehouseRows, (found) => { if (found.length > 0) lies.load(); });
const shelves = computed(() => (lies.data.value ?? []).map(({ id, held }) => ({ key: id, hue: hueOf({ warehouse: { id } }), name: warehouseOptions.value.find(({ value }) => value === id)?.label ?? id, held })));
const shelf = computed({
    get: () => (query.warehouse_id ? String(query.warehouse_id) : null),
    set: (id) => { if (tab.value === 'lots') switchTab('balances'); setFilter('warehouse_id', id); },
});
const position = useResource((signal) => analytics.inventory({ ...filters.query, range: 'this_year' }, signal));
const worth = computed(() => (auth.can('inventory.view_valuation') ? position.data.value?.data?.position?.stock_value ?? null : null));

/** The shelves are the way to one place. Where they do not stand, or not all of them, the list offers the places by name. */
const byName = computed(() => isNarrow.value || warehouseRows.value.length > MOST_PLACES || (meta.value?.total ?? 0) === 0 || shelves.value.length === 0);
/** The batch longest past its day comes with the count of all of them. */
const oldest = computed(() => { const row = expired.data.value?.data?.[0]; return row?.product ? { name: row.product.name, note: daysLeft(row.days_remaining) } : null; });

const isComing = useComing(expired, position, warehouses, lies);

function choose(key) {
    if (key === 'expired' && tab.value !== 'lots') switchTab('lots');
    const lens = LENSES.value.find((one) => one.key === key);
    if (!lens) return;
    Object.entries(lens.set).forEach(([field, value]) => setFilter(field, value));
}

/** The word for one row of the view being read, over the count. */
const noun = computed(() => ({
    items: terminology.term('products', t('products.title')),
    balances: t('stock.positions'),
    lots: t('nav.lots'),
}[tab.value]));

/*
 * What changes how the rows are read stands under the count. What holds for every row at all times stands under them: the
 * scope sentence is the server's own; the sentence about units is ours, because a reader is entitled to know why no
 * quantity is added up.
 */
const notes = computed(() => [
    query.warehouse_id ? t('stock.warehouseNote') : null,
    unvalued.value > 0 ? tn('stock.noValue', unvalued.value) : null,
]);

const under = computed(() => [tab.value === 'lots' ? null : t('stock.unitsNote'), scopeNote.value]);

function daysLeft(days) {
    if (days === 0) return t('inventory.lastDay');

    return tn(days < 0 ? 'inventory.daysPast' : 'inventory.daysLeft', Math.abs(days), { n: formatNumber(Math.abs(days), { locale: locale.value, decimals: 0 }) });
}

function expiryTone(days) {
    if (days === null || days === undefined) return 'neutral';
    if (days < 0) return 'danger';
    if (days <= 14) return 'warning';
    return 'neutral';
}

onMounted(() => {
    load();
    warehouses.load();
    expired.load();
    Object.values(all).forEach((one) => one.load());
    if (auth.can('inventory.view_valuation')) position.load();
});
</script>

<template>
    <PageBody>
        <!-- The heading names the screen; the three questions stand beside the count, where the register's own acts
             belong, because which of the three is being read changes what one row is. -->
        <PageHeader :title="t('stock.pageTitle')" />

        <StateBlock v-if="blocked" :state="state" page @retry="load" />

        <Register
            v-else
            :label="t('stock.pageTitle')"
            :noun="noun"
            :held="meta?.total ?? null"
            :notes="notes"
            :exception="{ key: 'expired', label: t('inventory.pastDate'), held: expiredCount, lens: 'expired', first: oldest }"
            :lenses="lenses"
            :on="on"
            opening="across"
            :coming="isComing"
            :stands="401"
            :drawn="t('records.inStock')"
            @lens="choose"
        >
            <template v-if="shelves.length" #drawing><Shelves v-model="shelf" :label="t('records.inStock')" :places="shelves" :each="(n) => tn('records.eachBox', n)" /></template>
            <template v-if="worth" #second><HeadFigure :label="t('stock.value')" :metric="worth" /></template>

            <template #views><SegmentedTabs class="views" :model-value="tab" :options="views" :aria-label="t('stock.pageTitle')" @update:model-value="switchTab" /></template>
            <template #bar>
                <FilterBar>
                    <UiField :label="t('app.search')">
                        <UiInput
                            :model-value="query.search ?? ''"
                            :placeholder="t('app.search')"
                            @update:model-value="setFilter('search', $event)"
                            type="search"
                        />
                    </UiField>
                    <UiField v-if="tab !== 'lots' && warehouseOptions.length > 1 && byName" :label="t('stock.warehouse')">
                        <UiSelect
                            :model-value="query.warehouse_id ?? ''"
                            :options="warehouseOptions"
                            @update:model-value="setFilter('warehouse_id', $event || null)"
                        />
                    </UiField>
                    <!-- The item view sorts on three figures and its rows carry no column headings to press. -->
                    <UiField v-if="tab === 'items'" :label="t('stock.sortBy')">
                        <UiSelect
                            :model-value="query.sort ?? 'quantity'"
                            :options="itemSorts"
                            @update:model-value="setSort({ sort: $event, direction: 'desc' })"
                        />
                    </UiField>
                    <ColumnsMenu v-if="tab !== 'items'" :choice="choice" />
                </FilterBar>
            </template>

            <!--
                The item view. Not a `DataTable`: a row here opens into a panel of warehouses and shelves, and the one
                table in this app renders a flat row per record — bending it to nest would change a component eighteen
                other screens draw through.
            -->
            <template v-if="tab === 'items'">
                <StateBlock v-if="state === 'loading' && !rows.length" state="loading" :rows="6" />
                <NothingFound v-else-if="!rows.length" :narrowed="isNarrowed" :nothing="t('stock.empty')" @all="letAll" />

                <div v-else class="items" :class="{ 'items--worth': valued }">
                    <div class="items__head" aria-hidden="true">
                        <span class="items__first">{{ balanceColumns[0].label }}</span>
                        <span>{{ t('stock.shelf') }}</span>
                        <span v-if="valued" class="items__figure">{{ itemCurrency ? t('app.inCurrency', { label: t('stock.value'), currency: itemCurrency }) : t('stock.value') }}</span>
                        <span class="items__figure items__figure--unit">{{ t('stock.onHand') }}</span>
                    </div>
                    <StockItemRow
                        v-for="row in rows"
                        :key="`${row.company_id}-${row.product?.id}`"
                        :item="row"
                        :meta="meta"
                        :name-label="noun"
                        :currency="isNarrow ? null : itemCurrency"
                        :show-company="showCompanyChips"
                        :hue-of="hueOf"
                    />
                </div>
            </template>

            <DataTable
                v-else
                :columns="choice.shown.value"
                :rows="rows"
                :sort="meta?.sort"
                :direction="meta?.direction"
                :loading="state === 'loading' && !rows.length"
                :state="state"
                :empty-text="t('stock.empty')"
                @sort="setSort"
                @retry="load"
            >
                <template #nothing><NothingFound :narrowed="isNarrowed" :nothing="t('stock.empty')" @all="letAll" /></template>
                <template #cell-product="{ row }">
                    <Party :name="row.product?.name ?? '—'" plain :under="row.product?.sku ?? null" />
                </template>
                <template #cell-lot="{ row }">{{ row.lot ?? '—' }}</template>
                <!-- `labelled` off: `DataTable` already gives the column a `<th scope="col">`
                     and a `data-label` for the phone layout, so the chip's own prefix would read
                     the word "Company" twice. -->
                <template #cell-company="{ row }">
                    <CompanyChip :company-id="row.company_id" size="sm" :labelled="false" />
                </template>
                <template #cell-quantity="{ row }">{{ formatNumber(row.quantity, { locale, decimals: 2 }) }}</template>
                <template #cell-reserved="{ row }">{{ formatNumber(row.reserved, { locale, decimals: 2 }) }}</template>
                <template #cell-available="{ row }">{{ formatNumber(row.available, { locale, decimals: 2 }) }}</template>
                <template #cell-value="{ row }">
                    <MoneyText :value="row.value" :currency="row.value_currency" :decimals="moneyDecimals(row.value_currency_decimals)" :show-currency="!pageCurrency" />
                </template>
                <template #cell-expiry="{ row }">{{ formatDate(row.expiry_date, locale) }}</template>
                <template #cell-days_remaining="{ row }">
                    <StatusChip
                        :tone="expiryTone(row.days_remaining)"
                        :label="row.days_remaining === null
                            ? '—'
                            : daysLeft(row.days_remaining)"
                    />
                </template>
            </DataTable>

            <template #foot>
                <TablePager :rows="tab !== 'items'" :meta="meta" @page="setPage" @per-page="setPerPage" />
                <NoteLine :notes="under" />
                <!-- What the three quantities are, once for the screen, behind one mark. -->
                <MetricNotes
                    v-if="tab !== 'lots'"
                    :metrics="tab === 'items' && meta?.figures
                        ? [meta.figures.on_hand, meta.figures.reserved, meta.figures.free_to_use]
                        : ['stock_quantity', 'reserved_quantity', 'available_quantity']"
                    :summary="t('stock.whatTheseMean')"
                />
            </template>
        </Register>
    </PageBody>
</template>

<style scoped>
/* Three choices stand in this bar: they have a line of their own where the views leave them too little. */
.reg { --bar-least: min(100%, 34rem); }
/* The head and the rows are laid on the same columns; the first is the mark that says which way a row turns. */
.items { --stock-columns: 1.25rem minmax(0, 1.2fr) minmax(0, 1fr) 13rem; }
.items--worth { --stock-columns: 1.25rem minmax(0, 1.2fr) minmax(0, 1fr) 9rem 13rem; }
.items__head {
    display: grid;
    grid-template-columns: var(--stock-columns);
    align-items: end;
    gap: var(--space-5);
    padding: var(--space-3) var(--table-inset, var(--space-5)) var(--space-2);
    border-block-end: 1px solid var(--edge);
    color: var(--text-3);
    font-size: var(--type-0);
}
.items__first { grid-column: 2; }
.items__figure { text-align: var(--side-of-figures); }
.items__figure--unit { margin-inline-end: calc(var(--space-8) + var(--space-3) + var(--space-2)); }
@media (max-width: 899px) { .items__head { display: none; } }
</style>
