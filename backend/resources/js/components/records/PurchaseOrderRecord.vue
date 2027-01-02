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
import DataTable from '../DataTable.vue';
import FigureText from '../ui/FigureText.vue';
import NoteLine from '../ui/NoteLine.vue';
import Related from '../layout/Related.vue';
import RecordFacts from './RecordFacts.vue';
import Share from './Share.vue';
import Sums from './Sums.vue';
import Way from './Way.vue';
import RecordHead from '../layout/RecordHead.vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
import { moneyDecimals } from '../../lib/money.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';

const props = defineProps({
    order: { type: Object, required: true },
    inList: { type: Boolean, default: false },
});

const { t, locale } = useI18n();

const places = computed(() => moneyDecimals(props.order.currency_decimals));
/** A heading or a note among the lines is nothing that was ordered. */
const items = computed(() => (props.order.items ?? []).filter((item) => !item.is_note));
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

const told = computed(() => [
    { key: 'date', label: t('purchases.date'), value: formatDate(props.order.date_order, locale.value) },
    { key: 'expected', label: t('purchases.expected'), value: formatDate(props.order.expected_date, locale.value) },
]);

/** The bars of the two columns: a line against the largest line, and what has arrived of it against what was ordered. */
const largest = computed(() => Math.max(0, ...items.value.map((item) => Number(item.subtotal ?? 0))));
const shareOf = (row) => (largest.value > 0 && row.subtotal !== null && row.subtotal !== undefined ? Math.max(0, Number(row.subtotal)) / largest.value : null);
const partOf = (some, row) => (some === null || some === undefined || !(Number(row.quantity) > 0) ? null : Number(some) / Number(row.quantity));

const facts = computed(() => [
    ...sourceFacts.value,
    { key: 'approved', label: t('purchases.approved'), value: props.order.approved_at ? formatDate(props.order.approved_at, locale.value) : null },
    { key: 'buyer', label: t('purchases.buyer'), value: props.order.buyer ?? '—' },
    { key: 'reference', label: t('purchases.reference'), value: props.order.supplier_reference },
    { key: 'read', label: t('record.lastRead'), value: props.order.synced_at ? formatDate(props.order.synced_at, locale.value) : null },
]);

// Every line of one document is priced in the document's own currency, so the heading carries it once.
const inCurrency = (label) => (props.order.currency ? t('app.inCurrency', { label, currency: props.order.currency }) : label);

/* Where it stands: what was agreed, what arrived, what was billed — each in Odoo's own word. */
const RECEIPT_AT = { full: 'done', partial: 'part', pending: 'none' };
const BILLING_AT = { invoiced: 'done', 'to invoice': 'none', no: 'off' };

const steps = computed(() => {
    const order = props.order;

    return [
        { key: 'state', icon: 'purchases', label: t(`purchases.states.${order.state}`, {}, order.state), at: ['purchase', 'done'].includes(order.state) ? 'done' : (order.state === 'cancel' ? 'off' : 'none') },
        { key: 'receipt', icon: 'deliveries', label: t(`purchases.receiptStates.${order.receipt_status}`, {}, order.receipt_status ?? `${t('purchases.receiptStatus')} —`), at: RECEIPT_AT[order.receipt_status] ?? 'none' },
        { key: 'billing', icon: 'invoices', label: t(`purchases.invoiceStates.${order.invoice_status}`, {}, order.invoice_status ?? `${t('purchases.invoiceStatus')} —`), at: BILLING_AT[order.invoice_status] ?? 'none' },
    ];
});

/*
 * What arrived and what was billed stand on the line only while they are still moving. Once everything has arrived
 * and been billed, both columns repeat the ordered quantity on every line and are noise where figures should be few.
 */
/* Whether any line stands elsewhere than what was ordered of it: then the word of the whole order does not speak for it. */
const isApart = (key) => items.value.some((item) => Number(item[key] ?? 0) !== Number(item.quantity ?? 0));
const showsReceived = computed(() => props.order.receipt_status !== 'full' || isApart('received'));
const showsBilled = computed(() => props.order.invoice_status !== 'no' && (props.order.invoice_status !== 'invoiced' || isApart('billed')));

