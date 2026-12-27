<script setup>
/*
 * Purchase orders.
 *
 * Amounts are each order's own currency, exactly as Odoo recorded it — the API says so in its
 * meta and the column header repeats it. Converted totals live on the supplier and analytics
 * pages; mixing the two in one column is how a sum goes wrong.
 *
 * The receipt filter is the reason most people open this screen: "what have we ordered that
 * has not arrived" is a question about a date and a status, not about money.
 */
import { computed, onMounted } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import UiCard from '../components/UiCard.vue';
import UiInput from '../components/UiInput.vue';
import UiSelect from '../components/UiSelect.vue';
import DataTable from '../components/DataTable.vue';
import TablePager from '../components/TablePager.vue';
import StatusChip from '../components/StatusChip.vue';
import CompanyChip from '../components/CompanyChip.vue';
import MoneyText from '../components/MoneyText.vue';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useListQuery } from '../composables/useListQuery.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useI18n } from '../i18n/index.js';
import { formatDate } from '../lib/format.js';
import { moneyDecimals } from '../lib/money.js';

const { t, locale } = useI18n();

const { query, params, setPage, setPerPage, setSort, setFilter } = useListQuery({
    defaults: { sort: 'date', direction: 'desc' },
    onChange: () => load(),
});

const { data, state, load, blocked } = useResource((signal) => {
    const sent = params();
    // The endpoint takes `state` as a list, because an order can be asked for in several
    // states at once. The filter here offers one at a time, so it is wrapped rather than
    // sent as a bare string, which the request would reject.
    if (sent.state) sent.state = [sent.state];
    return records.purchaseOrders(sent, signal);
});

const rows = computed(() => data.value?.data ?? []);
const meta = computed(() => data.value?.meta ?? null);

/*
 * Note 6's company label. One supplier commonly sells to more than one of the owner's
 * companies, so the supplier's name on the row does not narrow the order to a company, and
 * "who committed this money" is the question a purchase list is read to answer.
 *
 * Only while the scope covers more than one company — see `composables/companyChips.js`.
 */
const { showCompanyChips } = useCompanyChips();

const columns = computed(() => [
    { key: 'number', label: t('purchases.number'), sortable: true, mono: true },
    ...(showCompanyChips.value ? [{ key: 'company', label: t('recordSource.company') }] : []),
    // Pinned: `DataTable` takes the first non-mono, non-numeric column as its phone card's
    // heading, and the company would otherwise take the supplier's place there.
    { key: 'supplier', label: t('purchases.supplier'), sortable: true, primary: true },
    { key: 'date', label: t('purchases.date'), sortable: true, nowrap: true },
    { key: 'expected', label: t('purchases.expected'), sortable: true },
    { key: 'receipt', label: t('purchases.receiptStatus'), align: 'center' },
    { key: 'state', label: t('purchases.state'), sortable: true, align: 'center' },
    { key: 'amount', label: t('purchases.amount'), sortable: true, align: 'end', numeric: true },
]);

const stateOptions = computed(() => [
    // Named rather than a bare "All": two unlabelled selects side by side give no clue which
    // one is which, and a filter row is not the place to make someone guess and check.
    { value: '', label: t('purchases.allStates') },
    ...['purchase', 'done', 'draft', 'sent', 'cancel'].map((key) => ({ value: key, label: t(`purchases.states.${key}`) })),
]);

const receiptOptions = computed(() => [
    { value: '', label: t('purchases.allReceipts') },
    ...['pending', 'partial', 'full'].map((key) => ({ value: key, label: t(`purchases.receiptStates.${key}`) })),
]);

const STATE_TONES = { purchase: 'positive', done: 'brand', draft: 'neutral', sent: 'info', cancel: 'danger' };
const RECEIPT_TONES = { pending: 'warning', partial: 'info', full: 'positive' };

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader :title="t('purchases.title')" />

        <UiCard padded>
            <div class="filters">
                <UiInput
                    :model-value="query.search ?? ''"
                    :placeholder="t('purchases.searchPlaceholder')"
                    @update:model-value="setFilter('search', $event)"
                />
                <UiSelect
                    :model-value="query.state ?? ''"
                    :options="stateOptions"
                    :aria-label="t('purchases.state')"
                    @update:model-value="setFilter('state', $event)"
                />
                <UiSelect
                    :model-value="query.receipt_status ?? ''"
                    :options="receiptOptions"
                    :aria-label="t('purchases.receiptStatus')"
                    @update:model-value="setFilter('receipt_status', $event)"
                />
            </div>
            <p class="note">{{ t('purchases.basisNote') }}</p>
        </UiCard>

        <UiCard :padded="false">
            <DataTable
                :columns="columns"
                :rows="rows"
                :sort="meta?.sort"
                :direction="meta?.direction"
                :loading="state === 'loading' && !rows.length"
                :state="state"
                :empty-text="t('purchases.empty')"
                :row-to="(row) => `/purchase-orders/${row.id}`"
                @sort="setSort"
                @retry="load"
            >
                <template #cell-number="{ row }">{{ row.number }}</template>
                <template #cell-company="{ row }">
                    <CompanyChip :company-id="row.company_id" size="sm" :labelled="false" />
                </template>
                <template #cell-supplier="{ row }">
                    <span dir="auto">{{ row.supplier?.name ?? '—' }}</span>
                </template>
                <template #cell-date="{ row }">{{ formatDate(row.date_order, locale) }}</template>
                <template #cell-expected="{ row }">{{ formatDate(row.expected_date, locale) }}</template>
                <template #cell-receipt="{ row }">
                    <StatusChip
                        v-if="row.receipt_status"
                        :tone="RECEIPT_TONES[row.receipt_status] ?? 'neutral'"
                        :label="t(`purchases.receiptStates.${row.receipt_status}`, {}, row.receipt_status)"
                    />
                    <span v-else>—</span>
                </template>
                <template #cell-state="{ row }">
                    <StatusChip
                        :tone="STATE_TONES[row.state] ?? 'neutral'"
                        :label="t(`purchases.states.${row.state}`, {}, row.state)"
                    />
                </template>
                <template #cell-amount="{ row }">
                    <MoneyText :value="row.amount_total" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" />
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
    gap: var(--space-2);
    grid-template-columns: 1fr;
}
@media (min-width: 720px) {
    .filters { grid-template-columns: 2fr 1fr 1fr; }
}
.note {
    margin: var(--space-2) 0 0;
    font-size: var(--type-0);
    color: var(--text-muted);
}
</style>
