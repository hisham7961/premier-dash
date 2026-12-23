<script setup>
/*
 * One customer.
 *
 * The id in the URL is the Odoo commercial partner id, not a local key: the same hospital
 * must be one page whichever of the two companies it traded with, and a local key would give
 * it two.
 *
 * Lifetime figures are deliberately beside period figures rather than instead of them. "This
 * customer is worth 2.4m and bought nothing this quarter" is the sentence an owner needs,
 * and either number alone hides half of it.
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
import MoneyText from '../components/MoneyText.vue';
import CustomerStanding from '../components/CustomerStanding.vue';
import CustomerProductsPanel from '../components/customer/CustomerProductsPanel.vue';
import { documentAmount, moneyDecimals } from '../lib/money.js';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatFacts, formatList, formatNumber, sumDecimalStrings } from '../lib/format.js';
import { isAvailable } from '../lib/metric.js';

const route = useRoute();
const auth = useAuthStore();
const filters = useFilterStore();
const { t, locale } = useI18n();

/*
 * What this business calls its sales records — V3 §15. The tab takes the registry's plural and
 * the number column below it the singular, so the tab, the column and the orders list behind
 * them all read the same word.
 */
const terminology = useTerminologyStore();
terminology.load();

const filterOpen = ref(false);
const tab = ref('orders');

const { data, state, error, load, blocked } = useResource((signal) =>
    records.customer(route.params.id, filters.query, signal),
);

const customer = computed(() => data.value?.data ?? null);
// The envelope's own meta: the reporting currency's precision, the range, and the note
// saying which figures the range is not about.
const meta = computed(() => data.value?.meta ?? null);

