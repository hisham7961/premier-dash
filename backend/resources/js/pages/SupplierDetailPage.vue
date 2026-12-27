<script setup>
/*
 * One supplier.
 *
 * The id in the URL is the Odoo commercial partner id, not a local key: the same distributor
 * must be one page whichever of the two companies bought from it.
 *
 * Four money figures, deliberately apart. Committed is what was ordered, billed is what the
 * supplier invoiced, paid is what left the bank, and the payable is what is still owed. An
 * owner opening this page is usually asking one of two questions — what have we ordered that
 * has not arrived, and what do we owe — so both have a tile of their own rather than being
 * left to arithmetic.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import AskButton from '../components/AskButton.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import MetricGrid from '../components/MetricGrid.vue';
import MetricTile from '../components/MetricTile.vue';
import UiCard from '../components/UiCard.vue';
import StateBlock from '../components/StateBlock.vue';
import SegmentedTabs from '../components/SegmentedTabs.vue';
import DataTable from '../components/DataTable.vue';
import StatusChip from '../components/StatusChip.vue';
import CompanyChip from '../components/CompanyChip.vue';
import MoneyText from '../components/MoneyText.vue';
import { moneyDecimals } from '../lib/money.js';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useFilterStore } from '../stores/filters.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatFacts, formatList, formatNumber, sumDecimalStrings } from '../lib/format.js';
import { isAvailable } from '../lib/metric.js';

const route = useRoute();
const filters = useFilterStore();
const { t, locale } = useI18n();

const filterOpen = ref(false);
const tab = ref('orders');

const { data, state, error, load, blocked } = useResource((signal) =>
    records.supplier(route.params.id, filters.query, signal),
);

const supplier = computed(() => data.value?.data ?? null);

/*
 * Note 6's company label, in the header rather than only in the facts block below it.
 *
 * The facts block below already names them in words, and it stays: it is the record's own
 * statement of which of the owner's companies deal with this supplier, with the Odoo account
 * beside them. This is the other half of the owner's request — the mark he can recognise at a
 * glance, in the colour he chose himself — and a header is where a glance lands. A supplier is
 * an identity rather than a document, so there can be several chips, one for each company that
 * buys from it.
 *
 * Empty unless the reader's scope covers more than one company, so a reader reading one
 * company's records is not told the same thing on every page: `composables/companyChips.js`.
 */
const { showCompanyChips } = useCompanyChips();
const headerCompanies = computed(() => (showCompanyChips.value ? supplier.value?.source?.companies ?? [] : []));

// V3 §21–§25's source company and source connection, as a quiet line in the facts block.
// The rationale, and why the two names are compared on the server, is on OrderDetailPage.
const sourceFacts = computed(() => {
    const source = supplier.value?.source;
    if (!source) return [];

    const names = (source.companies ?? []).map((company) => company.name);
    const rows = names.length
        ? [{
            key: 'company',
            label: t(names.length > 1 ? 'recordSource.companies' : 'recordSource.company'),
            value: formatList(names, locale.value),
        }]
        : [];

    if (source.connection && !source.connection_matches_company) {
        rows.push({ key: 'connection', label: t('recordSource.connection'), value: source.connection.name });
    }

    return rows;
});
const lifetime = computed(() => supplier.value?.lifetime ?? {});
const period = computed(() => supplier.value?.window ?? {});
const open = computed(() => supplier.value?.open_commitments ?? {});
const aging = computed(() => supplier.value?.aging ?? null);

const AGING_KEYS = ['current', 'overdue_1_30', 'overdue_31_60', 'overdue_61_90', 'overdue_90_plus'];

const agingRows = computed(() =>
    AGING_KEYS.map((key) => ({ key, metric: aging.value?.[key] ?? null })).filter((row) => row.metric),
);

