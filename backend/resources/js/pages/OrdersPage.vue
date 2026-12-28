<script setup>
/*
 * Orders (T3 register).
 *
 * The question: which of these orders wants me, and what is this one?
 *
 * What leads is not the first page of rows. It is how many orders the present narrowing holds and, beside it on the
 * signal, how many of them the server says are still to invoice — the one exception a sales register has that somebody
 * can act on, counted by the same address under the filter it already takes. From there the register is narrowed by
 * lenses that are the server's own filters, never by a reading of our own.
 *
 * A row shows the two figures that decide it: the amount, in the document's own currency, and the day. Under them the
 * number it is filed by, and what is not ordinary about it — not invoiced, not delivered. The old column of states
 * said "confirmed" on all twenty-five rows while the two fields that differ between them went undrawn.
 *
 * A row opens beside the list and stands in the address (`?open=`), so a link leads to the very order and going back
 * closes it. The order's own address, `/orders/:id`, is unchanged and draws the same record.
 *
 * Amounts are each order's own currency, exactly as Odoo recorded it — the API says so in its meta and the note under
 * the count repeats it. Converted totals live on the analytics pages; mixing the two in one column is how a sum goes
 * wrong, so this register states no total of its own.
 */
import { computed, onMounted, watch } from 'vue';
import NothingFound from '../components/records/NothingFound.vue';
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
import Horizon from '../components/records/Horizon.vue';
import OrderRecord from '../components/records/OrderRecord.vue';
import StateBlock from '../components/StateBlock.vue';
import SortField from '../components/SortField.vue';
import TablePager from '../components/TablePager.vue';
import CompanyChip from '../components/CompanyChip.vue';
import { analytics, records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useListQuery } from '../composables/useListQuery.js';
import { useOpened } from '../composables/useOpened.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useFilterStore } from '../stores/filters.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { formatBucket, formatDate, formatList, formatNumber, toApiDate } from '../lib/format.js';
import { moneyDecimals } from '../lib/money.js';

const { t, locale } = useI18n();
const filters = useFilterStore();

/*
 * What this business calls an order, a single order, and the person who placed it — V3 §15. A retail install reads
 * Sales / Sale / Shopper here, a SaaS install Subscriptions / Subscription / Subscriber, and an unclassified one the
 * ordinary words. The page is renamed as a whole rather than in patches.
 */
const terminology = useTerminologyStore();
terminology.load();

const { query, params, setPage, setPerPage, setSort, setFilter, isNarrowed, letAll } = useListQuery({
    defaults: { sort: 'date', direction: 'desc' },
    // Which row is open beside the list is the reading pane's word of the address, not a filter of the register.
    aside: ['open'],
    onChange: () => load(),
});

const { data, state, load, blocked } = useResource((signal) => {
    const sent = params();
    // The endpoint takes `state` as a list, because an order can be asked for in several states at once. The lenses
    // offer one at a time, so it is wrapped rather than sent as a bare string, which the request would reject.
    if (sent.state) sent.state = [sent.state];
    return records.orders(sent, signal);
});

const rows = computed(() => data.value?.data ?? []);
const meta = computed(() => data.value?.meta ?? null);

/*
 * How many of them are still to invoice: the same address, under the filter it already takes, asked for one row so
 * that only its count comes back. It is the register's own exception and the only figure this page states that is not
 * on a row in front of the reader.
 */
const waiting = useResource((signal) => records.orders({ invoice_status: 'to invoice', per_page: 1 }, signal));
const waits = computed(() => waiting.data.value?.meta?.total ?? null);

/*
 * The year of the orders, a column a month, as the sales page is told it: how many were confirmed, and what they came to in one currency.
 * A month is pressed to see its orders, by the days the endpoint takes. A reader without the sales figures has a head without the drawing.
 */
