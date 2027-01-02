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
import FoldedPart from '../legal/FoldedPart.vue';
import AskButton from '../AskButton.vue';
import CrossingLink from '../legal/crossBorder/CrossingLink.vue';
import DataTable from '../DataTable.vue';
import FigureText from '../ui/FigureText.vue';
import NoteLine from '../ui/NoteLine.vue';
import Related from '../layout/Related.vue';
import JournalSides from './JournalSides.vue';
import RecordFacts from './RecordFacts.vue';
import Share from './Share.vue';
import Sums from './Sums.vue';
import Way from './Way.vue';
import RecordHead from '../layout/RecordHead.vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
import { saidIn } from '../../lib/bilingual.js';
import { decimalSign, moneyDecimals, formatPercent } from '../../lib/money.js';
import { useAuthStore } from '../../stores/auth.js';
import { useTerminologyStore } from '../../stores/terminology.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate, formatFacts, formatList, formatNumber } from '../../lib/format.js';

const props = defineProps({
    invoice: { type: Object, required: true },
    inList: { type: Boolean, default: false },
});

const auth = useAuthStore();
const { t, tn, locale } = useI18n();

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

/** Said in the head: what the document comes to, the day it bears and the day it is due. */
const told = computed(() => [
    { key: 'date', label: t('invoices.date'), value: formatDate(props.invoice.invoice_date, locale.value) },
    { key: 'due', label: t('invoices.dueDate'), value: formatDate(props.invoice.due_date, locale.value) },
]);

const facts = computed(() => [
    ...sourceFacts.value,
    { key: 'reference', label: t('orders.reference'), value: props.invoice.reference },
    { key: 'read', label: t('record.lastRead'), value: props.invoice.synced_at ? formatDate(props.invoice.synced_at, locale.value) : null },
]);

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
 * server answers `days_overdue: null` for one. While something is owed and the server counts no day over, the day is still
 * ahead: the way is open up to it and carries no tick.
 */
const SETTLED_AT = { paid: 'done', in_payment: 'part', partial: 'part', not_paid: 'none', reversed: 'off', blocked: 'none', invoicing_legacy: 'off' };

const steps = computed(() => {
    const invoice = props.invoice;

    return [
        { key: 'state', icon: 'invoices', label: t(`invoices.states.${invoice.state}`, {}, t(`invoices.types.${invoice.move_type}`, {}, invoice.move_type)), at: invoice.state === 'cancel' ? 'off' : 'done' },
        {
            key: 'due',
            icon: 'calendar',
            label: invoice.days_overdue ? tn('invoices.daysOverdue', invoice.days_overdue) : t('invoices.dueOn', { when: formatDate(invoice.due_date, locale.value) }),
            at: invoice.days_overdue ? 'late' : isOwed.value ? 'none' : 'done',
        },
        { key: 'settled', icon: 'payments', label: invoice.payment_state ? t(`invoices.paymentStates.${invoice.payment_state}`, {}, invoice.payment_state) : t('invoices.paymentUnknown'), at: SETTLED_AT[invoice.payment_state] ?? 'none' },
    ];
});

/*
 * The ten things the owner asked each line to carry. The reference goes under the words the customer read, because it
 * identifies the same thing, and the unit beside the quantity it counts.
 */
