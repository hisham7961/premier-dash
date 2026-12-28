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
import { isolateFigures } from '../components/figureText.js';
import Shoal from '../components/current/Shoal.vue';
import Ring from '../components/marks/Ring.vue';
import Tile from '../components/layout/Tile.vue';
import TileGrid from '../components/layout/TileGrid.vue';
import FigureText from '../components/ui/FigureText.vue';
import { useQuestion } from '../composables/useQuestion.js';
import { countryName } from '../lib/countries.js';
import { formatDecimal } from '../lib/money.js';
import Register from '../components/layout/Register.vue';
import DataTable from '../components/DataTable.vue';
import TablePager from '../components/TablePager.vue';
import MoneyText from '../components/MoneyText.vue';
import InBar from '../components/frame/InBar.vue';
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
 * The field: every customer the first hundred rows hold, where it stands by its own answers. How it pays is the habit the settled invoices show;
 * one with too few of them is not known, and is hatched. Without the right to see what is owed there is no field, and the register stands alone.
 */
const mayOwe = computed(() => auth.can('finance.view_receivables'));
const short = (value) => (value === null || value === undefined ? t('metric.unavailable') : formatDecimal(String(value), { compact: true, decimals: 0, locale: locale.value }));
const count = (value) => formatNumber(value, { locale: locale.value, decimals: 0 });
const crowd = useResource((signal) => records.customers({ ...filters.query, per_page: 100, sort: 'revenue', direction: 'desc' }, signal));
const habits = useResource((signal) => records.paymentBehaviour({}, signal));
const PAYS = [['on', 'teal', 'paysOn'], ['late', 'amber', 'paysLate'], ['very', 'coral', 'paysVery'], ['unknown', null, 'paysUnknown']];
const DAY = 86_400_000;
const bodies = computed(() => {
    const until = crowd.data.value?.meta?.range?.end;
    if (!until) return [];
    const known = new Map((habits.data.value?.data?.rows ?? []).map((row) => [row.id, Number(row.average_days)]));

    return (crowd.data.value?.data ?? []).filter((row) => row.last_order_at && isAvailable(row.open_balance) && isAvailable(row.revenue)).map((row) => {
        const days = Math.max(0, Math.round((Date.parse(until) - Date.parse(row.last_order_at.slice(0, 10))) / DAY));
        const late = known.get(row.id);
        const kind = late === undefined ? 'unknown' : late <= 0 ? 'on' : late <= 30 ? 'late' : 'very';

        return {
            key: row.id, name: row.name, along: days, up: row.open_balance.value, worth: row.revenue.value, kind, hue: PAYS.find(([one]) => one === kind)[1], to: `/customers/${row.id}`,
            facts: [
                { name: t('customers.revenue'), value: short(row.revenue.value) }, { name: t('current.ordersWord'), value: count(row.orders) },
                { name: t('current.axisOwes'), value: short(row.open_balance.value) },
                { name: t('current.lastOrder'), value: t('current.days', { n: count(days) }) },
                { name: t('current.pays'), value: t(`current.${PAYS.find(([one]) => one === kind)[2]}`) },
            ],
        };
    });
});
/** The field in one sentence, said only while every customer is in it. */
const tells = computed(() => {
    const all = crowd.data.value?.data ?? [];
    const total = crowd.data.value?.meta?.total ?? null;
    if (total === null || all.length !== total || all.some((row) => !isAvailable(row.open_balance))) return null;
    const [owe, held] = [all.filter((row) => Number(row.open_balance.value) > 0).length, all.filter((row) => Number(row.open_balance.value) < 0).length];

    return t(held > 0 ? 'current.balances' : 'current.balancesOnly', { owe: count(owe), held: count(held), n: count(total) });
});
const absent = computed(() => (crowd.data.value?.data ?? []).length - bodies.value.length);
const ways = computed(() => PAYS.map(([key, hue, word]) => ({ key, hue, name: t(`current.${word}`), held: bodies.value.filter(({ kind }) => kind === key).length })).filter(({ held }) => held > 0));
const nearWay = ref(null);
const top = computed(() => { const rows = (crowd.data.value?.data ?? []).filter((row) => isAvailable(row.revenue) && Number(row.revenue.value) > 0).slice(0, 8); const most = Number(rows[0]?.revenue.value ?? 1); return rows.map((row) => ({ key: row.id, name: row.name, value: row.revenue.value, share: Number(row.revenue.value) / most })); });