const agingTotal = computed(() => {
    // Only summed when every bucket converted. A total built from four of five buckets reads
    // as a smaller debt than the supplier actually owes them.
    if (!aging.value || agingRows.value.some((row) => !isAvailable(row.metric))) return null;

    // Summed in minor units, not with `+`: these are decimal strings for a reason, and a
    // total that lands a thousandth away from the column it sits under is a support call.
    return sumDecimalStrings(agingRows.value.map((row) => row.metric.value), agingDecimals.value);
});

/** The precision the server stated for these buckets; they share one currency. */
const agingDecimals = computed(() => agingRows.value[0]?.metric?.decimals ?? 3);

const agingCurrency = computed(() => agingRows.value[0]?.metric?.currency ?? null);

const canSeePayables = computed(() => supplier.value?.payables_unavailable_reason === null);

const pipeline = computed(() => [
    {
        key: 'receipt',
        label: t('suppliers.awaitingReceipt'),
        metric: open.value.awaiting_receipt ?? null,
        count: open.value.orders_awaiting_receipt ?? 0,
    },
    {
        key: 'bill',
        label: t('suppliers.awaitingBill'),
        metric: open.value.awaiting_bill ?? null,
        count: open.value.orders_awaiting_bill ?? 0,
    },
]);

const tabs = computed(() => {
    const list = [{ value: 'orders', label: t('suppliers.recentOrders') }];
    if (canSeePayables.value) {
        list.push({ value: 'bills', label: t('suppliers.recentBills') });
        list.push({ value: 'payments', label: t('suppliers.recentPayments') });
    }
    return list;
});

const orderColumns = computed(() => [
    { key: 'number', label: t('purchases.number'), mono: true, primary: true },
    { key: 'date', label: t('purchases.date'), nowrap: true },
    { key: 'receipt_status', label: t('purchases.receiptStatus'), align: 'center' },
    { key: 'amount_total', label: t('purchases.amount'), align: 'end', numeric: true },
]);

const billColumns = computed(() => [
    { key: 'number', label: t('invoices.number'), mono: true, primary: true },
    { key: 'invoice_date', label: t('invoices.date'), nowrap: true },
    { key: 'due_date', label: t('invoices.dueDate'), nowrap: true },
    { key: 'payment_state', label: t('invoices.paymentState'), align: 'center' },
    { key: 'amount_total', label: t('invoices.total'), align: 'end', numeric: true },
    { key: 'amount_residual', label: t('invoices.outstanding'), align: 'end', numeric: true },
]);

const paymentColumns = computed(() => [
    { key: 'reference', label: t('customers.paymentReference'), mono: true, primary: true },
    { key: 'date', label: t('purchases.date'), nowrap: true },
    { key: 'amount', label: t('purchases.amount'), align: 'end', numeric: true },
]);

const RECEIPT_TONES = { pending: 'warning', partial: 'info', full: 'positive' };
const PAYMENT_TONES = { paid: 'positive', in_payment: 'info', partial: 'warning', not_paid: 'danger', reversed: 'neutral' };

onMounted(load);
watch(() => filters.query, () => load(), { deep: true });
watch(() => route.params.id, () => load());
</script>