const columns = computed(() => {
    const line = [
        { key: 'description', label: terminology.term('product', t('orders.product')), primary: true, prose: true },
        { key: 'quantity', label: t('orders.quantity'), align: 'end', numeric: true, sentence: true, beside: true },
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
    if (!props.inList) line.push({ key: 'subtotal', label: inCurrency(t('orders.subtotal')), align: 'end', numeric: true, sentence: true, figure: true });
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

/** The largest line of this document, which the bars of the column are measured against. */
const largest = computed(() => Math.max(0, ...items.value.map((item) => Math.abs(Number(item.total ?? 0)))));
const shareOf = (row) => (largest.value > 0 && row.total !== null && row.total !== undefined ? Math.abs(Number(row.total)) / largest.value : null);

/*
 * The colour of its matter: what is owed is coral, and what has been collected, or owes nothing, is money in hand. A credit note is no debt
 * of anybody's, whatever its residual says.
 */
const isOwed = computed(() => !props.invoice.is_credit_note && Number(props.invoice.amount_outstanding ?? 0) !== 0);
const hue = computed(() => (isOwed.value ? 'coral' : 'azure'));

/* What the lines come to, as the server stated each. Never added up here. */
const money = computed(() => [
    { key: 'untaxed', label: t('sales.excluding_tax'), value: props.invoice.amount_untaxed },
    { key: 'tax', label: t('sales.tax'), value: props.invoice.amount_tax },
    { key: 'total', label: t('invoices.total'), value: props.invoice.amount_total, leads: true },
    // While nothing is paid it is the total, and the head of the document says it.
    ...(props.invoice.amount_outstanding === props.invoice.amount_total ? [] : [{ key: 'outstanding', label: t('invoices.outstanding'), value: props.invoice.amount_outstanding, leads: true, hue: isOwed.value ? 'coral' : null, isOpen: true }]),
    // Odoo's own conversion into the company's currency, with the sign that lets credit notes subtract: other money, and its line says so.
    ...(twoCurrencies.value ? [{ key: 'signed', label: t('invoices.signedTotal'), value: props.invoice.amount_total_signed_company, currency: props.invoice.company_currency, decimals: companyPlaces.value, isOther: true }] : []),
]);

/* The two currencies only need calling out when they actually differ. */
const twoCurrencies = computed(() => props.invoice.company_currency && props.invoice.company_currency !== props.invoice.currency);

/*
 * The ledger's own record of this invoice, below the lines and never among them. `items` holds what Odoo counts as a
 * line of the document; this is where the rest of the move went.
 */
const ledger = computed(() => props.invoice.ledger_items ?? null);
/** Whole and even: every line of the entry is here and the two sides come out. */
const isSettledInBooks = computed(() => ledger.value?.state === 'ok' && !ledger.value.partial && ledger.value.balance_shown !== null && decimalSign(ledger.value.balance_shown) === 0);
const inTheBooks = computed(() => (ledger.value?.state !== 'ok' ? '' : formatFacts([
    ...['debit', 'credit'].map((side) => `${t(`ledger.${side}`)} ${formatNumber(ledger.value.lines.filter((line) => line[side] != null && decimalSign(line[side]) !== 0).length, { locale: locale.value })}`),
    isSettledInBooks.value ? t('ledger.comesOut') : null,
], locale.value)));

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
        // Where the piece is named for the one document it holds, the mark would say its name again.
        standing: one.isWhatItReverses ? ((told.reversed_by ?? []).length ? [t('invoices.reverses')] : []) : [t('invoices.creditNote')],
        to: `/invoices/${one.id}`,
        amount: one.amount_total,
        currency: one.currency,
        decimals: moneyDecimals(one.currency_decimals, one.currency === props.invoice.currency ? places.value : undefined),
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
    // In this document's own places where the two are in one currency, and the platform's stated fallback otherwise.
    decimals: moneyDecimals(one.currency_decimals, one.currency === props.invoice.currency ? places.value : undefined),
})));

