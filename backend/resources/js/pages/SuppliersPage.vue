<script setup>
/*
 * Suppliers.
 *
 * One row is a commercial partner, so a distributor with three warehouses appears once,
 * named after the distributor. "Committed" is the value of confirmed purchase orders, not
 * money spent — said under the list, because an owner who reads it as spend concludes the
 * month cost roughly twice what it did, and nothing else on the screen would correct them.
 *
 * Committed and open payable are metrics rather than plain numbers: a supplier billing in two
 * currencies on a day with no rate on file has no honest total, and the cell says so instead
 * of showing a figure that is not true.
 *
 * It is a register of parties and not of papers, so it keeps its table: the reader is here to compare one supplier's
 * commitment and payable against another's, down a column. What it takes from the register pattern is the lead — how
 * many suppliers stand under the present period, said once, in the largest figure on the screen.
 *
 * It carries no row of narrowings and no exception beside the count: the endpoint offers neither a view nor a filter
 * that would make one, and a count this page worked out from the rows in hand would speak for the page and not for
 * the register. Where the server grows one, it belongs here.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import ColumnsMenu from '../components/records/ColumnsMenu.vue';
import NothingFound from '../components/records/NothingFound.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import FilterBar from '../components/legal/FilterBar.vue';
import Register from '../components/layout/Register.vue';
import UiField from '../components/UiField.vue';
import UiInput from '../components/UiInput.vue';
import HeadFigure from '../components/records/HeadFigure.vue';
import Lanes from '../components/records/Lanes.vue';
import Bubbles from '../components/marks/Bubbles.vue';
import Party from '../components/records/Party.vue';
import Tally from '../components/records/Tally.vue';
import DataTable from '../components/DataTable.vue';
import TablePager from '../components/TablePager.vue';
import MoneyText from '../components/MoneyText.vue';
import CompanyChip from '../components/CompanyChip.vue';
import { analytics, records } from '../api/endpoints.js';
import { formatDecimal } from '../lib/money.js';
import { inView } from '../lib/share.js';
import { useShownColumns } from '../composables/useShownColumns.js';
import { useCounted } from '../composables/useCounted.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useResource } from '../composables/useResource.js';
import { useComing } from '../composables/useComing.js';
import { useListQuery } from '../composables/useListQuery.js';
import { useCompanyChips } from '../composables/companyChips.js';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { inOneLine } from '../lib/bilingual.js';
import { useNarrow } from '../composables/useNarrow.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatNumber } from '../lib/format.js';
import { isAvailable, unavailableText } from '../lib/metric.js';

const filters = useFilterStore();
const auth = useAuthStore();
const { t, tn, locale } = useI18n();

const filterOpen = ref(false);

const { query, params, setPage, setPerPage, setSort, setFilter, isNarrowed, letAll } = useListQuery({
    defaults: { sort: 'committed', direction: 'desc' },
    onChange: () => load(),
});

const { data, state, load, blocked } = useResource((signal) =>
    records.suppliers({ ...filters.query, ...params() }, signal),
);

const rows = computed(() => data.value?.data ?? []);
const meta = computed(() => data.value?.meta ?? null);

/*
 * Every figure in these columns is converted to one reporting currency, so the currency is
 * named once in the heading rather than repeated on each row — without it the column is a
 * number with no unit, which is the one thing a finance screen may never be.
 */
const inCurrency = (label) => (meta.value?.currency
    ? t('app.inCurrency', { label, currency: meta.value.currency })
    : label);

/*
 * Over the list what is owed to all of them, the total of the finance page, and whom most is owed to: the first of the list as the server
 * sorts it by that. The table keeps to what was ordered. Somebody who may not see what is owed is shown whom most is ordered from.
 */
