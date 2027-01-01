<script setup>
/*
 * Sales: what was sold in these days and to whom, and what of it needs me?
 *
 * The page leads with what the confirmed orders come to, standing on the columns of their days, and beside it what
 * waits for somebody: the orders nobody has invoiced, the quotations nobody has answered, the goods that are late. Then
 * who and what it came from, in one ranking the reader asks anew, and beside that the days of the week it falls on.
 *
 * Every figure is the server's and nothing here adds anything up. A share (the one day that brought most, a weekday) is
 * the browser's, is printed as a share alone, and never as money.
 */
import { computed, onMounted, ref, watch, defineAsyncComponent } from 'vue';
import ClosedPart from '../components/ClosedPart.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import FreshnessBanners from '../components/FreshnessBanners.vue';
import FreshnessLine from '../components/FreshnessLine.vue';
import MetricNotes from '../components/MetricNotes.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import ChangeBadge from '../components/ChangeBadge.vue';
import StateBlock from '../components/StateBlock.vue';
import OpenableLink from '../components/legal/OpenableLink.vue';
import RankingPanel from '../components/RankingPanel.vue';
import PageComing from '../components/layout/PageComing.vue';
import LeadArea from '../components/layout/LeadArea.vue';
import DotCount from '../components/layout/DotCount.vue';
import NeedsYou from '../components/layout/NeedsYou.vue';
import Tile from '../components/layout/Tile.vue';
import TileGrid from '../components/layout/TileGrid.vue';
import Columns from '../components/charts/Columns.vue';
import FigureText from '../components/ui/FigureText.vue';
import { analytics, records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useCounted } from '../composables/useCounted.js';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { emptyText, isAvailable, unavailableText } from '../lib/metric.js';
import { basesOf } from '../lib/untold.js';
import { formatBucket, formatDate, formatList, formatNumber } from '../lib/format.js';
import { formatPercent, moneyDecimals } from '../lib/money.js';
import { periodSaid } from '../lib/periodSaid.js';
import { useI18n } from '../i18n/index.js';
import { inOneLine } from '../lib/bilingual.js';

const WeekShares = defineAsyncComponent(() => import('../components/WeekShares.vue'));
const CalendarHeatmap = defineAsyncComponent(() => import('../components/CalendarHeatmap.vue'));

/*
 * What a ranking on this page may be grouped by and ranked on. Both lists are filtered
 * against the server's own catalogues before anything is offered, so a dimension the
 * mirror cannot supply or a figure this reader may not see never reaches the picker.
 */
const GROUPINGS = [
    'customer', 'product', 'brand', 'category', 'salesperson',
    'sales_team', 'country', 'customer_state', 'city', 'customer_kind', 'company', 'warehouse', 'currency',
];

const RANKABLE = [
    'revenue', 'qty_delivered', 'order_count', 'customer_count', 'average_order_value',
    'gross_profit', 'margin_percent', 'average_selling_price', 'discount_amount',
    'returned_value', 'return_rate',
];

const filters = useFilterStore();
const auth = useAuthStore();
const { t, tn, locale } = useI18n();

const filterOpen = ref(false);
const { data, state, load, blocked } = useResource((signal) => analytics.sales(filters.query, signal));

const payload = computed(() => data.value?.data ?? null);
const totals = computed(() => payload.value?.totals ?? {});
const meta = computed(() => payload.value?.meta ?? null);

/* The headline is whichever figure the tax switch is showing, and the days and the basis it is of stand beside its name. */
const headlineKey = computed(() => (filters.taxBasis === 'including_tax' ? 'including_tax' : 'excluding_tax'));
const headline = computed(() => totals.value[headlineKey.value] ?? null);
const movement = computed(() => payload.value?.comparison?.confirmed_orders ?? null);
const about = computed(() => inOneLine([periodSaid(meta.value?.range, t, locale.value), t(`sales.${headlineKey.value}`)], locale.value));

/** What is quoted and not answered waits beside the lead; with nothing quoted it is said among the facts. */
const quoted = computed(() => totals.value.open_quotations ?? null);
const hasQuoted = computed(() => isAvailable(quoted.value) && Number(quoted.value.value) !== 0);

/* The qualifying figures, in the order they read. A figure the server did not send is left out. */
const FACTS = { order_count: 'count', average_order_value: 'money', units_sold: 'quantity', tax: 'money', open_quotations: 'money' };
const facts = computed(() => Object.entries(FACTS)
    .filter(([key]) => totals.value[key] !== undefined && !(key === 'open_quotations' && hasQuoted.value))
    .map(([key, kind]) => ({ key, label: t(`sales.${key}`), metric: totals.value[key], kind })));

/* ── The columns of its days ─────────────────────────────────────────────────────────────── */

const trend = computed(() => payload.value?.trend ?? null);
/** A bucket coarser than a week is no date. Naming it as one says that a whole month landed on its first day. */
const COARSE = ['month', 'quarter', 'year'];
const nameOf = (bucket) => (COARSE.includes(trend.value?.granularity) ? formatBucket(bucket, trend.value.granularity, locale.value, { long: true }) : formatDate(bucket, locale.value));
const columns = computed(() => (trend.value?.points ?? []).map(({ bucket, value }) => ({
    key: bucket,
    name: nameOf(bucket),
    short: formatBucket(bucket, trend.value.granularity ?? 'day', locale.value),
    value: Number.isFinite(Number(value ?? NaN)) ? value : null,
})));