/* The papers there are stand beside each other. Of a kind there is none of, one line under them says so; what the server would not tell keeps its place and its sentence. */
const papers = computed(() => [
    { key: 'settled', title: t('invoices.settledBy'), told: props.invoice.settlements, items: settlements.value, nothing: t('invoices.noSettlement'), icon: 'payments', hue: 'azure' },
    { key: 'reversed', title: reversals.value?.reverses && !(reversals.value?.reversed_by ?? []).length ? t('invoices.reversesWhat') : t('invoices.reversedBy'), told: reversals.value, items: reversedBy.value, nothing: t('invoices.noReversal'), icon: 'invoices', hue: 'coral', notes: (reversals.value?.withheld ?? 0) > 0 ? [t('invoices.withheldReversals', { n: reversals.value.withheld })] : [] },
    { key: 'raised', title: t('invoices.raisedFrom'), told: props.invoice.source_documents, items: raisedFrom.value, nothing: t('invoices.noSource'), icon: 'orders', hue: 'violet' },
].map((one) => ({ ...one, isNone: one.items.length === 0 && (one.notes ?? []).length === 0 && (one.told?.state ?? 'ok') === 'ok' })));
const none = computed(() => papers.value.filter(({ isNone }) => isNone).map(({ nothing }) => nothing));
</script>

<template>
  <div class="inv">
    <RecordHead
      :kind="t(`invoices.types.${invoice.move_type}`, {}, t('invoices.number'))"
      :name="invoice.number"
      :under="invoice.customer?.name ?? null"
      :figure-label="inCurrency(t('invoices.outstanding'))"
      :level="inList ? 2 : 1"
      :alone="inList ? `/invoices/${invoice.id}` : null"
      :told="told"
      :hue="hue"
    >
      <template #figure><FigureText :value="invoice.amount_outstanding" :currency="invoice.currency" :decimals="places" :show-currency="false" /></template>
      <template #standing><Way :label="t('record.standing')" :steps="steps" :hue="hue" /></template>
      <template #acts><AskButton kind="invoice" :id="invoice.id" :label="invoice.number" /></template>
    </RecordHead>

    <Sheet apart :level="inList ? 3 : 2">
      <SheetPart :title="t('orders.lines')" :level="inList ? 3 : 2" flush>
        <DataTable v-if="items.length" :columns="columns" :rows="items" :empty-text="t('table.noResults')">
          <template #cell-description="{ row }">
            <bdi>{{ row.description || row.product_name || '\u2014' }}</bdi>
            <span v-if="row.sku" class="line__sku" data-code>{{ row.sku }}</span>
            <span v-if="row.product_name && row.product_name !== row.description" class="line__was"><bdi>{{ row.product_name }}</bdi></span>
            <span v-if="SAID_OF_A_LINE.includes(row.counts_as)" class="line__counts">{{ t(`orders.countsAs.${row.counts_as}`) }}</span>
          </template>
          <template #cell-quantity="{ row }">
            <span class="line__count">
              <bdi>{{ formatNumber(row.quantity, { locale, decimals: 2 }) }}</bdi>{{ ' ' }}
              <span v-if="row.unit" class="line__unit"><bdi>{{ row.unit }}</bdi></span>
              <!-- Not a dash: a dash beside a quantity is read as a value. The word says what is missing, quietly. -->
              <span v-else class="line__unit line__unit--missing">{{ t('orders.unitUnknown') }}</span>
            </span>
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
            <Share :of="shareOf(row)" hue="violet"><FigureText :value="row.total" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals, places)" :show-currency="false" /></Share>
          </template>
        </DataTable>
        <p v-else class="inv__without inv__without--lines">{{ t('invoices.noLines') }}</p>
        <div v-if="remarks.length" class="inv__remarks"><NoteLine :notes="remarks" /></div>
      </SheetPart>

      <div v-if="papers.some(({ isNone }) => !isNone)" class="papers">
        <SheetPart v-for="paper in papers.filter(({ isNone }) => !isNone)" :key="paper.key" :title="paper.title" :level="inList ? 3 : 2">
          <Related :title="paper.title" :told="paper.told" :items="paper.items" :nothing="paper.nothing" :icon="paper.icon" :hue="paper.hue">
            <template #figure="{ item }"><FigureText :value="item.amount" :currency="item.currency" :decimals="item.decimals ?? companyPlaces" :show-currency="false" /></template>
          </Related>
          <!-- A related document of the other direction is withheld and counted rather than dropped, so a figure is never quietly short. -->
          <NoteLine v-if="paper.notes?.length" :notes="paper.notes" />
        </SheetPart>
      </div>
      <p v-if="none.length" class="inv__without">{{ none.join(' ') }}</p>

      <template #margin>
        <SheetPart :title="inCurrency(t('record.money'))" :level="inList ? 3 : 2">
          <Sums :lines="money" :parts="isOwed ? [{ key: 'owed', value: invoice.amount_outstanding, hue: 'coral', isOpen: true }] : []" :whole="invoice.amount_total" rest-hue="azure" :currency="invoice.currency" :decimals="places" />
          <NoteLine v-if="twoCurrencies" class="inv__note" :notes="[t('invoices.signedNote')]" />
        </SheetPart>
        <SheetPart :title="t('record.filing')" :level="inList ? 3 : 2">
          <RecordFacts :facts="facts" />
          <CrossingLink v-if="auth.can('legal.view')" :invoice="invoice" />
        </SheetPart>
      </template>
    </Sheet>

    <!-- The entry in the books says the lines once more, account by account: it lies behind its name and says what is in it, and stands open where it is short or does not come out. -->
    <FoldedPart v-if="ledger" class="inv__books" :label="t('ledger.items')" :says="inTheBooks" :open="!isSettledInBooks || undefined">
      <p class="inv__say">{{ t('ledger.note') }}</p>
      <!-- The server's own refusal, in the reader's own language. Restating it here would be a second sentence that can drift from the rule it describes. -->
      <NoteLine v-if="ledger.state !== 'ok'" :notes="[locale === 'ar' ? (ledger.reason_ar ?? ledger.reason) : ledger.reason]" />
      <template v-else>
        <NoteLine v-if="ledger.partial" :notes="[t('ledger.partial', { shown: ledger.lines_shown, total: ledger.lines_in_entry }), saidIn(ledger.incomplete, locale)]" />
        <JournalSides v-if="ledger.lines.length" :lines="ledger.lines" :decimals="places" :level="inList ? 4 : 3" />
        <dl v-if="ledger.lines.length" class="inv__ledgerFoot">
          <div><dt>{{ t('ledger.inCompanyCurrency') }}</dt><dd>{{ ledger.currency }}</dd></div>
          <div v-if="ledger.balance_shown !== null">
            <dt>{{ t('ledger.balanceShown') }}</dt>
            <dd class="figure-column"><FigureText :value="ledger.balance_shown" :currency="ledger.currency" :decimals="companyPlaces" /></dd>
          </div>
        </dl>
      </template>
    </FoldedPart>
  </div>
