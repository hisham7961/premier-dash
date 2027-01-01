<script setup>
/*
 * One customer.
 *
 * The id in the URL is the Odoo commercial partner id, not a local key: the same hospital
 * must be one page whichever of the two companies it traded with, and a local key would give
 * it two.
 *
 * Lifetime figures are deliberately beside period figures rather than instead of them. "This
 * customer is worth 2.4m and bought nothing this quarter" is the sentence an owner needs,
 * and either number alone hides half of it.
 *
 * What do they owe and since when, and are they still buying? The page leads with the open balance standing on the
 * columns of its ages, and beside it what of it waits for somebody. Then how they pay and how they buy, each a drawing
 * with its working; what passed in the days chosen above, from the order to the cash; and last the papers, with who they
 * are in the margin.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import InBar from '../components/frame/InBar.vue';
import ScopePill from '../components/ScopePill.vue';
import DateRangePill from '../components/DateRangePill.vue';
import AskButton from '../components/AskButton.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import FigureText from '../components/ui/FigureText.vue';
import Columns from '../components/charts/Columns.vue';
import OpenableLink from '../components/legal/OpenableLink.vue';
import RecordFacts from '../components/records/RecordFacts.vue';
import Passage from '../components/records/Passage.vue';
import Hundred from '../components/marks/Hundred.vue';
import NeedsYou from '../components/layout/NeedsYou.vue';
import Tile from '../components/layout/Tile.vue';
import TileGrid from '../components/layout/TileGrid.vue';
import RecordHead from '../components/layout/RecordHead.vue';
import Sheet from '../components/layout/Sheet.vue';
import SheetPart from '../components/layout/SheetPart.vue';
import RecordAway from '../components/records/RecordAway.vue';
import StateBlock from '../components/StateBlock.vue';
import SegmentedTabs from '../components/SegmentedTabs.vue';
import DataTable from '../components/DataTable.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import CustomerStanding from '../components/CustomerStanding.vue';
import CustomerProductsPanel from '../components/customer/CustomerProductsPanel.vue';
import { formatPercent, documentAmount, moneyDecimals } from '../lib/money.js';
import Untold from '../components/ui/Untold.vue';
import { basesOf, untoldOf } from '../lib/untold.js';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useAges } from '../composables/useAges.js';
import { useFilterStore } from '../stores/filters.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { tabShown, useWindowName } from '../composables/useWindowName.js';
import { useI18n } from '../i18n/index.js';
import { periodSaid } from '../lib/periodSaid.js';
import { theUsual } from '../lib/sameForAll.js';
import { formatDate, formatFacts, formatList, formatNumber } from '../lib/format.js';
import { isAvailable } from '../lib/metric.js';

const route = useRoute();
const filters = useFilterStore();
const { t, locale } = useI18n();

/*
 * What this business calls its sales records — V3 §15. The tab takes the registry's plural and
 * the number column below it the singular, so the tab, the column and the orders list behind
 * them all read the same word.
 */
const terminology = useTerminologyStore();
terminology.load();

const filterOpen = ref(false);
const tab = ref('orders');

const { data, state, error, load, blocked } = useResource((signal) =>
    records.customer(route.params.id, filters.query, signal),
);

const customer = computed(() => data.value?.data ?? null);

/*
 * The window is called after the record, not after the register: the heading that used to name it is gone from the
 * frame, and a row of windows all reading "Customers" is a row nobody can tell apart.
 */
useWindowName(() => [tabShown.value, customer.value?.name ?? null, terminology.term('customer', t('customers.name'))]);

// The envelope's own meta: the reporting currency's precision, the range, and the note
// saying which figures the range is not about.
const meta = computed(() => data.value?.meta ?? null);