/** The one that brought most: said under the figure where it brought a good part of all, because one order explains it. */
const most = computed(() => {
    const all = Number(headline.value?.value);
    const best = columns.value.reduce((top, one) => (one.value !== null && (top === null || Number(one.value) > Number(top.value)) ? one : top), null);
    const share = best === null || !(all > 0) ? 0 : (Number(best.value) / all) * 100;

    return columns.value.length >= 5 && share >= 20 && share <= 100 ? { name: best.name, share } : null;
});
/** Which column is asked about. */
const atDay = ref(null);
const finding = computed(() => (most.value === null ? null : t('sales.mostOnOne', { when: most.value.name, share: formatPercent(String(most.value.share), { locale: locale.value, decimals: 0 }) })));

/** The steps the server may send, each with its own sentence: a column of a month is not the revenue of a day. */
const STEPS = ['day', 'week', 'month', 'quarter', 'year'];
/** What the columns are in, and why a figure beside them is not there. */
const notes = computed(() => {
    const currency = trend.value?.total?.currency ?? meta.value?.currency ?? null;
    const units = totals.value.units_sold;

    return [
        currency ? t(`sales.trendNotes.${STEPS.includes(trend.value?.granularity) ? trend.value.granularity : 'day'}`, { currency, basis: t(`sales.${headlineKey.value}`) }) : null,
        units && !isAvailable(units) ? `${t('sales.units_sold')}: ${unavailableText(units, t, locale.value)}` : null,
        ...basesOf([{ name: t('sales.value'), metric: headline.value }, ...facts.value.map(({ label: name, metric }) => ({ name, metric }))], { t, locale: locale.value }).map(({ why, names }) => `${formatList(names, locale.value)}: ${why}`),
    ].filter(Boolean);
});

/* ── What waits ──────────────────────────────────────────────────────────────────────────── */

/** Each is a register's own exception, and leads to that register narrowed to it. */
const TO_INVOICE = '/orders?invoice_status=to%20invoice';
const LATE = '/deliveries?late=1';
const counts = useCounted({
    invoice: { to: TO_INVOICE, ask: (signal) => records.orders({ invoice_status: 'to invoice', per_page: 1, sort: 'date', direction: 'asc' }, signal) },
    late: { to: LATE, ask: (signal) => records.deliveries({ late: 1, per_page: 1 }, signal) },
});

/** The one that has waited longest is named, with whose it is and what it is worth. */
const oldest = computed(() => {
    const one = counts.first('invoice');

    return one === null ? null : { name: one.customer?.name ?? one.number, when: formatDate(one.date_order, locale.value), value: one.amount_total, currency: one.currency, decimals: moneyDecimals(one.currency_decimals), to: `/orders/${one.id}` };
});

const waiting = computed(() => [
    counts.of('invoice') > 0 ? { key: 'invoice', count: counts.of('invoice'), kind: t('orders.toInvoice'), figure: { metric: { state: 'ok', value: counts.of('invoice') }, kind: 'count' }, note: t('sales.waitsAnyDay'), to: TO_INVOICE } : null,
    counts.of('late') > 0 ? { key: 'late', count: counts.of('late'), hue: 'coral', kind: t('sales.lateGoods'), figure: { metric: { state: 'ok', value: counts.of('late') }, kind: 'count' }, note: t('sales.waitsAnyDay'), to: LATE } : null,
    hasQuoted.value ? { key: 'quoted', count: Number(quoted.value.meta?.records ?? 0), hue: 'orchid', kind: t('sales.open_quotations'), figure: { metric: quoted.value }, title: quoted.value.meta?.records ? tn('sales.quotations', quoted.value.meta.records, { n: formatNumber(quoted.value.meta.records, { locale: locale.value }) }) : null, note: t('orders.openQuotes'), press: t('orders.showDrafts'), to: '/orders?state=draft' } : null,
].filter(Boolean));

/** Something stands beside the lead: what waits, that nothing does, or what each day of the week carries. */
const isBeside = computed(() => waiting.value.length > 0 || counts.isAsking.value || counts.isKnown.value);

function loadAll() {
    load();
    counts.load();
}

/* A month of squares is a narrow drawing and stands beside the ranking; half a year of them takes a row of its own. */
/** What each day of the week carries stands beside the lead, under what waits; the calendar below works it out. */
const week = ref([]);
const isShort = computed(() => (meta.value?.range?.days ?? 0) <= 62);
const seesAnalysis = computed(() => !auth.closedPartOf('sales', 'analysis'));

