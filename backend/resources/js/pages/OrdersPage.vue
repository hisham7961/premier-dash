<script setup>
/*
 * Orders.
 *
 * Amounts here are each order's own currency, exactly as Odoo recorded it — the API says so
 * in its meta and the column header repeats it. Converted totals live on the analytics
 * pages; mixing the two in one column is how a sum goes wrong.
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
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { formatDate } from '../lib/format.js';
import { moneyDecimals } from '../lib/money.js';

const { t, locale } = useI18n();

/*
 * What this business calls an order, a single order, and the person who placed it — V3 §15. A
 * retail install reads Sales / Sale / Shopper here, a SaaS install Subscriptions / Subscription
 * / Subscriber, and an unclassified one the ordinary words. The page is renamed as a whole
 * rather than in patches: a heading that said "Sales" above a column that said "Order" would be
 * worse than leaving both alone.
 */
const terminology = useTerminologyStore();
terminology.load();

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
    return records.orders(sent, signal);
});

const rows = computed(() => data.value?.data ?? []);
const meta = computed(() => data.value?.meta ?? null);

/*
 * Note 6's company label. An order list is the screen the owner reads down fastest, and a
 * salesperson's name beside a customer's says nothing about which of his companies booked the
 * sale — two companies in one Odoo account share a numbering sequence, so even the reference
 * does not answer it. Shown only while the scope covers more than one company; the rule lives
 * in `composables/companyChips.js` so every list agrees on it.
 */
const { showCompanyChips } = useCompanyChips();

const columns = computed(() => [
    { key: 'number', label: terminology.term('order', t('orders.number')), sortable: true, mono: true },
    ...(showCompanyChips.value ? [{ key: 'company', label: t('recordSource.company') }] : []),
    // `primary` pinned: `DataTable` takes the first column that is neither mono nor numeric as
    // the heading of the card it draws on a phone, and the company would otherwise take the
    // customer's place there.
    { key: 'customer', label: terminology.term('customer', t('orders.customer')), sortable: true, primary: true },
    { key: 'date', label: t('orders.date'), sortable: true, nowrap: true },
    { key: 'salesperson', label: t('orders.salesperson') },
    { key: 'state', label: t('orders.state'), sortable: true, align: 'center' },
    { key: 'amount', label: t('orders.amount'), sortable: true, align: 'end', numeric: true },
]);

const stateOptions = computed(() => [
    { value: '', label: t('app.all') },
    ...['sale', 'done', 'draft', 'sent', 'cancel'].map((key) => ({ value: key, label: t(`orders.states.${key}`) })),
]);

const STATE_TONES = { sale: 'positive', done: 'brand', draft: 'neutral', sent: 'info', cancel: 'danger' };

onMounted(load);
</script>

<template>
    <PageBody>
        <PageHeader :title="terminology.term('orders', t('orders.title'))" />

        <UiCard padded>
            <div class="filters">
                <UiInput
                    :model-value="query.search ?? ''"
                    :placeholder="t('app.search')"
                    @update:model-value="setFilter('search', $event)"
                />
                <UiSelect
                    :model-value="query.state ?? ''"
                    :options="stateOptions"
                    @update:model-value="setFilter('state', $event)"
                />
            </div>
        </UiCard>

        <UiCard :padded="false">
            <DataTable
                :columns="columns"
                :rows="rows"
                :sort="meta?.sort"
                :direction="meta?.direction"
                :loading="state === 'loading' && !rows.length"
                :state="state"
                :empty-text="t('orders.empty')"
                :row-to="(row) => `/orders/${row.id}`"
                @sort="setSort"
                @retry="load"
            >
                <template #cell-number="{ row }">{{ row.number }}</template>
                <template #cell-company="{ row }">
                    <CompanyChip :company-id="row.company_id" size="sm" :labelled="false" />
                </template>
                <template #cell-customer="{ row }"><bdi>{{ row.customer?.name ?? '—' }}</bdi></template>
                <template #cell-date="{ row }">{{ formatDate(row.date_order, locale) }}</template>
                <template #cell-salesperson="{ row }">{{ row.salesperson ?? '—' }}</template>
                <template #cell-state="{ row }">
                    <StatusChip :tone="STATE_TONES[row.state] ?? 'neutral'" :label="t(`orders.states.${row.state}`, {}, row.state)" />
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
    .filters { grid-template-columns: 2fr 1fr; }
}
</style>