<template>
    <PageBody>
        <StateBlock v-if="blocked" :state="error?.status === 404 ? 'missing' : state" page @retry="load" />
        <StateBlock v-else-if="!supplier" state="loading" page :rows="6" />

        <template v-else>
            <PageHeader
                :title="supplier.name"
                :subtitle="formatFacts([supplier.city, supplier.country_name], locale) || null"
                show-range
                @open-filters="filterOpen = true"
            >
                <template #actions>
                    <CompanyChip
                        v-for="company in headerCompanies"
                        :key="company.id"
                        :company="company"
                    />
                    <AskButton kind="supplier" :id="supplier.id" :label="supplier.name" />
                </template>
            </PageHeader>

            <UiCard>
                <dl class="facts">
                    <div v-if="supplier.email"><dt>{{ t('suppliers.email') }}</dt><dd dir="ltr">{{ supplier.email }}</dd></div>
                    <div v-if="supplier.phone"><dt>{{ t('suppliers.phone') }}</dt><dd dir="ltr">{{ supplier.phone }}</dd></div>
                    <div v-if="supplier.vat"><dt>{{ t('suppliers.vat') }}</dt><dd dir="ltr">{{ supplier.vat }}</dd></div>
                    <div><dt>{{ t('suppliers.contacts') }}</dt><dd>{{ formatNumber(supplier.contacts, { locale, decimals: 0 }) }}</dd></div>
                    <div v-for="fact in sourceFacts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi>{{ fact.value }}</bdi></dd></div>
                    <div><dt>{{ t('suppliers.firstOrder') }}</dt><dd>{{ formatDate(lifetime.first_order_at, locale) }}</dd></div>
                    <div><dt>{{ t('suppliers.lastOrder') }}</dt><dd>{{ formatDate(lifetime.last_order_at, locale) }}</dd></div>
                </dl>
            </UiCard>

            <MetricGrid :columns="3">
                <MetricTile :label="t('suppliers.lifetimeCommitted')" :metric="lifetime.committed" icon="total" accent="brand" compact />
                <MetricTile :label="t('suppliers.periodCommitted')" :metric="period.committed" icon="purchases" accent="info" compact />
                <MetricTile :label="t('suppliers.periodBilled')" :metric="period.billed" icon="invoices" accent="neutral" compact />
                <MetricTile :label="t('suppliers.periodPaid')" :metric="period.paid" icon="payments" accent="positive" compact />
                <MetricTile :label="t('suppliers.openPayable')" :metric="supplier.open_payable" icon="pending" accent="warning" inverted compact />
                <MetricTile
                    :label="t('suppliers.lifetimeOrders')"
                    :metric="{ state: 'ok', value: String(lifetime.orders ?? 0) }"
                    kind="count"
                    icon="purchases"
                    accent="brand"
                    compact
                />
            </MetricGrid>

            <!-- A tile would carry the amount alone. The order count beside it is what makes
                 the figure actionable: 400,000 across one order is a conversation with one
                 supplier, across forty it is a process problem. -->
            <UiCard :title="t('suppliers.openCommitments')" class="pipeline">
                <ul class="pipeline__list">
                    <li v-for="item in pipeline" :key="item.key">
                        <span class="pipeline__label">{{ item.label }}</span>
                        <span class="pipeline__figure">
                            <MoneyText
                                v-if="isAvailable(item.metric)"
                                :value="item.metric.value"
                                :currency="item.metric.currency"
                                :decimals="item.metric.decimals ?? 3"
                                :show-currency="false"
                            />
                            <span v-else class="pipeline__unavailable">{{ t('metric.unavailable') }}</span>
                            <span class="pipeline__count">
                                {{ t('suppliers.ordersAwaiting', { count: formatNumber(item.count, { locale, decimals: 0 }) }) }}
                            </span>
                        </span>
                    </li>
                </ul>
                <p class="basis">{{ t('suppliers.committedNote') }}</p>
            </UiCard>

            <UiCard v-if="aging" :title="t('suppliers.aging')">
                <ul class="aging">
                    <li v-for="row in agingRows" :key="row.key">
                        <span class="aging__label">
                            {{ row.key === 'current' ? t('finance.ageingCurrent') : t(`finance.${row.key}`) }}
                        </span>
                        <span class="aging__value">
                            <MoneyText
                                v-if="isAvailable(row.metric)"
                                :value="row.metric.value"
                                :currency="row.metric.currency"
                                :decimals="row.metric.decimals ?? 3"
                                :show-currency="false"
                            />
                            <span v-else class="aging__unavailable">{{ t('metric.unavailable') }}</span>
                        </span>
                    </li>
                </ul>
                <p v-if="agingTotal !== null" class="aging__total">
                    {{ t('suppliers.agingTotal') }}
                    <strong>
                        <MoneyText :value="agingTotal" :currency="agingCurrency" :decimals="agingDecimals" />
                    </strong>
                </p>
            </UiCard>

            <UiCard :padded="false">
                <template #header>
                    <SegmentedTabs v-model="tab" :options="tabs" :aria-label="t('suppliers.documents')" />
                </template>

                <DataTable
                    v-if="tab === 'orders'"
                    :columns="orderColumns"
                    :rows="supplier.recent_orders ?? []"
                    :empty-text="t('suppliers.noDocuments')"
                    :row-to="(row) => `/purchase-orders/${row.id}`"
                >
                    <template #cell-date="{ row }">{{ formatDate(row.date, locale) }}</template>
                    <template #cell-receipt_status="{ row }">
                        <StatusChip
                            :tone="RECEIPT_TONES[row.receipt_status] ?? 'neutral'"
                            :label="t(`purchases.receiptStates.${row.receipt_status}`, {}, row.receipt_status ?? '—')"
                        />
                    </template>
                    <template #cell-amount_total="{ row }">
                        <MoneyText :value="row.amount_total" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" />
                    </template>
                </DataTable>

                <DataTable
                    v-else-if="tab === 'bills'"
                    :columns="billColumns"
                    :rows="supplier.recent_bills ?? []"
                    :empty-text="t('suppliers.noDocuments')"
                >
                    <template #cell-invoice_date="{ row }">{{ formatDate(row.invoice_date, locale) }}</template>
                    <template #cell-due_date="{ row }">{{ formatDate(row.due_date, locale) }}</template>
                    <template #cell-payment_state="{ row }">
                        <StatusChip
                            :tone="PAYMENT_TONES[row.payment_state] ?? 'neutral'"
                            :label="t(`invoices.paymentStates.${row.payment_state}`, {}, row.payment_state)"
                        />
                    </template>
                    <template #cell-amount_total="{ row }">
                        <MoneyText :value="row.amount_total" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" />
                    </template>
                    <template #cell-amount_residual="{ row }">
                        <MoneyText :value="row.amount_residual" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" />
                    </template>
                </DataTable>

                <DataTable
                    v-else
                    :columns="paymentColumns"
                    :rows="supplier.recent_payments ?? []"
                    :empty-text="t('suppliers.noDocuments')"
                >
                    <template #cell-date="{ row }">{{ formatDate(row.date, locale) }}</template>
                    <template #cell-amount="{ row }">
                        <MoneyText :value="row.amount" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" />
                    </template>
                </DataTable>
            </UiCard>

            <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
        </template>
    </PageBody>
