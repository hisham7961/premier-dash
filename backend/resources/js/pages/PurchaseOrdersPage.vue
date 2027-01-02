<script setup>
/*
 * Purchase orders (T3 register).
 *
 * The question: what have we committed to buy, and what of it has not arrived?
 *
 * That last is why most people open this screen, so it leads: the server counts the orders whose goods are still
 * pending under the filter it already takes, and the count stands above the first page of rows. A row carries the
 * supplier, the amount in the order's own currency, and the day the goods are expected — the date a waiting order is
 * judged by. A purchase order is a commitment and not an expense; the sheet says that once.
 *
 * A row opens beside the list and stands in the address (`?open=`). `/purchase-orders/:id` draws the same record.
 */
import { computed, onMounted } from 'vue';
import NothingFound from '../components/records/NothingFound.vue';
import RecordAway from '../components/records/RecordAway.vue';
import NoteLine from '../components/ui/NoteLine.vue';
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
import PurchaseOrderRecord from '../components/records/PurchaseOrderRecord.vue';
import HeadFigure from '../components/records/HeadFigure.vue';
import Slabs from '../components/records/Slabs.vue';
import StateBlock from '../components/StateBlock.vue';
import SortField from '../components/SortField.vue';
import TablePager from '../components/TablePager.vue';
import CompanyChip from '../components/CompanyChip.vue';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useComing } from '../composables/useComing.js';
import { useListQuery } from '../composables/useListQuery.js';
import { useOpened } from '../composables/useOpened.js';
import { useCounts } from '../composables/useCounts.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useNarrow } from '../composables/useNarrow.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatList } from '../lib/format.js';
import { moneyDecimals } from '../lib/money.js';

const { t, locale } = useI18n();

const { query, params, setPage, setPerPage, setSort, setFilter, isNarrowed, letAll } = useListQuery({
    defaults: { sort: 'date', direction: 'desc' },
    aside: ['open'],
    onChange: () => load(),
});

const { data, state, load, blocked } = useResource((signal) => {
    const sent = params();
    // The endpoint takes `state` as a list, because an order can be asked for in several states at once. The filter
    // here offers one at a time, so it is wrapped rather than sent as a bare string, which the request would reject.
    if (sent.state) sent.state = [sent.state];
    return records.purchaseOrders(sent, signal);
});

const rows = computed(() => data.value?.data ?? []);
/* A list that did not come leaves what it is narrowed by where it stands: the narrowing may be what it failed over. */
const isShut = computed(() => ['forbidden', 'off'].includes(state.value));
const meta = computed(() => data.value?.meta ?? null);

/*
 * How many are still part-arrived: the same address under the filter it already takes, asked for one row so only its
 * count comes back. Odoo keeps three receipt states and only one of them can be asked for at a time, so the lead
 * states the one it asked for in those words and does not add two counts into a figure nobody served.
 */
const waiting = useResource((signal) => records.purchaseOrders({ receipt_status: 'partial', per_page: 1, sort: 'expected', direction: 'asc' }, signal));
const waitingCount = computed(() => waiting.data.value?.meta?.total ?? null);
/** The one of them that was expected first comes with their count. */
const longest = computed(() => { const row = waiting.data.value?.data?.[0]; return row?.supplier?.name ? { name: row.supplier.name, note: said('expectedOn', row.expected_date) } : null; });

/*
 * How far the goods of all of them have come, as Odoo's own three words, each asked for by itself: what has arrived is solid, what arrived in
 * part is hatched and what nobody has seen yet is an outline. Under each stands how
 * many of them have no bill yet: goods nobody has asked money for are owed without a paper that says so. Pressed, one of them is what the
 * list is narrowed to.
 */
const CAME = [['full', 'teal', 'done'], ['partial', 'amber', 'part'], ['pending', 'amber', 'none']];
const came = useCounts(records.purchaseOrders, { ...Object.fromEntries(CAME.map(([key]) => [key, { receipt_status: key }])), ...Object.fromEntries(CAME.map(([key]) => [`${key}ToBill`, { receipt_status: key, invoice_status: 'to invoice' }])), toBill: { invoice_status: 'to invoice' } });
const parts = computed(() => CAME.map(([key, hue, at]) => ({ key, hue, at, name: t(`purchases.receiptStates.${key}`), held: came.counts.value[key], part: { held: came.counts.value[`${key}ToBill`], name: t('purchases.lenses.toBill'), hue: 'coral' } })).filter(({ held }) => held !== null));
/** What is still to bill, of the slab that is pressed or of all of them. */
const toBill = computed(() => came.counts.value[receipt.value ? `${receipt.value}ToBill` : 'toBill'] ?? null);
const receipt = computed({ get: () => query.receipt_status ?? null, set: (key) => setFilter('receipt_status', key) });

