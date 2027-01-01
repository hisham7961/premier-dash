<script setup>
/*
 * One supplier.
 *
 * The id in the URL is the Odoo commercial partner id, not a local key: the same distributor
 * must be one page whichever of the two companies bought from it.
 *
 * Four money figures, deliberately apart. Committed is what was ordered, billed is what the
 * supplier invoiced, paid is what left the bank, and the payable is what is still owed. An
 * owner opening this page is usually asking one of two questions — what have we ordered that
 * has not arrived, and what do we owe — so neither is left to arithmetic.
 *
 * The page leads with what we owe, standing on the columns of its ages, because it is the one with a date on it. Beside
 * it is what waits: what was ordered and has not come, the oldest of what is owed, and what came and was never billed,
 * each with the way to its papers. Then what passed in the days chosen above, from the order to the payment, and last
 * the papers themselves, with who they are in the margin.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import DotCount from '../components/layout/DotCount.vue';
import InBar from '../components/frame/InBar.vue';
import ScopePill from '../components/ScopePill.vue';
import DateRangePill from '../components/DateRangePill.vue';
import AskButton from '../components/AskButton.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import FigureText from '../components/ui/FigureText.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import Columns from '../components/charts/Columns.vue';
import OpenableLink from '../components/legal/OpenableLink.vue';
import RecordFacts from '../components/records/RecordFacts.vue';
import Passage from '../components/records/Passage.vue';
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
import { moneyDecimals } from '../lib/money.js';
import Untold from '../components/ui/Untold.vue';
import { basesOf, untoldOf } from '../lib/untold.js';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useAges } from '../composables/useAges.js';
import { useFilterStore } from '../stores/filters.js';
import { tabShown, useWindowName } from '../composables/useWindowName.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatFacts, formatList, formatNumber } from '../lib/format.js';
import { periodSaid } from '../lib/periodSaid.js';
import { theUsual } from '../lib/sameForAll.js';
import { isAvailable } from '../lib/metric.js';

const route = useRoute();
const filters = useFilterStore();
const { t, locale } = useI18n();

const filterOpen = ref(false);
const tab = ref('orders');

const { data, state, error, load, blocked } = useResource((signal) =>
    records.supplier(route.params.id, filters.query, signal),
);

const supplier = computed(() => data.value?.data ?? null);
const meta = computed(() => data.value?.meta ?? null);

/*
 * The window is called after the record, not after the register: the heading that used to name it is gone from the
 * frame, and a row of windows all reading "Suppliers" is a row nobody can tell apart.
 */
useWindowName(() => [tabShown.value, supplier.value?.name ?? null, t('suppliers.name')]);