const first = useResource((signal) => records.suppliers({ ...filters.query, ...(auth.can('finance.view_payables') ? { sort: 'payable', per_page: 12 } : { sort: 'committed', per_page: 5 }), direction: 'desc' }, signal));
const most = computed(() => (first.data.value?.data ?? []).filter((row) => isAvailable(row.committed)).map((row) => ({ key: row.id, name: row.name, value: row.committed.value, to: `/suppliers/${row.id}` })));
const money = useResource((signal) => analytics.finance({ ...filters.query, range: 'this_year' }, signal));
const owed = computed(() => (auth.can('finance.view_payables') ? money.data.value?.data?.working_capital?.payables ?? null : null));
/** Who it is owed to, the largest first, as bodies of the size of what each is owed: whether it hangs on a few is seen before the table is read. */
/** Up to so many bubbles stand beside the count; only a crowd of them fills the whole width. */
const FEW = 12;
const bodies = computed(() => (owed.value ? (first.data.value?.data ?? []).filter((row) => isAvailable(row.open_payable) && Number(row.open_payable.value) > 0).map((row) => ({ key: row.id, name: row.name, value: row.open_payable.value, to: `/suppliers/${row.id}`, kind: 'rest' })) : []));
/** Whoever may see it is given the block in the matter of what is owed from the start, so that it does not change its colour as the answer comes. */
const isOwedTold = computed(() => auth.can('finance.view_payables') && (bodies.value.length > 1 || first.data.value === null || money.data.value === null));
const short = (value) => formatDecimal(String(value), { compact: true, decimals: 0, locale: locale.value });
const amountOf = (key) => (row) => (isAvailable(row[key]) ? row[key].value : null);
const committed = computed(() => inView(rows.value, amountOf('committed')));
const isComing = useComing(first, money);
const askOver = () => {
    first.load();
    if (auth.can('finance.view_payables')) money.load();
};

/*
 * Note 6's company label, on a list of identities rather than of documents.
 *
 * A supplier is not a row: it is `(Odoo account, commercial partner)`, and the endpoint sends
 * `company_ids` — every one of the owner's companies that has bought from it. So this column
 * can carry more than one chip, and that is the answer rather than a complication: "which of
 * my companies deal with this supplier" is the question, and a single-valued column would have
 * had to pick one of them.
 *
 * Only while the scope covers more than one company — see `composables/companyChips.js`.
 */
const { showCompanyChips } = useCompanyChips();

const columns = computed(() => {
    const list = [
        // `primary` pinned once a company column can follow it: `DataTable` otherwise takes
        // the first non-mono, non-numeric column as the heading of its phone card, and the
        // companies would displace the supplier's own name there.
        { key: 'name', label: t('suppliers.name'), sortable: true, primary: true },
        ...(showCompanyChips.value ? [{ key: 'company', label: t('recordSource.companies') }] : []),
        { key: 'orders', label: t('suppliers.orders'), sortable: true, align: 'end', numeric: true },
        { key: 'committed', label: inCurrency(t('suppliers.committed')), sortable: true, align: 'end', numeric: true, share: committed.value, hue: 'amber' },
    ];

    // Absent rather than empty without the permission: a column of dashes invites the owner
    // to ask why it is broken.
    if (auth.can('finance.view_payables')) {
        list.push({ key: 'payable', label: inCurrency(t('suppliers.openPayable')), sortable: true, align: 'end', numeric: true });
    }

    list.push({ key: 'last_order', label: t('suppliers.lastOrder'), sortable: true, nowrap: true });

    return list;
});
const choice = useShownColumns('suppliers', columns, () => meta.value?.sort);
/** On a phone a day without its heading would say nothing: it waits in the row that is opened. */
const isSmall = useNarrow('row');
const across = computed(() => (isSmall.value ? choice.shown.value.map((one) => (one.key === 'last_order' ? { ...one, prose: true } : one)) : choice.shown.value));

function onSort({ sort, direction }) {
    setSort({ sort, direction });
}

/** What is late at them: goods that were due in and have not come. It stands on the signal here and opens where they are listed. */
const LATE = '/deliveries?late=1&kind=incoming';
const router = useRouter();
const openable = useOpenable();
const counts = useCounted({ late: { to: LATE, ask: (signal) => records.deliveries({ late: 1, kind: 'incoming', per_page: 1, sort: 'scheduled', direction: 'asc' }, signal) } });
const lateIn = computed(() => (counts.of('late') === null ? null : { key: 'late', label: t('suppliers.lateIn'), held: counts.of('late'), lens: 'late', first: longest.value }));
const longest = computed(() => { const row = counts.first('late'); return row ? { name: row.partner?.name ?? row.number, note: tn('deliveries.daysLate', row.days_late ?? 0) } : null; });