/*
 * Note 6's company label. One supplier commonly sells to more than one of the owner's companies, so the supplier's
 * name on the row does not narrow the order to a company, and "who committed this money" is the question a purchase
 * list is read to answer.
 */
const { showCompanyChips } = useCompanyChips();

/* The narrowings worth a press, each one a filter the endpoint already takes. */
const LENSES = [
    { key: 'all', set: { receipt_status: null, invoice_status: null, state: null } },
    { key: 'partial', set: { receipt_status: 'partial', invoice_status: null, state: null } },
    { key: 'toBill', set: { receipt_status: null, invoice_status: 'to invoice', state: null } },
    { key: 'draft', set: { receipt_status: null, invoice_status: null, state: 'draft' } },
];

const asText = (value) => (value === null || value === undefined || value === '' ? null : String(value));
const on = computed(() => LENSES.find((lens) => Object.entries(lens.set)
    .every(([key, value]) => asText(query[key]) === asText(value)))?.key ?? null);

const lenses = computed(() => LENSES.map((lens) => ({ key: lens.key, label: t(`purchases.lenses.${lens.key}`), held: null })));

function choose(key) {
    const lens = LENSES.find((one) => one.key === key);
    if (!lens) return;
    Object.entries(lens.set).forEach(([field, value]) => setFilter(field, value));
    // The signal names the one that was expected first, and pressed it opens the list on it.
    if (key === 'partial') setSort({ sort: 'expected', direction: 'asc' });
}

/** The orders the endpoint takes. The rows are lines, so what was a heading to press stands in the bar. */
const sorts = computed(() => [
    { key: 'date', label: t('purchases.date') },
    { key: 'expected', label: t('purchases.expected') },
    { key: 'amount', label: t('purchases.amount') },
    { key: 'supplier', label: t('purchases.supplier'), first: 'asc' },
    { key: 'number', label: t('purchases.number') },
    { key: 'state', label: t('purchases.state') },
]);

const stateOptions = computed(() => [
    // Named rather than a bare "All": two unlabelled selects side by side give no clue which one is which.
    { value: '', label: t('purchases.allStates') },
    ...['purchase', 'done', 'draft', 'sent', 'cancel'].map((key) => ({ value: key, label: t(`purchases.states.${key}`) })),
]);

const receiptOptions = computed(() => [
    { value: '', label: t('purchases.allReceipts') },
    ...['pending', 'partial', 'full'].map((key) => ({ value: key, label: t(`purchases.receiptStates.${key}`) })),
]);

/* What the server says is in this list, and what its amounts are, in the reader's own language. */
const notes = computed(() => [
    (meta.value?.states_included ?? []).length
        ? t('purchases.included', { states: formatList((meta.value.states_included ?? []).map((one) => t(`purchases.states.${one}`, {}, one)), locale.value) })
        : null,
    meta.value?.amounts ? t('purchases.ownCurrency') : null,
    // Beside the list the open order says it; in a hand there is no order beside it.
    isNarrow.value ? t('purchases.basisNote') : null,
]);

/*
 * What is not ordinary about a row: its state, where that is not the ordinary confirmed or locked.
 */
const standingOf = (row) => {
    if (!['purchase', 'done'].includes(row.state)) return [{ word: t(`purchases.states.${row.state}`, {}, row.state), rests: true }];
    return [];
};

/** How far it has come, its goods and its bill: Odoo's own words, each with a short bar before it. What is still owed on it is read first. */
const goneOf = (row) => (['purchase', 'done'].includes(row.state) ? [
    row.receipt_status ? { word: t(`purchases.receiptStates.${row.receipt_status}`, {}, row.receipt_status), at: { full: 'done', partial: 'part' }[row.receipt_status] ?? 'none', hue: row.receipt_status === 'full' ? 'teal' : 'amber', waits: row.receipt_status === 'pending' } : null,
    row.invoice_status ? { word: t(`purchases.invoiceStates.${row.invoice_status}`, {}, row.invoice_status), at: { invoiced: 'done', no: 'off' }[row.invoice_status] ?? 'none', hue: 'graphite', waits: row.invoice_status === 'to invoice' } : null,
].filter(Boolean) : []);

