<script setup>
/*
 * One purchase order.
 *
 * Quantities and prices are deliberately separate concerns. The ordered, received and billed
 * columns always show: knowing that 40 arrived of 60 ordered reveals no margin, and the
 * warehouse needs exactly that. The money columns need `purchases.view_supplier_pricing`,
 * because what a company pays its suppliers reveals the margin on everything it sells — and
 * when it is missing the page says so rather than quietly dropping three columns, which would
 * read as a rendering fault.
 */
import { computed, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import UiCard from '../components/UiCard.vue';
import StatusChip from '../components/StatusChip.vue';
import CompanyChip from '../components/CompanyChip.vue';
import MoneyText from '../components/MoneyText.vue';
import StateBlock from '../components/StateBlock.vue';
import DataTable from '../components/DataTable.vue';
import { moneyDecimals } from '../lib/money.js';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatList, formatNumber } from '../lib/format.js';

const route = useRoute();
const { t, locale } = useI18n();

const { data, state, error, load, blocked } = useResource(() => records.purchaseOrder(route.params.id));
const order = computed(() => data.value?.data ?? null);

/*
 * How many decimals this document's currency has, as the server states it. Every money figure
 * on this page used to pass a hard-coded three, which is right for the dinar and wrong for a
 * dirham, a euro or a dollar document — the amount printed a fils the currency has not got,
 * with nothing on screen saying the place was invented.
 */
const places = computed(() => moneyDecimals(order.value?.currency_decimals));
const items = computed(() => (order.value?.items ?? []).filter((item) => !item.is_note));
/*
 * Note 6's company label, in the header rather than only in the facts block below it.
 *
 * The facts block below already names the company in words, and it stays: it is the record's
 * own statement of where the document is filed, and it names the Odoo account beside it. This
 * is the other half of the owner's request — the mark he can recognise at a glance, in the
 * colour he chose himself — and a header is where a glance lands.
 *
 * Empty unless the reader's scope covers more than one company, so a reader reading one
 * company's records is not told the same thing on every page: `composables/companyChips.js`.
 */
const { showCompanyChips } = useCompanyChips();
const headerCompanies = computed(() => (showCompanyChips.value ? order.value?.source?.companies ?? [] : []));

/*
 * V3 §22's "source company" and "source connection", read off the one `source` block the server
 * builds for every record detail. Where the account and the only company read as the same words
 * the server says so with `connection_matches_company` and the line is dropped: a document does
 * not state its own filing twice. The comparison is the server's because it is the only side
 * holding both names.
 */
