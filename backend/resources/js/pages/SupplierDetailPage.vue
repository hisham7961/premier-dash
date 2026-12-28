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
 * has not arrived, and what do we owe — so neither is left to arithmetic.
 *
 * Of those two, what we owe is the one with a date on it, so it is the figure beside the name; what is ordered and not
 * arrived is the first part of the sheet under it, where its order counts can stand beside it. The rest is one sheet
 * ruled into parts — what we have put through them, what is still open, what is owed by age, what they have done
 * lately — instead of six tiles in a grid, a card of facts and three more cards under them. Every figure that was on
 * the page is still on it.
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
import { moneyDecimals } from '../lib/money.js';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { tabShown, useWindowName } from '../composables/useWindowName.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatFacts, formatList, formatNumber, sumDecimalStrings } from '../lib/format.js';
import { isAvailable, unavailableText } from '../lib/metric.js';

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
 * The window is called after the record, not after the register: the heading that used to name it is gone from the
 * frame, and a row of windows all reading "Suppliers" is a row nobody can tell apart.
 */
useWindowName(() => [tabShown.value, supplier.value?.name ?? null, t('suppliers.name')]);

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

/*
 * The six tiles, as six lines of one part. Each keeps the figure it had and the words it had; what it loses is a box
 * of its own, so that the lifetime and the period stand under each other and can be read as the one sentence they are
 * meant to make. The open payable is not among them: it is the figure beside the name.
 */