// V3 §21–§25's source company and source connection, as a quiet line in the facts block.
// The rationale, and why the two names are compared on the server, is on OrderDetailPage.
const sourceFacts = computed(() => {
    const source = customer.value?.source;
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
const lifetime = computed(() => customer.value?.lifetime ?? {});
const window = computed(() => customer.value?.window ?? {});

const { columns: ageColumns, oldest, at: atAge, share: oldShare, currency: agingCurrency, decimals: agingDecimals } = useAges(() => customer.value?.aging, () => customer.value?.open_balance);

/*
 * What waits for somebody about this customer: the oldest of what is late, with the way to their invoices, and that
 * they have gone quiet, on the server's own scores: two or less out of five for how long ago they last ordered.
 */
const waiting = computed(() => {
    const age = oldest.value;
    const segment = customer.value?.segment;
    const isQuiet = segment?.state === 'ok' && segment.scores.recency <= 2;

    return [
        age ? { key: 'late', kind: age.name, figure: { metric: age.metric }, title: t('customers.ofBalance'), to: `/invoices?overdue=1&search=${encodeURIComponent(customer.value.name)}` } : null,
        isQuiet ? { key: 'quiet', kind: t('customers.lastOrder'), when: formatDate(segment.evidence.last_order_at, locale.value) } : null,
        segment?.state === 'no_orders_in_window' && lifetime.value.orders > 0 ? { key: 'quiet', kind: t('customers.lastOrder'), when: formatDate(lifetime.value.last_order_at, locale.value) } : null,
    ].filter(Boolean);
});

/** How much of the whole balance that oldest amount is, as a hundred dots: a share alone, never money. */
const lateShare = computed(() => {
    const whole = Number(customer.value?.open_balance?.value);
    const part = Number(oldest.value?.metric?.value);

    return whole > 0 && part > 0 && part <= whole ? (part / whole) * 100 : null;
});

const tabs = computed(() => {
    const list = [
        { value: 'orders', label: terminology.term('orders', t('customers.recentOrders')) },
        { value: 'invoices', label: t('customers.recentInvoices') },
    ];
    if (customer.value?.payments_unavailable_reason === null) {
        list.push({ value: 'payments', label: t('customers.recentPayments') });
    }
    /*
     * Note ٣'s fourth tab: what this customer actually takes, across their invoices. Last,
     * because the three before it are documents and this one is a different kind of answer.
     *
     * `products.title`, the catalogue's own plural, rather than a label of this tab's own: the
     * registry renames it — retail's "Items", a services install's "Services" — and a second key
     * reading the same word would be a second thing to rename. §15, and the reason
     * `terminologyCoverage.test.mjs` enumerates the call sites.
     */
    list.push({ value: 'products', label: terminology.term('products', t('products.title')) });
    return list;
});

/*
 * The products tab fetches, so it is mounted on the first switch to it and then kept.
 *
 * `v-if` alone would discard the aggregation every time the reader looked at an invoice and came
 * back, and the aggregation is the expensive thing on this page. `v-show` alone would fetch it
 * for a reader who never opens the tab. The pair is the same lazy-on-first-use behaviour the
 * customer list gives its segmentation panel.
 */
const productsOpened = ref(false);
watch(tab, (next) => {
    if (next === 'products') productsOpened.value = true;
});

/*
 * Note ٣'s first request, and the whole of it: "بدي إذا ضغطت يظهرلي الفاتورة نفسها أو الطلب".
 *
 * Where a row leads. This page opens on `sales.view_customers`, and an order and an invoice each on a
 * right of their own, so the table asks of every row whether its reader has that page. For one who does
 * not, the row is a line of text.
 *
 * Payments are deliberately not linked. The owner said so in the same breath — "المدفوعات لا
 * مشكلة" — and `PaymentDetailPage` is reached from the payments list, which is where a reader who
 * wants one goes.
 */
const orderRowTo = (row) => `/orders/${row.id}`;
const invoiceRowTo = (row) => `/invoices/${row.id}`;

/** The word most of the papers carry is said once under them, and the column keeps to the ones that differ. */
const usualOrder = computed(() => theUsual((customer.value?.recent_orders ?? []).map((row) => row.state)));
const invoiceStanding = (row) => (row.is_credit_note ? t('invoices.creditNote') : t(`invoices.paymentStates.${row.payment_state}`, {}, row.payment_state));
const usualInvoice = computed(() => theUsual((customer.value?.recent_invoices ?? []).map(invoiceStanding)));
const orderState = (state) => t(`orders.states.${state}`, {}, state);

const orderColumns = computed(() => [
    { key: 'number', label: terminology.term('order', t('orders.number')), mono: true, primary: true },
    { key: 'date', label: t('orders.date'), nowrap: true },
    ...((customer.value?.recent_orders ?? []).some((row) => row.state !== usualOrder.value) ? [{ key: 'state', label: t('orders.state') }] : []),
    { key: 'amount_total', label: t('orders.amount'), align: 'end', numeric: true },
]);

/** What an empty cell of that column means, or what every one of them says. */
const usualSaid = computed(() => {
    if (tab.value === 'orders' && usualOrder.value) return t('customers.usually', { state: orderState(usualOrder.value) });
    if (tab.value === 'invoices' && usualInvoice.value) return t('customers.usually', { state: usualInvoice.value });

    return null;
});

const invoiceColumns = computed(() => [
    { key: 'number', label: t('invoices.number'), mono: true, primary: true },
    { key: 'invoice_date', label: t('invoices.date'), nowrap: true },
    { key: 'due_date', label: t('invoices.dueDate'), nowrap: true },
    ...((customer.value?.recent_invoices ?? []).some((row) => invoiceStanding(row) !== usualInvoice.value) ? [{ key: 'payment_state', label: t('invoices.paymentState') }] : []),
    { key: 'amount_total', label: t('invoices.total'), align: 'end', numeric: true },
    { key: 'amount_residual', label: t('invoices.outstanding'), align: 'end', numeric: true },
]);

const paymentColumns = computed(() => [
    { key: 'reference', label: t('customers.paymentReference'), mono: true, primary: true },
    { key: 'date', label: t('orders.date'), nowrap: true },
    { key: 'amount', label: t('orders.amount'), align: 'end', numeric: true },
]);

/** Somebody who may not see what customers owe is shown what this one ordered, and nothing is said about what is late. */
const seesBalance = computed(() => customer.value?.open_balance !== null && customer.value?.open_balance !== undefined);

/** What they are worth since the first order: beside the balance, because one alone hides half of the customer. */
const facts = computed(() => [
    ...(seesBalance.value ? [{ key: 'lifetimeRevenue', label: t('customers.lifetimeRevenue'), metric: lifetime.value.revenue }] : []),
    { key: 'lifetimeOrders', label: t('customers.lifetimeOrders'), metric: { state: 'ok', value: String(lifetime.value.orders ?? 0) }, kind: 'count' },
    { key: 'lastOrder', label: t('customers.lastOrder'), value: formatDate(lifetime.value.last_order_at, locale.value) },
]);

/** From the order to the cash, in the days chosen above. Each is the server's own figure, which can refuse to convert. */
const passed = computed(() => [
    { key: 'ordered', name: t('customers.periodRevenue'), metric: window.value.revenue, hue: 'violet' },
    { key: 'invoiced', name: t('customers.periodInvoiced'), metric: window.value.invoiced, hue: 'orchid' },
    { key: 'collected', name: t('customers.periodCollected'), metric: window.value.collected, hue: 'azure' },
]);

/* Why a figure of theirs is not known, and what one that is an estimate rests on, each once with the names it holds for. The head says its own reason. */
const unsaid = computed(() => {
    const words = { t, locale: locale.value };
    const owes = { name: t('customers.openBalance'), metric: customer.value.open_balance };
    const others = [{ name: t('customers.lifetimeRevenue'), metric: lifetime.value.revenue }, ...passed.value.filter(({ metric }) => metric)];

    return [...untoldOf(seesBalance.value ? others : others.slice(1), { ...words, least: 1 }).untold, ...basesOf([owes, ...others], words)];
});

/* That nothing is late and that they still order is said where both were counted, and by nobody who may not see what is owed. */
const isCalm = computed(() => waiting.value.length === 0 && customer.value.segment?.state === 'ok' && ageColumns.value.length > 0 && ageColumns.value.every(({ value }) => value !== null));

const whoTheyAre = computed(() => [
    { key: 'email', label: t('customers.email'), value: customer.value.email, isMark: true },
    { key: 'phone', label: t('customers.phone'), value: customer.value.phone, isMark: true },
    { key: 'vat', label: t('customers.vat'), value: customer.value.vat, isMark: true },
    { key: 'contacts', label: t('customers.contacts'), value: formatNumber(customer.value.contacts, { locale: locale.value, decimals: 0 }) },
    ...sourceFacts.value,
    { key: 'first', label: t('customers.firstOrder'), value: formatDate(lifetime.value.first_order_at, locale.value) },
]);

onMounted(load);
watch(() => filters.query, () => load(), { deep: true });
watch(() => route.params.id, () => load());
</script>

<template>
    <PageBody>
        <RecordAway v-if="blocked" kind="customer" :state="state" :error="error" page back="/customers" :list="t('customers.title')" @retry="load" />
        <StateBlock v-else-if="!customer" state="loading" page :rows="6" />

        <template v-else>
            <!--
                The record's own name is on the page, under what kind of thing it is, so the bar is left to say which
                register this record belongs to — which is what the frame falls back to when no page claims the slot.
                A head with no name would claim it with an empty heading, and the way back would go unsaid.
            -->
            <InBar place="scope">
                <ScopePill />
                <DateRangePill @open="filterOpen = true" />
            </InBar>

            <RecordHead
                hue="orchid"
                :kind="terminology.term('customer', t('customers.name'))"
                :name="customer.name"
                :under="formatFacts([customer.city, customer.country_name], locale) || null"
                :figure-label="t(seesBalance ? 'customers.openBalance' : 'customers.lifetimeRevenue')"
                :told="facts"
                :stands="176"
            >
                <template #figure><FigureText :metric="seesBalance ? customer.open_balance : lifetime.revenue" reason /></template>
                <template v-if="oldShare" #says>{{ oldShare }}</template>
                <template #standing><Passage :title="t('customers.inPeriod')" :period="periodSaid(window.range ?? meta?.range, t, locale)" :items="passed" /></template>
                <template #acts><AskButton kind="customer" :id="customer.id" :label="customer.name" /></template>
            </RecordHead>

            <Untold :groups="unsaid" />

            <TileGrid v-if="ageColumns.length || isCalm || waiting.length > 0">
                <Tile v-if="ageColumns.length" rank="lead" :title="t('customers.aging')" :wide="isCalm || waiting.length > 0 ? 8 : 12">
                    <Columns
                        v-model:at="atAge"
                        :items="ageColumns"
                        :is-time="false"
                        :zoom="false"
                        hue="coral"
                        :currency="agingCurrency"
                        :decimals="agingDecimals"
                        :label="t('customers.aging')"
                        :height="220"
                    />
                </Tile>
                <div v-if="isCalm || waiting.length > 0" class="waits" :style="{ '--of-twelve': ageColumns.length ? 4 : 12 }">
                    <NeedsYou :title="t('finance.needsYou')" :items="waiting" :nothing="t('customers.nothingWaits')">
                        <template v-if="lateShare !== null" #first="{ item }"><Hundred v-if="item.key === 'late'" class="waits__share" :value="lateShare" :across="20" :label="t('customers.shareOfBalance', { share: formatPercent(String(lateShare), { locale, decimals: 0 }) })" /></template>
                        <template #acts="{ item }"><OpenableLink v-if="item.to" class="waits__act" :to="item.to">{{ t('customers.openInvoices') }}</OpenableLink></template>
                    </NeedsYou>
                </div>
            </TileGrid>

            <TileGrid>
                <CustomerStanding
                    :segment="customer.segment"
                    :behaviour="customer.payment_behaviour"
                    :range-note="locale === 'ar' ? meta?.payment_behaviour_range_note_ar : meta?.payment_behaviour_range_note"
                />
            </TileGrid>

            <Sheet apart>
                <SheetPart :title="t('customers.activity')" flush>
                    <template #acts>
                        <SegmentedTabs v-model="tab" :options="tabs" :aria-label="t('customers.documents')" />
                    </template>

                <DataTable
                    v-if="tab === 'orders'"
                    :columns="orderColumns"
                    short
                    :rows="customer.recent_orders ?? []"
                    :empty-text="t('customers.noDocuments')"
                    :row-to="orderRowTo"
                >
                    <template #cell-date="{ row }">{{ formatDate(row.date, locale) }}</template>
                    <template #cell-state="{ row }">{{ row.state === usualOrder ? '' : orderState(row.state) }}</template>
                    <template #cell-amount_total="{ row }">
                        <FigureText :value="row.amount_total" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" />
                    </template>
                </DataTable>

                <DataTable
                    v-else-if="tab === 'invoices'"
                    :columns="invoiceColumns"
                    :rows="customer.recent_invoices ?? []"
                    :empty-text="t('customers.noDocuments')"
                    :row-to="invoiceRowTo"
                >
                    <template #cell-invoice_date="{ row }">{{ formatDate(row.invoice_date, locale) }}</template>
                    <template #cell-due_date="{ row }">{{ formatDate(row.due_date, locale) }}</template>
                    <!-- A credit note is no unpaid invoice: it says what it is, and not what its remainder would say. -->
                    <template #cell-payment_state="{ row }">{{ invoiceStanding(row) === usualInvoice ? '' : invoiceStanding(row) }}</template>
                    <template #cell-amount_total="{ row }">
                        <FigureText :value="documentAmount(row.amount_total, row.is_credit_note)" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" />
                    </template>
                    <template #cell-amount_residual="{ row }">
                        <FigureText :value="documentAmount(row.amount_residual, row.is_credit_note)" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" />
                    </template>
                </DataTable>

                <DataTable
                    v-else-if="tab === 'payments'"
                    :columns="paymentColumns"
                    short
                    :rows="customer.recent_payments ?? []"
                    :empty-text="t('customers.noDocuments')"
                >
                    <template #cell-date="{ row }">{{ formatDate(row.date, locale) }}</template>
                    <template #cell-amount="{ row }">
                        <FigureText :value="row.amount" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" />
                    </template>
                </DataTable>

                <div v-if="usualSaid" class="papers__usual"><NoteLine :notes="[usualSaid]" /></div>

                <!--
                    Kept mounted once opened, and hidden rather than destroyed, so that looking at
                    an invoice and coming back does not re-run the aggregation. It carries no card
                    of its own: it is this card's body while the tab is on it.
                -->
                <CustomerProductsPanel
                    v-if="productsOpened"
                    v-show="tab === 'products'"
                    :customer-id="String(customer.id)"
                />
                </SheetPart>

                <template #margin><SheetPart :title="t('records.reach')"><RecordFacts :facts="whoTheyAre" /></SheetPart></template>
            </Sheet>

            <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
        </template>
    </PageBody>
</template>

<style scoped>
/* The signal stands for what wants somebody here; what is now on a chart is bone. */
:deep(.tile) { --now: var(--bone); --on-now: var(--on-bone); --now-fill: var(--bone); }
/* What is noted here is read whole. */
:deep(.note__lines) { white-space: normal; }
.waits { container-type: inline-size; display: grid; min-width: 0; }
/* The block is large beside the ages, and its figure is as large as the block lets it be. */
.waits :deep(.needs__figure) { margin-block-start: var(--space-1); font-size: clamp(var(--type-5), 9.6cqi, var(--figure-lead)); line-height: var(--leading-tight); }
@media (min-width: 720px) { .waits { grid-column: 1 / -1; } }
@media (min-width: 1100px) { .waits { grid-column: span var(--of-twelve); } }
.waits__share { margin-block: var(--space-4); }
.waits__act { display: inline-flex; align-items: center; min-block-size: var(--frame-touch); padding-inline: var(--space-5); border-radius: var(--corner-pill); background: var(--on); color: var(--off); font-size: var(--type-1); font-weight: var(--weight-name); text-decoration: none; }
.papers__usual { padding: var(--space-3) var(--table-inset) var(--space-5); }
</style>
