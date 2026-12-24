<script setup>
/*
 * The executive overview.
 *
 * Composition: dark gradient hero carrying the single figure that matters, with the date
 * pill in the opposite corner, bleeding into a light sheet that holds everything else. The
 * honesty banners sit at the top of the sheet, where they cannot be scrolled past
 * accidentally.
 */
import { computed, onMounted, watch, ref, defineAsyncComponent } from 'vue';
import { useRouter } from 'vue-router';
import HeroPanel from '../components/HeroPanel.vue';
import SheetSurface from '../components/SheetSurface.vue';
import DateRangePill from '../components/DateRangePill.vue';
import ScopePill from '../components/ScopePill.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import FreshnessLine from '../components/FreshnessLine.vue';
import FreshnessBanners from '../components/FreshnessBanners.vue';
import MetricGrid from '../components/MetricGrid.vue';
import MetricTile from '../components/MetricTile.vue';
import MoneyText from '../components/MoneyText.vue';
import AskButton from '../components/AskButton.vue';
import ChangeBadge from '../components/ChangeBadge.vue';
import TargetCard from '../components/TargetCard.vue';
import MetricNotes from '../components/MetricNotes.vue';
import UiCard from '../components/UiCard.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import { analytics } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { scopeNaming } from '../lib/scope.js';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';
import { formatNumber } from '../lib/format.js';
import { emptyText } from '../lib/metric.js';

// ECharts is a third of the bundle. Loading it as its own chunk keeps the first paint of
// the dashboard — the figures, which is what the hero is for — ahead of the chart.
const TrendChart = defineAsyncComponent(() => import('../components/TrendChart.vue'));

const filters = useFilterStore();
const auth = useAuthStore();
const router = useRouter();
const { t, tn, locale } = useI18n();

const filterOpen = ref(false);
const { data, state, load, blocked } = useResource((signal) => analytics.dashboard(filters.query, signal));

const payload = computed(() => data.value?.data ?? null);
const headline = computed(() => payload.value?.headline ?? {});
const position = computed(() => payload.value?.position ?? {});
const meta = computed(() => payload.value?.meta ?? null);
const freshness = computed(() => meta.value?.freshness ?? null);
const hero = computed(() => headline.value.confirmed_orders ?? null);

/*
 * The scope of the answer, named.
 *
 * `!scope.length || scope.length === auth.companies.length` was one condition for two cases
 * and it is true when both sides are empty, so "no company is selected" was labelled "All
 * companies" — on the landing page, in the largest words on it, with "—" and "Nothing here
 * yet" underneath. `lib/scope.js` keeps them apart and is tested on its own.
 */
const naming = computed(() => scopeNaming(meta.value?.companies, auth.companies));

/** True where the scope is empty, which is a question nobody asked rather than an answer. */
const noCompanySelected = computed(() => payload.value !== null && naming.value.kind === 'none');

const companyLabel = computed(() => {
    // Whom it covers is for the answer to say, and until then its line stays empty.
    if (payload.value === null) return '\u00a0';

    const { kind, count, id } = naming.value;
    if (kind === 'none') return t('filters.noCompanySelected');
    if (kind === 'all') return t('filters.allCompanies');
    if (kind === 'one') {
        return auth.companies.find((company) => company.id === id)?.name ?? tn('filters.nCompanies', 1);
    }

    return tn('filters.nCompanies', count);
});

const headlineTiles = computed(() => [
    { key: 'order_count', kind: 'count', icon: 'orders', accent: 'brand', to: '/orders' },
    { key: 'average_order_value', kind: 'money', icon: 'average', accent: 'info' },
    { key: 'net_invoiced_sales', kind: 'money', icon: 'invoices', accent: 'brand', to: '/invoices' },
    { key: 'gross_profit', kind: 'money', icon: 'sales', accent: 'positive' },
    { key: 'net_profit', kind: 'money', icon: 'profit', accent: 'positive' },
    { key: 'collections', kind: 'money', icon: 'collections', accent: 'info' },
    { key: 'active_customers', kind: 'count', icon: 'customers', accent: 'warning' },
]);

/*
 * `metric` names the dictionary entry where it is spelled differently from the payload key. The
 * payload is this screen's own shape and the dictionary is the product's; mapping one to the
 * other here is presentation, and no explanation is restated — §29's rule is that a formula
 * shown must be the formula computed, and every word of both still comes from the server.
 */
const positionTiles = computed(() => [
    { key: 'receivables', icon: 'receivables', accent: 'warning' },
    { key: 'payables', icon: 'payables', accent: 'danger' },
    { key: 'cash', metric: 'cash_position', icon: 'cash', accent: 'positive' },
    { key: 'stock_value', icon: 'inventory', accent: 'brand' },
]);

onMounted(load);
watch(() => filters.query, () => load(), { deep: true });
</script>