/** The leaf of a row is the day the list is sorted by: the day it was ordered, or the day the goods are expected, which is then said. */
const byExpected = computed(() => query.sort === 'expected');
const said = (word, day) => (day ? t(`purchases.${word}`, { when: formatDate(day, locale.value) }) : null);
const isComing = useComing(came, waiting);
/** The slabs narrow the list by what has arrived; where they do not stand, the bar offers it by name. */
const isNarrow = useNarrow();

const opened = useOpened('open', (id) => records.purchaseOrder(id));
const order = computed(() => opened.data.value?.data ?? null);

onMounted(() => {
    load();
    waiting.load();
    came.load();
});
</script>

<template>
    <PageBody>
        <PageHeader :title="t('purchases.title')" />

        <StateBlock v-if="isShut" :state="state" page @retry="load" />

        <Register
            v-else
            :label="t('purchases.title')"
            :noun="t('purchases.title')"
            :held="meta?.total ?? null"
            :exception="{ key: 'partial', label: t('purchases.waiting'), held: waitingCount, lens: 'partial', first: longest }"
            :lenses="lenses"
            :on="on"
            opening="across"
            :coming="isComing"
            :stands="356"
            :drawn="t('records.howFarCame')"
            @lens="choose"
        >
            <template v-if="parts.length" #drawing><Slabs v-model="receipt" :label="t('records.howFarCame')" :parts="parts" picks /></template>
            <template v-if="parts.length && toBill !== null" #second><HeadFigure :label="t('purchases.lenses.toBill')" :metric="{ state: 'ok', value: toBill }" kind="count" /></template>
            <template #bar>
                <FilterBar>
                    <UiField :label="t('app.search')">
                        <UiInput :model-value="query.search ?? ''" :placeholder="t('purchases.searchPlaceholder')" type="search" @update:model-value="setFilter('search', $event)" />
                    </UiField>
                    <UiField :label="t('purchases.state')">
                        <UiSelect :model-value="query.state ?? ''" :options="stateOptions" @update:model-value="setFilter('state', $event)" />
                    </UiField>
                    <UiField v-if="isNarrow || parts.length === 0 || meta?.total === 0" :label="t('purchases.receiptStatus')">
                        <UiSelect :model-value="query.receipt_status ?? ''" :options="receiptOptions" @update:model-value="setFilter('receipt_status', $event)" />
                    </UiField>
                    <SortField :sort="query.sort" :direction="query.direction" :fields="sorts" @sort="setSort" />
                </FilterBar>
            </template>

            <ListAndReading
                v-model:chosen="opened.open.value"
                :items="blocked ? [] : rows"
                :label="t('purchases.title')"
                :name-of="(row) => row.number"
                @reading="opened.reads"
            >
                <template #item="{ item }">
                    <RowLine
                        :name="item.supplier?.name ?? '—'"
                        :name-label="t('purchases.supplier')"
                        :mark="item.number"
                        :when="byExpected ? said('expectedOn', item.expected_date) : said('orderedOn', item.date_order)"
                        :day="byExpected ? item.expected_date : item.date_order"
                        :also="byExpected ? null : said('expectedOn', item.expected_date)"
                        :gone="goneOf(item)"
                        hue="amber"
                        :standing="standingOf(item)"
                        :figure-label="t('purchases.amount')"
                    >
                        <FigureText :value="item.amount_total" :currency="item.currency" :decimals="moneyDecimals(item.currency_decimals)" />
                        <template #under>
                            <CompanyChip v-if="showCompanyChips" :company-id="item.company_id" size="sm" :labelled="false" />
                        </template>
                    </RowLine>
                </template>

                <template #nothing>
                    <StateBlock v-if="state === 'loading'" state="loading" :rows="6" />
                    <StateBlock v-else-if="blocked" :state="state" @retry="load" />
                    <NothingFound v-else :narrowed="isNarrowed" :nothing="t('purchases.empty')" @all="letAll" />
                </template>

                <template #reading="{ item }">
                    <RecordAway v-if="opened.blocked.value" kind="purchase" :state="opened.state.value" :error="opened.error.value" :list="t('purchases.title')" @retry="opened.load" @back="opened.open.value = null" />
                    <StateBlock v-else-if="!order || String(order.id) !== String(item.id)" state="loading" :rows="5" />
                    <PurchaseOrderRecord v-else :order="order" in-list />
                </template>

                <template #foot><TablePager :meta="meta" @page="setPage" @per-page="setPerPage" /><NoteLine class="under" :notes="notes" /></template>
            </ListAndReading>
        </Register>
    </PageBody>
</template>

<style scoped>
.under { padding-inline: var(--space-3); }
</style>