// V3 §21–§25's source company and source connection, as a quiet line in the facts block.
// The rationale, and why the two names are compared on the server, is on OrderDetailPage.
const sourceFacts = computed(() => {
    const source = customer.value?.source;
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
const lifetime = computed(() => customer.value?.lifetime ?? {});
const window = computed(() => customer.value?.window ?? {});
const aging = computed(() => customer.value?.aging ?? null);

const AGING_KEYS = ['current', 'overdue_1_30', 'overdue_31_60', 'overdue_61_90', 'overdue_90_plus'];

const agingRows = computed(() =>
    AGING_KEYS.map((key) => ({ key, metric: aging.value?.[key] ?? null })).filter((row) => row.metric),
);

const agingTotal = computed(() => {
    // Only summed when every bucket converted. A total built from four of five buckets reads
    // as a smaller debt than the customer actually owes.
    if (!aging.value || agingRows.value.some((row) => !isAvailable(row.metric))) return null;

    // Summed in minor units, not with `+`: these are decimal strings for a reason, and a
    // total that lands a thousandth away from the column it sits under is a support call.
    return sumDecimalStrings(agingRows.value.map((row) => row.metric.value), agingDecimals.value);
});

/** The precision the server stated for these buckets; they share one currency. */
const agingDecimals = computed(() => agingRows.value[0]?.metric?.decimals ?? 3);

const agingCurrency = computed(() => agingRows.value[0]?.metric?.currency ?? null);

const tabs = computed(() => {
    const list = [
        { value: 'orders', label: terminology.term('orders', t('customers.recentOrders')) },
        { value: 'invoices', label: t('customers.recentInvoices') },
    ];
    if (customer.value?.payments_unavailable_reason === null) {
        list.push({ value: 'payments', label: t('customers.recentPayments') });
    }
    /*
     * Note ٣'s fourth tab: what this customer actually takes, across their invoices. Last,
     * because the three before it are documents and this one is a different kind of answer.
     *
     * `products.title`, the catalogue's own plural, rather than a label of this tab's own: the
     * registry renames it — retail's "Items", a services install's "Services" — and a second key
     * reading the same word would be a second thing to rename. §15, and the reason
     * `terminologyCoverage.test.mjs` enumerates the call sites.
     */
    list.push({ value: 'products', label: terminology.term('products', t('products.title')) });
    return list;
});

/*
 * The products tab fetches, so it is mounted on the first switch to it and then kept.
 *
 * `v-if` alone would discard the aggregation every time the reader looked at an invoice and came
 * back, and the aggregation is the expensive thing on this page. `v-show` alone would fetch it
 * for a reader who never opens the tab. The pair is the same lazy-on-first-use behaviour the
 * customer list gives its segmentation panel.
 */
const productsOpened = ref(false);
watch(tab, (next) => {
    if (next === 'products') productsOpened.value = true;
});

/*
 * Note ٣'s first request, and the whole of it: "بدي إذا ضغطت يظهرلي الفاتورة نفسها أو الطلب".
 *
 * The document pages exist, with their lines, their units and their currencies, and the routes to
 * them exist; the rows on this page were simply inert. These are the links, and they are
 * conditional because the destination is: `/orders/:id` is behind `sales.view` and `/invoices/:id`
 * behind `finance.view`, while this page itself opens on `sales.view_customers`. A reader who
 * holds the customer permission and not the other two would otherwise click a row and be bounced
 * to the forbidden screen, which reads as a broken link rather than as a permission they have not
 * been given. Null, rather than a function returning null, because `DataTable` takes the presence
 * of `rowTo` as the thing that makes a row look clickable at all.
 *
 * Payments are deliberately not linked. The owner said so in the same breath — "المدفوعات لا
 * مشكلة" — and `PaymentDetailPage` is reached from the payments list, which is where a reader who
 * wants one goes.
 */
const orderRowTo = computed(() => (auth.can('sales.view') ? (row) => `/orders/${row.id}` : null));
const invoiceRowTo = computed(() => (auth.can('finance.view') ? (row) => `/invoices/${row.id}` : null));

const orderColumns = computed(() => [
    { key: 'number', label: terminology.term('order', t('orders.number')), mono: true, primary: true },
    { key: 'date', label: t('orders.date'), nowrap: true },
    { key: 'state', label: t('orders.state'), align: 'center' },
    { key: 'amount_total', label: t('orders.amount'), align: 'end', numeric: true },
]);

const invoiceColumns = computed(() => [
    { key: 'number', label: t('invoices.number'), mono: true, primary: true },
    { key: 'invoice_date', label: t('invoices.date'), nowrap: true },
    { key: 'due_date', label: t('invoices.dueDate'), nowrap: true },
    { key: 'payment_state', label: t('invoices.paymentState'), align: 'center' },
    { key: 'amount_total', label: t('invoices.total'), align: 'end', numeric: true },
    { key: 'amount_residual', label: t('invoices.outstanding'), align: 'end', numeric: true },
]);

const paymentColumns = computed(() => [
    { key: 'reference', label: t('customers.paymentReference'), mono: true, primary: true },
    { key: 'date', label: t('orders.date'), nowrap: true },
    { key: 'amount', label: t('orders.amount'), align: 'end', numeric: true },
]);

const STATE_TONES = { sale: 'positive', done: 'brand', draft: 'neutral', sent: 'info', cancel: 'danger' };
const PAYMENT_TONES = { paid: 'positive', in_payment: 'info', partial: 'warning', not_paid: 'danger', reversed: 'neutral' };

onMounted(load);
watch(() => filters.query, () => load(), { deep: true });
watch(() => route.params.id, () => load());
</script>

<template>
    <PageBody>
        <StateBlock v-if="blocked" :state="error?.status === 404 ? 'missing' : state" page @retry="load" />
        <StateBlock v-else-if="!customer" state="loading" page :rows="6" />

        <template v-else>
            <PageHeader
                :title="customer.name"
                :subtitle="formatFacts([customer.city, customer.country_name], locale) || null"
                show-range
                @open-filters="filterOpen = true"
            >
                <template #actions>
                    <AskButton kind="customer" :id="customer.id" :label="customer.name" />
                </template>
            </PageHeader>

            <UiCard>
                <dl class="facts">
                    <div v-if="customer.email"><dt>{{ t('customers.email') }}</dt><dd dir="ltr">{{ customer.email }}</dd></div>
                    <div v-if="customer.phone"><dt>{{ t('customers.phone') }}</dt><dd dir="ltr">{{ customer.phone }}</dd></div>
                    <div v-if="customer.vat"><dt>{{ t('customers.vat') }}</dt><dd dir="ltr">{{ customer.vat }}</dd></div>
                    <div><dt>{{ t('customers.contacts') }}</dt><dd>{{ formatNumber(customer.contacts, { locale, decimals: 0 }) }}</dd></div>
                    <div v-for="fact in sourceFacts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi>{{ fact.value }}</bdi></dd></div>
                    <div><dt>{{ t('customers.firstOrder') }}</dt><dd>{{ formatDate(lifetime.first_order_at, locale) }}</dd></div>
                    <div><dt>{{ t('customers.lastOrder') }}</dt><dd>{{ formatDate(lifetime.last_order_at, locale) }}</dd></div>
                </dl>
            </UiCard>

            <MetricGrid :columns="3">
                <MetricTile :label="t('customers.lifetimeRevenue')" :metric="lifetime.revenue" icon="total" accent="brand" compact />
                <MetricTile :label="t('customers.periodRevenue')" :metric="window.revenue" icon="sales" accent="info" compact />
                <MetricTile :label="t('customers.periodInvoiced')" :metric="window.invoiced" icon="invoices" accent="neutral" compact />
                <MetricTile :label="t('customers.periodCollected')" :metric="window.collected" icon="collections" accent="positive" compact />
                <MetricTile :label="t('customers.openBalance')" :metric="customer.open_balance" icon="pending" accent="warning" inverted compact />
                <MetricTile :label="t('customers.lifetimeOrders')" :metric="{ state: 'ok', value: String(lifetime.orders ?? 0) }" kind="count" icon="orders" accent="brand" compact />
            </MetricGrid>

            <CustomerStanding
                :segment="customer.segment"
                :behaviour="customer.payment_behaviour"
                :range-note="locale === 'ar' ? meta?.payment_behaviour_range_note_ar : meta?.payment_behaviour_range_note"
            />

            <UiCard v-if="aging" :title="t('customers.aging')">
                <ul class="aging">
                    <li v-for="row in agingRows" :key="row.key">
                        <span class="aging__label">{{ row.key === 'current' ? t('finance.ageingCurrent') : t(`finance.${row.key}`) }}</span>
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
                    {{ t('customers.agingTotal') }}
                    <strong>
                        <MoneyText :value="agingTotal" :currency="agingCurrency" :decimals="agingDecimals" />
                    </strong>
                </p>
            </UiCard>

            <UiCard :padded="false">
                <template #header>
                    <SegmentedTabs v-model="tab" :options="tabs" :aria-label="t('customers.documents')" />
                </template>

                <DataTable
                    v-if="tab === 'orders'"
                    :columns="orderColumns"
                    :rows="customer.recent_orders ?? []"
                    :empty-text="t('customers.noDocuments')"
                    :row-to="orderRowTo"
                >
                    <template #cell-date="{ row }">{{ formatDate(row.date, locale) }}</template>
                    <template #cell-state="{ row }">
                        <StatusChip :tone="STATE_TONES[row.state] ?? 'neutral'" :label="t(`orders.states.${row.state}`, {}, row.state)" />
                    </template>
                    <template #cell-amount_total="{ row }">
                        <MoneyText :value="row.amount_total" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" />
                    </template>
                </DataTable>

                <DataTable
                    v-else-if="tab === 'invoices'"
                    :columns="invoiceColumns"
                    :rows="customer.recent_invoices ?? []"
                    :empty-text="t('customers.noDocuments')"
                    :row-to="invoiceRowTo"
                >
                    <template #cell-invoice_date="{ row }">{{ formatDate(row.invoice_date, locale) }}</template>
                    <template #cell-due_date="{ row }">{{ formatDate(row.due_date, locale) }}</template>
                    <template #cell-payment_state="{ row }">
                        <!-- A credit note is not an unpaid invoice. Odoo reports its residual as
                             a positive magnitude and `payment_state` reads `not_paid` until it is
                             applied, so this cell drew a red chip against money the business owes
                             — beside an open-balance tile that had already netted it off. -->
                        <StatusChip
                            v-if="row.is_credit_note"
                            tone="info"
                            :label="t('invoices.creditNote')"
                        />
                        <StatusChip v-else :tone="PAYMENT_TONES[row.payment_state] ?? 'neutral'" :label="t(`invoices.paymentStates.${row.payment_state}`, {}, row.payment_state)" />
                    </template>
                    <template #cell-amount_total="{ row }">
                        <MoneyText :value="documentAmount(row.amount_total, row.is_credit_note)" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" />
                    </template>
                    <template #cell-amount_residual="{ row }">
                        <MoneyText :value="documentAmount(row.amount_residual, row.is_credit_note)" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" />
                    </template>
                </DataTable>

                <DataTable
                    v-else-if="tab === 'payments'"
                    :columns="paymentColumns"
                    :rows="customer.recent_payments ?? []"
                    :empty-text="t('customers.noDocuments')"
                >
                    <template #cell-date="{ row }">{{ formatDate(row.date, locale) }}</template>
                    <template #cell-amount="{ row }">
                        <MoneyText :value="row.amount" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" />
                    </template>
                </DataTable>

                <!--
                    Kept mounted once opened, and hidden rather than destroyed, so that looking at
                    an invoice and coming back does not re-run the aggregation. It carries no card
                    of its own: it is this card's body while the tab is on it.
                -->
                <CustomerProductsPanel
                    v-if="productsOpened"
                    v-show="tab === 'products'"
                    :customer-id="String(customer.id)"
                />
            </UiCard>

            <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
        </template>
    </PageBody>
</template>

<style scoped>
.facts {
    display: grid;
    gap: 14px;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    margin: 0;
}
.facts dt {
    font-size: 12.5px;
    font-weight: 600;
    color: var(--text-muted);
    margin-bottom: 3px;
}
.facts dd {
    margin: 0;
    font-size: 15px;
    /* An email address is one long unbreakable word; without this it is clipped by the
       column rather than wrapped inside it. */
    overflow-wrap: anywhere;
}
.aging {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: 8px;
}
.aging li {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 16px;
    padding-bottom: 8px;
    border-bottom: 1px solid var(--border);
}
.aging li:last-child { border-bottom: 0; padding-bottom: 0; }
.aging__label { font-size: 13.5px; color: var(--text-muted); }
.aging__value { font-variant-numeric: tabular-nums; }
.aging__unavailable { font-size: 12.5px; color: var(--text-muted); }
.aging__total {
    margin: 14px 0 0;
    font-size: 13.5px;
    display: flex;
    justify-content: space-between;
}
</style>