const sourceFacts = computed(() => {
    const source = order.value?.source;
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

const showsPricing = computed(() => order.value?.pricing_unavailable_reason == null);

// Every line of one document is priced in the document's own currency, so the heading
// carries it once instead of each cell repeating it.
const inCurrency = (label) => (order.value?.currency
    ? t('app.inCurrency', { label, currency: order.value.currency })
    : label);

const STATE_TONES = { purchase: 'positive', done: 'brand', draft: 'neutral', sent: 'info', cancel: 'danger' };
const RECEIPT_TONES = { pending: 'warning', partial: 'info', full: 'positive' };
const BILLING_TONES = { 'to invoice': 'warning', invoiced: 'positive', no: 'neutral' };

const columns = computed(() => {
    const list = [
        { key: 'description', label: t('purchases.product') },
        { key: 'quantity', label: t('purchases.quantity'), align: 'end', numeric: true },
        { key: 'received', label: t('purchases.received'), align: 'end', numeric: true },
        { key: 'billed', label: t('purchases.billed'), align: 'end', numeric: true },
    ];

    if (showsPricing.value) {
        list.push({ key: 'unit_price', label: inCurrency(t('purchases.unitPrice')), align: 'end', numeric: true });
        list.push({ key: 'subtotal', label: inCurrency(t('purchases.subtotal')), align: 'end', numeric: true });
    }

    return list;
});

onMounted(load);
</script>

<template>
    <PageBody>
        <StateBlock v-if="blocked" :state="error?.status === 404 ? 'missing' : state" page @retry="load" />
        <StateBlock v-else-if="!order" state="loading" page :rows="5" />

        <template v-else>
            <PageHeader :title="order.number" :subtitle="order.supplier?.name">
                <template #actions>
                    <CompanyChip
                        v-for="company in headerCompanies"
                        :key="company.id"
                        :company="company"
                    />
                    <StatusChip
                        :tone="STATE_TONES[order.state] ?? 'neutral'"
                        :label="t(`purchases.states.${order.state}`, {}, order.state)"
                    />
                </template>
            </PageHeader>

            <UiCard>
                <dl class="facts">
                    <div v-for="fact in sourceFacts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi>{{ fact.value }}</bdi></dd></div>
                    <div><dt>{{ t('purchases.date') }}</dt><dd>{{ formatDate(order.date_order, locale) }}</dd></div>
                    <div><dt>{{ t('purchases.expected') }}</dt><dd>{{ formatDate(order.expected_date, locale) }}</dd></div>
                    <div><dt>{{ t('purchases.buyer') }}</dt><dd>{{ order.buyer ?? '—' }}</dd></div>
                    <div v-if="order.supplier_reference">
                        <dt>{{ t('purchases.reference') }}</dt><dd dir="auto">{{ order.supplier_reference }}</dd>
                    </div>
                    <div>
                        <dt>{{ t('purchases.receiptStatus') }}</dt>
                        <dd>
                            <StatusChip
                                v-if="order.receipt_status"
                                :tone="RECEIPT_TONES[order.receipt_status] ?? 'neutral'"
                                :label="t(`purchases.receiptStates.${order.receipt_status}`, {}, order.receipt_status)"
                            />
                            <span v-else>—</span>
                        </dd>
                    </div>
                    <div>
                        <dt>{{ t('purchases.invoiceStatus') }}</dt>
                        <dd>
                            <StatusChip
                                v-if="order.invoice_status"
                                :tone="BILLING_TONES[order.invoice_status] ?? 'neutral'"
                                :label="t(`purchases.invoiceStates.${order.invoice_status}`, {}, order.invoice_status)"
                            />
                            <span v-else>—</span>
                        </dd>
                    </div>
                    <template v-if="showsPricing">
                        <div>
                            <dt>{{ t('sales.excluding_tax') }}</dt>
                            <dd><MoneyText :value="order.amount_untaxed" :currency="order.currency" :decimals="places" /></dd>
                        </div>
                        <div>
                            <dt>{{ t('sales.tax') }}</dt>
                            <dd><MoneyText :value="order.amount_tax" :currency="order.currency" :decimals="places" /></dd>
                        </div>
                        <div>
                            <dt>{{ t('purchases.amount') }}</dt>
                            <dd class="facts__strong"><MoneyText :value="order.amount_total" :currency="order.currency" :decimals="places" /></dd>
                        </div>
                    </template>
                </dl>
                <p class="note">{{ t('purchases.basisNote') }}</p>
            </UiCard>

            <UiCard :title="t('purchases.lines')" :padded="false">
                <DataTable :columns="columns" :rows="items" :empty-text="t('table.noResults')">
                    <template #cell-quantity="{ row }">{{ formatNumber(row.quantity, { locale, decimals: 2 }) }}</template>
                    <template #cell-received="{ row }">{{ formatNumber(row.received, { locale, decimals: 2 }) }}</template>
                    <template #cell-billed="{ row }">{{ formatNumber(row.billed, { locale, decimals: 2 }) }}</template>
                    <template #cell-unit_price="{ row }">
                        <MoneyText :value="row.unit_price" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
                    </template>
                    <template #cell-subtotal="{ row }">
                        <MoneyText :value="row.subtotal" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
                    </template>
                </DataTable>
                <p v-if="!showsPricing" class="withheld">{{ t('purchases.pricingForbidden') }}</p>
            </UiCard>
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
}
.facts__strong { font-weight: 500; }
.note {
    margin: var(--space-3) 0 0;
    font-size: var(--type-0);
    color: var(--text-muted);
}
.withheld {
    margin: 0;
    padding: var(--space-4) var(--space-5);
    font-size: var(--type-0);
    color: var(--text-muted);
    border-top: 1px solid var(--border);
}
</style>
