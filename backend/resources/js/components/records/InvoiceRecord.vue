<script setup>
/*
 * One invoice, credit note or supplier bill, read in full. The same part is the record's own page
 * (`/invoices/:id`) and what stands beside the register when a row is opened there.
 *
 * What the reader must know first: what it is, what is still outstanding on it — the figure anybody opens an invoice
 * for — and where it stands, which for a document of money is raised, due and settled. Under that, one sheet: the
 * lines, what they come to, what settled it, what reverses it, what it was raised from, and the ledger entry behind
 * it. The margin holds where it is filed.
 *
 * Three sets of related papers the server has always served — `settlements`, `reversals` and `source_documents` —
 * were never drawn by the page before this. They are the answer to "has anybody paid this" and "where did it come
 * from", which is most of why an invoice is opened at all.
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import AskButton from '../AskButton.vue';
import CrossingLink from '../legal/crossBorder/CrossingLink.vue';
import DataTable from '../DataTable.vue';
import FigureText from '../ui/FigureText.vue';
import NoteLine from '../ui/NoteLine.vue';
import Progression from '../ui/Progression.vue';
import Related from '../layout/Related.vue';
import RecordHead from '../layout/RecordHead.vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
import StateBlock from '../StateBlock.vue';
import StatusChip from '../StatusChip.vue';
import { saidIn } from '../../lib/bilingual.js';
import { moneyDecimals, formatPercent } from '../../lib/money.js';
import { useAuthStore } from '../../stores/auth.js';
import { useTerminologyStore } from '../../stores/terminology.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';

const props = defineProps({
    invoice: { type: Object, required: true },
    inList: { type: Boolean, default: false },
});

const auth = useAuthStore();
const { t, tn, locale } = useI18n();

/*
 * Where this record is beside its register, the way to its own address is a link like any other: it is drawn only for
 * a reader whose places include that page, and is a line of text for anybody else.
 */
const opens = useOpenable();
const alone = computed(() => opens(`/invoices/${props.invoice.id}`));

/* What this business calls what a line bills for — V3 §15. The same word the products list is headed with. */
const terminology = useTerminologyStore();
terminology.load();

/*
 * How many decimals this document's currency has, as the server states it. A constant three is right for the dinar
 * and wrong for a dirham, a euro or a dollar document.
 */
const places = computed(() => moneyDecimals(props.invoice.currency_decimals));
// The company-currency figure beside it is in a DIFFERENT currency, so it has its own answer.
const companyPlaces = computed(() => moneyDecimals(props.invoice.company_currency_decimals));