onMounted(() => {
    load();
    counts.load();
    askOver();
});
watch(() => filters.query, () => { load(); askOver(); }, { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader :title="t('suppliers.title')" show-range @open-filters="filterOpen = true" />

        <Register
            :label="t('suppliers.title')"
            :noun="t('suppliers.title')"
            :held="meta?.total ?? null"
            :exception="lateIn"
            :coming="isComing"
            :hue="isOwedTold && meta?.total !== 0 ? 'coral' : 'ink'"
            :opening="isOwedTold && bodies.length > FEW ? 'across' : 'corner'"
            :drawn="isOwedTold ? inCurrency(t('suppliers.owedMost')) : (most.length ? inCurrency(t('records.orderedMost')) : null)"
            @lens="router.push(openable(LATE))"
        >
            <template v-if="bodies.length > 1" #drawing><Bubbles class="owed" :items="bodies" :label="inCurrency(t('suppliers.owedMost'))" :height="178" /></template>
            <template v-else-if="most.length" #drawing><Lanes :label="inCurrency(t('records.orderedMost'))" :items="most" :say="short" hue="amber" /></template>
            <template v-if="owed && (isOwedTold || most.length)" #second><HeadFigure :label="t('records.weOwe')" :metric="owed" /></template>

            <template #bar>
                <FilterBar>
                    <UiField :label="t('app.search')">
                        <UiInput
                            :model-value="query.search ?? ''"
                            :placeholder="t('suppliers.searchPlaceholder')"
                            type="search"
                            @update:model-value="setFilter('search', $event)"
                        />
                    </UiField>
                    <ColumnsMenu :choice="choice" />
                </FilterBar>
            </template>

            <DataTable
                :columns="across"
                :rows="rows"
                :sort="meta?.sort"
                :direction="meta?.direction"
                :loading="state === 'loading' && !rows.length"
                :state="state"
                :empty-text="t('suppliers.empty')"
                :row-to="(row) => `/suppliers/${row.id}`"
                @sort="onSort"
                @retry="load"
            >
                <template #nothing><NothingFound :narrowed="isNarrowed" :nothing="t('suppliers.empty')" @all="letAll" /></template>
                <template #cell-name="{ row }">
                    <!-- dir="auto" because a Latin company name in an Arabic table otherwise
                         has its trailing punctuation moved to the other end. -->
                    <Party :name="row.name" hue="amber" :round="!row.is_company" :under="inOneLine([row.is_company ? null : t('suppliers.individual'), row.city ?? row.country], locale) || null" />
                </template>
                <template #cell-company="{ row }">
                    <span class="companies">
                        <CompanyChip
                            v-for="id in row.company_ids ?? []"
                            :key="id"
                            :company-id="id"
                            size="sm"
                            :labelled="false"
                        />
                    </span>
                </template>
                <template #cell-orders="{ row }"><Tally :count="row.orders" hue="amber" /></template>
                <template #cell-committed="{ row }">
                    <MoneyText
                        v-if="isAvailable(row.committed)"
                        :value="row.committed.value"
                        :currency="row.committed.currency"
                        :decimals="row.committed.decimals ?? 3"
                        :show-currency="false"
                    />
                    <span v-else class="unavailable" :title="unavailableText(row.committed, t, locale)">—</span>
                </template>
                <template #cell-payable="{ row }">
                    <MoneyText
                        v-if="isAvailable(row.open_payable)"
                        :value="row.open_payable.value"
                        :currency="row.open_payable.currency"
                        :decimals="row.open_payable.decimals ?? 3"
                        :show-currency="false"
                    />
                    <span v-else class="unavailable" :title="unavailableText(row.open_payable, t, locale)">—</span>
                </template>
                <template #cell-last_order="{ row }">{{ formatDate(row.last_order_at, locale) }}</template>
            </DataTable>

            <template #foot>
                <TablePager rows :meta="meta" @page="setPage" @per-page="setPerPage" />
                <NoteLine class="under" :notes="[t('suppliers.scopeNote'), t('suppliers.committedNote')]" />
            </template>
        </Register>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
/* Several companies in one cell wrap rather than widen it: a supplier that sells to four of
   them would otherwise push the money columns off a narrow card. */
.companies {
    display: inline-flex;
    flex-wrap: wrap;
    gap: var(--space-1);
}
.under { padding-inline: var(--space-3); }
.unavailable {
    color: var(--text-muted);
    cursor: help;
}
</style>
