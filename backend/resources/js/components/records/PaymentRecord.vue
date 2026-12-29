<script setup>
/*
 * One payment, read in full. The same part is the record's own page (`/payments/:id`) and what stands beside the
 * register when a row is opened there.
 *
 * What leads is the amount in the currency the money moved in, and what the payment was applied to — the one question
 * a payment is opened to settle. Whether it is a movement between the business's own accounts, or one Odoo never
 * classified, stands among the steps and is said once in the sheet's note rather than in a banner above the record.
 */
import { computed } from 'vue';
import DataTable from '../DataTable.vue';
import FigureText from '../ui/FigureText.vue';
import NoteLine from '../ui/NoteLine.vue';
import RecordFacts from './RecordFacts.vue';
import Share from './Share.vue';
import Way from './Way.vue';
import RecordHead from '../layout/RecordHead.vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
import StateBlock from '../StateBlock.vue';
import { moneyDecimals } from '../../lib/money.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate, formatList } from '../../lib/format.js';

const props = defineProps({
    payment: { type: Object, required: true },
    inList: { type: Boolean, default: false },
});

const { t, locale } = useI18n();

const opens = useOpenable();
const places = computed(() => moneyDecimals(props.payment.currency_decimals));
// What a payment is allocated to is stated in the company's currency, which is not always the one the money moved in.
const companyPlaces = computed(() => moneyDecimals(props.payment.company_currency_decimals));

/* V3 §22's source company and source connection, in the margin where a record says where it is filed. */
const sourceFacts = computed(() => {
    const source = props.payment?.source;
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
    { key: 'date', label: t('payments.date'), value: formatDate(props.payment.date, locale.value) },
    { key: 'journal', label: t('payments.journal'), value: props.payment.journal_type ? t(`payments.journals.${props.payment.journal_type}`, {}, props.payment.journal_type) : '\u2014' },
]);

/** Money that came is in hand, and money that left is coral: the colours of `design/tokens.json`. */
const hue = computed(() => (props.payment.payment_type === 'inbound' ? 'azure' : 'coral'));

/** The largest of what it settles, which the bars of the column are measured against. */
const largest = computed(() => Math.max(0, ...settles.value.map((row) => Math.abs(Number(row.allocated_company ?? 0)))));
const shareOf = (row) => (largest.value > 0 && row.allocated_company !== null ? Math.abs(Number(row.allocated_company)) / largest.value : null);

const facts = computed(() => [
    ...sourceFacts.value,
    { key: 'reconciled', label: t('payments.reconciled'), value: t(props.payment.is_reconciled ? 'app.yes' : 'app.no') },
    { key: 'memo', label: t('payments.memo'), value: props.payment.memo },
    { key: 'read', label: t('record.lastRead'), value: props.payment.synced_at ? formatDate(props.payment.synced_at, locale.value) : null },
]);

const settles = computed(() => props.payment.settles ?? []);
const unreadable = computed(() => props.payment.settles_state === 'unavailable');
const unreadableWhy = computed(() => (locale.value === 'ar' ? props.payment.settles_reason_ar : props.payment.settles_reason));

/*
 * Where it stands: which way the money went, whether Odoo counts it settled, and whether it has been matched against
 * what it pays. Matching is the last step because an unmatched payment is money whose home nobody has found.
 */
const SETTLED_AT = { paid: 'done', reconciled: 'done', posted: 'part', in_process: 'part', draft: 'none', cancel: 'off', rejected: 'off' };

const steps = computed(() => {
    const payment = props.payment;

    return [
        { key: 'kind', icon: 'cash', label: t(payment.payment_type === 'inbound' ? 'payments.inbound' : 'payments.outbound'), at: 'done' },
        { key: 'state', icon: 'payments', label: t(`payments.states.${payment.state}`, {}, payment.state ?? '—'), at: SETTLED_AT[payment.state] ?? 'none' },
        { key: 'matched', icon: 'link', label: t('payments.reconciled'), at: payment.is_reconciled ? 'done' : 'none' },
    ];
});

/*
 * What the reader has to be told about this payment before reading its figure: that it moves money between the
 * business's own accounts, or that Odoo never said whether it does. Odoo 18 removed the field the second was read
 * from, so three states and not two.
 */
const notes = computed(() => [
    props.payment.is_internal_transfer ? t('payments.transferNote') : null,
    props.payment.is_internal_transfer === null ? t('payments.transferUnknownNote') : null,
].filter(Boolean));

const columns = computed(() => [
    { key: 'number', label: t('payments.settledInvoice'), mono: true, primary: true },
    { key: 'invoice_date', label: t('invoices.date'), nowrap: true },
    { key: 'due_date', label: t('invoices.dueDate'), nowrap: true },
    { key: 'allocated_company', label: t('payments.allocated'), align: 'end', numeric: true },
]);
</script>

<template>
  <div class="pay">
    <RecordHead
      :kind="t(payment.payment_type === 'inbound' ? 'payments.inbound' : 'payments.outbound')"
      :name="payment.number"
      :under="payment.partner?.name ?? null"
      :figure-label="t('payments.amount')"
      :level="inList ? 2 : 1"
      :alone="inList ? `/payments/${payment.id}` : null"
      :told="told"
      :hue="hue"
    >
      <template #figure><FigureText :value="payment.amount" :currency="payment.currency" :decimals="places" /></template>
      <template #standing><Way :label="t('record.standing')" :steps="steps" :hue="hue" /></template>
    </RecordHead>

    <Sheet apart :level="inList ? 3 : 2" :notes="notes">
      <SheetPart :title="t('payments.settles')" :level="inList ? 4 : 3" flush>
        <!-- The server's own refusal, in the reader's own language: an empty table would read as "it settled nothing". -->
        <div v-if="unreadable" class="pay__none"><NoteLine :notes="[unreadableWhy ?? t('payments.settlesUnknown')]" /></div>
        <DataTable
          v-else-if="settles.length"
          :columns="columns"
          :rows="settles"
          :empty-text="t('table.noResults')"
          :row-to="(row) => (row.invoice_id ? opens(`/invoices/${row.invoice_id}`) : null)"
        >
          <template #cell-number="{ row }">
            <bdi>{{ row.number ?? '\u2014' }}</bdi>
            <span v-if="row.state === 'ledger_only'" class="line__word">{{ t('payments.ledgerOnly') }}</span>
          </template>
          <template #cell-invoice_date="{ row }">{{ formatDate(row.invoice_date, locale) }}</template>
          <template #cell-due_date="{ row }">{{ formatDate(row.due_date, locale) }}</template>
          <template #cell-allocated_company="{ row }">
            <Share :of="shareOf(row)" :hue="hue"><FigureText :value="row.allocated_company" :currency="row.company_currency" :decimals="moneyDecimals(row.company_currency_decimals, companyPlaces)" /></Share>
          </template>
        </DataTable>
        <div v-else class="pay__none">
          <StateBlock state="empty" :title="t('payments.onAccount')" :body="t('payments.onAccountNote')" :retryable="false" />
        </div>
      </SheetPart>

      <template #margin><SheetPart :title="t('record.filing')" :level="inList ? 4 : 3"><RecordFacts :facts="facts" /></SheetPart></template>
    </Sheet>
  </div>
</template>

<style scoped>
/* What is noted here is read whole. */
:deep(.note__lines) { white-space: normal; }
.pay { display: grid; gap: var(--frame-gap); min-width: 0; }
.pay__none { padding: var(--space-4) var(--table-inset); }
.line__word { display: block; font-size: var(--type-0); color: var(--text-2); margin-top: var(--space-1); }
</style>