<template>
    <div class="page">
        <!-- The figure is what the eye finds first. A program that reads aloud asks what page this is. -->
        <h1 class="sr-only">{{ t('nav.dashboard') }}</h1>
        <!--
            Not drawn at all when the figure behind it could not be fetched. A hero that keeps
            its label, its scope and its date pill while the number is missing reads as a
            figure the product failed to print, which is the one thing it must never look
            like; the refusal below is the page in that case.
        -->
        <HeroPanel v-if="!blocked">
            <div class="hero__top">
                <div>
                    <p class="t-overline hero__scope">{{ companyLabel }}</p>
                    <p class="t-overline hero__label">{{ t('dashboard.heroLabel') }}</p>
                </div>
                <div class="hero__controls">
                    <!--
                        The dashboard's own question, next to the period it is asked over.
                        This row is already where the scope of the figures is set, which makes
                        it the one place an "ask about this" belongs on this screen.
                    -->
                    <AskButton kind="dashboard" :label="t('nav.dashboard')" on-dark />
                    <!--
                        The scope sits beside the period because they are one question: these
                        figures, over this time, for these companies. The owner's own words
                        were that he reads numbers without knowing which company they belong
                        to, and this row is the only place on the screen that can answer him.

                        `companyLabel` below stays. It reports what the server's answer
                        actually covered, taken from `meta.companies`, and it is the only
                        thing on the page that can say no company is selected at all — which
                        a control that offers a choice cannot say about itself.
                    -->
                    <ScopePill on-dark />
                    <DateRangePill on-dark @open="filterOpen = true" />
                </div>
            </div>

            <div v-if="state === 'loading' && !payload" class="hero__skeleton">
                <div class="skeleton" style="height: 44px; width: 60%" />
                <div class="skeleton" style="height: 16px; width: 32%; margin-top: 10px" />
            </div>

            <!--
                Nothing is selected, so nothing was asked. The server says as much — every
                figure in the payload carries `no_company_in_scope` — and the hero says it
                in words instead of drawing the em dash of an unavailable figure under a
                heading claiming every company.
            -->
            <p v-else-if="noCompanySelected" class="t-body hero__unasked">
                {{ t('dashboard.noCompanySelectedBody') }}
            </p>

            <template v-else-if="hero">
                <p class="t-display hero__value">
                    <MoneyText :metric="hero.current" />
                </p>
                <div class="hero__meta">
                    <ChangeBadge
                        :percent="hero.percent"
                        :points="hero.points"
                        :direction="hero.direction"
                        :favourable="hero.favourable"
                        on-dark
                        show-label
                    />
                    <!-- A label and a figure, so the run reads as the label's language does.
                         `MoneyText` isolates the amount itself. -->
                    <span class="hero__previous figures">
                        {{ t('metric.previous') }}:
                        <MoneyText :metric="hero.previous" :show-currency="false" />
                    </span>
                </div>
                <FreshnessLine :freshness="freshness" on-dark />
            </template>
        </HeroPanel>

        <SheetSurface>
            <StateBlock v-if="blocked" :state="state" @retry="load" />
            <StateBlock v-else-if="!payload" state="loading" :rows="6" />

            <!--
                An empty scope is not an empty result. Every metric in this payload is
                unavailable for the reason `no_company_in_scope`, and the generic empty state
                said "No results" about a question that was never put — which reads as a
                measured nought across every company.
            -->
            <StateBlock
                v-else-if="noCompanySelected"
                state="empty"
                :title="t('filters.noCompanySelected')"
                :body="t('dashboard.noCompanySelectedBody')"
                :retryable="false"
            />

            <template v-else>
                <FreshnessBanners :freshness="freshness" :demo-mode="auth.demoMode" />

                <section>
                    <h2 class="t-h3 page__heading">{{ t('dashboard.headline') }}</h2>
                    <MetricGrid :columns="4">
                        <MetricTile
                            v-for="tile in headlineTiles"
                            :key="tile.key"
                            :label="t(`dashboard.${tile.key}`)"
                            :metric="headline[tile.key]?.current"
                            :percent="headline[tile.key]?.percent"
                            :points="headline[tile.key]?.points"
                            :direction="headline[tile.key]?.direction"
                            :favourable="headline[tile.key]?.favourable"
                            :kind="tile.kind"
                            :icon="tile.icon"
                            :accent="tile.accent"
                            :to="tile.to"
                            compact
                        />
                        <MetricTile
                            :label="t('dashboard.gross_margin_percent')"
                            :metric="payload?.margin?.gross_margin_percent"
                            kind="percent"
                            icon="percent"
                            accent="positive"
                        />
                    </MetricGrid>

                    <MetricNotes source="kpis" :metrics="[...headlineTiles.map((tile) => tile.metric ?? tile.key), 'gross_margin_percent']" />
                </section>

                <div class="page__split">
                    <UiCard :title="t('dashboard.trend')" padded>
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

                        <!--
                            `confirmed_orders`, not `net_invoiced_sales`. This series is
                            `SalesMetrics::trend()` — the untaxed total of sale orders, bucketed
                            by `date_order` — and the card used to publish the invoiced-revenue
                            derivation beneath it, which is the one conflation the dictionary's
                            own `confirmed_orders` caution warns against: "an order and the
                            invoice raised against it are the same money at two different
                            stages". The numbers were right; the sentence under them was not.
                        -->
                        <MetricNotes source="kpis" :metrics="['confirmed_orders']" />
                    </UiCard>

                    <TargetCard
                        :target="payload?.target"
                        :can-manage="auth.can('targets.manage') && auth.pageOf('targets') !== null"
                        @edit="router.push('/targets')"
                    />
                </div>

                <section>
                    <h2 class="t-h3 page__heading">{{ t('dashboard.position') }}</h2>
                    <MetricGrid :columns="4">
                        <MetricTile
                            v-for="tile in positionTiles"
                            :key="tile.key"
                            :label="t(`dashboard.${tile.key}`)"
                            :metric="position[tile.key]"
                            :icon="tile.icon"
                            :accent="tile.accent"
                            compact
                        />
                    </MetricGrid>

                    <MetricNotes source="kpis" :metrics="positionTiles.map((tile) => tile.metric ?? tile.key)" />
                </section>

                <UiCard v-if="payload?.customers" :title="t('dashboard.customers')">
                    <div class="customers">
                        <div v-for="key in ['new', 'returning', 'total']" :key="key" class="customers__item">
                            <p class="t-metric customers__value num">
                                {{ formatNumber(payload.customers[key]?.value, { locale }) }}
                            </p>
                            <p class="t-body-sm customers__label">
                                {{ t(`dashboard.${key === 'new' ? 'newCustomers' : key === 'returning' ? 'returningCustomers' : 'totalCustomers'}`) }}
                            </p>
                        </div>
                    </div>

                    <MetricNotes source="kpis" class="customers__notes" :metrics="['new_vs_returning']" />
                </UiCard>

                <p v-if="meta" class="t-body-sm page__footnote">
                    <StatusChip tone="neutral" :label="meta.reporting_currency" />
                    <StatusChip
                        tone="neutral"
                        :label="meta.tax_basis === 'including_tax' ? t('filters.includingTax') : t('filters.excludingTax')"
                    />
                    <router-link to="/definitions" class="page__link">{{ t('metric.howCalculated') }}</router-link>
                </p>
            </template>
        </SheetSurface>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </div>
