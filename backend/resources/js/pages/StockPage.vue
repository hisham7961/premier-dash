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
 */
import { computed, onMounted, ref } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import UiCard from '../components/UiCard.vue';
import UiInput from '../components/UiInput.vue';
import UiSelect from '../components/UiSelect.vue';
import UiSwitch from '../components/UiSwitch.vue';
import SegmentedTabs from '../components/SegmentedTabs.vue';
import DataTable from '../components/DataTable.vue';
import TablePager from '../components/TablePager.vue';
import StatusChip from '../components/StatusChip.vue';
import MoneyText from '../components/MoneyText.vue';
import CompanyChip from '../components/CompanyChip.vue';
import StateBlock from '../components/StateBlock.vue';
import MetricNotes from '../components/MetricNotes.vue';
import StockItemRow from '../components/inventory/StockItemRow.vue';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useListQuery } from '../composables/useListQuery.js';
import { useTerminologyStore } from '../stores/terminology.js';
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
import { useAuthStore } from '../stores/auth.js';

const { t, locale } = useI18n();
const auth = useAuthStore();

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
const tab = ref('items');

const { query, params, setPage, setPerPage, setSort, setFilter } = useListQuery({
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
        list.push({ key: 'value', label: inCurrency(t('stock.value')), align: 'end', numeric: true });
    }
    return list;
});

const lotColumns = computed(() => [
    { key: 'lot', label: t('inventory.batch'), sortable: true, mono: true, defaultDirection: 'asc' },
    // Pinned for the same reason as the balance table's: see the note there.
    { key: 'product', label: terminology.term('product', t('products.name')), primary: true },
    ...(showCompanyChips.value ? [{ key: 'company', label: t('stock.company') }] : []),
    { key: 'expiry_date', label: t('inventory.expiry'), sortable: true, defaultDirection: 'asc', nowrap: true },
    { key: 'days_remaining', label: t('inventory.daysRemaining'), align: 'center' },
    { key: 'quantity', label: t('stock.quantity'), sortable: true, align: 'end', numeric: true },
]);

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
    setSort(DEFAULT_SORT[next]);
    // Two of the views begin in the same order, and then nothing else tells the list to ask.
    load();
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
});
</script>

