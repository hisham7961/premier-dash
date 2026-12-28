<script setup>
/*
 * One sales order, read in full. The same part is the record's own page (`/orders/:id`) and what stands beside the
 * register when a row is opened there, so that the two can never drift apart.
 *
 * What the reader must know first: what it is (the number and whose it is), where it stands (ordered, invoiced,
 * delivered — each the server's own word for its own field), and what the order is worth. Those three share the first
 * screen. Under them one sheet, ruled: the lines, what they come to, the papers raised against it, and in the margin
 * where the record is filed and when it was last read.
 *
 * Every figure of one document is in the document's own currency, which the headings carry once rather than each cell.
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import AskButton from '../AskButton.vue';
import DataTable from '../DataTable.vue';
import FigureText from '../ui/FigureText.vue';
import NoteLine from '../ui/NoteLine.vue';
import Progression from '../ui/Progression.vue';
import Related from '../layout/Related.vue';
import RecordHead from '../layout/RecordHead.vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
import StateBlock from '../StateBlock.vue';
import { moneyDecimals } from '../../lib/money.js';
import { useTerminologyStore } from '../../stores/terminology.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';

const props = defineProps({
    order: { type: Object, required: true },
    /** Drawn beside the register rather than on its own address: the way back is the list itself. */
    inList: { type: Boolean, default: false },
});

const { t, locale } = useI18n();

/*
 * Where this record is beside its register, the way to its own address is a link like any other: it is drawn only for
 * a reader whose places include that page, and is a line of text for anybody else.
 */
const opens = useOpenable();
const alone = computed(() => opens(`/orders/${props.order.id}`));
const terminology = useTerminologyStore();
terminology.load();

/*
 * How many decimals this document's currency has, as the server states it. A constant three is right for the dinar and
 * wrong for a dirham, a euro or a dollar document: it prints a fils the currency has not got.
 */
const places = computed(() => moneyDecimals(props.order.currency_decimals));

/*
 * V3 §21–§25: which of the owner's companies this record belongs to, and which connected Odoo account it was mirrored
 * out of. Two of the owner's databases both number an order SO0042. The account is named only where it adds something:
 * where one account and one company read as the same words the server says so with `connection_matches_company`, and a
 * document does not state its own filing twice. `companies` is a list because a commercial identity can be one.
 */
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

/*
 * Where it stands, out of three fields the server already states and this page used to drop: the order's own state,
 * whether it has been invoiced and whether it has been delivered. Each step wears the server's word for its own value,
 * so nothing here is a judgement of ours. `off` is a step this document does not have — an order with nothing to
 * invoice has not failed to be invoiced.
 */
const INVOICE_AT = { invoiced: 'done', upselling: 'part', 'to invoice': 'none', no: 'off' };
const DELIVERY_AT = { full: 'done', partial: 'part', pending: 'none' };

const steps = computed(() => {
    const order = props.order;
    const walk = [{
        key: 'state',
        label: t(`orders.states.${order.state}`, {}, order.state),
        at: order.state === 'cancel' ? 'off' : (['sale', 'done'].includes(order.state) ? 'done' : 'none'),
    }];

    if (order.invoice_status) {
        walk.push({ key: 'invoice', label: t(`orders.invoiceStates.${order.invoice_status}`, {}, order.invoice_status), at: INVOICE_AT[order.invoice_status] ?? 'none' });
    }
    if (order.delivery_status) {
        walk.push({ key: 'delivery', label: t(`orders.deliveryStates.${order.delivery_status}`, {}, order.delivery_status), at: DELIVERY_AT[order.delivery_status] ?? 'none' });
    }

    return walk;
});

const items = computed(() => (props.order.items ?? []).filter((item) => !item.is_note));

/* What is not known about the lines, which the server words. A down payment is marked on its own line. */
const remarks = computed(() => (props.order.items_remarks ?? []).map((remark) => remark[locale.value] ?? remark.en));

/*
 * Why there are no lines, which is not always the same reason. The server tells the two apart — `items: null` with
 * `items_unavailable_reason: 'not_permitted'` for a reader without `sales.view_order_detail`, and `items: []` for an
 * order that genuinely has none. A filtered-out note line counts as a line for this, deliberately.
 */
const linesRefused = computed(() => props.order.items === null || props.order.items === undefined);

const inCurrency = (label) => (props.order.currency ? t('app.inCurrency', { label, currency: props.order.currency }) : label);