</template>

<style scoped>
.hero__unasked {
    margin: 12px 0 0;
    color: var(--text-on-brand-muted);
    max-width: 52ch;
}

.page {
    display: flex;
    flex-direction: column;
}
.hero__top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-block-end: 18px;
}
.hero__controls {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: flex-end;
    gap: 0.5rem;
}

.hero__scope {
    margin: 0 0 4px;
    color: var(--text-on-brand-subtle);
}
.hero__label {
    margin: 0;
    color: var(--text-on-brand-muted);
}
.hero__value {
    margin: 0 0 8px;
    color: var(--text-on-brand);
}
/*
 * The currency code may drop below the digits when there is no room for both. The digits
 * themselves never break — a figure split across two lines is a figure read wrong — but the
 * code is a label, and a label on its own line is better than a page that scrolls sideways.
 */
.hero__value .money {
    flex-wrap: wrap;
}
/* The muted grey of a code is measured on a card, and this panel is dark in both themes. */
.hero__value :deep(.money__code) {
    color: inherit;
}
.hero__meta {
    display: flex;
    align-items: baseline;
    gap: 14px;
    flex-wrap: wrap;
    margin-block-end: 6px;
}
.hero__previous {
    font-size: 13px;
    color: var(--text-on-brand-muted);
    display: inline-flex;
    gap: 5px;
    align-items: baseline;
}
.hero__skeleton {
    opacity: 0.35;
}
.page__heading {
    margin: 0 0 10px;
}
.page__split {
    display: grid;
    gap: 16px;
    grid-template-columns: 1fr;
}
@media (min-width: 1000px) {
    .page__split {
        grid-template-columns: 1.6fr 1fr;
        align-items: start;
    }
}
.customers {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
}
.customers__item {
    text-align: center;
}
.customers__value {
    margin: 0;
}
.customers__label {
    margin: 2px 0 0;
    color: var(--text-muted);
}
/* The card is unpadded, so the disclosure brings its own inset. */
.customers__notes {
    padding-inline: 16px;
    padding-block-end: 12px;
}
.page__footnote {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    margin: 0;
    color: var(--text-muted);
}
.page__link {
    color: var(--brand-ink);
    font-weight: 600;
    text-decoration: none;
}
</style>