<template>
    <PageBody>
        <!-- `stock.title` reads "Stock by location", which was this whole page and is now one
             of its three tabs. The heading names the screen and the tabs name the questions. -->
        <PageHeader :title="t('stock.pageTitle')" :subtitle="scopeNote">
            <template #actions>
                <SegmentedTabs :model-value="tab" :options="tabs" @update:model-value="switchTab" />
            </template>
        </PageHeader>

        <UiCard padded>
            <div
                class="filters"
                :class="{
                    'filters--wide': tab !== 'lots' && warehouseOptions.length > 1,
                    'filters--items': tab === 'items',
                }"
            >
                <UiInput
                    :model-value="query.search ?? ''"
                    :placeholder="t('app.search')"
                    @update:model-value="setFilter('search', $event)"
                />
                <UiSelect
                    v-if="tab !== 'lots' && warehouseOptions.length > 1"
                    :model-value="query.warehouse_id ?? ''"
                    :options="warehouseOptions"
                    :aria-label="t('stock.warehouse')"
                    @update:model-value="setFilter('warehouse_id', $event || null)"
                />
                <!-- The item view sorts on three figures and `DataTable`'s sortable headers are
                     not there to click, so the choice is a control of its own. -->
                <UiSelect
                    v-if="tab === 'items'"
                    :model-value="query.sort ?? 'quantity'"
                    :options="itemSorts"
                    :aria-label="t('stock.sortBy')"
                    @update:model-value="setSort({ sort: $event, direction: 'desc' })"
                />
                <UiSwitch
                    v-if="tab !== 'lots'"
                    :model-value="query.in_stock_only === '1' || query.in_stock_only === 1"
                    :label="t('inventory.quantity_on_hand')"
                    @update:model-value="setFilter('in_stock_only', $event ? 1 : null)"
                />
                <UiSwitch
                    v-else
                    :model-value="query.expired_only === '1' || query.expired_only === 1"
                    :label="t('inventory.expired')"
                    @update:model-value="setFilter('expired_only', $event ? 1 : null)"
                />
            </div>
        </UiCard>

        <!--
            The item view. Not a `DataTable`: a row here opens into a panel of warehouses and
            shelves, and the one table in this app renders a flat row per record — bending it to
            nest would change a component eighteen other screens draw through. The list below is
            the same shape as the reorder cards, which are the other place a row on this module
            is bigger than a line.
        -->
        <template v-if="tab === 'items'">
            <StateBlock v-if="blocked" :state="state" @retry="load" />
            <StateBlock v-else-if="state === 'loading' && !rows.length" state="loading" :rows="6" />
            <StateBlock
                v-else-if="!rows.length"
                state="empty"
                :body="t('stock.empty')"
                :retryable="false"
            />

            <UiCard v-else :padded="false">
                <StockItemRow
                    v-for="row in rows"
                    :key="`${row.company_id}-${row.product?.id}`"
                    :item="row"
                    :meta="meta"
                    :show-company="showCompanyChips"
                />

                <template #footer>
                    <TablePager :meta="meta" @page="setPage" @per-page="setPerPage" />
                </template>
            </UiCard>

            <!-- What the three quantities are, once for the screen. Each row's own panel
                 repeats it beside its figures; this is for a reader who has not opened one. -->
            <MetricNotes
                v-if="meta?.figures"
                :metrics="[meta.figures.on_hand, meta.figures.reserved, meta.figures.free_to_use]"
                :summary="t('stock.whatTheseMean')"
            />
        </template>

        <UiCard v-else :padded="false">
            <DataTable
                :columns="tab === 'balances' ? balanceColumns : lotColumns"
                :rows="rows"
                :sort="meta?.sort"
                :direction="meta?.direction"
                :loading="state === 'loading' && !rows.length"
                :state="state"
                :empty-text="t('stock.empty')"
                @sort="setSort"
                @retry="load"
            >
                <template #cell-product="{ row }">
                    <span class="cell">
                        <span dir="auto">{{ row.product?.name ?? '—' }}</span>
                        <span class="cell__sub mono">{{ row.product?.sku ?? '' }}</span>
                    </span>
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
                <template #cell-expiry_date="{ row }">{{ formatDate(row.expiry_date, locale) }}</template>
                <template #cell-days_remaining="{ row }">
                    <StatusChip
                        :tone="expiryTone(row.days_remaining)"
                        :label="row.days_remaining === null
                            ? '—'
                            : row.days_remaining < 0
                                ? t('inventory.expired')
                                : String(row.days_remaining)"
                    />
                </template>
            </DataTable>

            <template #footer>
                <TablePager :meta="meta" @page="setPage" @per-page="setPerPage" />
            </template>
        </UiCard>

        <!-- The three quantity columns, defined where they are read. The same disclosure the
             item view carries, because the quant list shows the same three figures. -->
        <MetricNotes
            v-if="tab === 'balances'"
            :metrics="['stock_quantity', 'reserved_quantity', 'available_quantity']"
            :summary="t('stock.whatTheseMean')"
        />
    </PageBody>
</template>

<style scoped>
.filters {
    display: grid;
    gap: var(--space-2);
    grid-template-columns: 1fr;
    align-items: center;
}
@media (min-width: 900px) {
    .filters { grid-template-columns: 2fr auto; }
    .filters--wide,
    .filters--items { grid-template-columns: 2fr 1fr auto; }
    /* The item view carries a sort control as well as the warehouse picker, so with both on
       screen the row is four wide rather than three. Written after the single modifiers so it
       wins on order rather than on a specificity trick. */
    .filters--items.filters--wide { grid-template-columns: 2fr 1fr 1fr auto; }
}
.cell { display: flex; flex-direction: column; }
.cell__sub { color: var(--text-subtle); font-size: var(--type-0); }
</style>
