<script setup>
/*
 * Sales — how trade is going, and what is driving it.
 *
 * The page used to be seven equal tiles, a trend, and five fixed lists of the top five by
 * revenue. The tiles said nothing about which figure mattered, and the lists could not be
 * re-sorted, lengthened, ranked by anything but revenue, or opened. Section 16 asks for
 * rankings, drilldowns and heatmaps on the existing pages rather than new modules, and
 * section 9 for a ranking by any of the headline figures over any business dimension,
 * ordered by the figure or by how far it moved.
 *
 * So: revenue alone at the top with its change, the supporting figures on one line beneath
 * it, the trend, then one ranking panel that replaces all five lists and answers far more
 * than they did, then the calendar. Every figure on this page is the server's — nothing
 * here adds anything up.
 */
import { computed, onMounted, ref, watch, defineAsyncComponent } from 'vue';
import ClosedPart from '../components/ClosedPart.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import FreshnessBanners from '../components/FreshnessBanners.vue';
import FreshnessLine from '../components/FreshnessLine.vue';
import MetricNotes from '../components/MetricNotes.vue';
import UiCard from '../components/UiCard.vue';
import MoneyText from '../components/MoneyText.vue';
import ChangeBadge from '../components/ChangeBadge.vue';
import StateBlock from '../components/StateBlock.vue';
import RankingPanel from '../components/RankingPanel.vue';
import { analytics } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { emptyText, isAvailable, metricDecimals } from '../lib/metric.js';
import { formatNumber } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';

const TrendChart = defineAsyncComponent(() => import('../components/TrendChart.vue'));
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
const { t, locale } = useI18n();

const filterOpen = ref(false);
const { data, state, load, blocked } = useResource((signal) => analytics.sales(filters.query, signal));

const payload = computed(() => data.value?.data ?? null);
const totals = computed(() => payload.value?.totals ?? {});
const meta = computed(() => payload.value?.meta ?? null);

/* The headline is whichever figure the tax switch is showing, named for what it is. */
const headlineKey = computed(() => (filters.taxBasis === 'including_tax' ? 'including_tax' : 'excluding_tax'));
const headline = computed(() => totals.value[headlineKey.value] ?? null);
const movement = computed(() => payload.value?.comparison?.confirmed_orders ?? null);

/* The qualifying figures, in the order they read. A figure the server did not send is left out. */
const FACTS = ['order_count', 'average_order_value', 'units_sold', 'tax', 'open_quotations'];

const facts = computed(() =>
    FACTS.filter((key) => totals.value[key] !== undefined).map((key) => ({
        key,
        label: t(`sales.${key}`),
        metric: totals.value[key],
        money: ['average_order_value', 'tax', 'open_quotations'].includes(key),
    })),
);

/* What the chart is drawn in, said beside the chart rather than only in the page filter. */
const trendNote = computed(() => {
    const currency = payload.value?.trend?.total?.currency ?? meta.value?.currency ?? null;
    if (!currency) return null;
    return t('sales.trendNote', { currency, basis: t(`sales.${headlineKey.value}`) });
});

function count(metric) {
    return isAvailable(metric)
        ? formatNumber(metric.value, { locale: locale.value, decimals: metricDecimals(metric, 0) })
        : t('metric.unavailable');
}

