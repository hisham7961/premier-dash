<script setup>
import { computed, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import AskButton from '../components/AskButton.vue';
import CrossingLink from '../components/legal/crossBorder/CrossingLink.vue';
import UiCard from '../components/UiCard.vue';
import StatusChip from '../components/StatusChip.vue';
import { saidIn } from '../lib/bilingual.js';
import MoneyText from '../components/MoneyText.vue';
import StateBlock from '../components/StateBlock.vue';
import DataTable from '../components/DataTable.vue';
import ListNotes from '../components/legal/ListNotes.vue';
import AlertBanner from '../components/AlertBanner.vue';
import { moneyDecimals, formatPercent } from '../lib/money.js';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useAuthStore } from '../stores/auth.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatList, formatNumber } from '../lib/format.js';

const route = useRoute();
const auth = useAuthStore();
const { t, locale } = useI18n();

/*
 * What this business calls what a line bills for — V3 §15. The same word the products list and
 * the order lines are headed with.
 */
const terminology = useTerminologyStore();
terminology.load();

const { data, state, error, load, blocked } = useResource(() => records.invoice(route.params.id));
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

/*
 * What a line counts as, where that is something else than goods. A line Odoo has not said its kind
 * of looks like a sale and may be the cost of one, so it is marked, and the sentence beneath says why.
 */
const SAID_OF_A_LINE = ['down_payment', 'kind_not_said'];
const remarks = computed(() => (invoice.value?.items_remarks ?? []).map((remark) => remark[locale.value] ?? remark.en));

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
    blocked: 'danger',
    reversed: 'neutral',
};

/*
 * The ten things the owner asked each line to carry. Four were already here; `discount_percent`
 * and `total` were served by the endpoint and never drawn, which is its own kind of missing.
 *
 * Eight columns and not ten: the product's reference goes under the words the customer read,
 * because it identifies the same thing, and the unit goes beside the quantity it counts, because
 * a quantity without its unit means nothing and splitting them makes the eye do the joining.
 *
 * `quantity` is `sentence` rather than a bare figure: the cell holds a number and a unit word, so
 * it takes `.figures` (tabular only) and not `.num` (tabular plus a direction override), which
 * would force the whole cell left-to-right and put the unit at the wrong end in Arabic.
 */
const columns = computed(() => [
    { key: 'description', label: terminology.term('product', t('orders.product')), primary: true, prose: true },
    { key: 'quantity', label: t('orders.quantity'), align: 'end', numeric: true, sentence: true },
    { key: 'unit_price', label: inCurrency(t('orders.unitPrice')), align: 'end', numeric: true },
    { key: 'discount_percent', label: t('orders.discount'), align: 'end', numeric: true },
    { key: 'net_unit_price', label: inCurrency(t('orders.netUnitPrice')), align: 'end', numeric: true },
    { key: 'subtotal', label: inCurrency(t('orders.subtotal')), align: 'end', numeric: true },
    { key: 'tax', label: inCurrency(t('sales.tax')), align: 'end', numeric: true, sentence: true },
    { key: 'total', label: inCurrency(t('orders.totalWithTax')), align: 'end', numeric: true },
]);

/*
 * A tax by the name Odoo gave it and the rate Odoo recorded it at — never a rate this page
 * derived from the amount and the base, which is the one thing §11 forbids. `rate` arrives either
 * as a percentage or as one of three named absences the whole platform already has words for.
 */
const RATE_ABSENT = ['fixed', 'group', 'not_recorded'];

/*
 * The ledger's own record of this invoice, in its own card, below the lines and never among them.
 * `items` holds what Odoo counts as a line of the document; this is where the rest of the move
 * went, which is what makes the correction legible rather than a disappearance.
 */
const ledger = computed(() => invoice.value?.ledger_items ?? null);