// V3 §21–§25's source company and source connection, as a quiet line in the facts block.
// The rationale, and why the two names are compared on the server, is on OrderDetailPage.
const sourceFacts = computed(() => {
    const source = supplier.value?.source;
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
const lifetime = computed(() => supplier.value?.lifetime ?? {});
const period = computed(() => supplier.value?.window ?? {});
const open = computed(() => supplier.value?.open_commitments ?? {});
const { columns: ageColumns, oldest, at: atAge, share: oldShare, currency: agingCurrency, decimals: agingDecimals } = useAges(() => supplier.value?.aging, () => supplier.value?.open_payable);

const canSeePayables = computed(() => supplier.value?.payables_unavailable_reason === null);

/** Somebody who may not see what is owed to suppliers is shown what was ordered from this one, and nothing is said of its bills. */
const facts = computed(() => [
    ...(canSeePayables.value ? [{ key: 'lifetime', label: t('suppliers.lifetimeCommitted'), metric: lifetime.value.committed ?? null }] : []),
    { key: 'orders', label: t('suppliers.lifetimeOrders'), metric: { state: 'ok', value: String(lifetime.value.orders ?? 0) }, kind: 'count' },
    { key: 'last', label: t('suppliers.lastOrder'), value: formatDate(lifetime.value.last_order_at, locale.value) },
]);

const named = computed(() => encodeURIComponent(supplier.value.name));
const orders = (count) => t('suppliers.ordersAwaiting', { count: formatNumber(count ?? 0, { locale: locale.value, decimals: 0 }) });
/*
 * What waits about this supplier: what was ordered and has not come, what came and was never billed, and the oldest of
 * what is owed to them. The count of orders beside an amount is what makes it actionable: 400,000 across one order is a
 * conversation with one supplier, across forty it is a process.
 */
const waiting = computed(() => [
    (open.value.orders_awaiting_receipt ?? 0) > 0 ? { key: 'receipt', kind: t('suppliers.awaitingReceipt'), figure: { metric: open.value.awaiting_receipt }, title: orders(open.value.orders_awaiting_receipt), count: Number(open.value.orders_awaiting_receipt), to: `/purchase-orders?search=${named.value}` } : null,
    oldest.value ? { key: 'late', kind: `${t('suppliers.owed')} ${oldest.value.name}`, figure: { metric: oldest.value.metric }, to: `/invoices?move_type=in_invoice&overdue=1&search=${named.value}` } : null,
    (open.value.orders_awaiting_bill ?? 0) > 0 ? { key: 'bill', kind: t('suppliers.awaitingBill'), figure: { metric: open.value.awaiting_bill }, title: orders(open.value.orders_awaiting_bill), count: Number(open.value.orders_awaiting_bill), to: `/purchase-orders?invoice_status=${encodeURIComponent('to invoice')}&search=${named.value}` } : null,
].filter(Boolean));

/*
 * The money that hangs between them and us stands in three places: ordered and not come, come and not billed, billed and not paid. The first
 * of them that holds anything is on the signal, the second is a block of its own under it, and the third is the drawing of the ages, which
 * has the way to what is late in its corner. So the oldest amount is not said a third time in a line.
 */
const signal = computed(() => waiting.value.slice(0, 1));
const billed = computed(() => waiting.value.slice(1).find(({ key }) => key === 'bill') ?? null);
const lateWay = computed(() => (signal.value[0]?.key === 'late' ? null : waiting.value.find(({ key }) => key === 'late')?.to ?? null));

/** From the order to the payment, in the days chosen above. Each is the server's own figure, which can refuse to convert. */
const passed = computed(() => [
    { key: 'committed', name: t('suppliers.periodCommitted'), metric: period.value.committed, hue: 'amber' },
    { key: 'billed', name: t('suppliers.periodBilled'), metric: period.value.billed, hue: 'coral' },
    { key: 'paid', name: t('suppliers.periodPaid'), metric: period.value.paid, hue: 'azure' },
]);

/* Why a figure of theirs is not known, and what one that is an estimate rests on, each once with the names it holds for. The head says its own reason, and the note under it what a role may not see. */
const unsaid = computed(() => {
    const words = { t, locale: locale.value };
    const owed = { name: t('suppliers.openPayable'), metric: supplier.value.open_payable };
    const others = [{ name: t('suppliers.lifetimeCommitted'), metric: lifetime.value.committed }, ...passed.value.filter(({ metric }) => metric)];

    return [...untoldOf(canSeePayables.value ? others : others.slice(1), { ...words, least: 1 }).untold, ...basesOf([owed, ...others], words)];
});

/* None of their bills is late only where every age of what is owed was counted for this reader. */
const calm = computed(() => t(ageColumns.value.length > 0 && ageColumns.value.every(({ value }) => value !== null) ? 'suppliers.nothingWaits' : 'suppliers.nothingToArrive'));

const whoTheyAre = computed(() => [
    { key: 'email', label: t('suppliers.email'), value: supplier.value.email, isMark: true },
    { key: 'phone', label: t('suppliers.phone'), value: supplier.value.phone, isMark: true },
    { key: 'vat', label: t('suppliers.vat'), value: supplier.value.vat, isMark: true },
    { key: 'contacts', label: t('suppliers.contacts'), value: formatNumber(supplier.value.contacts, { locale: locale.value, decimals: 0 }) },
    ...sourceFacts.value,
    { key: 'first', label: t('suppliers.firstOrder'), value: formatDate(lifetime.value.first_order_at, locale.value) },
]);

const tabs = computed(() => {
    const list = [{ value: 'orders', label: t('suppliers.recentOrders') }];
    if (canSeePayables.value) {
        list.push({ value: 'bills', label: t('suppliers.recentBills') });
        list.push({ value: 'payments', label: t('suppliers.recentPayments') });
    }
    return list;
});

/** The word most of the papers carry is said once under them, and the column keeps to the ones that differ. */
const receiptOf = (row) => t(`purchases.receiptStates.${row.receipt_status}`, {}, row.receipt_status ?? '—');
const paidOf = (row) => t(`invoices.paymentStates.${row.payment_state}`, {}, row.payment_state);
const usualReceipt = computed(() => theUsual((supplier.value?.recent_orders ?? []).map(receiptOf)));
const usualPaid = computed(() => theUsual((supplier.value?.recent_bills ?? []).map(paidOf)));
const usualSaid = computed(() => {
    const state = { orders: usualReceipt.value, bills: usualPaid.value }[tab.value];

    return state ? t('customers.usually', { state }) : null;
});

const orderColumns = computed(() => [
    { key: 'number', label: t('purchases.number'), mono: true, primary: true },
    { key: 'date', label: t('purchases.date'), nowrap: true },
    ...((supplier.value?.recent_orders ?? []).some((row) => receiptOf(row) !== usualReceipt.value) ? [{ key: 'receipt_status', label: t('purchases.receiptStatus') }] : []),
    { key: 'amount_total', label: t('purchases.amount'), align: 'end', numeric: true },
]);

const billColumns = computed(() => [
    { key: 'number', label: t('invoices.number'), mono: true, primary: true },
    { key: 'invoice_date', label: t('invoices.date'), nowrap: true },
    { key: 'due_date', label: t('invoices.dueDate'), nowrap: true },
    ...((supplier.value?.recent_bills ?? []).some((row) => paidOf(row) !== usualPaid.value) ? [{ key: 'payment_state', label: t('invoices.paymentState') }] : []),
    { key: 'amount_total', label: t('invoices.total'), align: 'end', numeric: true },
    { key: 'amount_residual', label: t('invoices.outstanding'), align: 'end', numeric: true },
]);

const paymentColumns = computed(() => [
    { key: 'reference', label: t('customers.paymentReference'), mono: true, primary: true },
    { key: 'date', label: t('purchases.date'), nowrap: true },
    { key: 'amount', label: t('purchases.amount'), align: 'end', numeric: true },
]);

onMounted(load);
watch(() => filters.query, () => load(), { deep: true });
watch(() => route.params.id, () => load());
</script>

<template>
    <PageBody>
        <RecordAway v-if="blocked" kind="supplier" :state="state" :error="error" page back="/suppliers" :list="t('suppliers.title')" @retry="load" />
        <StateBlock v-else-if="!supplier" state="loading" page :rows="6" />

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
                hue="amber"
                :kind="t('suppliers.name')"
                :name="supplier.name"
                :under="formatFacts([supplier.city, supplier.country_name], locale) || null"
                :figure-label="t(canSeePayables ? 'suppliers.openPayable' : 'suppliers.lifetimeCommitted')"
                :told="facts"
                :stands="176"
            >
                <template #figure><FigureText :metric="canSeePayables ? supplier.open_payable : lifetime.committed" reason /></template>
                <template v-if="oldShare" #says>{{ oldShare }}</template>
                <template #standing><Passage :title="t('suppliers.inPeriod')" :period="periodSaid(period.range ?? meta?.range, t, locale)" :items="passed" /></template>
                <template #acts><AskButton kind="supplier" :id="supplier.id" :label="supplier.name" /></template>
            </RecordHead>

            <NoteLine class="note" :notes="[canSeePayables ? null : t('suppliers.payablesWithheld'), t('suppliers.committedNote')]" />
            <Untold :groups="unsaid" />

            <TileGrid>
                <Tile v-if="ageColumns.length" rank="lead" :title="t('suppliers.aging')" :wide="8" :to="lateWay">
                    <Columns
                        v-model:at="atAge"
                        :items="ageColumns"
                        :is-time="false"
                        :zoom="false"
                        hue="coral"
                        :currency="agingCurrency"
                        :decimals="agingDecimals"
                        :label="t('suppliers.aging')"
                        :height="220"
                    />
                </Tile>
                <div class="waits" :class="{ 'waits--alone': !ageColumns.length }" :style="{ '--of-twelve': ageColumns.length ? 4 : 12 }">
                    <NeedsYou :title="t('finance.needsYou')" :items="signal" :nothing="calm">
                        <template #first="{ item }"><DotCount v-if="item.count" class="waits__dots" :count="item.count" :lines="2" large /></template>
                        <template #acts="{ item }"><OpenableLink class="waits__act" :to="item.to">{{ t('sales.openThem') }}</OpenableLink></template>
                    </NeedsYou>
                    <Tile v-if="billed" :title="billed.kind" hue="amber" :to="billed.to">
                        <p class="billed big"><FigureText :metric="billed.figure.metric" /></p>
                        <p class="billed__says">{{ billed.title }}</p>
                    </Tile>
                </div>
            </TileGrid>

            <Sheet apart>
                <SheetPart :title="t('suppliers.documents')" flush>
                    <template #acts>
                        <SegmentedTabs v-model="tab" :options="tabs" :aria-label="t('suppliers.documents')" />
                    </template>

                <DataTable
                    v-if="tab === 'orders'"
                    :columns="orderColumns"
                    short
                    :rows="supplier.recent_orders ?? []"
                    :empty-text="t('suppliers.noDocuments')"
                    :row-to="(row) => `/purchase-orders/${row.id}`"
                >
                    <template #cell-date="{ row }">{{ formatDate(row.date, locale) }}</template>
                    <template #cell-receipt_status="{ row }">{{ receiptOf(row) === usualReceipt ? '' : receiptOf(row) }}</template>
                    <template #cell-amount_total="{ row }">
                        <FigureText :value="row.amount_total" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" />
                    </template>
                </DataTable>

                <DataTable
                    v-else-if="tab === 'bills'"
                    :columns="billColumns"
                    :rows="supplier.recent_bills ?? []"
                    :empty-text="t('suppliers.noDocuments')"
                >
                    <template #cell-invoice_date="{ row }">{{ formatDate(row.invoice_date, locale) }}</template>
                    <template #cell-due_date="{ row }">{{ formatDate(row.due_date, locale) }}</template>
                    <template #cell-payment_state="{ row }">{{ paidOf(row) === usualPaid ? '' : paidOf(row) }}</template>
                    <template #cell-amount_total="{ row }">
                        <FigureText :value="row.amount_total" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" />
                    </template>
                    <template #cell-amount_residual="{ row }">
                        <FigureText :value="row.amount_residual" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" />
                    </template>
                </DataTable>

                <DataTable
                    v-else
                    :columns="paymentColumns"
                    short
                    :rows="supplier.recent_payments ?? []"
                    :empty-text="t('suppliers.noDocuments')"
                >
                    <template #cell-date="{ row }">{{ formatDate(row.date, locale) }}</template>
                    <template #cell-amount="{ row }">
                        <FigureText :value="row.amount" :currency="row.currency" :decimals="moneyDecimals(row.currency_decimals)" />
                    </template>
                </DataTable>
                <div v-if="usualSaid" class="papers__usual"><NoteLine :notes="[usualSaid]" /></div>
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
.waits { container-type: inline-size; display: grid; grid-template-rows: minmax(0, 1fr) auto; gap: var(--frame-gap); min-width: 0; }
/* One under the other: what they span of the page's twelve does not hold in here. */
.waits > :deep(*) { grid-column: 1; }
.waits__dots { margin-block-start: var(--space-3); }
.billed { margin: 0; font-size: clamp(var(--type-4), 8cqi, var(--type-5)); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.billed__says { margin: var(--space-1) 0 0; font-size: var(--type-1); color: var(--text-2); }
/* The block is large beside the ages, and its figure is as large as the block lets it be. */
.waits :deep(.needs__figure) { margin-block-start: var(--space-1); font-size: clamp(var(--type-5), 9.6cqi, var(--figure-lead)); line-height: var(--leading-tight); }
@media (min-width: 720px) { .waits { grid-column: 1 / -1; } .waits--alone { grid-template: auto / repeat(auto-fit, minmax(320px, 1fr)); } .waits--alone > :deep(*) { grid-column: auto; } }
@media (min-width: 1100px) { .waits { grid-column: span var(--of-twelve); } }
.note { padding-inline: var(--space-5); }
.waits__act { color: inherit; font-weight: 500; text-decoration-line: underline; text-underline-offset: 4px; }
.papers__usual { padding: var(--space-3) var(--table-inset) var(--space-5); }
</style>