// V3 §21–§25's source company and source connection, in the margin where a record says where it is filed.
const sourceFacts = computed(() => {
    const source = props.invoice?.source;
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

const items = computed(() => props.invoice.items ?? []);

/*
 * What a line counts as, where that is something else than goods. A line Odoo has not said its kind of looks like a
 * sale and may be the cost of one, so it is marked, and the sentence beneath says why.
 */
const SAID_OF_A_LINE = ['down_payment', 'kind_not_said'];
const remarks = computed(() => (props.invoice.items_remarks ?? []).map((remark) => remark[locale.value] ?? remark.en));

// Every line of one document is priced in the document's own currency, so the heading carries it once.
const inCurrency = (label) => (props.invoice.currency ? t('app.inCurrency', { label, currency: props.invoice.currency }) : label);

/*
 * Where it stands. Raised is the document's own state; due is its date against what the server itself counted as days
 * overdue; settled is Odoo's payment state. A credit note is never overdue, whatever its residual says, and the
 * server answers `days_overdue: null` for one.
 */
const SETTLED_AT = { paid: 'done', in_payment: 'part', partial: 'part', not_paid: 'none', reversed: 'off', blocked: 'none', invoicing_legacy: 'off' };

const steps = computed(() => {
    const invoice = props.invoice;

    return [
        { key: 'state', label: t(`invoices.states.${invoice.state}`, {}, t(`invoices.types.${invoice.move_type}`, {}, invoice.move_type)), at: invoice.state === 'cancel' ? 'off' : 'done' },
        {
            key: 'due',
            label: invoice.days_overdue ? tn('invoices.daysOverdue', invoice.days_overdue) : t('invoices.dueOn', { when: formatDate(invoice.due_date, locale.value) }),
            at: invoice.days_overdue ? 'none' : 'done',
        },
        { key: 'settled', label: t(`invoices.paymentStates.${invoice.payment_state}`, {}, invoice.payment_state ?? '—'), at: SETTLED_AT[invoice.payment_state] ?? 'none' },
    ];
});

/*
 * The ten things the owner asked each line to carry. The reference goes under the words the customer read, because it
 * identifies the same thing, and the unit beside the quantity it counts.
 */
const columns = computed(() => {
    const line = [
        { key: 'description', label: terminology.term('product', t('orders.product')), primary: true, prose: true },
        { key: 'quantity', label: t('orders.quantity'), align: 'end', numeric: true, sentence: true },
    ];

    /*
     * Beside a register the document has about two thirds of a page, and eight columns of figures in it cannot be read
     * without pushing the table sideways. The two that are a step on the way to another figure already shown — the
     * price before the discount, and the line before its tax — stand at the document's own address, one press away,
     * where the whole working is laid out. Everything else is on both.
     */
    if (!props.inList) line.push({ key: 'unit_price', label: inCurrency(t('orders.unitPrice')), align: 'end', numeric: true });
    line.push({ key: 'discount_percent', label: t('orders.discount'), align: 'end', numeric: true });
    line.push({ key: 'net_unit_price', label: inCurrency(t('orders.netUnitPrice')), align: 'end', numeric: true });
    if (!props.inList) line.push({ key: 'subtotal', label: inCurrency(t('orders.subtotal')), align: 'end', numeric: true });
    line.push({ key: 'tax', label: inCurrency(t('sales.tax')), align: 'end', numeric: true, sentence: true });
    line.push({ key: 'total', label: inCurrency(t('orders.totalWithTax')), align: 'end', numeric: true });

    return line;
});

/*
 * A tax by the name Odoo gave it and the rate Odoo recorded it at — never a rate this page derived from the amount and
 * the base, which is the one thing §11 forbids.
 */
const RATE_ABSENT = ['fixed', 'group', 'not_recorded'];

const taxLabel = (tax) => {
    const name = tax.name ?? t('invoices.taxByOdooId', { id: tax.odoo_id });
    const rate = RATE_ABSENT.includes(tax.rate) ? t(`status.tax_rate.${tax.rate}`) : tax.rate;

    // Odoo names most taxes after their own rate, so "VAT 5%" would otherwise read "VAT 5% · 5%".
    return name.includes(rate) ? name : t('invoices.taxNamedAtRate', { name, rate });
};

/* What the lines come to, as the server stated each. Never added up here. */
const money = computed(() => [
    { key: 'untaxed', label: t('sales.excluding_tax'), value: props.invoice.amount_untaxed },
    { key: 'tax', label: t('sales.tax'), value: props.invoice.amount_tax },
    { key: 'total', label: t('invoices.total'), value: props.invoice.amount_total, leads: true },
]);

/* The two currencies only need calling out when they actually differ. */
const twoCurrencies = computed(() => props.invoice.company_currency && props.invoice.company_currency !== props.invoice.currency);

/*
 * The ledger's own record of this invoice, below the lines and never among them. `items` holds what Odoo counts as a
 * line of the document; this is where the rest of the move went.
 */
const ledger = computed(() => props.invoice.ledger_items ?? null);

const ledgerColumns = computed(() => [
    { key: 'label', label: t('ledger.label'), primary: true, prose: true },
    { key: 'account_code', label: t('ledger.account'), mono: true },
    { key: 'debit', label: t('ledger.debit'), align: 'end', numeric: true },
    { key: 'credit', label: t('ledger.credit'), align: 'end', numeric: true },
]);

/* What settled it: a payment, or another document applied against it. The allocation is in the company's currency, which the figure carries. */
const settlements = computed(() => (props.invoice.settlements?.settlements ?? []).map((one, at) => ({
    key: `settled-${one.kind}-${one.payment_id ?? one.invoice_id ?? at}`,
    name: one.number ?? '—',
    when: formatDate(one.date, locale.value),
    standing: [one.kind === 'payment' ? t(`payments.${one.direction}`, {}, '') : t(`invoices.types.${one.move_type}`, {}, '')],
    to: one.payment_id ? `/payments/${one.payment_id}` : (one.invoice_id ? `/invoices/${one.invoice_id}` : null),
    amount: one.allocated_company,
    currency: one.company_currency,
})));

const reversals = computed(() => props.invoice.reversals ?? null);

const reversedBy = computed(() => {
    const told = reversals.value;
    if (told === null) return [];

    return [
        ...(told.reverses ? [{ ...told.reverses, isWhatItReverses: true }] : []),
        ...(told.reversed_by ?? []),
    ].map((one) => ({
        key: `reversal-${one.id}`,
        name: one.number,
        when: formatDate(one.invoice_date ?? one.date, locale.value),
        standing: [one.isWhatItReverses ? t('invoices.reverses') : t('invoices.creditNote')],
        to: `/invoices/${one.id}`,
        amount: one.amount_total,
        currency: one.currency,
    }));
});

const raisedFrom = computed(() => (props.invoice.source_documents?.documents ?? []).map((one) => ({
    key: `source-${one.kind}-${one.id}`,
    name: one.number,
    when: formatDate(one.date, locale.value),
    standing: [one.order_state ? t(`orders.states.${one.order_state}`, {}, one.order_state) : null],
    to: one.kind === 'sales_order' ? `/orders/${one.id}` : (one.kind === 'purchase_order' ? `/purchase-orders/${one.id}` : null),
    amount: one.amount_total,
    currency: one.currency,
})));
</script>

<template>
  <div class="inv">
    <RecordHead
      :kind="t(`invoices.types.${invoice.move_type}`, {}, t('invoices.number'))"
      :name="invoice.number"
      :under="invoice.customer?.name ?? null"
      :figure-label="inCurrency(t('invoices.outstanding'))"
      :level="inList ? 2 : 1"
    >
      <template #figure><FigureText :value="invoice.amount_outstanding" :currency="invoice.currency" :decimals="places" :show-currency="false" /></template>
      <template #standing><Progression :label="t('record.standing')" :steps="steps" /></template>
      <template #acts>
        <AskButton kind="invoice" :id="invoice.id" :label="invoice.number" />
        <RouterLink v-if="inList && alone" class="inv__alone" :to="alone">{{ t('record.openAlone') }}</RouterLink>
      </template>
    </RecordHead>

    <Sheet :level="inList ? 3 : 2">
      <SheetPart :title="t('orders.lines')" :level="inList ? 4 : 3" flush>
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
            <!-- Not a dash: a dash beside a quantity is read as a value. The word says what is missing, quietly. -->
            <span v-else class="line__unit line__unit--missing">{{ t('orders.unitUnknown') }}</span>
          </template>
          <template #cell-unit_price="{ row }">
            <FigureText :value="row.unit_price" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
          </template>
          <template #cell-discount_percent="{ row }">{{ formatPercent(row.discount_percent, { locale }) }}</template>
          <template #cell-net_unit_price="{ row }">
            <FigureText :value="row.net_unit_price" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
          </template>
          <template #cell-subtotal="{ row }">
            <FigureText :value="row.subtotal" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
          </template>
          <template #cell-tax="{ row }">
            <FigureText v-if="row.tax !== null" :value="row.tax" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
            <!-- A dash on the left of a figure in a column of money is read as a minus sign, which is the one thing it does not mean. -->
            <span v-else class="line__missing" :title="t(`invoices.taxWithheld.${row.tax_unavailable_reason}`, {}, row.tax_unavailable_reason)">{{ t('metric.unavailable') }}</span>
            <span v-if="row.taxes === null" class="line__taxes line__taxes--unread">{{ t('status.line_tax_state.unread') }}</span>
            <span v-else-if="row.taxes.length" class="line__taxes"><bdi>{{ formatList(row.taxes.map(taxLabel), locale) }}</bdi></span>
          </template>
          <template #cell-total="{ row }">
            <FigureText :value="row.total" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" />
          </template>
        </DataTable>
        <div v-else class="inv__none"><StateBlock state="empty" :body="t('table.noResults')" :retryable="false" /></div>
        <div v-if="remarks.length" class="inv__remarks"><NoteLine :notes="remarks" /></div>
      </SheetPart>

      <SheetPart :title="inCurrency(t('record.money'))" :level="inList ? 4 : 3" beside>
        <dl class="inv__money">
          <div v-for="line in money" :key="line.key" :class="{ 'inv__money--leads': line.leads }">
            <dt>{{ line.label }}</dt>
            <dd class="figure-column"><FigureText :value="line.value" :currency="invoice.currency" :decimals="places" :show-currency="false" /></dd>
          </div>
          <div class="inv__money--leads">
            <dt>{{ t('invoices.outstanding') }}</dt>
            <dd class="figure-column"><FigureText :value="invoice.amount_outstanding" :currency="invoice.currency" :decimals="places" :show-currency="false" /></dd>
          </div>
          <!--
              Odoo's own conversion into the company's currency, with the sign that makes credit notes subtract. It is
              a line of the same statement and no longer a card with a banner over it: what has to be said about it is
              that it is other money, and one line says that where the reader meets the figure.
          -->
          <div v-if="twoCurrencies" class="inv__other">
            <dt>{{ t('invoices.signedTotal') }} <bdi>({{ invoice.company_currency }})</bdi></dt>
            <dd class="figure-column"><FigureText :value="invoice.amount_total_signed_company" :currency="invoice.company_currency" :decimals="companyPlaces" :show-currency="false" /></dd>
          </div>
        </dl>
        <NoteLine v-if="twoCurrencies" class="inv__note" :notes="[t('invoices.signedNote')]" />
      </SheetPart>

      <SheetPart :title="t('invoices.settledBy')" :level="inList ? 4 : 3">
        <Related :title="t('invoices.settledBy')" :told="invoice.settlements" :items="settlements" :nothing="t('invoices.noSettlement')">
          <template #figure="{ item }"><FigureText :value="item.amount" :currency="item.currency" :decimals="companyPlaces" :show-currency="false" /></template>
        </Related>
      </SheetPart>

      <SheetPart :title="t('invoices.reversedBy')" :level="inList ? 4 : 3">
        <Related :title="t('invoices.reversedBy')" :told="reversals" :items="reversedBy" :nothing="t('invoices.noReversal')">
          <template #figure="{ item }"><FigureText :value="item.amount" :currency="item.currency" :show-currency="false" /></template>
        </Related>
        <!-- A related document of the other direction is withheld and counted rather than dropped, so a figure is never quietly short. -->
        <NoteLine v-if="(reversals?.withheld ?? 0) > 0" :notes="[t('invoices.withheldReversals', { n: reversals.withheld })]" />
      </SheetPart>

      <SheetPart :title="t('invoices.raisedFrom')" :level="inList ? 4 : 3">
        <Related :title="t('invoices.raisedFrom')" :told="invoice.source_documents" :items="raisedFrom" :nothing="t('invoices.noSource')">
          <template #figure="{ item }"><FigureText :value="item.amount" :currency="item.currency" :show-currency="false" /></template>
        </Related>
      </SheetPart>

      <SheetPart v-if="ledger" :title="t('ledger.items')" :note="t('ledger.note')" :level="inList ? 4 : 3" flush>
        <div v-if="ledger.state !== 'ok'" class="inv__none">
          <!-- The server's own refusal, in the reader's own language. Restating it here would be a second sentence that can drift from the rule it describes. -->
          <NoteLine :notes="[locale === 'ar' ? (ledger.reason_ar ?? ledger.reason) : ledger.reason]" />
        </div>
        <template v-else>
          <div v-if="ledger.partial" class="inv__none">
            <NoteLine :notes="[t('ledger.partial', { shown: ledger.lines_shown, total: ledger.lines_in_entry }), saidIn(ledger.incomplete, locale)]" />
          </div>
          <DataTable v-if="ledger.lines.length" :columns="ledgerColumns" :rows="ledger.lines" :empty-text="t('table.noResults')">
            <template #cell-label="{ row }"><bdi>{{ row.label || row.entry || '\u2014' }}</bdi></template>
            <template #cell-debit="{ row }">
              <FigureText :value="row.debit" :currency="row.company_currency" :decimals="moneyDecimals(row.company_currency_decimals, places)" :show-currency="false" />
            </template>
            <template #cell-credit="{ row }">
              <FigureText :value="row.credit" :currency="row.company_currency" :decimals="moneyDecimals(row.company_currency_decimals, places)" :show-currency="false" />
            </template>
          </DataTable>
          <dl v-if="ledger.lines.length && ledger.balance_shown !== null" class="inv__ledgerFoot">
            <div>
              <dt>{{ t('ledger.balanceShown') }}</dt>
              <dd class="figure-column"><FigureText :value="ledger.balance_shown" :currency="ledger.currency" :decimals="companyPlaces" /></dd>
            </div>
          </dl>
        </template>
      </SheetPart>

      <template #margin>
        <dl class="facts">
          <div v-for="fact in sourceFacts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi>{{ fact.value }}</bdi></dd></div>
          <div><dt>{{ t('invoices.date') }}</dt><dd>{{ formatDate(invoice.invoice_date, locale) }}</dd></div>
          <div><dt>{{ t('invoices.dueDate') }}</dt><dd>{{ formatDate(invoice.due_date, locale) }}</dd></div>
          <div v-if="invoice.reference"><dt>{{ t('orders.reference') }}</dt><dd><bdi>{{ invoice.reference }}</bdi></dd></div>
          <div v-if="invoice.synced_at"><dt>{{ t('record.lastRead') }}</dt><dd>{{ formatDate(invoice.synced_at, locale) }}</dd></div>
          <div v-if="invoice.is_credit_note" class="inv__kind"><StatusChip tone="info" :label="t('invoices.creditNote')" /></div>
        </dl>
        <CrossingLink v-if="auth.can('legal.view')" :invoice="invoice" />
      </template>
    </Sheet>
  </div>
</template>

<style scoped>
.inv { display: grid; gap: var(--space-4); min-width: 0; }
.inv__alone { font-size: var(--type-1); }
.inv__none, .inv__remarks { padding: var(--space-4) var(--table-inset) 0; }
.inv__money { display: grid; gap: var(--space-2); margin: 0; }
.inv__money > div { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-4); }
.inv__money dt { font-size: var(--type-1); color: var(--text-2); }
.inv__money dd { margin: 0; font-size: var(--type-2); }
.inv__money--leads { padding-block-start: var(--space-2); border-block-start: 1px solid var(--line); }
.inv__money--leads dt { color: var(--text); }
.inv__money--leads dd { font-size: var(--type-3); }
.inv__other { padding-block-start: var(--space-2); border-block-start: 1px solid var(--line); color: var(--text-2); }
.inv__note { margin-block-start: var(--space-2); }
.inv__ledgerFoot { display: grid; gap: var(--space-2); margin: 0; padding: var(--space-4) var(--table-inset); border-block-start: 1px solid var(--line); }
.inv__ledgerFoot > div { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-4); }
.inv__ledgerFoot dt { font-size: var(--type-1); color: var(--text-2); }
.inv__ledgerFoot dd { margin: 0; font-size: var(--type-2); }
.facts { display: grid; gap: var(--space-3); margin: 0; }
.facts dt { font-size: var(--type-0); color: var(--text-3); }
.facts dd { margin: 0; font-size: var(--type-1); overflow-wrap: anywhere; }
.inv__kind { margin-block-start: var(--space-1); }
.line__sku, .line__was, .line__counts, .line__unit, .line__taxes { display: block; font-size: var(--type-0); color: var(--text-3); margin-top: var(--space-1); }
.line__sku { font-family: var(--font-mono); }
.line__unit--missing, .line__missing { color: var(--text-3); }
.line__taxes--unread { font-style: italic; }
.line__counts { font-weight: 500; }
</style>