const ledgerColumns = computed(() => [
    { key: 'label', label: t('ledger.label'), primary: true, prose: true },
    { key: 'account_code', label: t('ledger.account'), mono: true },
    { key: 'debit', label: t('ledger.debit'), align: 'end', numeric: true },
    { key: 'credit', label: t('ledger.credit'), align: 'end', numeric: true },
]);

const taxLabel = (tax) => {
    const name = tax.name ?? t('invoices.taxByOdooId', { id: tax.odoo_id });
    const rate = RATE_ABSENT.includes(tax.rate) ? t(`status.tax_rate.${tax.rate}`) : tax.rate;

    // Odoo names most taxes after their own rate, so "VAT 5%" would otherwise read "VAT 5% · 5%".
    // Saying it twice does not make it truer and costs a glance on every line.
    return name.includes(rate) ? name : t('invoices.taxNamedAtRate', { name, rate });
};

/* The two currencies only need calling out when they actually differ. */
const twoCurrencies = computed(
    () => invoice.value && invoice.value.company_currency && invoice.value.company_currency !== invoice.value.currency,
);

onMounted(load);
</script>

<template>
    <PageBody>
        <StateBlock v-if="blocked" :state="error?.status === 404 ? 'missing' : state" page @retry="load" />
        <StateBlock v-else-if="!invoice" state="loading" page :rows="5" />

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
                <CrossingLink v-if="auth.can('legal.view')" :invoice="invoice" />
            </UiCard>

            <UiCard v-if="twoCurrencies" :title="t('invoices.companyCurrency')">
                <AlertBanner tone="info" :title="t('invoices.signedTotal')" :body="t('invoices.signedNote')" />
                <dl class="facts facts--spaced">
                    <div>
                        <dt>{{ t('invoices.signedTotal') }} ({{ invoice.company_currency }})</dt>
                        <dd><MoneyText :value="invoice.amount_total_signed_company" :currency="invoice.company_currency" :decimals="companyPlaces" /></dd>
                    </div>
                </dl>
            </UiCard>

            <UiCard :title="t('orders.lines')">
                <DataTable v-if="items.length" :columns="columns" :rows="items" :empty-text="t('table.noResults')">
                    <template #cell-description="{ row }">
                        <bdi>{{ row.description || row.product_name || '\u2014' }}</bdi>
                        <span v-if="row.sku" class="line__sku">{{ row.sku }}</span>
                        <span v-if="row.product_name && row.product_name !== row.description" class="line__was"><bdi>{{ row.product_name }}</bdi></span>
                        <span v-if="SAID_OF_A_LINE.includes(row.counts_as)" class="line__counts">{{ t(`orders.countsAs.${row.counts_as}`) }}</span>
                    </template>
                    <template #cell-quantity="{ row }">
                        <bdi>{{ formatNumber(row.quantity, { locale, decimals: 2 }) }}</bdi>
                        <span v-if="row.unit" class="line__unit"><bdi>{{ row.unit }}</bdi></span>
                        <span v-else class="line__unit line__unit--missing" :title="t('orders.unitUnknown')">{{ '\u2014' }}</span>
                    </template>
                    <template #cell-unit_price="{ row }">
                        <MoneyText :value="row.unit_price" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
                    </template>
                    <template #cell-discount_percent="{ row }">{{ formatPercent(row.discount_percent, { locale }) }}</template>
                    <template #cell-net_unit_price="{ row }">
                        <MoneyText :value="row.net_unit_price" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
                    </template>
                    <template #cell-subtotal="{ row }">
                        <MoneyText :value="row.subtotal" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
                    </template>
                    <template #cell-tax="{ row }">
                        <MoneyText v-if="row.tax !== null" :value="row.tax" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
                        <span v-else class="line__missing" :title="t(`invoices.taxWithheld.${row.tax_unavailable_reason}`, {}, row.tax_unavailable_reason)">{{ '\u2014' }}</span>
                        <span v-if="row.taxes === null" class="line__taxes line__taxes--unread">{{ t('status.line_tax_state.unread') }}</span>
                        <span v-else-if="row.taxes.length" class="line__taxes"><bdi>{{ formatList(row.taxes.map(taxLabel), locale) }}</bdi></span>
                    </template>
                    <template #cell-total="{ row }">
                        <MoneyText :value="row.total" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
                    </template>
                </DataTable>
                <StateBlock v-else state="empty" :body="t('table.noResults')" :retryable="false" />
                <ListNotes :notes="remarks" />
            </UiCard>

            <UiCard v-if="ledger" :title="t('ledger.items')">
                <div class="ledger__head">
                    <p class="ledger__note">{{ t('ledger.note') }}</p>

                    <!-- The server's own refusal, in the reader's own language. Restating it here
                         would be a second sentence that can drift from the rule it describes. -->
                    <AlertBanner
                        v-if="ledger.state !== 'ok'"
                        tone="info"
                        :title="t('ledger.items')"
                        :body="locale === 'ar' ? (ledger.reason_ar ?? ledger.reason) : ledger.reason"
                    />
                    <AlertBanner
                        v-else-if="ledger.partial"
                        tone="warning"
                        :title="t('ledger.partial', { shown: ledger.lines_shown, total: ledger.lines_in_entry })"
                        :body="saidIn(ledger.incomplete, locale)"
                    />
                </div>

                <DataTable
                    v-if="ledger.state === 'ok' && ledger.lines.length"
                    :columns="ledgerColumns"
                    :rows="ledger.lines"
                    :empty-text="t('table.noResults')"
                >
                    <template #cell-label="{ row }"><bdi>{{ row.label || row.entry || '\u2014' }}</bdi></template>
                    <template #cell-debit="{ row }">
                        <MoneyText :value="row.debit" :currency="row.company_currency" :decimals="moneyDecimals(row.company_currency_decimals, places)" :show-currency="false" />
                    </template>
                    <template #cell-credit="{ row }">
                        <MoneyText :value="row.credit" :currency="row.company_currency" :decimals="moneyDecimals(row.company_currency_decimals, places)" :show-currency="false" />
                    </template>
                </DataTable>

                <dl v-if="ledger.state === 'ok' && ledger.lines.length" class="facts facts--spaced ledger__foot">
                    <div v-if="ledger.balance_shown !== null">
                        <dt>{{ t('ledger.balanceShown') }}</dt>
                        <dd class="facts__strong">
                            <MoneyText :value="ledger.balance_shown" :currency="ledger.currency" :decimals="companyPlaces" />
                        </dd>
                    </div>
                    <div><dt>{{ t('ledger.inCompanyCurrency') }}</dt><dd>{{ ledger.currency }}</dd></div>
                </dl>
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
.facts--spaced { margin-top: var(--space-3); }
.facts dt {
    font-size: var(--type-0);
    font-weight: 500;
    color: var(--text-muted);
    margin-bottom: var(--space-1);
}
.facts dd { margin: 0; font-size: var(--type-2); }
.facts__strong { font-weight: 500; }

/*
 * What identifies the goods sits under what the customer was told, in the same cell, because they
 * are two readings of one thing. The reference is monospaced — it is an identifier and not a word
 * — and the product's name is only drawn where the line's own text does not already say it.
 */
.line__sku,
.line__was,
.line__counts,
.line__unit,
.line__taxes {
    display: block;
    font-size: var(--type-0);
    color: var(--text-muted);
    margin-top: var(--space-1);
}
.line__sku { font-family: var(--font-mono); }
.line__unit--missing,
.line__missing { color: var(--text-subtle); }
.line__taxes--unread { font-style: italic; }
.line__counts { font-weight: 500; }

.ledger__head { padding: var(--space-4) var(--space-4) var(--space-3); }
.ledger__note {
    margin: 0 0 var(--space-2);
    font-size: var(--type-0);
    color: var(--text-muted);
}
.ledger__foot { padding: var(--space-4) var(--space-4); border-block-start: 1px solid var(--border); }
</style>