const columns = computed(() => {
    const list = [{ key: 'description', label: t('purchases.product'), primary: true, prose: true }];
    list.push({ key: 'quantity', label: t('purchases.quantity'), align: 'end', numeric: true, beside: true });
    if (showsReceived.value) list.push({ key: 'received', label: t('purchases.received'), align: 'end', numeric: true });
    if (showsBilled.value) list.push({ key: 'billed', label: t('purchases.billed'), align: 'end', numeric: true });
    if (showsPricing.value) {
        list.push({ key: 'unit_price', label: inCurrency(t('purchases.unitPrice')), align: 'end', numeric: true });
        list.push({ key: 'subtotal', label: inCurrency(t('purchases.subtotal')), align: 'end', numeric: true, figure: true });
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

const papers = computed(() => [
    { key: 'receipts', title: t('purchases.relatedReceipts'), told: props.order.receipts, items: receipts.value, nothing: t('purchases.noReceipts'), icon: 'deliveries', hue: 'teal' },
    { key: 'bills', title: t('purchases.relatedBills'), told: props.order.bills, items: bills.value, nothing: t('purchases.noBills'), icon: 'invoices', hue: 'coral' },
].map((one) => ({ ...one, isNone: one.items.length === 0 && (one.told?.state ?? 'ok') === 'ok' })));
const none = computed(() => papers.value.filter(({ isNone }) => isNone).map(({ nothing }) => nothing));
</script>

<template>
  <div class="po">
    <RecordHead
      :kind="t('purchases.number')"
      :name="order.number"
      :under="order.supplier?.name ?? null"
      :figure-label="showsPricing ? inCurrency(t('purchases.amount')) : null"
      :level="inList ? 2 : 1"
      :alone="inList ? `/purchase-orders/${order.id}` : null"
      :told="told"
      hue="amber"
    >
      <template v-if="showsPricing" #figure><FigureText :value="order.amount_total" :currency="order.currency" :decimals="places" :show-currency="false" /></template>
      <template #standing><Way :label="t('record.standing')" :steps="steps" hue="amber" /></template>
    </RecordHead>

    <Sheet apart :level="inList ? 3 : 2" :notes="[t('purchases.basisNote')]">
      <SheetPart :title="t('purchases.lines')" :level="inList ? 3 : 2" flush>
        <DataTable :columns="columns" :rows="items" :empty-text="t('table.noResults')">
          <template #cell-description="{ row }"><bdi>{{ row.description || '\u2014' }}</bdi></template>
          <template #cell-quantity="{ row }">{{ formatNumber(row.quantity, { locale, decimals: 2 }) }}</template>
          <template #cell-received="{ row }"><Share :of="partOf(row.received, row)" hue="teal">{{ formatNumber(row.received, { locale, decimals: 2 }) }}</Share></template>
          <template #cell-billed="{ row }">{{ formatNumber(row.billed, { locale, decimals: 2 }) }}</template>
          <template #cell-unit_price="{ row }">
            <FigureText :value="row.unit_price" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
          </template>
          <template #cell-subtotal="{ row }">
            <Share :of="shareOf(row)" hue="amber"><FigureText :value="row.subtotal" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" /></Share>
          </template>
        </DataTable>
        <!-- A role without supplier pricing gets the lines without the money, and is told that is why, rather than a shorter table it cannot account for. -->
        <div v-if="!showsPricing" class="po__withheld"><NoteLine :notes="[t('purchases.pricingForbidden')]" /></div>
      </SheetPart>

      <!-- The goods that came for it and the bills: what there is of them stands as a part of the paper, what there is none of is one line. -->
      <div v-if="papers.some(({ isNone }) => !isNone)" class="papers">
        <SheetPart v-for="paper in papers.filter(({ isNone }) => !isNone)" :key="paper.key" :title="paper.title" :level="inList ? 3 : 2">
          <Related :title="paper.title" :told="paper.told" :items="paper.items" :nothing="paper.nothing" :icon="paper.icon" :hue="paper.hue">
            <template v-if="paper.key === 'bills'" #figure="{ item }"><FigureText :value="item.amount" :currency="item.currency" :decimals="moneyDecimals(item.decimals)" :show-currency="item.currency !== order.currency" /></template>
          </Related>
        </SheetPart>
      </div>
      <p v-if="none.length" class="po__without">{{ none.join(' ') }}</p>

      <template #margin>
        <SheetPart v-if="showsPricing" :title="inCurrency(t('record.money'))" :level="inList ? 3 : 2">
          <Sums :lines="money" :parts="[{ key: 'tax', value: order.amount_tax, hue: 'graphite' }]" :whole="order.amount_total" rest-hue="amber" :currency="order.currency" :decimals="places" />
        </SheetPart>
        <SheetPart :title="t('record.filing')" :level="inList ? 3 : 2"><RecordFacts :facts="facts" /></SheetPart>
      </template>
    </Sheet>
  </div>
</template>

<style scoped>
/* What is noted here is read whole. */
:deep(.note__lines) { white-space: normal; }
.po { display: grid; gap: var(--frame-gap); min-width: 0; }
.po__without { margin: 0; padding-inline: var(--table-inset); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.po__withheld { padding: var(--space-4) var(--table-inset); }
</style>
