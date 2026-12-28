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
 *
 * What a reader opens a customer for is what they owe, so that is the figure the page leads with, beside the name. The
 * rest is one sheet ruled into parts — what they are worth, what they owe by age, how they stand, what they have done
 * lately — instead of six tiles in a grid, a card of facts and three more cards under them. Every figure that was on
 * the page is still on it; none of them is in a box of its own any more.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import InBar from '../components/frame/InBar.vue';
import ScopePill from '../components/ScopePill.vue';
import DateRangePill from '../components/DateRangePill.vue';
import AskButton from '../components/AskButton.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import FigureText from '../components/ui/FigureText.vue';
import LongValue from '../components/ui/LongValue.vue';
import RecordHead from '../components/layout/RecordHead.vue';
import Sheet from '../components/layout/Sheet.vue';
import SheetPart from '../components/layout/SheetPart.vue';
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
import { useFilterStore } from '../stores/filters.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { tabShown, useWindowName } from '../composables/useWindowName.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatFacts, formatList, formatNumber, sumDecimalStrings } from '../lib/format.js';
import { isAvailable, unavailableText } from '../lib/metric.js';

const route = useRoute();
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

/*
 * The window is called after the record, not after the register: the heading that used to name it is gone from the
 * frame, and a row of windows all reading "Customers" is a row nobody can tell apart.
 */
useWindowName(() => [tabShown.value, customer.value?.name ?? null, terminology.term('customer', t('customers.name'))]);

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
 * Where a row leads. This page opens on `sales.view_customers`, and an order and an invoice each on a
 * right of their own, so the table asks of every row whether its reader has that page. For one who does
 * not, the row is a line of text.
 *
 * Payments are deliberately not linked. The owner said so in the same breath — "المدفوعات لا
 * مشكلة" — and `PaymentDetailPage` is reached from the payments list, which is where a reader who
 * wants one goes.
 */
const orderRowTo = (row) => `/orders/${row.id}`;
const invoiceRowTo = (row) => `/invoices/${row.id}`;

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

/*
 * What this customer is worth, as five lines of one statement rather than five tiles. Each is the server's own metric,
 * which can refuse to convert; where it does the line says so in the server's words and shows no figure.
 */
const worth = computed(() => [
    { key: 'lifetimeRevenue', label: t('customers.lifetimeRevenue'), metric: lifetime.value.revenue, leads: true },
    { key: 'lifetimeOrders', label: t('customers.lifetimeOrders'), metric: { state: 'ok', value: String(lifetime.value.orders ?? 0) }, count: true },
    { key: 'periodRevenue', label: t('customers.periodRevenue'), metric: window.value.revenue },
    { key: 'periodInvoiced', label: t('customers.periodInvoiced'), metric: window.value.invoiced },
    { key: 'periodCollected', label: t('customers.periodCollected'), metric: window.value.collected },
]);

onMounted(load);
watch(() => filters.query, () => load(), { deep: true });
watch(() => route.params.id, () => load());
</script>