onMounted(load);
watch(() => filters.query, () => load(), { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader :title="t('sales.title')" show-range @open-filters="filterOpen = true">
            <template #actions>
                <FreshnessLine :freshness="meta?.freshness" />
            </template>
        </PageHeader>

        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <StateBlock v-else-if="state === 'loading' && !payload" state="loading" :rows="6" />

        <template v-else>
            <FreshnessBanners :freshness="meta?.freshness" :demo-mode="auth.demoMode" />

            <section class="lede">
                <p class="t-label lede__label">{{ t(`sales.${headlineKey}`) }}</p>
                <p class="lede__figure num">
                    <MoneyText
                        :value="headline?.value"
                        :currency="headline?.currency"
                        :decimals="metricDecimals(headline, 2)"
                    />
                </p>
                <p v-if="movement?.percent" class="lede__change">
                    <ChangeBadge
                        :percent="movement.percent"
                        :direction="movement.direction"
                        :favourable="movement.favourable"
                    />
                    <span class="t-body-sm lede__against">{{ t('metric.vsPrevious') }}</span>
                </p>

                <dl v-if="facts.length" class="lede__facts">
                    <div v-for="fact in facts" :key="fact.key" class="lede__fact">
                        <dt class="t-body-sm">{{ fact.label }}</dt>
                        <dd class="num">
                            <MoneyText
                                v-if="fact.money"
                                :value="fact.metric?.value"
                                :currency="fact.metric?.currency"
                                :decimals="metricDecimals(fact.metric, 2)"
                            />
                            <template v-else>{{ count(fact.metric) }}</template>
                        </dd>
                    </div>
                </dl>

                <MetricNotes source="kpis" :metrics="['confirmed_orders', 'order_count', 'average_order_value', 'sales_tax']" />
            </section>

            <UiCard :title="t('dashboard.trend')">
                <TrendChart
                    v-if="payload?.trend?.points?.length"
                    :points="payload.trend.points"
                    :currency="payload.trend.total?.currency"
                    :decimals="payload.trend.total?.decimals ?? 2"
                    :grain="payload.trend.granularity"
                    :label="t('dashboard.trend')"
                />
                <StateBlock
                    v-else
                    state="empty"
                    :retryable="false"
                    :body="emptyText(payload?.trend?.total, t('table.noResults'), t, locale)"
                />
                <p v-if="trendNote" class="t-body-sm lede__note">{{ trendNote }}</p>

                <MetricNotes :metrics="['revenue']" />
            </UiCard>

            <ClosedPart part="analysis" />
            <RankingPanel
                v-if="!auth.closedPartOf('sales', 'analysis')"
                :dimensions="GROUPINGS"
                :metrics="RANKABLE"
                storage-key="premier.sales.ranking"
            />

            <CalendarHeatmap v-if="!auth.closedPartOf('sales', 'analysis')" metric="revenue" />

            <MetricNotes v-if="!auth.closedPartOf('sales', 'analysis')" class="page__notes" :metrics="RANKABLE" />
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
/* The ranking panel below sets its own card; this disclosure explains the metrics it offers. */
.page__notes {
    padding-inline: var(--space-4);
    border-block-start: 0;
}
.lede {
    background: var(--surface);
    border-radius: var(--radius-lg);
    padding: var(--space-5) var(--space-5);
}
.lede__label {
    margin: 0;
    color: var(--text-muted);
}
.lede__figure {
    margin: var(--space-1) 0 0;
    font-size: clamp(var(--type-5), 7vw, var(--type-6));
    line-height: var(--leading-tight);
    font-weight: 500;
    color: var(--text);
}
.lede__change {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-2);
    margin: var(--space-2) 0 0;
}
.lede__against {
    color: var(--text-muted);
}
.lede__note {
    margin: var(--space-2) 0 0;
    color: var(--text-subtle);
}
.lede__facts {
    display: flex;
    flex-wrap: wrap;
    gap: 0;
    margin: var(--space-4) 0 0;
    padding-top: var(--space-4);
    border-top: 1px solid var(--border);
}
.lede__fact {
    flex: 1 1 140px;
    min-width: 120px;
    padding-inline-end: var(--space-4);
}
.lede__fact + .lede__fact {
    border-inline-start: 1px solid var(--border);
    padding-inline-start: var(--space-4);
}
/*
 * On a phone the row wraps, and a rule drawn before every figure but the first then starts
 * a new line with a hairline hanging off its edge. Below the wrap the figures are spaced
 * instead of ruled.
 */
@media (max-width: 620px) {
    .lede__facts {
        gap: var(--space-3) var(--space-4);
    }
    .lede__fact {
        padding-inline-end: 0;
    }
    .lede__fact + .lede__fact {
        border-inline-start: 0;
        padding-inline-start: 0;
    }
}
.lede__facts dt {
    margin: 0 0 var(--space-1);
    color: var(--text-muted);
}
.lede__facts dd {
    margin: 0;
    font-size: var(--type-4);
    font-weight: 500;
    color: var(--text);
}
</style>
