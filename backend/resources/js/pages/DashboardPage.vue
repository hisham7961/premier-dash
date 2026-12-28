<script setup>
/*
 * The main dashboard: what needs the owner now, and then how the business stands.
 *
 * Template T1. The first screen holds the figure of the day on the course it took, and beside it the matters the
 * engine itself found — the ones that were a page away on `/insights` and are the reason anybody opens a dashboard.
 * Under them the state: what was reached against what was planned, the headline figures as one dense list rather than
 * eight equal boxes, where the money stands, and who bought. `docs/design/pages/finance.md` says where each went.
 *
 * Nothing here works a figure out. Every amount, word and reason is the server's own.
 */
import { computed, onMounted, watch, ref } from 'vue';
import { useRouter } from 'vue-router';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import FreshnessLine from '../components/FreshnessLine.vue';
import FreshnessBanners from '../components/FreshnessBanners.vue';
import LeadArea from '../components/layout/LeadArea.vue';
import NeedsYou from '../components/layout/NeedsYou.vue';
import Sheet from '../components/layout/Sheet.vue';
import SheetPart from '../components/layout/SheetPart.vue';
import TileGrid from '../components/layout/TileGrid.vue';
import Tile from '../components/layout/Tile.vue';
import Columns from '../components/charts/Columns.vue';
import Bullet from '../components/charts/Bullet.vue';
import FigureText from '../components/ui/FigureText.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import ChangeBadge from '../components/ChangeBadge.vue';
import AskButton from '../components/AskButton.vue';
import MetricNotes from '../components/MetricNotes.vue';
import OpenableLink from '../components/legal/OpenableLink.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import { analytics, insights as insightsApi } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useOpenable } from '../composables/useOpenable.js';
import { scopeNaming } from '../lib/scope.js';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatNumber } from '../lib/format.js';
import { isAvailable } from '../lib/metric.js';

const filters = useFilterStore();
const auth = useAuthStore();
const router = useRouter();
const opens = useOpenable();
const { t, tn, locale } = useI18n();

const filterOpen = ref(false);
const { data, state, load, blocked } = useResource((signal) => analytics.dashboard(filters.query, signal));

const payload = computed(() => data.value?.data ?? null);
const headline = computed(() => payload.value?.headline ?? {});
const position = computed(() => payload.value?.position ?? {});
const meta = computed(() => payload.value?.meta ?? null);
const freshness = computed(() => meta.value?.freshness ?? null);
const hero = computed(() => headline.value.confirmed_orders ?? null);
const money = computed(() => ({ currency: meta.value?.reporting_currency ?? null, decimals: meta.value?.reporting_currency_decimals ?? 2 }));

/** The days the answer covers, in the words the period control uses, so the two never disagree. */
const period = computed(() => {
    const range = meta.value?.range ?? null;
    if (range === null) return null;
    if (range.preset && range.preset !== 'custom') return t(`range.${range.preset}`);

    return range.start && range.end ? `${formatDate(range.start, locale.value)} \u2013 ${formatDate(range.end, locale.value)}` : null;
});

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
    if (payload.value === null) return null;

    const { kind, count, id } = naming.value;
    if (kind === 'none') return t('filters.noCompanySelected');
    if (kind === 'all') return t('filters.allCompanies');
    if (kind === 'one') {
        return auth.companies.find((company) => company.id === id)?.name ?? tn('filters.nCompanies', 1);
    }

    return tn('filters.nCompanies', count);
});

/*
 * What the engine found in these same figures. It is the one thing on a dashboard that asks for a decision, and it
 * stood a page away on `/insights`. The same address answers both, with the same words, the same method and the same
 * way to the records: this page shows the first few and leads to the rest.
 */
const seesInsights = computed(() => auth.pageOf('insights') !== null);
const found = useResource((signal) => insightsApi.list(filters.query, signal));
const foundRows = computed(() => found.data.value?.data ?? []);