/*
 * What of each line is still outstanding, shown only while something is: once everything has gone out and been billed,
 * the two columns say the ordered quantity on every row and are noise over the one figure that matters.
 */
const showsDelivered = computed(() => props.order.delivery_status !== undefined && props.order.delivery_status !== 'full' && items.value.some((item) => item.delivered !== undefined));
const showsInvoiced = computed(() => ['to invoice', 'upselling'].includes(props.order.invoice_status) && items.value.some((item) => item.invoiced !== undefined));

const columns = computed(() => [
    { key: 'description', label: terminology.term('product', t('orders.product')), primary: true },
    { key: 'quantity', label: t('orders.quantity'), align: 'end', numeric: true },
    ...(showsDelivered.value ? [{ key: 'delivered', label: t('orders.delivered'), align: 'end', numeric: true }] : []),
    ...(showsInvoiced.value ? [{ key: 'invoiced', label: t('orders.invoiced'), align: 'end', numeric: true }] : []),
    { key: 'unit_price', label: inCurrency(t('orders.unitPrice')), align: 'end', numeric: true },
    { key: 'subtotal', label: inCurrency(t('orders.subtotal')), align: 'end', numeric: true },
]);

/** What the lines come to, as the server stated each of the three. Never added up here. */
const money = computed(() => [
    { key: 'untaxed', label: t('sales.excluding_tax'), value: props.order.amount_untaxed },
    { key: 'tax', label: t('sales.tax'), value: props.order.amount_tax },
    { key: 'total', label: t('orders.amount'), value: props.order.amount_total, leads: true },
]);

const PAYMENT_TONES = { paid: 'positive', in_payment: 'info', partial: 'warning', not_paid: 'danger', reversed: 'neutral' };

/*
 * The invoices raised against this order. A credit note is named as one — Odoo reports its residual as a positive
 * magnitude and its payment state reads "not paid" until it is applied, so without the word it reads as money owed.
 */
const invoices = computed(() => (props.order.invoices?.documents ?? []).map((one) => ({
    key: `invoice-${one.id}`,
    name: one.number,
    when: formatDate(one.invoice_date, locale.value),
    standing: [
        one.move_type === 'out_refund' || one.move_type === 'in_refund' ? t('invoices.creditNote') : null,
        t(`invoices.paymentStates.${one.payment_state}`, {}, one.payment_state),
    ],
    to: `/invoices/${one.id}`,
    amount: one.amount_total,
    currency: one.currency,
    // The invoice's own precision where it gave one, this document's where the two are in one currency, and otherwise
    // the platform's stated fallback: never this document's places over another currency's amount.
    decimals: moneyDecimals(one.currency_decimals, one.currency === props.order.currency ? places.value : undefined),
})));

const shipments = computed(() => (props.order.shipments?.documents ?? []).map((one) => ({
    key: `shipment-${one.id}`,
    name: one.number ?? String(one.id),
    when: formatDate(one.date_done ?? one.scheduled_date, locale.value),
    standing: [t(`deliveries.kinds.${one.kind}`, {}, ''), t(`deliveries.states.${one.state}`, {}, one.state ?? '')],
    to: `/deliveries/${one.id}`,
})));
</script>