</template>

<style scoped>
.facts {
    display: grid;
    gap: var(--space-3);
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    margin: 0;
}
.facts dt {
    font-size: var(--type-0);
    font-weight: 500;
    color: var(--text-muted);
    margin-bottom: var(--space-1);
}
.facts dd {
    margin: 0;
    font-size: var(--type-2);
    overflow-wrap: anywhere;
}
.pipeline__list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: var(--space-3);
}
.pipeline__list li {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: var(--space-4);
}
.pipeline__label { font-size: var(--type-1); color: var(--text-muted); }
.pipeline__figure {
    display: flex;
    align-items: baseline;
    gap: var(--space-2);
    font-variant-numeric: tabular-nums;
    font-size: var(--type-2);
    font-weight: 500;
}
.pipeline__count {
    font-size: var(--type-0);
    font-weight: 400;
    color: var(--text-muted);
}
.pipeline__unavailable { font-size: var(--type-1); font-weight: 400; color: var(--text-muted); }
.basis {
    margin: var(--space-3) 0 0;
    font-size: var(--type-0);
    color: var(--text-muted);
}
.aging {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: var(--space-2);
}
.aging li {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: var(--space-4);
    padding-bottom: var(--space-2);
    border-bottom: 1px solid var(--border);
}
.aging li:last-child { border-bottom: 0; padding-bottom: 0; }
.aging__label { font-size: var(--type-1); color: var(--text-muted); }
.aging__value { font-variant-numeric: tabular-nums; }
.aging__unavailable { font-size: var(--type-0); color: var(--text-muted); }
.aging__total {
    margin: var(--space-3) 0 0;
    font-size: var(--type-1);
    display: flex;
    justify-content: space-between;
}
</style>