const waiting = computed(() => foundRows.value.slice(0, 5).map((one, index) => ({
    key: `${one.kind}:${one.subject ?? index}`,
    kind: t(`insights.severity.${one.severity}`, {}, one.severity),
    title: one.title,
    note: index === 0 ? one.body : null,
    isLate: one.severity === 'urgent',
    to: one.where?.route ? { path: one.where.route, query: { ...filters.query, ...(one.where.query ?? {}) } } : null,
})));

/*
 * The course of the figure that leads. `TrendChart` drew one thin line through daily sums, which joins days that have
 * nothing to do with each other; a day is a sum and a sum is a column.
 */
const course = computed(() => (payload.value?.trend?.points ?? []).map((point) => ({
    key: point.bucket,
    name: formatDate(point.bucket.slice(0, 10), locale.value),
    value: point.state === 'ok' ? point.value : null,
})));

/**
 * The headline figures as one list: name, figure, how it moved. Eight tiles of equal weight said that none of them
 * mattered more than another; a list says the same figures and takes a third of the room.
 */
const HEADLINE = [
    { key: 'order_count', kind: 'count', to: '/orders' },
    { key: 'average_order_value', kind: 'money' },
    { key: 'net_invoiced_sales', kind: 'money', to: '/invoices' },
    { key: 'gross_profit', kind: 'money' },
    { key: 'net_profit', kind: 'money' },
    { key: 'collections', kind: 'money' },
    { key: 'active_customers', kind: 'count', to: '/customers' },
];

const figures = computed(() => [
    ...HEADLINE.map((one) => ({ ...one, label: t(`dashboard.${one.key}`), change: headline.value[one.key] ?? null, metric: headline.value[one.key]?.current ?? null })),
    { key: 'gross_margin_percent', kind: 'percent', label: t('dashboard.gross_margin_percent'), change: null, metric: payload.value?.margin?.gross_margin_percent ?? null },
]);

const POSITION = [
    { key: 'receivables', metric: 'receivables', to: '/invoices' },
    { key: 'payables', metric: 'payables' },
    { key: 'cash', metric: 'cash_position' },
    { key: 'stock_value', metric: 'stock_value', to: '/stock' },
];

const standing = computed(() => POSITION.map((one) => ({ ...one, label: t(`dashboard.${one.key}`), value: position.value[one.key] ?? null })));

/*
 * What was reached against what was planned, drawn so that the plan has a mark of its own: a target reached four
 * times over used to be a full bar and no more, which says the same as one reached exactly.
 */
const targets = computed(() => {
    const each = payload.value?.target?.by_metric?.length ? payload.value.target.by_metric : [payload.value?.target];

    return each
        .filter((one) => one && (one.metric_key || isAvailable(one.target)))
        .map((one) => ({
            key: one.metric_key ?? 'target',
            name: (locale.value === 'ar' ? one.metric_label_ar : one.metric_label) || t('targets.target'),
            value: one.achieved?.value ?? null,
            plan: one.target?.value ?? null,
            note: one.period?.days_total
                ? tn('targets.daysElapsed', one.period.days_total, { elapsed: formatNumber(one.period.days_elapsed, { locale: locale.value, decimals: 0 }), total: formatNumber(one.period.days_total, { locale: locale.value, decimals: 0 }) })
                : null,
        }));
});

const maySetTargets = computed(() => auth.can('targets.manage') && auth.pageOf('targets') !== null);

const customers = computed(() => ['new', 'returning', 'total'].map((key) => ({
    key,
    label: t(`dashboard.${key === 'new' ? 'newCustomers' : key === 'returning' ? 'returningCustomers' : 'totalCustomers'}`),
    metric: payload.value?.customers?.[key] ?? null,
})));

onMounted(() => {
    load();
    if (seesInsights.value) found.load();
});

