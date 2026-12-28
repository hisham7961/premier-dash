<script setup>
/*
 * One purchase order, read in full. The same part is the record's own page (`/purchase-orders/:id`) and what stands
 * beside the register when a row is opened there.
 *
 * A purchase order is a commitment, not an expense, and the sheet says so once rather than on every figure. What the
 * reader must know first is what was committed, where the goods stand and where the bill stands — so the standing is
 * three named steps and not two chips in a grid of facts.
 *
 * `receipts` and `bills` are served by the endpoint for every order and were never drawn: "has any of it arrived" and
 * "have we been billed for it" are most of why a purchase order is opened.
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import DataTable from '../DataTable.vue';
import FigureText from '../ui/FigureText.vue';
import NoteLine from '../ui/NoteLine.vue';
import Progression from '../ui/Progression.vue';
import Related from '../layout/Related.vue';
import RecordHead from '../layout/RecordHead.vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
import { moneyDecimals } from '../../lib/money.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';

const props = defineProps({
    order: { type: Object, required: true },
    inList: { type: Boolean, default: false },
});

const { t, locale } = useI18n();

/*
 * Where this record is beside its register, the way to its own address is a link like any other: it is drawn only for
 * a reader whose places include that page, and is a line of text for anybody else.
 */
const opens = useOpenable();
const alone = computed(() => opens(`/purchase-orders/${props.order.id}`));

const places = computed(() => moneyDecimals(props.order.currency_decimals));
const items = computed(() => props.order.items ?? []);
const showsPricing = computed(() => props.order.pricing_unavailable_reason == null);

/* V3 §22's source company and source connection, in the margin where a record says where it is filed. */
const sourceFacts = computed(() => {
    const source = props.order?.source;
    if (!source) return [];

    const names = (source.companies ?? []).map((company) => company.name);
    const rows = names.length
        ? [{ key: 'company', label: t(names.length > 1 ? 'recordSource.companies' : 'recordSource.company'), value: formatList(names, locale.value) }]
        : [];

    if (source.connection && !source.connection_matches_company) {
        rows.push({ key: 'connection', label: t('recordSource.connection'), value: source.connection.name });
    }

    return rows;
});

// Every line of one document is priced in the document's own currency, so the heading carries it once.
const inCurrency = (label) => (props.order.currency ? t('app.inCurrency', { label, currency: props.order.currency }) : label);

/* Where it stands: what was agreed, what arrived, what was billed — each in Odoo's own word. */
const RECEIPT_AT = { full: 'done', partial: 'part', pending: 'none' };
const BILLING_AT = { invoiced: 'done', 'to invoice': 'none', no: 'off' };

const steps = computed(() => {
    const order = props.order;

    return [
        { key: 'state', label: t(`purchases.states.${order.state}`, {}, order.state), at: ['purchase', 'done'].includes(order.state) ? 'done' : (order.state === 'cancel' ? 'off' : 'none') },
        { key: 'receipt', label: t(`purchases.receiptStates.${order.receipt_status}`, {}, order.receipt_status ?? '—'), at: RECEIPT_AT[order.receipt_status] ?? 'none' },
        { key: 'billing', label: t(`purchases.invoiceStates.${order.invoice_status}`, {}, order.invoice_status ?? '—'), at: BILLING_AT[order.invoice_status] ?? 'none' },
    ];
});

/*
 * What arrived and what was billed stand on the line only while they are still moving. Once everything has arrived
 * and been billed, both columns repeat the ordered quantity on every line and are noise where figures should be few.
 */
const showsReceived = computed(() => props.order.receipt_status !== 'full');
const showsBilled = computed(() => props.order.invoice_status === 'to invoice');

const columns = computed(() => {
    const list = [{ key: 'description', label: t('purchases.product'), primary: true, prose: true }];
    list.push({ key: 'quantity', label: t('purchases.quantity'), align: 'end', numeric: true });
    if (showsReceived.value) list.push({ key: 'received', label: t('purchases.received'), align: 'end', numeric: true });
    if (showsBilled.value) list.push({ key: 'billed', label: t('purchases.billed'), align: 'end', numeric: true });
    if (showsPricing.value) {
        list.push({ key: 'unit_price', label: inCurrency(t('purchases.unitPrice')), align: 'end', numeric: true });
        list.push({ key: 'subtotal', label: inCurrency(t('purchases.subtotal')), align: 'end', numeric: true });
    }
    return list;
});

/* What the lines come to, as the server stated each. Never added up here. */
const money = computed(() => [
    { key: 'untaxed', label: t('sales.excluding_tax'), value: props.order.amount_untaxed },
    { key: 'tax', label: t('sales.tax'), value: props.order.amount_tax },
    { key: 'total', label: t('purchases.amount'), value: props.order.amount_total, leads: true },
]);

const receipts = computed(() => (props.order.receipts?.documents ?? []).map((one) => ({
    key: `receipt-${one.id}`,
    name: one.number,
    when: formatDate(one.date_done ?? one.scheduled_date, locale.value),
    standing: [one.state ? t(`deliveries.states.${one.state}`, {}, one.state) : null],
    to: `/deliveries/${one.id}`,
})));

const bills = computed(() => (props.order.bills?.documents ?? []).map((one) => ({
    key: `bill-${one.id}`,
    name: one.number,
    when: formatDate(one.invoice_date ?? one.date, locale.value),
    standing: [one.payment_state ? t(`invoices.paymentStates.${one.payment_state}`, {}, one.payment_state) : null],
    to: `/invoices/${one.id}`,
    amount: one.amount_total,
    currency: one.currency,
    decimals: one.currency_decimals,
})));
</script>

