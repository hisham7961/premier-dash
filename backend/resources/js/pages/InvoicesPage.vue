<script setup>
/*
 * Invoices (T3 register).
 *
 * The question: what is owed to this business, which of it is late, and what is this document?
 *
 * What leads is what is owed, by its age across the whole width, and beside it how many are overdue — the server counts
 * them under a filter it already takes. A row carries what the document comes to and what is still outstanding on it
 * where that differs, in the document's own currency, the day the list is sorted by and the day it is due; where the
 * server itself counted days overdue, that is the row's one word.
 *
 * Two currencies are in play and neither list nor record puts them in one column: the document total is what the
 * invoice itself shows, and the signed total is Odoo's own conversion into the company's currency with the sign that
 * makes credit notes subtract. An OMR invoice of 4,748 has a signed total of 45,310 AED, and a reader totalling a
 * mixed column would be adding two different currencies.
 *
 * A row opens beside the list and stands in the address (`?open=`). `/invoices/:id` is unchanged and draws the same
 * record.
 */
import { computed, onMounted, watch } from 'vue';
import NothingFound from '../components/records/NothingFound.vue';
import RecordAway from '../components/records/RecordAway.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import FilterBar from '../components/legal/FilterBar.vue';
import UiField from '../components/UiField.vue';
import UiInput from '../components/UiInput.vue';
import UiSelect from '../components/UiSelect.vue';
import FigureText from '../components/ui/FigureText.vue';
import ListAndReading from '../components/layout/ListAndReading.vue';
import Register from '../components/layout/Register.vue';
import RowLine from '../components/layout/RowLine.vue';
import HeadFigure from '../components/records/HeadFigure.vue';
import InvoiceRecord from '../components/records/InvoiceRecord.vue';
import PartsBand from '../components/records/PartsBand.vue';
import SortField from '../components/SortField.vue';
import StateBlock from '../components/StateBlock.vue';
import TablePager from '../components/TablePager.vue';
import CompanyChip from '../components/CompanyChip.vue';
import { analytics, records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useComing } from '../composables/useComing.js';
import { useListQuery } from '../composables/useListQuery.js';
import { useOpened } from '../composables/useOpened.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { formatDay } from '../lib/format.js';
import { agesOf } from '../lib/owedByAge.js';
import { documentAmount, formatDecimal, moneyDecimals } from '../lib/money.js';
import { basesOf } from '../lib/untold.js';

const auth = useAuthStore();
const { t, tn, locale } = useI18n();
const filters = useFilterStore();

/*
 * What this business calls the person it invoices — V3 §15. The same word the orders list heads its own column with:
 * renaming one list and not the other is the half-translated screen §15 is not worth having.
 */
const terminology = useTerminologyStore();
terminology.load();

const { query, params, setPage, setPerPage, setSort, setFilter, isNarrowed, letAll } = useListQuery({
    defaults: { sort: 'date', direction: 'desc' },
    aside: ['open'],
    onChange: () => load(),
});

const { data, state, load, blocked } = useResource((signal) => {
    const sent = params();
    // The server takes lists of these; the page holds one at a time.
    ['payment_state', 'move_type'].forEach((key) => { if (sent[key]) sent[key] = [sent[key]]; });
    return records.invoices(sent, signal);
});

const rows = computed(() => data.value?.data ?? []);
const meta = computed(() => data.value?.meta ?? null);

/* How many of them are late: the same address under the filter it already takes, asked for one row so only its count comes back. */
const late = useResource((signal) => records.invoices({ overdue: 1, per_page: 1 }, signal));
const lateCount = computed(() => late.data.value?.meta?.total ?? null);

/*
 * What customers owe by its age, as the finance page is told it, all in one currency: what is not due yet and what is late, the oldest
 * last. A reader without the figures of receivables has a head without the drawing.
 */
const owed = useResource((signal) => analytics.finance({ ...filters.query, range: 'this_year' }, signal));
const capital = computed(() => owed.data.value?.data?.working_capital ?? null);
const ages = computed(() => agesOf(capital.value?.receivables_ageing, t));
const short = (value) => (value === null || value === undefined ? '–' : formatDecimal(String(value), { decimals: 1, locale: locale.value, compact: true }));

/*
 * Note 6's company label, on a list that genuinely spans companies: an invoice number is unique inside one Odoo
 * account and nothing more, so two of the owner's companies can both hold a document numbered INV/2026/0041 and the
 * reader cannot tell the rows apart.
 */
const { showCompanyChips } = useCompanyChips();