const debtors = computed(() => { const owed = [...bodies.value].filter(({ up }) => Number(up) > 0).sort((a, b) => Number(b.up) - Number(a.up)).slice(0, 12); return owed.map((one) => ({ key: one.key, name: one.name, value: one.up, share: Number(one.up) / Number(owed[0].up) })); });
const SEGMENT = { champions: 'violet', loyal: 'teal', new: 'aqua', promising: 'sky', needs_attention: 'amber', at_risk: 'orchid', cannot_lose: 'coral', lost: 'graphite', hibernating: 'graphite', dormant: 'graphite' };
const kinds = computed(() => (segments.data.value?.data?.segments ?? []).filter(({ customers }) => customers > 0).map((one, n) => ({ key: one.id, name: locale.value === 'ar' ? one.label_ar : one.label, value: one.customers, hue: SEGMENT[one.id] ?? ['azure', 'sky', 'orchid', 'graphite'][n % 4] })));
const nearKind = ref(null);

const lands = useQuestion(() => ({ metrics: ['invoiced_total', 'settled_amount', 'outstanding_balance'], dimensions: ['country'], limit: 6 }));
const countries = computed(() => { const rows = lands.rows.value.filter((row) => Number(row.metrics.invoiced_total?.value) > 0); const most = Math.max(1, ...rows.map((row) => Number(row.metrics.invoiced_total.value))); return rows.map((row) => ({ key: row.keys.country ?? 'none', name: row.keys.country ? countryName(row.keys.country, locale.value) : t('current.noCountry'), paid: row.metrics.settled_amount?.value ?? null, left: row.metrics.outstanding_balance?.value ?? null, paidShare: Number(row.metrics.settled_amount?.value ?? 0) / most, leftShare: Number(row.metrics.outstanding_balance?.value ?? 0) / most })); });
const most = (rows_, of) => Math.max(1, ...rows_.map((row) => Number(of(row)?.value ?? 0)));
const topRevenue = computed(() => most(rows.value, (row) => row.revenue));
const topOwed = computed(() => most(rows.value, (row) => row.open_balance));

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
    segments.load();
    if (mayOwe.value) { crowd.load(); habits.load(); }
});
watch(() => filters.query, () => { load(); if (mayOwe.value) crowd.load(); }, { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader
            :title="t('customers.title')"
            :show-range="view === 'list'"
            @open-filters="filterOpen = true"
        >
        </PageHeader>
        <InBar place="scope"><SegmentedTabs v-model="view" class="views" :options="views" :aria-label="t('customers.title')" /></InBar>

        <CustomerSegments
            v-if="view === 'segments'"
            :data="segments.data.value?.data ?? null"
            :meta="segments.data.value?.meta ?? null"
            :loading="segments.isLoading.value"
            :blocked-state="segments.blocked.value ? segments.state.value : null"
            @retry="segments.load()"
        />

        <TileGrid v-if="view !== 'segments' && bodies.length > 0">
            <Tile class="field" :title="t('current.field')" :period="(crowd.data.value?.meta?.total ?? 0) > 100 ? t('current.biggest', { shown: count(100), n: count(crowd.data.value.meta.total) }) : null" :wide="9" :tall="2" tint="teal">
                <template #acts>
                    <span v-for="one in ways" :key="one.key" class="way" :class="{ 'is-quiet': nearWay !== null && nearWay !== one.key }" @pointerenter="nearWay = one.key" @pointerleave="nearWay = null"><i :class="{ 'is-none': !one.hue }" :style="one.hue ? { '--a': `var(--${one.hue}-a)`, '--b': `var(--${one.hue}-b)` } : null" />{{ one.name }} <b class="num">{{ count(one.held) }}</b></span>
                </template>
                <p v-if="tells" class="field__tells">{{ isolateFigures(tells) }}</p>
                <Shoal :label="t('current.fieldNote')" :bodies="bodies" :say="short" :say-along="(n) => t('current.days', { n: count(n) })" :height="432" :off="nearWay === null ? [] : ways.map(({ key }) => key).filter((key) => key !== nearWay)">
                    <span class="field__axis field__axis--up">{{ t('current.axisOwes') }}</span><span class="field__axis field__axis--along">{{ t('current.axisLong') }}</span>
                </Shoal>
                <p class="field__note">{{ t('current.fieldNote') }}<template v-if="absent > 0">{{ ' ' }}{{ isolateFigures(t('current.outside', { n: count(absent) })) }}</template></p>
            </Tile>
            <article v-if="debtors.length" class="owe on-signal">
                <span class="owe__name">{{ t('current.mostOwed') }}</span>
                <router-link class="owe__first" :to="`/customers/${debtors[0].key}`"><strong class="num">{{ short(debtors[0].value) }}</strong><span dir="auto">{{ debtors[0].name }}</span></router-link>
                <ul><li v-for="one in debtors" :key="one.key" :title="one.name"><i :style="{ blockSize: `${one.share * 100}%` }" /></li></ul>
                <button type="button" class="owe__all" @click="setFilter('view', 'outstanding')">{{ t('current.openLens') }}<span aria-hidden="true">{{ locale === 'ar' ? '‹' : '›' }}</span></button>
            </article>
            <Tile v-if="kinds.length" :title="t('current.kinds')" :wide="3" tint="lime">
                <div class="kinds">
                    <Ring v-model:near="nearKind" :label="t('current.kinds')" :parts="kinds" :size="124" :thick="24"><b class="num kinds__mid">{{ count(kinds[0].value) }}</b><span>{{ kinds[0].name }}</span></Ring>
                    <ul><li v-for="one in kinds.slice(0, 6)" :key="one.key" :class="{ 'is-quiet': nearKind !== null && nearKind !== one.key }" @pointerenter="nearKind = one.key" @pointerleave="nearKind = null"><i :style="{ '--a': `var(--${one.hue}-hue)`, '--b': `var(--${one.hue}-hue)` }" /><span>{{ one.name }}</span><b class="num">{{ count(one.value) }}</b></li></ul>
                </div>
                <template #foot><button type="button" class="kinds__all" @click="view = 'segments'">{{ t('segments.viewSegments') }}</button></template>
            </Tile>
        </TileGrid>

        <TileGrid v-if="view !== 'segments' && bodies.length > 0">
            <Tile v-if="top.length" :title="t('current.top')" :period="t('customers.revenue')" :wide="5" tint="sky">
                <ol class="tops"><li v-for="one in top" :key="one.key"><router-link :to="`/customers/${one.key}`" dir="auto">{{ one.name }}</router-link><i aria-hidden="true"><i :style="{ inlineSize: `${one.share * 100}%` }" /></i><b class="num">{{ short(one.value) }}</b></li></ol>
            </Tile>
            <Tile v-if="countries.length" :title="t('current.byCountry')" :wide="4" tint="amber">
                <ul class="lands"><li v-for="one in countries" :key="one.key"><span>{{ one.name }}</span><small><b class="num">{{ short(one.paid) }}</b> / <b class="num">{{ short(one.left) }}</b></small><i aria-hidden="true"><i class="lands__paid" :style="{ inlineSize: `${one.paidShare * 100}%` }" /><i class="lands__left" :style="{ inlineSize: `${one.leftShare * 100}%` }" /></i></li></ul>
            </Tile>
            <Tile v-if="(gone.data.value?.meta?.total ?? null) !== null" class="still" rank="lead" :title="t('current.quietOnes')" :wide="3">
                <button type="button" class="still__go" @click="setFilter('view', 'dormant')"><strong class="num">{{ count(gone.data.value.meta.total) }}</strong><span>{{ t('customers.lenses.dormant') }}</span></button>
                <svg class="still__water" viewBox="0 0 260 90" preserveAspectRatio="none" aria-hidden="true"><path v-for="n in 6" :key="n" :d="`M0 ${20 + n * 10}Q32 ${20 + n * 10 - (7 - n) * 2} 65 ${20 + n * 10}T130 ${20 + n * 10}T195 ${20 + n * 10}T260 ${20 + n * 10}`" :style="{ opacity: 0.6 - n * 0.08 }" /></svg>
            </Tile>
        </TileGrid>

        <Register
            v-if="view !== 'segments'"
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
                    <span v-if="isAvailable(row.revenue)" class="cell" aria-hidden="true"><i :style="{ inlineSize: `${(Number(row.revenue.value) / topRevenue) * 100}%` }" /></span>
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
                    <span v-if="isAvailable(row.open_balance)" class="cell cell--owed" aria-hidden="true"><i :style="{ inlineSize: `${(Math.max(0, Number(row.open_balance.value)) / topOwed) * 100}%` }" /></span>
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
.field :deep(.tile__body) { display: flex; flex-direction: column; }
.field__tells { margin: -8px 0 12px; font-size: 23px; line-height: 1.25; font-weight: 700; letter-spacing: -0.015em; }
.field__note { margin: 8px 0 0; font-size: var(--type-0); color: var(--text-3); }
.field__axis { position: absolute; font-size: var(--type-0); font-weight: 600; color: var(--text-2); }
.field__axis--up { inset-block-start: 0; inset-inline-start: 0; }
.field__axis--along { inset-block-end: 24px; inset-inline-end: 4px; }
.way { display: inline-flex; align-items: center; gap: 6px; padding-inline: 6px; font-size: var(--type-0); color: var(--text-2); transition: opacity var(--time-base); }
.way i, .kinds li i { inline-size: 11px; block-size: 11px; border-radius: 99px; background: linear-gradient(180deg, var(--a), var(--b)); }
.way .is-none { background: repeating-linear-gradient(135deg, var(--sky-b) 0 1.5px, transparent 1.5px 4px); box-shadow: inset 0 0 0 1px var(--sky-b); }
.way b { color: var(--text); }
.is-quiet { opacity: 0.35; }
.owe { position: relative; display: flex; flex-direction: column; gap: 2px; padding: 16px 20px 12px; border-radius: 26px; box-shadow: inset 0 1px 0 rgb(255 255 255 / 0.5), 0 18px 34px rgb(200 70 30 / 0.24); }
.owe__name { align-self: start; padding: 2px 11px; border-radius: 99px; background: #260a02; color: #ffd9c9; font-size: var(--type-0); font-weight: 600; }
.owe strong { display: block; font-size: 58px; line-height: 1.05; font-weight: 750; letter-spacing: -0.05em; }
.owe__first { color: inherit; font-size: var(--type-2); font-weight: 600; text-decoration: none; }
.owe__first:hover span { text-decoration: underline; }
.owe ul { flex: 1 1 60px; display: flex; align-items: flex-end; gap: 5px; min-block-size: 54px; margin: 8px 0 10px; padding: 0; list-style: none; }
.owe li { flex: 1; display: flex; align-items: flex-end; block-size: 100%; }
.owe li i { inline-size: 100%; border-radius: 6px 6px 3px 3px; background: linear-gradient(180deg, #5c1c0c, #260a02); transform-origin: 50% 100%; }
.owe__all { display: flex; justify-content: space-between; padding: 8px 0 0; border: 0; border-block-start: 1px solid rgb(38 10 2 / 0.3); background: none; color: inherit; font: inherit; font-size: var(--type-1); font-weight: 600; cursor: pointer; }
.owe__all:hover { text-decoration: underline; }
.kinds { display: flex; align-items: center; gap: 14px; }
.kinds__mid { font-size: 25px; }
.kinds ul { flex: 1 1 0; display: grid; gap: 4px; min-width: 0; margin: 0; padding: 0; list-style: none; font-size: var(--type-0); color: var(--text-2); }
.kinds li { display: flex; align-items: center; gap: 6px; }
.kinds li i { flex: none; border-radius: 4px; }
.kinds li span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.kinds li b { margin-inline-start: auto; color: var(--text); }
.kinds__all { min-height: 28px; padding: 0; border: 0; background: none; color: var(--accent-ink); font: inherit; font-size: var(--type-0); font-weight: 600; cursor: pointer; }
.tops, .lands { display: grid; gap: 8px; margin: 0; padding: 0; list-style: none; font-size: var(--type-1); }
.tops li { display: grid; grid-template-columns: minmax(0, 32%) 1fr auto; align-items: center; gap: 12px; }
.tops a { overflow: hidden; color: var(--text); text-decoration: none; text-overflow: ellipsis; white-space: nowrap; text-align: start; }
.tops a:hover { text-decoration: underline; }
.tops i { block-size: 20px; border-radius: 7px; }
.tops i i { display: block; background: linear-gradient(180deg, var(--sky-a), var(--sky-b)); box-shadow: inset 0 2px 0 -0.5px var(--shine); }
.tops li:first-child i i { background: linear-gradient(180deg, var(--lime-a), var(--lime-b)); }
.lands li { display: grid; grid-template-columns: 1fr auto; gap: 3px 10px; font-size: var(--type-0); color: var(--text-2); }
.lands li > i { grid-column: 1 / -1; display: flex; gap: 2px; block-size: 14px; }
.lands i i { min-inline-size: 3px; border-radius: 4px; box-shadow: inset 0 2px 0 -0.5px var(--shine); }
.lands__paid { background: linear-gradient(180deg, var(--teal-a), var(--teal-b)); }
.lands__left { background: linear-gradient(180deg, var(--amber-a), var(--amber-b)); }
.lands small { font-size: var(--type-0); }
.lands b { color: var(--text); }
.still { overflow: hidden; }
.still__go { display: grid; padding: 0; border: 0; background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; }
.still__go strong { font-size: 76px; line-height: 1; font-weight: 750; letter-spacing: -0.05em; }
.still__go span { font-size: var(--type-1); color: var(--text-2); text-decoration: underline; text-underline-offset: 3px; }
.tile.still > :deep(.tile__body) .still__water { position: absolute; inset-inline: -20px; inset-block-end: -14px; inline-size: calc(100% + 40px); block-size: 96px; pointer-events: none; }
.still__water path { fill: none; stroke: #7ff0e0; stroke-width: 1.4; vector-effect: non-scaling-stroke; }
.cell { display: inline-block; inline-size: 92px; block-size: 9px; margin-inline-end: 12px; border-radius: 5px; background: color-mix(in srgb, var(--text) 6%, transparent); vertical-align: middle; }
.cell i { display: block; block-size: 100%; border-radius: 5px; background: linear-gradient(180deg, var(--teal-a), var(--teal-b)); }
.cell--owed i { background: linear-gradient(180deg, var(--amber-a), var(--amber-b)); }
@media (min-width: 1100px) { .owe { grid-column: span 3; } }
.name { font-weight: 600; }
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
