<script setup>
import { computed, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import AskButton from '../components/AskButton.vue';
import UiCard from '../components/UiCard.vue';
import StatusChip from '../components/StatusChip.vue';
import MoneyText from '../components/MoneyText.vue';
import StateBlock from '../components/StateBlock.vue';
import DataTable from '../components/DataTable.vue';
import AlertBanner from '../components/AlertBanner.vue';
import { moneyDecimals } from '../lib/money.js';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatList, formatNumber } from '../lib/format.js';

const route = useRoute();
const { t, locale } = useI18n();

/*
 * What this business calls what a line bills for — V3 §15. The same word the products list and
 * the order lines are headed with.
 */
const terminology = useTerminologyStore();
terminology.load();

const { data, state, load, blocked } = useResource(() => records.invoice(route.params.id));
const invoice = computed(() => data.value?.data ?? null);

/*
 * How many decimals this document's currency has, as the server states it. Every money figure
 * on this page used to pass a hard-coded three, which is right for the dinar and wrong for a
 * dirham, a euro or a dollar document — the amount printed a fils the currency has not got,
 * with nothing on screen saying the place was invented.
 */
const places = computed(() => moneyDecimals(invoice.value?.currency_decimals));

// The company-currency figure beside it is in a DIFFERENT currency, so it has its own answer:
// a dinar-booked company reading a dirham document needs both on one screen.
const companyPlaces = computed(() => moneyDecimals(invoice.value?.company_currency_decimals));

// V3 §21–§25's source company and source connection, as a quiet line in the facts block.
// The rationale, and why the two names are compared on the server, is on OrderDetailPage.
const sourceFacts = computed(() => {
    const source = invoice.value?.source;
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
const items = computed(() => invoice.value?.items ?? []);

// Every line of one document is priced in the document's own currency, so the heading
// carries it once instead of each cell repeating it.
const inCurrency = (label) => (invoice.value?.currency
    ? t('app.inCurrency', { label, currency: invoice.value.currency })
    : label);

const PAYMENT_TONES = {
    paid: 'positive',
    partial: 'warning',
    in_payment: 'info',
    not_paid: 'danger',
    reversed: 'neutral',
};

const columns = computed(() => [
    { key: 'description', label: terminology.term('product', t('orders.product')) },
    { key: 'quantity', label: t('orders.quantity'), align: 'end', numeric: true },
    { key: 'unit_price', label: inCurrency(t('orders.unitPrice')), align: 'end', numeric: true },
    { key: 'subtotal', label: inCurrency(t('orders.subtotal')), align: 'end', numeric: true },
]);

/* The two currencies only need calling out when they actually differ. */
const twoCurrencies = computed(
    () => invoice.value && invoice.value.company_currency && invoice.value.company_currency !== invoice.value.currency,
);

onMounted(load);
</script>

<template>
    <PageBody>
        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <StateBlock v-else-if="!invoice" state="loading" :rows="5" />

        <template v-else>
            <PageHeader :title="invoice.number" :subtitle="invoice.customer?.name">
                <template #actions>
                    <AskButton kind="invoice" :id="invoice.id" :label="invoice.number" />
                    <StatusChip tone="neutral" :label="t(`invoices.types.${invoice.move_type}`, {}, invoice.move_type)" />
                    <StatusChip
                        :tone="PAYMENT_TONES[invoice.payment_state] ?? 'neutral'"
                        :label="t(`invoices.paymentStates.${invoice.payment_state}`, {}, invoice.payment_state ?? '—')"
                    />
                </template>
            </PageHeader>

            <UiCard>
                <dl class="facts">
                    <div v-for="fact in sourceFacts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi>{{ fact.value }}</bdi></dd></div>
                    <div><dt>{{ t('invoices.date') }}</dt><dd>{{ formatDate(invoice.invoice_date, locale) }}</dd></div>
                    <div><dt>{{ t('invoices.dueDate') }}</dt><dd>{{ formatDate(invoice.due_date, locale) }}</dd></div>
                    <div><dt>{{ t('sales.excluding_tax') }}</dt><dd><MoneyText :value="invoice.amount_untaxed" :currency="invoice.currency" :decimals="places" /></dd></div>
                    <div><dt>{{ t('sales.tax') }}</dt><dd><MoneyText :value="invoice.amount_tax" :currency="invoice.currency" :decimals="places" /></dd></div>
                    <div><dt>{{ t('invoices.total') }}</dt><dd class="facts__strong"><MoneyText :value="invoice.amount_total" :currency="invoice.currency" :decimals="places" /></dd></div>
                    <div><dt>{{ t('invoices.outstanding') }}</dt><dd class="facts__strong"><MoneyText :value="invoice.amount_outstanding" :currency="invoice.currency" :decimals="places" /></dd></div>
                </dl>
            </UiCard>

            <UiCard v-if="twoCurrencies" :title="t('invoices.companyCurrency')">
                <AlertBanner tone="info" icon="i" :title="t('invoices.signedTotal')" :body="t('invoices.signedNote')" />
                <dl class="facts facts--spaced">
                    <div>
                        <dt>{{ t('invoices.signedTotal') }} ({{ invoice.company_currency }})</dt>
                        <dd><MoneyText :value="invoice.amount_total_signed_company" :currency="invoice.company_currency" :decimals="companyPlaces" /></dd>
                    </div>
                </dl>
            </UiCard>

            <UiCard :title="t('orders.lines')" padded="false">
                <DataTable v-if="items.length" :columns="columns" :rows="items" :empty-text="t('table.noResults')">
                    <template #cell-quantity="{ row }">{{ formatNumber(row.quantity, { locale, decimals: 2 }) }}</template>
                    <template #cell-unit_price="{ row }">
                        <MoneyText :value="row.unit_price" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
                    </template>
                    <template #cell-subtotal="{ row }">
                        <MoneyText :value="row.subtotal" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
                    </template>
                </DataTable>
                <StateBlock v-else state="empty" :body="t('table.noResults')" :retryable="false" />
            </UiCard>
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
.facts--spaced { margin-top: 14px; }
.facts dt {
    font-size: 12.5px;
    font-weight: 600;
    color: var(--text-muted);
    margin-bottom: 3px;
}
.facts dd { margin: 0; font-size: 15px; }
.facts__strong { font-weight: 700; }
</style>