/* The narrowings worth a press, each one a filter the endpoint already takes. */
const LENSES = [
    { key: 'all', set: { overdue: null, payment_state: null, move_type: null } },
    { key: 'overdue', set: { overdue: 1, payment_state: null, move_type: null } },
    { key: 'unpaid', set: { overdue: null, payment_state: 'not_paid', move_type: null } },
    { key: 'credit', set: { overdue: null, payment_state: null, move_type: 'out_refund' } },
];

const asText = (value) => (value === null || value === undefined || value === '' ? null : String(value));
const on = computed(() => LENSES.find((lens) => Object.entries(lens.set)
    .every(([key, value]) => asText(query[key]) === asText(value)))?.key ?? null);

const lenses = computed(() => LENSES.map((lens) => ({ key: lens.key, label: t(`invoices.lenses.${lens.key}`), held: null })));

function choose(key) {
    const lens = LENSES.find((one) => one.key === key);
    if (!lens) return;
    Object.entries(lens.set).forEach(([field, value]) => setFilter(field, value));
}

const directionOptions = computed(() => {
    const options = [
        { value: '', label: t('app.all') },
        { value: 'customer', label: terminology.term('customer', t('invoices.customer')) },
    ];
    if (auth.can('finance.view_payables')) options.push({ value: 'vendor', label: t('invoices.vendor') });
    return options;
});

const paymentOptions = computed(() => [
    { value: '', label: t('app.all') },
    ...['not_paid', 'partial', 'in_payment', 'paid', 'reversed', 'blocked'].map((key) => ({ value: key, label: t(`invoices.paymentStates.${key}`) })),
]);

/** The orders the endpoint takes. The rows are lines, so what was a heading to press stands in the bar. */
const sorts = computed(() => [
    { key: 'date', label: t('invoices.date') },
    { key: 'due_date', label: t('invoices.dueDate') },
    { key: 'amount', label: t('invoices.total') },
    { key: 'outstanding', label: t('invoices.outstanding') },
    { key: 'customer', label: terminology.term('customer', t('invoices.customer')), first: 'asc' },
    { key: 'number', label: t('invoices.number') },
]);

/* What the server says is in this list and what its amounts are. Said in the reader's language; the endpoint words `signed_amounts` in both and the shorter sentence here says what the columns are. */
const notes = computed(() => [
    meta.value?.state ? t('invoices.included', { states: t(`invoices.states.${meta.value.state}`, {}, meta.value.state) }) : null,
    t('invoices.ownCurrency'),
    ...basesOf([{ name: t('records.owedInAll'), metric: capital.value?.receivables }], { t, locale: locale.value }).map(({ why, names }) => `${names[0]}: ${why}`),
]);

/*
 * What is not ordinary about a row, in the server's own count. A credit note is never overdue, whatever its residual
 * says: Odoo reports that residual as a positive magnitude and the payment state reads "not paid" until it is
 * applied, so the word for what kind of document it is stands there instead.
 */
const standingOf = (row) => [
    row.is_credit_note ? { word: t('invoices.creditNote'), rests: true } : (row.days_overdue ? { word: tn('invoices.daysOverdue', row.days_overdue), hue: 'coral' } : (row.payment_state === 'not_paid' && !row.due_date ? { word: t('invoices.paymentStates.not_paid'), rests: true } : null)),
].filter(Boolean);

/** How far it is settled: Odoo's own word, with a short bar before it. Nothing settled is the usual state and has no word: the day it is due says it, and of what is overdue the days. That nobody knows is none of these, and is said. */
const SETTLED_AT = { paid: 'done', in_payment: 'part', partial: 'part', reversed: 'off', invoicing_legacy: 'off' };
const goneOf = (row) => (!row.payment_state ? [{ word: t('invoices.paymentUnknown'), at: 'none' }] : row.payment_state !== 'not_paid' || row.is_credit_note ? [{ word: t(`invoices.paymentStates.${row.payment_state}`, {}, row.payment_state), at: SETTLED_AT[row.payment_state] ?? 'none' }] : []);

/*
 * The leaf of a row is the day the list is sorted by, and the other of its two days stands in words: the day it is due where the list goes by
 * the day it was raised, and the day it was raised where the list goes by what is due.
 */
const byDue = computed(() => query.sort === 'due_date');
const leafOf = (row) => (byDue.value ? row.due_date : row.invoice_date);
const said = (word, day) => (day ? t(`invoices.${word}`, { when: formatDay(day, locale.value) }) : null);
/** What is still open on it stands under what it comes to where the two are not the same. */
const isPartOpen = (row) => row.amount_outstanding !== null && row.amount_outstanding !== undefined && Number(row.amount_outstanding) !== 0 && Number(row.amount_outstanding) !== Number(row.amount_total);

