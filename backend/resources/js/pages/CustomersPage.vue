<script setup>
/*
 * Customers.
 *
 * One row is a commercial partner, so a hospital with three delivery addresses appears once,
 * named after the hospital. Revenue and open balance are converted to the reporting currency
 * through the same aggregator the dashboard uses, which is why they are metrics rather than
 * plain numbers: a customer who trades in two currencies on a day with no rate on file has
 * no honest total, and the cell says so instead of showing a figure that is not true.
 *
 * The list is scoped to the global period, like every analytics screen. A customer who
 * bought nothing in the selected period is not here — said plainly under the heading, so an
 * owner with three hundred customers who sees forty does not conclude the sync is broken.
 *
 * The second view is the segmentation, which deliberately does NOT follow the period: a
 * segment describes the customer, and "who are my champions" should not change meaning
 * because somebody narrowed the page to last week. It is a view of this page rather than a
 * module of its own, because it answers a question about the same list.
 *
 * It is a register of parties and not of papers, so it keeps its table: the reader is here to compare one customer's
 * ordered value and open balance against another's, down a column, and a list of two-line rows cannot be compared
 * down a column. What it takes from the register pattern is the lead — how many customers there are, how many of them
 * owe money, and the row of narrowings that used to be a dropdown nobody opened.
 */
import { computed, onMounted, ref, watch } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import FilterBar from '../components/legal/FilterBar.vue';
import UiField from '../components/UiField.vue';
import UiInput from '../components/UiInput.vue';
import Register from '../components/layout/Register.vue';
import DataTable from '../components/DataTable.vue';
import TablePager from '../components/TablePager.vue';
import MoneyText from '../components/MoneyText.vue';
import SegmentedTabs from '../components/SegmentedTabs.vue';
import CustomerSegments from '../components/CustomerSegments.vue';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useListQuery } from '../composables/useListQuery.js';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatNumber } from '../lib/format.js';
import { isAvailable, unavailableText } from '../lib/metric.js';

const filters = useFilterStore();
const auth = useAuthStore();
const { t, locale } = useI18n();

/*
 * What this business calls one of these — V3 §15. The singular heads the name column, which is
 * the word the orders and invoices lists already use; the plural heading above it keeps the
 * ordinary word, because the registry names a customer in the singular only and pluralising it
 * is guesswork rather than translation.
 */
const terminology = useTerminologyStore();
terminology.load();

const filterOpen = ref(false);
const view = ref('list');

const views = computed(() => [
    { value: 'list', label: t('segments.viewList') },
    { value: 'segments', label: t('segments.viewSegments') },
]);

const { query, params, setPage, setPerPage, setSort, setFilter } = useListQuery({
    defaults: { sort: 'revenue', direction: 'desc' },
    onChange: () => load(),
});

const { data, state, load, blocked } = useResource((signal) =>
    records.customers({ ...filters.query, ...params() }, signal),
);

const rows = computed(() => data.value?.data ?? []);

/*
 * Which customers: every one the mirror holds by default, not only those who ordered in the period — an owner who has
 * 300 customers must not see 2 because only 2 ordered this month.
 *
 * The seven the server offers stand as a row of pressable words rather than inside a dropdown: there are few enough to
 * read at once, and a reader who cannot see that "dormant" is on offer never asks for it. The sentence underneath says
 * what the chosen one means, in the server's own terms.
 */
const CUSTOMER_VIEWS = ['all', 'active', 'with_orders', 'with_invoices', 'outstanding', 'dormant', 'suppliers'];
const currentView = computed(() => query.view ?? 'all');
const lenses = computed(() => CUSTOMER_VIEWS.map((value) => ({ key: value, label: t(`customers.lenses.${value}`), held: value === 'dormant' ? gone.data.value?.meta?.total ?? null : null })));
const meta = computed(() => data.value?.meta ?? null);

/*
 * How many of them owe money: the same address under the view it already takes, asked for one row so only its count
 * comes back. It is asked outside the period, as that view is, so the figure does not change meaning when somebody
 * narrows the page to last week.
 */
const owing = useResource((signal) => records.customers({ view: 'outstanding', per_page: 1 }, signal));
const owingCount = computed(() => owing.data.value?.meta?.total ?? null);
/** And how many have stopped ordering, on the word that lists them. */
const gone = useResource((signal) => records.customers({ view: 'dormant', per_page: 1 }, signal));

/*
 * Loaded on first switch to the segments view and not before: an owner who only ever uses
 * the list should not pay for a scan of every customer's history on every visit.
 */
const segments = useResource((signal) => records.customerSegments({ company_id: filters.query.company_id }, signal));

watch(view, (next) => {
    if (next === 'segments' && segments.state.value === 'idle') segments.load();
});

/*
 * Every figure in these columns is converted to one reporting currency, so the currency is
 * named once in the heading rather than repeated on each row — without it the column is a
 * number with no unit, which is the one thing a finance screen may never be.
 */
/*
 * The sentence shown when the engine declined to rank the whole window.
 *
 * Column labels, not a new `sort.*` namespace: these are the same words the reader sees at the
 * top of the columns they clicked, so the sentence names the thing they actually pressed.
 */
const SORT_LABELS = { revenue: 'customers.revenue', balance: 'customers.openBalance', last_order: 'customers.lastOrder' };