const year = useResource((signal) => analytics.sales({ ...filters.query, range: 'this_year' }, signal));
const sold = computed(() => year.data.value?.data ?? null);
const monthOf = (bucket) => String(bucket).slice(0, 7);
const today = toApiDate(new Date()).slice(0, 7);
const months = computed(() => (sold.value?.trend?.points ?? []).filter(({ bucket }) => monthOf(bucket) <= today).map((point) => ({
    key: monthOf(point.bucket),
    name: formatBucket(point.bucket, 'month', locale.value, { long: true }),
    short: formatBucket(point.bucket, 'month', locale.value).replace(/[\s\d٠-٩'’]+$/u, ''),
    value: point.count,
    isNow: monthOf(point.bucket) === today,
})));
const count = (value) => (value === null || value === undefined ? '–' : formatNumber(value, { locale: locale.value, decimals: 0 }));
const lastDay = (month) => new Date(Date.UTC(Number(month.slice(0, 4)), Number(month.slice(5)), 0)).toISOString().slice(0, 10);
const month = computed({
    get: () => (query.from && query.to === lastDay(query.from.slice(0, 7)) && query.from.endsWith('-01') ? query.from.slice(0, 7) : null),
    set: (key) => { setFilter('from', key && `${key}-01`); setFilter('to', key && lastDay(key)); },
});

/*
 * Note 6's company label. An order list is the screen the owner reads down fastest, and a salesperson's name beside a
 * customer's says nothing about which of his companies booked the sale — two companies in one Odoo account share a
 * numbering sequence, so even the reference does not answer it. Shown only while the scope covers more than one
 * company; the rule lives in `composables/companyChips.js` so every list agrees on it.
 */
const { showCompanyChips } = useCompanyChips();

/*
 * The narrowings worth a press, each one a filter the server already takes. "Confirmed and completed" is what the
 * endpoint lists when nothing is asked, which it states in `states_included` rather than leaving it to be guessed.
 */
const LENSES = [
    { key: 'all', state: null, invoiceStatus: null },
    { key: 'toInvoice', state: null, invoiceStatus: 'to invoice' },
    { key: 'quotations', state: 'draft', invoiceStatus: null },
    { key: 'cancelled', state: 'cancel', invoiceStatus: null },
];

const on = computed(() => LENSES.find((lens) => (lens.state ?? null) === (query.state ?? null) && (lens.invoiceStatus ?? null) === (query.invoice_status ?? null))?.key ?? null);

/*
 * A lens carries no count. The one count that is worth stating is the exception's, and it is already stated above in
 * the largest type on the screen; repeating it on the pill that leads there says nothing twice. Nor could the others
 * be stated honestly without asking the server once for each of them.
 */
const lenses = computed(() => LENSES.map((lens) => ({ key: lens.key, label: t(`orders.lenses.${lens.key}`), held: null })));

function choose(key) {
    const lens = LENSES.find((one) => one.key === key);
    if (!lens) return;
    setFilter('invoice_status', lens.invoiceStatus);
    setFilter('state', lens.state);
}

const stateOptions = computed(() => [
    { value: '', label: t('app.all') },
    ...['sale', 'done', 'draft', 'sent', 'cancel'].map((key) => ({ value: key, label: t(`orders.states.${key}`) })),
]);

/** How far an order has gone, in three short bars: its own state, its invoices, its goods. The words stand in the record. */
const goneOf = (row) => [
    row.state === 'cancel' ? 'off' : (['sale', 'done'].includes(row.state) ? 'done' : 'none'),
    ...(row.invoice_status ? [{ invoiced: 'done', upselling: 'part', no: 'off' }[row.invoice_status] ?? 'none'] : []),
    ...(row.delivery_status ? [{ full: 'done', partial: 'part' }[row.delivery_status] ?? 'none'] : []),
];
const goneSaid = (row) => [
    row.invoice_status ? t(`orders.invoiceStates.${row.invoice_status}`, {}, row.invoice_status) : null,
    row.delivery_status ? t(`orders.deliveryStates.${row.delivery_status}`, {}, row.delivery_status) : null,
].filter(Boolean).join('، ');

/** The orders the endpoint takes. The rows are lines, so what was a heading to press stands in the bar. */
const sorts = computed(() => [
    { key: 'date', label: t('orders.date') },
    { key: 'amount', label: t('orders.amount') },
    { key: 'customer', label: terminology.term('customer', t('orders.customer')), first: 'asc' },
    { key: 'number', label: terminology.term('order', t('orders.number')) },
    { key: 'state', label: t('orders.state') },
]);

/*
 * What the server says is in this list, and what its amounts are: both change how every row is read, so both stay in
 * sight. The second is said in the reader's own language rather than passed through from `meta.amounts`, which the
 * endpoint words in English alone; the two sentences say the same thing, and an Arabic page may not answer in English.
 */
const notes = computed(() => [
    (meta.value?.states_included ?? []).length > 0
        ? t('orders.included', { states: formatList((meta.value.states_included ?? []).map((key) => t(`orders.states.${key}`, {}, key)), locale.value) })
        : null,
    meta.value?.amounts ? t('orders.ownCurrency') : null,
]);

/*
 * What is not ordinary about a row, in the server's own word for its own field. One word at most: the state where it
 * is neither confirmed nor completed, otherwise the invoicing where something is still to invoice. How far the goods
 * have gone is not here — most orders of a recent week are part delivered, so the word would stand on two rows in
 * three and hide the one that differs. It stands in the record, where the whole walk is drawn, and the deliveries
 * register answers that question for all of them.
 */
const standingOf = (row) => [
    !['sale', 'done'].includes(row.state)
        ? { word: t(`orders.states.${row.state}`, {}, row.state), rests: true }
        : (row.invoice_status && !['invoiced', 'no'].includes(row.invoice_status) ? t(`orders.invoiceStates.${row.invoice_status}`, {}, row.invoice_status) : null),
].filter(Boolean);

const opened = useOpened('open', (id, signal) => records.order(id, signal));
const order = computed(() => opened.data.value?.data ?? null);

onMounted(() => {
    load();
    waiting.load();
    year.load();
});
watch(() => filters.query, () => year.load(), { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader :title="terminology.term('orders', t('orders.title'))" />

        <StateBlock v-if="blocked" :state="state" page @retry="load" />

        <Register
            v-else
            :label="terminology.term('orders', t('orders.title'))"
            :noun="terminology.term('orders', t('orders.title'))"
            :held="meta?.total ?? null"
            :notes="notes"
            :exception="{ key: 'toInvoice', label: t('orders.toInvoice'), held: waits, lens: 'toInvoice' }"
            :lenses="lenses"
            :on="on"
            :drawn="t('records.ordersByMonth')"
            @lens="choose"
        >
            <template v-if="months.length > 1" #drawing>
                <Horizon v-model="month" :label="t('records.ordersByMonth')" :items="months" :say="count" hue="violet" picks />
            </template>
            <template v-if="months.length > 1 && sold?.totals?.excluding_tax" #second>
                <HeadFigure :label="t('records.soldThisYear')" :metric="sold.totals.excluding_tax" :movement="sold.comparison?.confirmed_orders" />
            </template>
            <template #bar>
                <FilterBar>
                    <UiField :label="t('app.search')">
                        <UiInput
                            :model-value="query.search ?? ''"
                            :placeholder="t('app.search')"
                            type="search"
                            @update:model-value="setFilter('search', $event)"
                        />
                    </UiField>
                    <UiField :label="t('orders.state')">
                        <UiSelect
                            :model-value="query.state ?? ''"
                            :options="stateOptions"
                            @update:model-value="setFilter('state', $event)"
                        />
                    </UiField>
                    <SortField :sort="query.sort" :direction="query.direction" :fields="sorts" @sort="setSort" />
                </FilterBar>
            </template>

            <ListAndReading
                v-model:chosen="opened.open.value"
                :items="rows"
                :label="terminology.term('orders', t('orders.title'))"
                :name-of="(row) => row.number"
                @reading="opened.reads"
            >
                <template #item="{ item }">
                    <RowLine
                        :name="item.customer?.name ?? '—'"
                        :name-label="terminology.term('customer', t('orders.customer'))"
                        :mark="item.number"
                        :when="item.date_order ? formatDate(item.date_order, locale) : null"
                        :day="item.date_order"
                        :gone="goneOf(item)"
                        :gone-said="goneSaid(item)"
                        hue="violet"
                        :standing="standingOf(item)"
                        :figure-label="t('orders.amount')"
                    >
                        <FigureText :value="item.amount_total" :currency="item.currency" :decimals="moneyDecimals(item.currency_decimals)" />
                        <template #under>
                            <CompanyChip v-if="showCompanyChips" :company-id="item.company_id" size="sm" :labelled="false" />
                        </template>
                    </RowLine>
                </template>

                <template #nothing>
                    <StateBlock v-if="state === 'loading'" state="loading" :rows="6" />
                    <NothingFound v-else :narrowed="isNarrowed" :nothing="t('orders.empty')" @all="letAll" />
                </template>

                <template #reading="{ item }">
                    <StateBlock v-if="opened.blocked.value" :state="opened.error.value?.status === 404 ? 'missing' : opened.state.value" @retry="opened.load" />
                    <StateBlock v-else-if="!order || String(order.id) !== String(item.id)" state="loading" :rows="5" />
                    <OrderRecord v-else :order="order" in-list />
                </template>

                <template #foot><TablePager :meta="meta" @page="setPage" @per-page="setPerPage" /></template>
            </ListAndReading>
        </Register>
    </PageBody>
</template>