onMounted(loadAll);
watch(() => filters.query, loadAll, { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader :title="t('sales.title')" show-range @open-filters="filterOpen = true">
            <template #actions>
                <FreshnessLine :freshness="meta?.freshness" />
            </template>
        </PageHeader>

        <PageComing v-if="blocked || (state === 'loading' && !payload)" :state="state" form="bay" :reach="60" :rows="[500, 262]" @retry="loadAll" />

        <template v-else>
            <FreshnessBanners :freshness="meta?.freshness" :demo-mode="auth.demoMode" />

            <!--
                What was sold takes the whole first window, on the columns of its days. What waits rises into its foot, one dot for
                each of them, and what else is under way stands beside it as blocks of its own matter.
            -->
            <LeadArea :label="t('sales.value')" :period="about" :metric="headline" :finding="finding" :facts="facts" facts-told :form="isBeside ? 'bay' : null" :reach="60" :rows="[500, 262]">
                <template v-if="movement?.percent" #change>
                    <ChangeBadge
                        :percent="movement.percent"
                        :direction="movement.direction"
                        :favourable="movement.favourable"
                    />
                    <span>{{ t('metric.vsPrevious') }}</span>
                    <span v-if="movement.previous">{{ t('metric.previous') }}: <FigureText :metric="movement.previous" :show-currency="false" /></span>
                </template>

                <Columns
                    v-if="columns.length"
                    v-model:at="atDay"
                    :items="columns"
                    :currency="trend.total?.currency"
                    :decimals="trend.total?.decimals ?? 2"
                    :label="t('dashboard.trend')"
                    :height="280"
                />
                <StateBlock
                    v-else
                    state="empty"
                    :retryable="false"
                    :body="emptyText(trend?.total, t('table.noResults'), t, locale)"
                />
                <NoteLine :notes="notes" />

                <!-- That nothing waits is said once everybody has answered, and not while one of them is still asked. -->
                <template v-if="isBeside" #beside="{ grips }">
                    <Tile v-if="waiting.length === 0 && counts.isAsking.value" :title="t('finance.needsYou')" loading />
                    <NeedsYou v-else :title="t('finance.needsYou')" :items="waiting" :nothing="t('sales.nothingWaits')" :grips="grips">
                        <template #first="{ item }">
                            <DotCount v-if="item.count" class="waits__dots" :count="item.count" :lines="9" />
                            <OpenableLink v-if="item.key === 'invoice' && oldest" class="waits__oldest" :to="oldest.to">
                                <span>{{ t('sales.waitsLongest') }}<small>{{ oldest.when }}</small></span>
                                <strong><bdi>{{ oldest.name }}</bdi><FigureText :value="oldest.value" :currency="oldest.currency" :decimals="oldest.decimals" /></strong>
                            </OpenableLink>
                        </template>
                        <template #acts="{ item }"><OpenableLink class="waits__act" :to="item.to">{{ item.press ?? t('sales.openThem') }}</OpenableLink></template>
                    </NeedsYou>
                </template>
                <template v-if="isBeside" #others>
                    <WeekShares v-if="week.length > 0" :week="week" />
                    <Tile v-for="one in waiting.slice(1)" :key="one.key" :title="one.kind" :hue="one.hue" :to="one.to">
                        <p class="also__figure big"><FigureText :metric="one.figure.metric" :kind="one.figure.kind ?? 'money'" /></p>
                        <p v-if="one.title ?? one.note" class="also__says">{{ one.title ?? one.note }}</p>
                        <!-- The figure holds those that were sent as well; what it opens lists the drafts alone. -->
                        <p v-if="one.press" class="also__says">{{ one.press }}</p>
                        <DotCount v-if="one.count" class="also__dots" large :count="one.count" :lines="9" />
                    </Tile>
                </template>
            </LeadArea>
            <MetricNotes source="kpis" :metrics="['confirmed_orders', 'order_count', 'average_order_value', 'sales_tax', 'revenue']" />

            <ClosedPart part="analysis" />
            <TileGrid v-if="seesAnalysis">
                <RankingPanel
                    :dimensions="GROUPINGS"
                    :metrics="RANKABLE"
                    storage-key="premier.sales.ranking"
                    :wide="isShort ? 8 : 12"
                >
                    <template #notes><MetricNotes :metrics="RANKABLE" /></template>
                </RankingPanel>

                <CalendarHeatmap metric="revenue" @week="week = $event" :wide="isShort ? 4 : 12" />
            </TileGrid>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.waits__act { display: inline-flex; align-items: center; min-block-size: var(--frame-touch); padding-inline: var(--space-5); border-radius: var(--corner-pill); background: var(--on); color: var(--off); font-size: var(--type-1); font-weight: var(--weight-name); text-decoration: none; }
.waits__oldest { display: grid; gap: var(--space-1); margin-block-start: var(--space-3); margin-block-end: var(--space-4); padding-block-start: var(--space-3); border-block-start: 1px solid currentcolor; color: inherit; font-size: var(--type-1); text-decoration: none; }
.waits__oldest > * { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-3); }
.waits__oldest small { font-size: inherit; }
.waits__oldest strong { font-weight: var(--weight-name); }
.waits__dots { margin-block: var(--space-4) auto; }
.also__figure { margin: 0; font-size: var(--type-5); }
.also__says { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.also__dots { margin-block-start: auto; padding-block-start: var(--space-3); }
</style>