</template>

<style scoped>
/* What is noted here is read whole. */
:deep(.note__lines) { white-space: normal; }
.inv { display: grid; gap: var(--frame-gap); min-width: 0; }
.inv__say { margin: 0 0 var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.inv__remarks { padding: var(--space-4) var(--table-inset); }
.inv__without { margin: 0; padding-inline: var(--table-inset); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.inv__without--lines { padding-block-end: var(--space-4); }
.inv__note { margin-block-start: var(--space-2); }
.inv__ledgerFoot { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin: var(--space-4) 0 0; }
.inv__ledgerFoot > div { display: flex; align-items: baseline; gap: var(--space-2); }
.inv__ledgerFoot dt { font-size: var(--type-1); color: var(--text-2); }
.inv__ledgerFoot dd { margin: 0; font-size: var(--type-2); }
.line__sku, .line__was, .line__counts, .line__unit, .line__taxes { display: block; font-size: var(--type-0); color: var(--text-3); margin-top: var(--space-1); }
.line__sku { font-family: var(--font-mono); }
.line__unit--missing, .line__missing { color: var(--text-3); }
.line__taxes--unread { font-style: italic; }
.line__counts { font-weight: 500; }
@media (max-width: 640px) { .line__count .line__unit { display: inline; } }
</style>
