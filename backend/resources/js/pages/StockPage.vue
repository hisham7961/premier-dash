<script setup>
/*
 * Stock: balances by location, and batches by expiry.
 *
 * Internal, leaf locations only — stock sitting in a customer or supplier location has
 * already moved and counting it would overstate what is actually on the shelf. The API
 * says so in its meta and this page repeats it rather than leaving the reader to wonder.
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
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useListQuery } from '../composables/useListQuery.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { formatNumber, formatDate } from '../lib/format.js';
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

const tab = ref('balances');

const { query, params, setPage, setPerPage, setSort, setFilter } = useListQuery({
    defaults: { sort: 'quantity', direction: 'desc' },
    onChange: () => load(),
});

const { data, state, load, blocked } = useResource((signal) =>
    tab.value === 'balances' ? records.balances(params(), signal) : records.lots(params(), signal),
);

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
 * Two companies can hold the same product in a warehouse of the same name, and the rows
 * then read as duplicates of one another. Where that happens the table says which company
 * each row belongs to; with one company in scope the column would be dead weight.
 */
const companyName = (id) => auth.companies.find((company) => company.id === id)?.name ?? '—';
const manyCompanies = computed(() => new Set(rows.value.map((row) => row.company_id)).size > 1);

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
    { value: 'balances', label: t('nav.stock') },
    { value: 'lots', label: t('nav.lots') },
]);

const balanceColumns = computed(() => {
    const list = [
        { key: 'product', label: terminology.term('product', t('products.name')) },
        { key: 'warehouse', label: t('stock.warehouse') },
        { key: 'lot', label: t('inventory.batch'), mono: true },
        { key: 'quantity', label: t('stock.quantity'), sortable: true, align: 'end', numeric: true },
        { key: 'reserved', label: t('stock.reserved'), align: 'end', numeric: true },
        { key: 'available', label: t('stock.available'), align: 'end', numeric: true },
    ];
    if (manyCompanies.value) {
        list.splice(1, 0, { key: 'company', label: t('stock.company') });
    }
    if (valuationVisible.value) {
        list.push({ key: 'value', label: inCurrency(t('stock.value')), align: 'end', numeric: true });
    }
    return list;
});

const lotColumns = computed(() => [
    { key: 'lot', label: t('inventory.batch'), sortable: true, mono: true, defaultDirection: 'asc' },
    { key: 'product', label: terminology.term('product', t('products.name')) },
    ...(manyCompanies.value ? [{ key: 'company', label: t('stock.company') }] : []),
    { key: 'expiry_date', label: t('inventory.expiry'), sortable: true, defaultDirection: 'asc', nowrap: true },
    { key: 'days_remaining', label: t('inventory.daysRemaining'), align: 'center' },
    { key: 'quantity', label: t('stock.quantity'), sortable: true, align: 'end', numeric: true },
]);

function switchTab(next) {
    tab.value = next;
    // Dropped rather than remembered: carrying it to a tab that cannot honour it would show
    // a warehouse in the filter and every warehouse in the table.
    if (next !== 'balances' && query.warehouse_id) setFilter('warehouse_id', null);
    setSort(next === 'balances' ? { sort: 'quantity', direction: 'desc' } : { sort: 'expiry', direction: 'asc' });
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
        <PageHeader :title="t('stock.title')" :subtitle="scopeNote">
            <template #actions>
                <SegmentedTabs :model-value="tab" :options="tabs" @update:model-value="switchTab" />
            </template>
        </PageHeader>

        <UiCard padded>
            <div class="filters" :class="{ 'filters--wide': tab === 'balances' && warehouseOptions.length > 1 }">
                <UiInput
                    :model-value="query.search ?? ''"
                    :placeholder="t('app.search')"
                    @update:model-value="setFilter('search', $event)"
                />
                <UiSelect
                    v-if="tab === 'balances' && warehouseOptions.length > 1"
                    :model-value="query.warehouse_id ?? ''"
                    :options="warehouseOptions"
                    :aria-label="t('stock.warehouse')"
                    @update:model-value="setFilter('warehouse_id', $event || null)"
                />
                <UiSwitch
                    v-if="tab === 'balances'"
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

        <UiCard padded="false">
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
                <template #cell-company="{ row }"><span dir="auto">{{ companyName(row.company_id) }}</span></template>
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
    </PageBody>
</template>

<style scoped>
.filters {
    display: grid;
    gap: 10px;
    grid-template-columns: 1fr;
    align-items: center;
}
@media (min-width: 900px) {
    .filters { grid-template-columns: 2fr auto; }
    .filters--wide { grid-template-columns: 2fr 1fr auto; }
}
.cell { display: flex; flex-direction: column; }
.cell__sub { color: var(--text-subtle); font-size: 11.5px; }
</style>