<template>
    <PageBody>
        <StateBlock v-if="blocked" :state="error?.status === 404 ? 'missing' : state" page @retry="load" />
        <StateBlock v-else-if="!customer" state="loading" page :rows="6" />

        <template v-else>
            <!--
                The record's own name is on the page, under what kind of thing it is, so the bar is left to say which
                register this record belongs to — which is what the frame falls back to when no page claims the slot.
                A head with no name would claim it with an empty heading, and the way back would go unsaid.
            -->
            <InBar place="scope">
                <ScopePill />
                <DateRangePill @open="filterOpen = true" />
            </InBar>

            <RecordHead
                :kind="terminology.term('customer', t('customers.name'))"
                :name="customer.name"
                :under="formatFacts([customer.city, customer.country_name], locale) || null"
                :figure-label="t('customers.openBalance')"
            >
                <template v-if="isAvailable(customer.open_balance)" #figure>
                    <FigureText
                        :value="customer.open_balance.value"
                        :currency="customer.open_balance.currency"
                        :decimals="customer.open_balance.decimals ?? 3"
                    />
                </template>
                <template #acts><AskButton kind="customer" :id="customer.id" :label="customer.name" /></template>
            </RecordHead>

            <Sheet>
                <!-- One currency across these lines, named once in the heading, because a figure without its unit is the one thing a finance screen may never be. -->
                <SheetPart :title="meta?.currency ? t('app.inCurrency', { label: t('customers.worth'), currency: meta.currency }) : t('customers.worth')" beside>
                    <dl class="lines">
                        <div v-for="line in worth" :key="line.key" :class="{ 'lines--leads': line.leads }">
                            <dt>{{ line.label }}</dt>
                            <dd class="figure-column">
                                <FigureText
                                    v-if="isAvailable(line.metric)"
                                    :value="line.metric.value"
                                    :currency="line.count ? null : line.metric.currency"
                                    :kind="line.count ? 'count' : 'money'"
                                    :decimals="line.count ? 0 : (line.metric.decimals ?? 3)"
                                    :show-currency="false"
                                />
                                <span v-else class="lines__none" :title="unavailableText(line.metric, t, locale)">{{ t('metric.unavailable') }}</span>
                            </dd>
                        </div>
                    </dl>
                </SheetPart>

                <!-- One currency across these bands, named once in the heading. Only the total named it before, so four
                     of five figures stood bare and the reader had to look down to the fifth to learn what they were in. -->
                <SheetPart v-if="aging" :title="agingCurrency ? t('app.inCurrency', { label: t('customers.aging'), currency: agingCurrency }) : t('customers.aging')" beside>
                    <dl class="lines">
                        <div v-for="row in agingRows" :key="row.key">
                            <dt>{{ row.key === 'current' ? t('finance.ageingCurrent') : t(`finance.${row.key}`) }}</dt>
                            <dd class="figure-column">
                                <FigureText
                                    v-if="isAvailable(row.metric)"
                                    :value="row.metric.value"
                                    :currency="row.metric.currency"
                                    :decimals="row.metric.decimals ?? 3"
                                    :show-currency="false"
                                />
                                <span v-else class="lines__none">{{ t('metric.unavailable') }}</span>
                            </dd>
                        </div>
                        <!-- Only summed when every bucket converted; the server's own figures are never added up here otherwise. -->
                        <div v-if="agingTotal !== null" class="lines--leads">
                            <dt>{{ t('customers.agingTotal') }}</dt>
                            <dd class="figure-column"><FigureText :value="agingTotal" :currency="agingCurrency" :decimals="agingDecimals" :show-currency="false" /></dd>
                        </div>
                    </dl>
                </SheetPart>

                <CustomerStanding
                    bare
                    :segment="customer.segment"
                    :behaviour="customer.payment_behaviour"
                    :range-note="locale === 'ar' ? meta?.payment_behaviour_range_note_ar : meta?.payment_behaviour_range_note"
                />

                <SheetPart :title="t('customers.activity')" flush>
                    <template #acts>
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
                </SheetPart>

                <template #margin>
                    <dl class="facts">
                        <div v-if="customer.email"><dt>{{ t('customers.email') }}</dt><dd dir="ltr"><LongValue :value="customer.email" /></dd></div>
                        <div v-if="customer.phone"><dt>{{ t('customers.phone') }}</dt><dd dir="ltr"><LongValue :value="customer.phone" /></dd></div>
                        <div v-if="customer.vat"><dt>{{ t('customers.vat') }}</dt><dd dir="ltr"><LongValue :value="customer.vat" /></dd></div>
                        <div><dt>{{ t('customers.contacts') }}</dt><dd>{{ formatNumber(customer.contacts, { locale, decimals: 0 }) }}</dd></div>
                        <div v-for="fact in sourceFacts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi>{{ fact.value }}</bdi></dd></div>
                        <div><dt>{{ t('customers.firstOrder') }}</dt><dd>{{ formatDate(lifetime.first_order_at, locale) }}</dd></div>
                        <div><dt>{{ t('customers.lastOrder') }}</dt><dd>{{ formatDate(lifetime.last_order_at, locale) }}</dd></div>
                    </dl>
                </template>
            </Sheet>

            <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
        </template>
    </PageBody>
</template>

<style scoped>
.lines { display: grid; gap: var(--space-2); margin: 0; }
.lines > div { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-4); }
.lines dt { font-size: var(--type-1); color: var(--text-2); }
.lines dd { margin: 0; font-size: var(--type-2); }
.lines--leads { padding-block-start: var(--space-2); border-block-start: 1px solid var(--line); }
.lines--leads dt { color: var(--text); }
.lines--leads dd { font-size: var(--type-3); }
.lines__none { font-size: var(--type-1); color: var(--text-3); }
.facts { display: grid; gap: var(--space-3); margin: 0; }
.facts dt { font-size: var(--type-0); color: var(--text-3); }
/* A value that is one long word breaks at its own separators, inside `LongValue`, and not in the middle of a word. */
.facts dd { margin: 0; font-size: var(--type-1); min-width: 0; }
</style>