<template>
  <div class="po">
    <RecordHead
      :kind="t('purchases.number')"
      :name="order.number"
      :under="order.supplier?.name ?? null"
      :figure-label="showsPricing ? inCurrency(t('purchases.amount')) : null"
      :level="inList ? 2 : 1"
    >
      <template v-if="showsPricing" #figure><FigureText :value="order.amount_total" :currency="order.currency" :decimals="places" :show-currency="false" /></template>
      <template #standing><Progression :label="t('record.standing')" :steps="steps" /></template>
      <template #acts>
        <RouterLink v-if="inList && alone" class="po__alone" :to="alone">{{ t('record.openAlone') }}</RouterLink>
      </template>
    </RecordHead>

    <Sheet :level="inList ? 3 : 2" :notes="[t('purchases.basisNote')]">
      <SheetPart :title="t('purchases.lines')" :level="inList ? 4 : 3" flush>
        <DataTable :columns="columns" :rows="items" :empty-text="t('table.noResults')">
          <template #cell-description="{ row }"><bdi>{{ row.description || '\u2014' }}</bdi></template>
          <template #cell-quantity="{ row }">{{ formatNumber(row.quantity, { locale, decimals: 2 }) }}</template>
          <template #cell-received="{ row }">{{ formatNumber(row.received, { locale, decimals: 2 }) }}</template>
          <template #cell-billed="{ row }">{{ formatNumber(row.billed, { locale, decimals: 2 }) }}</template>
          <template #cell-unit_price="{ row }">
            <FigureText :value="row.unit_price" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
          </template>
          <template #cell-subtotal="{ row }">
            <FigureText :value="row.subtotal" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
          </template>
        </DataTable>
        <!-- A role without supplier pricing gets the lines without the money, and is told that is why, rather than a shorter table it cannot account for. -->
        <div v-if="!showsPricing" class="po__withheld"><NoteLine :notes="[t('purchases.pricingForbidden')]" /></div>
      </SheetPart>

      <SheetPart v-if="showsPricing" :title="inCurrency(t('record.money'))" :level="inList ? 4 : 3" beside>
        <dl class="po__money">
          <div v-for="line in money" :key="line.key" :class="{ 'po__money--leads': line.leads }">
            <dt>{{ line.label }}</dt>
            <dd class="figure-column"><FigureText :value="line.value" :currency="order.currency" :decimals="places" :show-currency="false" /></dd>
          </div>
        </dl>
      </SheetPart>

      <SheetPart :title="t('purchases.relatedReceipts')" :level="inList ? 4 : 3">
        <Related :title="t('purchases.relatedReceipts')" :told="order.receipts" :items="receipts" :nothing="t('purchases.noReceipts')" />
      </SheetPart>

      <SheetPart :title="t('purchases.relatedBills')" :level="inList ? 4 : 3">
        <Related :title="t('purchases.relatedBills')" :told="order.bills" :items="bills" :nothing="t('purchases.noBills')">
          <template #figure="{ item }"><FigureText :value="item.amount" :currency="item.currency" :decimals="moneyDecimals(item.decimals)" :show-currency="item.currency !== order.currency" /></template>
        </Related>
      </SheetPart>

      <template #margin>
        <dl class="facts">
          <div v-for="fact in sourceFacts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi>{{ fact.value }}</bdi></dd></div>
          <div><dt>{{ t('purchases.date') }}</dt><dd>{{ formatDate(order.date_order, locale) }}</dd></div>
          <div v-if="order.approved_at"><dt>{{ t('purchases.approved') }}</dt><dd>{{ formatDate(order.approved_at, locale) }}</dd></div>
          <div><dt>{{ t('purchases.expected') }}</dt><dd>{{ formatDate(order.expected_date, locale) }}</dd></div>
          <div><dt>{{ t('purchases.buyer') }}</dt><dd><bdi>{{ order.buyer ?? '\u2014' }}</bdi></dd></div>
          <div v-if="order.supplier_reference"><dt>{{ t('purchases.reference') }}</dt><dd><bdi>{{ order.supplier_reference }}</bdi></dd></div>
          <div v-if="order.synced_at"><dt>{{ t('record.lastRead') }}</dt><dd>{{ formatDate(order.synced_at, locale) }}</dd></div>
        </dl>
      </template>
    </Sheet>
  </div>
</template>

<style scoped>
.po { display: grid; gap: var(--space-4); min-width: 0; }
.po__alone { font-size: var(--type-1); }
.po__withheld { padding: var(--space-4) var(--table-inset) 0; }
.po__money { display: grid; gap: var(--space-2); margin: 0; }
.po__money > div { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-4); }
.po__money dt { font-size: var(--type-1); color: var(--text-2); }
.po__money dd { margin: 0; font-size: var(--type-2); }
.po__money--leads { padding-block-start: var(--space-2); border-block-start: 1px solid var(--line); }
.po__money--leads dt { color: var(--text); }
.po__money--leads dd { font-size: var(--type-3); }
.facts { display: grid; gap: var(--space-3); margin: 0; }
.facts dt { font-size: var(--type-0); color: var(--text-3); }
.facts dd { margin: 0; font-size: var(--type-1); overflow-wrap: anywhere; }
</style>