<template>
  <div class="order">
    <RecordHead
      :kind="terminology.term('order', t('orders.number'))"
      :name="order.number"
      :under="order.customer?.name ?? null"
      :figure-label="inCurrency(t('orders.amount'))"
      :level="inList ? 2 : 1"
    >
      <template #figure><FigureText :value="order.amount_total" :currency="order.currency" :decimals="places" :show-currency="false" /></template>
      <template #standing><Progression :label="t('record.standing')" :steps="steps" /></template>
      <template #acts>
        <AskButton kind="order" :id="order.id" :label="order.number" />
        <RouterLink v-if="inList && alone" class="order__alone" :to="alone">{{ t('record.openAlone') }}</RouterLink>
      </template>
    </RecordHead>

    <Sheet class="order__sheet" :level="inList ? 3 : 2">
      <SheetPart :title="t('orders.lines')" :level="inList ? 4 : 3" flush>
        <DataTable
          v-if="items.length"
          :columns="columns"
          :rows="items"
          :empty-text="t('table.noResults')"
        >
          <template #cell-description="{ row }">
            <bdi>{{ row.description ?? '\u2014' }}</bdi>
            <span v-if="row.counts_as === 'down_payment'" class="order__counts">{{ t('orders.countsAs.down_payment') }}</span>
          </template>
          <template #cell-quantity="{ row }">{{ formatNumber(row.quantity, { locale, decimals: 2 }) }}<span v-if="row.unit" class="order__unit">{{ row.unit }}</span></template>
          <template #cell-delivered="{ row }">{{ formatNumber(row.delivered, { locale, decimals: 2 }) }}</template>
          <template #cell-invoiced="{ row }">{{ formatNumber(row.invoiced, { locale, decimals: 2 }) }}</template>
          <template #cell-unit_price="{ row }">
            <FigureText :value="row.unit_price" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
          </template>
          <template #cell-subtotal="{ row }">
            <FigureText :value="row.subtotal" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
          </template>
        </DataTable>
        <div v-else class="order__none">
          <StateBlock v-if="linesRefused" state="forbidden" :body="t('orders.detailForbidden')" :retryable="false" />
          <StateBlock v-else state="empty" :body="t('table.noResults')" :retryable="false" />
        </div>
        <div v-if="remarks.length" class="order__remarks"><NoteLine :notes="remarks" /></div>
      </SheetPart>

      <SheetPart :title="inCurrency(t('record.money'))" :level="inList ? 4 : 3" beside>
        <dl class="order__money">
          <div v-for="line in money" :key="line.key" :class="{ 'order__money--leads': line.leads }">
            <dt>{{ line.label }}</dt>
            <dd class="figure-column"><FigureText :value="line.value" :currency="order.currency" :decimals="places" :show-currency="false" /></dd>
          </div>
        </dl>
      </SheetPart>

      <SheetPart :title="t('orders.relatedInvoices')" :level="inList ? 4 : 3">
        <Related :title="t('orders.relatedInvoices')" :told="order.invoices" :items="invoices" :nothing="t('orders.noInvoices')">
          <template #figure="{ item }"><FigureText :value="item.amount" :currency="item.currency" :decimals="item.decimals" :show-currency="false" /></template>
        </Related>
      </SheetPart>

      <SheetPart v-if="order.shipments" :title="t('orders.relatedShipments')" :level="inList ? 4 : 3">
        <Related :title="t('orders.relatedShipments')" :told="order.shipments" :items="shipments" :nothing="t('orders.noShipments')" />
      </SheetPart>

      <template #margin>
        <dl class="facts">
          <div v-for="fact in sourceFacts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi>{{ fact.value }}</bdi></dd></div>
          <div><dt>{{ t('orders.date') }}</dt><dd>{{ formatDate(order.date_order, locale) }}</dd></div>
          <div v-if="order.commitment_date"><dt>{{ t('orders.delivery') }}</dt><dd>{{ formatDate(order.commitment_date, locale) }}</dd></div>
          <div><dt>{{ t('orders.salesperson') }}</dt><dd><bdi>{{ order.salesperson ?? '—' }}</bdi></dd></div>
          <div v-if="order.customer_reference"><dt>{{ t('orders.reference') }}</dt><dd><bdi>{{ order.customer_reference }}</bdi></dd></div>
          <div v-if="order.synced_at"><dt>{{ t('record.lastRead') }}</dt><dd>{{ formatDate(order.synced_at, locale) }}</dd></div>
        </dl>
      </template>
    </Sheet>
  </div>
</template>

<style scoped>
.order { display: grid; gap: var(--space-4); min-width: 0; }
.order__alone { font-size: var(--type-1); }
.order__counts, .order__unit { display: block; font-size: var(--type-0); color: var(--text-3); }
.order__none, .order__remarks { padding: var(--space-4) var(--table-inset) 0; }
.order__money { display: grid; gap: var(--space-2); margin: 0; }
.order__money > div { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-4); }
.order__money dt { font-size: var(--type-1); color: var(--text-2); }
.order__money dd { margin: 0; font-size: var(--type-2); }
.order__money--leads { padding-block-start: var(--space-2); border-block-start: 1px solid var(--line); }
.order__money--leads dt { color: var(--text); }
.order__money--leads dd { font-size: var(--type-3); }
.facts { display: grid; gap: var(--space-3); margin: 0; }
.facts dt { font-size: var(--type-0); color: var(--text-3); }
.facts dd { margin: 0; font-size: var(--type-1); overflow-wrap: anywhere; }
</style>