const isComing = useComing(owed, late);

const opened = useOpened('open', (id) => records.invoice(id));
const invoice = computed(() => opened.data.value?.data ?? null);

onMounted(() => {
    load();
    late.load();
    owed.load();
});
watch(() => filters.query, () => owed.load(), { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader :title="t('invoices.title')" />


        <Register
            :label="t('invoices.title')"
            :noun="t('invoices.title')"
            :held="meta?.total ?? null"
            :notes="notes"
            :exception="{ key: 'overdue', label: t('invoices.overdue'), held: lateCount, lens: 'overdue' }"
            :lenses="lenses"
            :on="on"
            opening="across"
            :coming="isComing"
            :stands="349"
            :drawn="capital?.receivables?.currency ? t('records.owedByAge', { currency: capital.receivables.currency }) : null"
            @lens="choose"
        >
            <template v-if="ages.length" #drawing><PartsBand :label="t('records.owedByAge', { currency: capital?.receivables?.currency ?? '' })" :items="ages" :say="short" /></template>
            <template v-if="ages.length && capital?.receivables" #second><HeadFigure :label="t('records.owedInAll')" :metric="capital.receivables" /></template>
            <template #bar>
                <FilterBar>
                    <UiField :label="t('app.search')">
                        <UiInput :model-value="query.search ?? ''" :placeholder="t('app.search')" type="search" @update:model-value="setFilter('search', $event)" />
                    </UiField>
                    <UiField :label="t('invoices.type')">
                        <UiSelect :model-value="query.direction_type ?? ''" :options="directionOptions" @update:model-value="setFilter('direction_type', $event)" />
                    </UiField>
                    <UiField :label="t('invoices.paymentState')">
                        <UiSelect :model-value="query.payment_state ?? ''" :options="paymentOptions" @update:model-value="setFilter('payment_state', $event)" />
                    </UiField>
                    <SortField :sort="query.sort" :direction="query.direction" :fields="sorts" @sort="setSort" />
                </FilterBar>
            </template>

            <ListAndReading
                v-model:chosen="opened.open.value"
                :items="blocked ? [] : rows"
                :label="t('invoices.title')"
                :name-of="(row) => row.number"
                @reading="opened.reads"
            >
                <template #item="{ item }">
                    <RowLine
                        :name="item.customer?.name ?? '—'"
                        :name-label="terminology.term('customer', t('invoices.customer'))"
                        :mark="item.number"
                        :when="byDue ? said('dueOn', item.due_date) : said('issuedOn', item.invoice_date)"
                        :day="leafOf(item)"
                        :also="byDue ? said('issuedOn', item.invoice_date) : said('dueOn', item.due_date)"
                        :gone="goneOf(item)"
                        :hue="item.is_credit_note ? 'graphite' : 'azure'"
                        :standing="standingOf(item)"
                        :figure-label="t('invoices.total')"
                    >
                        <FigureText :value="documentAmount(item.amount_total, item.is_credit_note)" :currency="item.currency" :decimals="moneyDecimals(item.currency_decimals)" />
                        <template v-if="isPartOpen(item)" #beside>{{ t('invoices.outstanding') }}{{ ' ' }}<FigureText :value="documentAmount(item.amount_outstanding, item.is_credit_note)" :currency="item.currency" :decimals="moneyDecimals(item.currency_decimals)" /></template>
                        <template #under>
                            <CompanyChip v-if="showCompanyChips" :company-id="item.company_id" size="sm" :labelled="false" />
                        </template>
                    </RowLine>
                </template>

                <template #nothing>
                    <StateBlock v-if="blocked" :state="state" @retry="load" />
                    <StateBlock v-else-if="state === 'loading'" state="loading" :rows="6" />
                    <NothingFound v-else :narrowed="isNarrowed" :nothing="t('invoices.empty')" @all="letAll" />
                </template>

                <template #reading="{ item }">
                    <RecordAway v-if="opened.blocked.value" kind="invoice" :state="opened.state.value" :error="opened.error.value" :list="t('invoices.title')" @retry="opened.load" @back="opened.open.value = null" />
                    <StateBlock v-else-if="!invoice || String(invoice.id) !== String(item.id)" state="loading" :rows="5" />
                    <InvoiceRecord v-else :invoice="invoice" in-list />
                </template>

                <template #foot><TablePager :meta="meta" @page="setPage" @per-page="setPerPage" /></template>
            </ListAndReading>
        </Register>
    </PageBody>
</template>