const rankingRefused = computed(() => {
    const refusal = meta.value?.ranking;

    if (!refusal) return '';

    return t('customers.rankingRefused', {
        requested: t(SORT_LABELS[refusal.requested] ?? 'customers.revenue'),
        applied: t(SORT_LABELS[refusal.applied] ?? 'customers.lastOrder'),
        candidates: formatNumber(refusal.candidates, { locale, decimals: 0 }),
        ceiling: formatNumber(refusal.ceiling, { locale, decimals: 0 }),
    });
});

const inCurrency = (label) => (meta.value?.currency
    ? t('app.inCurrency', { label, currency: meta.value.currency })
    : label);

const columns = computed(() => {
    const list = [
        { key: 'name', label: terminology.term('customer', t('customers.name')), sortable: true },
        { key: 'city', label: t('customers.city') },
        { key: 'orders', label: terminology.term('orders', t('customers.orders')), sortable: true, align: 'end', numeric: true },
        { key: 'revenue', label: inCurrency(t('customers.revenue')), sortable: true, align: 'end', numeric: true },
    ];

    // The column is absent rather than empty without the permission: a column of dashes
    // invites the owner to ask why it is broken.
    if (auth.can('finance.view_receivables')) {
        list.push({ key: 'balance', label: inCurrency(t('customers.openBalance')), sortable: true, align: 'end', numeric: true });
    }

    list.push({ key: 'last_order', label: t('customers.lastOrder'), sortable: true, nowrap: true });

    return list;
});

/** DataTable sorts by column key; the API names two of them differently. */
const SORT_KEYS = { balance: 'balance', last_order: 'last_order' };

function onSort({ sort, direction }) {
    setSort({ sort: SORT_KEYS[sort] ?? sort, direction });
}

onMounted(() => {
    load();
    owing.load();
    gone.load();
});
watch(() => filters.query, () => load(), { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader
            :title="t('customers.title')"
            :show-range="view === 'list'"
            @open-filters="filterOpen = true"
        >
            <template #actions>
                <SegmentedTabs v-model="view" :options="views" :aria-label="t('customers.title')" />
            </template>
        </PageHeader>

        <CustomerSegments
            v-if="view === 'segments'"
            :data="segments.data.value?.data ?? null"
            :meta="segments.data.value?.meta ?? null"
            :loading="segments.isLoading.value"
            :blocked-state="segments.blocked.value ? segments.state.value : null"
            @retry="segments.load()"
        />

        <Register
            v-else
            :label="t('customers.title')"
            :noun="t('customers.title')"
            :held="meta?.total ?? null"
            :notes="[rankingRefused, t(`customers.viewNotes.${currentView}`)]"
            :exception="{ key: 'outstanding', label: t('customers.owing'), held: owingCount, lens: 'outstanding' }"
            :lenses="lenses"
            :on="currentView"
            @lens="(key) => setFilter('view', key === 'all' ? null : key)"
        >
            <template #bar>
                <FilterBar>
                    <UiField :label="t('app.search')">
                        <UiInput
                            :model-value="query.search ?? ''"
                            :placeholder="t('customers.searchPlaceholder')"
                            type="search"
                            @update:model-value="setFilter('search', $event)"
                        />
                    </UiField>
                </FilterBar>
            </template>

            <!--
                The sort arrow follows the order the rows are actually in, not the one asked
                for: a refused ranking that still points at the column it could not sort tells
                the reader the opposite of the note above the table.
            -->
            <DataTable
                :columns="columns"
                :rows="rows"
                :sort="meta?.ranking?.applied ?? meta?.sort"
                :direction="meta?.direction"
                :loading="state === 'loading' && !rows.length"
                :state="state"
                :empty-text="t('customers.empty')"
                :row-to="(row) => `/customers/${row.id}`"
                @sort="onSort"
                @retry="load"
            >
                <template #cell-name="{ row }">
                    <!-- dir="auto" because a Latin company name in an Arabic table otherwise
                         has its trailing punctuation moved to the other end: "AlNahda
                         Trading Co." renders as ".AlNahda Trading Co". -->
                    <span class="name" dir="auto">{{ row.name }}</span>
                    <span v-if="!row.is_company" class="name__kind">{{ t('customers.individual') }}</span>
                </template>
                <template #cell-city="{ row }">{{ row.city ?? row.country ?? '—' }}</template>
                <template #cell-orders="{ row }">{{ formatNumber(row.orders, { locale, decimals: 0 }) }}</template>
                <template #cell-revenue="{ row }">
                    <MoneyText
                        v-if="isAvailable(row.revenue)"
                        :value="row.revenue.value"
                        :currency="row.revenue.currency"
                        :decimals="row.revenue.decimals ?? 3"
                        :show-currency="false"
                    />
                    <span v-else class="unavailable" :title="unavailableText(row.revenue, t, locale)">—</span>
                </template>
                <template #cell-balance="{ row }">
                    <MoneyText
                        v-if="isAvailable(row.open_balance)"
                        :value="row.open_balance.value"
                        :currency="row.open_balance.currency"
                        :decimals="row.open_balance.decimals ?? 3"
                        :show-currency="false"
                    />
                    <span v-else class="unavailable" :title="unavailableText(row.open_balance, t, locale)">—</span>
                </template>
                <template #cell-last_order="{ row }">{{ formatDate(row.last_order_at, locale) }}</template>
            </DataTable>

            <template #foot>
                <TablePager :meta="meta" @page="setPage" @per-page="setPerPage" />
            </template>
        </Register>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.name { font-weight: 500; }
.name__kind {
    margin-inline-start: var(--space-2);
    font-size: var(--type-0);
    color: var(--text-muted);
}
.unavailable {
    color: var(--text-muted);
    cursor: help;
}
</style>