const trade = computed(() => [
    { key: 'lifetime', label: t('suppliers.lifetimeCommitted'), metric: lifetime.value.committed ?? null },
    { key: 'orders', label: t('suppliers.lifetimeOrders'), metric: { state: 'ok', value: String(lifetime.value.orders ?? 0) }, count: true },
    { key: 'committed', label: t('suppliers.periodCommitted'), metric: period.value.committed ?? null, leads: true },
    { key: 'billed', label: t('suppliers.periodBilled'), metric: period.value.billed ?? null },
    { key: 'paid', label: t('suppliers.periodPaid'), metric: period.value.paid ?? null },
]);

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
                :kind="t('suppliers.name')"
                :name="supplier.name"
                :under="formatFacts([supplier.city, supplier.country_name], locale) || null"
                :figure-label="t('suppliers.openPayable')"
            >
                <template v-if="isAvailable(supplier.open_payable)" #figure>
                    <FigureText
                        :value="supplier.open_payable.value"
                        :currency="supplier.open_payable.currency"
                        :decimals="supplier.open_payable.decimals ?? 3"
                    />
                </template>
                <template #acts><AskButton kind="supplier" :id="supplier.id" :label="supplier.name" /></template>
            </RecordHead>

            <Sheet>
                <!-- A figure would carry the amount alone. The order count beside it is what makes it actionable:
                     400,000 across one order is a conversation with one supplier, across forty it is a process. -->
                <SheetPart :title="t('suppliers.openCommitments')" :note="t('suppliers.committedNote')" beside>
                    <dl class="lines">
                        <div v-for="item in pipeline" :key="item.key">
                            <dt>
                                {{ item.label }}
                                <span class="lines__aside">{{ t('suppliers.ordersAwaiting', { count: formatNumber(item.count, { locale, decimals: 0 }) }) }}</span>
                            </dt>
                            <dd class="figure-column">
                                <FigureText
                                    v-if="isAvailable(item.metric)"
                                    :value="item.metric.value"
                                    :currency="item.metric.currency"
                                    :decimals="item.metric.decimals ?? 3"
                                />
                                <span v-else class="lines__none" :title="unavailableText(item.metric, t, locale)">{{ t('metric.unavailable') }}</span>
                            </dd>
                        </div>
                    </dl>
                </SheetPart>

                <SheetPart :title="t('suppliers.trade')" beside>
                    <dl class="lines">
                        <div v-for="line in trade" :key="line.key" :class="{ 'lines--leads': line.leads }">
                            <dt>{{ line.label }}</dt>
                            <dd class="figure-column">
                                <FigureText
                                    v-if="isAvailable(line.metric)"
                                    :value="line.metric.value"
                                    :currency="line.count ? null : line.metric.currency"
                                    :kind="line.count ? 'count' : 'money'"
                                    :decimals="line.count ? 0 : (line.metric.decimals ?? 3)"
                                />
                                <span v-else class="lines__none" :title="unavailableText(line.metric, t, locale)">{{ t('metric.unavailable') }}</span>
                            </dd>
                        </div>
                    </dl>
                </SheetPart>

                <!-- One currency across these bands, named once in the heading. Only the total named it before, so four
                     of five figures stood bare and the reader had to look down to the fifth to learn what they were in. -->
                <SheetPart v-if="aging" :title="agingCurrency ? t('app.inCurrency', { label: t('suppliers.aging'), currency: agingCurrency }) : t('suppliers.aging')" beside>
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
                        <!-- Only summed when every band converted; the server's own figures are never added up here otherwise. -->
                        <div v-if="agingTotal !== null" class="lines--leads">
                            <dt>{{ t('suppliers.agingTotal') }}</dt>
                            <dd class="figure-column"><FigureText :value="agingTotal" :currency="agingCurrency" :decimals="agingDecimals" :show-currency="false" /></dd>
                        </div>
                    </dl>
                </SheetPart>

                <SheetPart :title="t('suppliers.documents')" flush>
                    <template #acts>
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
                </SheetPart>

                <template #margin>
                    <dl class="facts">
                        <div v-if="supplier.email"><dt>{{ t('suppliers.email') }}</dt><dd dir="ltr"><LongValue :value="supplier.email" /></dd></div>
                        <div v-if="supplier.phone"><dt>{{ t('suppliers.phone') }}</dt><dd dir="ltr"><LongValue :value="supplier.phone" /></dd></div>
                        <div v-if="supplier.vat"><dt>{{ t('suppliers.vat') }}</dt><dd dir="ltr"><LongValue :value="supplier.vat" /></dd></div>
                        <div><dt>{{ t('suppliers.contacts') }}</dt><dd>{{ formatNumber(supplier.contacts, { locale, decimals: 0 }) }}</dd></div>
                        <div v-for="fact in sourceFacts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi>{{ fact.value }}</bdi></dd></div>
                        <div><dt>{{ t('suppliers.firstOrder') }}</dt><dd>{{ formatDate(lifetime.first_order_at, locale) }}</dd></div>
                        <div><dt>{{ t('suppliers.lastOrder') }}</dt><dd>{{ formatDate(lifetime.last_order_at, locale) }}</dd></div>
                    </dl>
                </template>
            </Sheet>

            <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
        </template>
    </PageBody>
</template>

<style scoped>
.facts { display: grid; gap: var(--space-3); margin: 0; }
.facts dt {
    font-size: var(--type-0);
    font-weight: 500;
    color: var(--text-3);
    margin-bottom: var(--space-1);
}
/* A value that is one long word breaks at its own separators, inside `LongValue`, and not in the middle of a word. */
.facts dd {
    margin: 0;
    font-size: var(--type-1);
    min-width: 0;
}
/* A money line of the sheet: the word at the start, the figure at the figures' edge, in both directions. */
.lines { display: grid; margin: 0; gap: var(--space-2); }
.lines > div {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: baseline;
    gap: var(--space-4);
    padding-bottom: var(--space-2);
    border-bottom: 1px solid var(--line);
}
.lines > div:last-child { border-bottom: 0; padding-bottom: 0; }
.lines dt { font-size: var(--type-1); color: var(--text-2); }
/* The count of orders behind a figure, on the same line as the words that name it. */
.lines__aside { color: var(--text-3); font-size: var(--type-0); margin-inline-start: var(--space-2); }
.lines dd { margin: 0; font-size: var(--type-2); }
.lines--leads dd { font-weight: 500; }
.lines__none { font-size: var(--type-1); color: var(--text-3); }
</style>
