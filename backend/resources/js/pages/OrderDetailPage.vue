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
import ListNotes from '../components/legal/ListNotes.vue';
import { moneyDecimals } from '../lib/money.js';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatList, formatNumber } from '../lib/format.js';

const route = useRoute();
const { t, locale } = useI18n();

/*
 * What this business calls what a line sells — V3 §15. The same word the products list is
 * headed with, so a services company reads "Service" on the line it reads "Services" over.
 */
const terminology = useTerminologyStore();
terminology.load();

const { data, state, error, load, blocked } = useResource(() => records.order(route.params.id));
const order = computed(() => data.value?.data ?? null);

/*
 * How many decimals this document's currency has, as the server states it. Every money figure
 * on this page used to pass a hard-coded three, which is right for the dinar and wrong for a
 * dirham, a euro or a dollar document — the amount printed a fils the currency has not got,
 * with nothing on screen saying the place was invented.
 */
const places = computed(() => moneyDecimals(order.value?.currency_decimals));

/*
 * V3 §21–§25: which of the owner's companies this record belongs to, and which connected
 * Odoo account it was mirrored out of.
 *
 * Metadata rather than a figure, so it reads as a labelled line inside the facts block and
 * not as a card of its own. Two of the owner's Odoo databases both number an order SO0042,
 * and a page headed SO0042 with a customer and a total under it is the same page for both.
 *
 * The account is named only where it adds something. Where one account and one company read
 * as the same words, the server says so with `connection_matches_company` and the line is
 * dropped: a record view should read as a business document, and a document does not state
 * its own filing twice. That comparison is the server's because it is the only side holding
 * both names, and three clients comparing them separately is three chances to differ.
 *
 * `companies` is a list because a commercial identity can be one: a hospital that buys from
 * two of the owner's companies is one customer with two companies behind it (§21, §25). It
 * is empty — and the line absent — for the rows Odoo shares across a whole account, and for
 * a reader whose grant does not reach the company the record names.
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
const items = computed(() => (order.value?.items ?? []).filter((item) => !item.is_note));

/* What is not known about the lines, which the server words. A down payment is marked on its own line. */
const remarks = computed(() => (order.value?.items_remarks ?? []).map((remark) => remark[locale.value] ?? remark.en));

/*
 * Why there are no lines, which is not always the same reason.
 *
 * The server tells the two apart — `items: null` with `items_unavailable_reason: 'not_permitted'`
 * for a reader without `sales.view_order_detail`, and `items: []` for an order that genuinely has
 * none — and this page read only the length, so every empty line table said the reader was not
 * allowed to see it. That was already wrong and is newly reachable: note ٣ makes the rows on a
 * customer's page open their order, so the owner now arrives here by clicking rather than only
 * from the orders list, and a draft with nothing on it yet would have told them their own
 * permissions were at fault.
 *
 * A filtered-out note line is counted as a line for this, deliberately: `items` drops Odoo's
 * section headers and notes, and an order whose only rows are a section header has lines that
 * this view chooses not to draw, which is not the same as an order with nothing on it.
 */
const linesRefused = computed(() => order.value?.items === null || order.value?.items === undefined);

// Every line of one document is priced in the document's own currency, so the heading
// carries it once instead of each cell repeating it.
const inCurrency = (label) => (order.value?.currency
    ? t('app.inCurrency', { label, currency: order.value.currency })
    : label);

const STATE_TONES = { sale: 'positive', done: 'brand', draft: 'neutral', sent: 'info', cancel: 'danger' };

const columns = computed(() => [
    { key: 'description', label: terminology.term('product', t('orders.product')) },
    { key: 'quantity', label: t('orders.quantity'), align: 'end', numeric: true },
    { key: 'unit_price', label: inCurrency(t('orders.unitPrice')), align: 'end', numeric: true },
    { key: 'subtotal', label: inCurrency(t('orders.subtotal')), align: 'end', numeric: true },
]);

onMounted(load);
</script>

<template>
    <PageBody>
        <StateBlock v-if="blocked" :state="error?.status === 404 ? 'missing' : state" page @retry="load" />
        <StateBlock v-else-if="!order" state="loading" page :rows="5" />

        <template v-else>
            <PageHeader :title="order.number" :subtitle="order.customer?.name">
                <template #actions>
                    <AskButton kind="order" :id="order.id" :label="order.number" />
                    <StatusChip :tone="STATE_TONES[order.state] ?? 'neutral'" :label="t(`orders.states.${order.state}`, {}, order.state)" />
                </template>
            </PageHeader>

            <UiCard>
                <dl class="facts">
                    <div v-for="fact in sourceFacts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi>{{ fact.value }}</bdi></dd></div>
                    <div><dt>{{ t('orders.date') }}</dt><dd>{{ formatDate(order.date_order, locale) }}</dd></div>
                    <div v-if="order.commitment_date"><dt>{{ t('orders.delivery') }}</dt><dd>{{ formatDate(order.commitment_date, locale) }}</dd></div>
                    <div><dt>{{ t('orders.salesperson') }}</dt><dd>{{ order.salesperson ?? '—' }}</dd></div>
                    <div><dt>{{ t('sales.excluding_tax') }}</dt><dd><MoneyText :value="order.amount_untaxed" :currency="order.currency" :decimals="places" /></dd></div>
                    <div><dt>{{ t('sales.tax') }}</dt><dd><MoneyText :value="order.amount_tax" :currency="order.currency" :decimals="places" /></dd></div>
                    <div><dt>{{ t('orders.amount') }}</dt><dd class="facts__strong"><MoneyText :value="order.amount_total" :currency="order.currency" :decimals="places" /></dd></div>
                </dl>
            </UiCard>

            <UiCard :title="t('orders.lines')" :padded="false">
                <DataTable
                    v-if="items.length"
                    :columns="columns"
                    :rows="items"
                    :empty-text="t('table.noResults')"
                >
                    <template #cell-description="{ row }">
                        <bdi>{{ row.description ?? '\u2014' }}</bdi>
                        <span v-if="row.counts_as === 'down_payment'" class="line__counts">{{ t('orders.countsAs.down_payment') }}</span>
                    </template>
                    <template #cell-quantity="{ row }">{{ formatNumber(row.quantity, { locale, decimals: 2 }) }}</template>
                    <template #cell-unit_price="{ row }">
                        <MoneyText :value="row.unit_price" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
                    </template>
                    <template #cell-subtotal="{ row }">
                        <MoneyText :value="row.subtotal" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
                    </template>
                </DataTable>
                <StateBlock
                    v-else-if="linesRefused"
                    state="forbidden"
                    :body="t('orders.detailForbidden')"
                    :retryable="false"
                />
                <StateBlock v-else state="empty" :body="t('table.noResults')" :retryable="false" />
                <div v-if="remarks.length" class="remarks"><ListNotes :notes="remarks" /></div>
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
.line__counts {
    display: block;
    margin-top: var(--space-1);
    font-size: var(--type-0);
    font-weight: 500;
    color: var(--text-muted);
}
.remarks { padding: 0 var(--space-4) var(--space-4); }
</style>