watch(() => filters.query, () => {
    load();
    if (seesInsights.value) found.load();
}, { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader :title="t('nav.dashboard')" show-range @open-filters="filterOpen = true">
            <template #actions>
                <FreshnessLine :freshness="freshness" />
            </template>
        </PageHeader>

        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <StateBlock v-else-if="state === 'loading' && !payload" state="loading" :rows="6" />

        <!--
            An empty scope is not an empty result. Every metric in this payload is unavailable for the reason
            `no_company_in_scope`, and a generic empty state said "No results" about a question that was never put,
            which reads as a measured nought across every company.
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

            <LeadArea
                :label="t('dashboard.heroLabel')"
                :period="period"
                :metric="hero?.current"
                :facts="[
                    { key: 'profit', label: t('dashboard.net_profit'), metric: headline.net_profit?.current },
                    { key: 'cash', label: t('dashboard.cash'), metric: position.cash },
                    { key: 'owed', label: t('dashboard.receivables'), metric: position.receivables },
                ]"
            >
                <template #acts>
                    <!-- The dashboard's own question, beside the figure it is asked about. -->
                    <AskButton kind="dashboard" :label="t('nav.dashboard')" />
                </template>

                <template #change>
                    <ChangeBadge
                        v-if="hero"
                        :percent="hero.percent"
                        :points="hero.points"
                        :direction="hero.direction"
                        :favourable="hero.favourable"
                        show-label
                    />
                    <span v-if="hero?.previous" class="lead__before">
                        {{ t('metric.previous') }}: <FigureText :metric="hero.previous" :show-currency="false" />
                    </span>
                    <span v-if="companyLabel" class="lead__scope"><bdi>{{ companyLabel }}</bdi></span>
                </template>

                <Columns
                    v-if="course.length"
                    :items="course"
                    :currency="payload?.trend?.total?.currency ?? money.currency"
                    :decimals="payload?.trend?.total?.decimals ?? money.decimals"
                    :label="t('dashboard.trend')"
                    :height="190"
                />
                <!--
                    The series is `SalesMetrics::trend()`, the untaxed total of sale orders by the day they were
                    ordered. Its derivation stands with it and not in the list below, because an order and the invoice
                    raised against it are the same money at two different stages.
                -->
                <MetricNotes v-if="course.length" source="kpis" :metrics="['confirmed_orders']" />

                <template #beside>
                    <NeedsYou
                        v-if="seesInsights"
                        :title="t('insights.title')"
                        :items="waiting"
                        :nothing="t('insights.quietTitle')"
                        :more="{ label: t('insights.title'), to: '/insights' }"
                    />
                </template>
            </LeadArea>

            <TileGrid>
                <!--
                    What was reached against what was planned. `Bullet` draws the plan as a mark, so four times the
                    plan is seen as four times the plan and not as a bar that has run out of room.
                -->
                <Tile :title="t('targets.title')" :wide="7" :to="maySetTargets ? '/targets' : null">
                    <Bullet
                        v-if="targets.length"
                        :items="targets"
                        :currency="money.currency"
                        :decimals="money.decimals"
                        :label="t('targets.title')"
                        :plan-name="t('targets.target')"
                        :height="targets.length > 1 ? 200 : 120"
                    />
                    <StateBlock v-else state="empty" depth="line" :body="t('targets.empty')" :retryable="false">
                        <OpenableLink v-if="maySetTargets" to="/targets">{{ t('targets.setTarget') }}</OpenableLink>
                    </StateBlock>
                </Tile>

                <!-- Who bought: three counts, and the one that is worth a glance is how many were new. -->
                <Tile :title="t('dashboard.customers')" :wide="5" to="/customers">
                    <dl class="count">
                        <div v-for="one in customers" :key="one.key">
                            <dt>{{ one.label }}</dt>
                            <dd class="figure-column"><FigureText :metric="one.metric" kind="count" reason /></dd>
                        </div>
                    </dl>
                    <template #foot>
                        <MetricNotes source="kpis" :metrics="['new_vs_returning']" />
                    </template>
                </Tile>
            </TileGrid>

            <Sheet :title="t('dashboard.headline')" :period="period">
                <SheetPart flush>
                    <table class="figures">
                        <tbody>
                            <tr v-for="one in figures" :key="one.key">
                                <th scope="row">
                                    <component :is="one.to && opens(one.to) ? 'router-link' : 'span'" :to="one.to && opens(one.to) ? opens(one.to) : undefined">{{ one.label }}</component>
                                </th>
                                <td class="figures__value"><FigureText :metric="one.metric" :kind="one.kind" reason /></td>
                                <td class="figures__move">
                                    <ChangeBadge
                                        v-if="one.change"
                                        :percent="one.change.percent"
                                        :points="one.change.points"
                                        :direction="one.change.direction"
                                        :favourable="one.change.favourable"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </SheetPart>

                <SheetPart :title="t('dashboard.position')">
                    <dl class="count count--wide">
                        <div v-for="one in standing" :key="one.key">
                            <dt>
                                <component :is="one.to && opens(one.to) ? 'router-link' : 'span'" :to="one.to && opens(one.to) ? opens(one.to) : undefined">{{ one.label }}</component>
                            </dt>
                            <dd class="figure-column"><FigureText :metric="one.value" reason /></dd>
                        </div>
                    </dl>
                </SheetPart>

                <SheetPart>
                    <MetricNotes
                        source="kpis"
                        :metrics="[...HEADLINE.map((one) => one.key), 'gross_margin_percent', ...POSITION.map((one) => one.metric)]"
                    />
                </SheetPart>
            </Sheet>

            <p v-if="meta" class="t-body-sm page__footnote">
                <StatusChip tone="neutral" :label="meta.reporting_currency" />
                <StatusChip
                    tone="neutral"
                    :label="meta.tax_basis === 'including_tax' ? t('filters.includingTax') : t('filters.excludingTax')"
                />
                <router-link to="/definitions" class="page__link">{{ t('metric.howCalculated') }}</router-link>
            </p>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.lead__before,
.lead__scope { font-size: var(--type-1); color: var(--text-2); }

.count {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
    gap: var(--space-4) var(--space-5);
    margin: 0;
}
.count--wide { grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: var(--space-5) var(--space-6); }
.count div { display: flex; flex-direction: column; gap: var(--space-1); min-width: 0; }
.count dt { font-size: var(--type-1); color: var(--text-2); }
.count dd { margin: 0; font-size: var(--type-4); font-weight: 400; }
.count :is(dt, th) a { color: inherit; text-decoration-line: underline; }

/*
 * The table stops short of the sheet's full width. With a rule under every row the eye was carried the 1,100px from
 * a name to its figure; without one, the two have to sit inside a single span of the eye, so the panel holds them to
 * about sixty characters and the rest of the sheet is quiet.
 */
.figures { inline-size: 100%; max-inline-size: 48rem; border-collapse: collapse; }
/*
 * No rule between two figures: the name keeps the start and the figure the end, and the room above and below a row
 * holds it apart from the next. A panel is not ruled paper (SYSTEM.md, 28 December).
 */
.figures :is(th, td) { padding-block: 0; block-size: 48px; text-align: start; font-weight: 400; vertical-align: middle; }
.figures th { color: var(--text-2); }
.figures th a { color: inherit; text-decoration-line: underline; }
.figures th { inline-size: 100%; }
.figures__value { text-align: end; font-weight: 500; white-space: nowrap; inline-size: 1%; padding-inline-start: var(--space-5); }
.figures__move { text-align: start; inline-size: 1%; white-space: nowrap; padding-inline-start: var(--space-4); }

.page__footnote {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    flex-wrap: wrap;
    margin: 0;
    color: var(--text-2);
}
.page__link { color: var(--text); font-weight: 500; text-decoration-line: underline; }
</style>
