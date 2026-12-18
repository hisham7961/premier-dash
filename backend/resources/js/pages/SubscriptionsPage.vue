<script setup>
/*
 * Subscription Intelligence — V3 §17.
 *
 * The screen has one unusual obligation and the whole layout is arranged around it. Odoo keeps
 * no history of what a subscription was worth: it holds today's amount and overwrites it. Every
 * figure here that compares two moments — expansion, contraction, churn, retention, a cohort —
 * exists only because this platform wrote down what it saw on the days it synchronised.
 *
 * So coverage is not a footnote on this page. It is stated at the top, before any movement
 * figure, because a reader who sees "churn 0%" without knowing the observations start three
 * weeks ago has been told something false by a true number. `SubscriptionCoverage` gives four
 * states and this page shows them all: covered, partial, not covered, and not observing.
 *
 * The recurring figures themselves — MRR, ARR, active subscriptions — are snapshots of today
 * and are labelled as such. They come from the metric registry through the ordinary analytics
 * route, not from here, which is why they are not on this screen: asking for them "last month"
 * is the trap §17 is full of, and the dashboard tiles that carry them already say so.
 */
import { computed, defineAsyncComponent, onMounted, ref, watch } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import MoneyText from '../components/MoneyText.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import SegmentedTabs from '../components/SegmentedTabs.vue';
import DataTable from '../components/DataTable.vue';
import UiCard from '../components/UiCard.vue';
import { subscriptions as api } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';

const WaterfallChart = defineAsyncComponent(() => import('../components/WaterfallChart.vue'));
import { useFilterStore } from '../stores/filters.js';
import { useI18n } from '../i18n/index.js';

const { t, tn, locale } = useI18n();
const filters = useFilterStore();

const filterOpen = ref(false);
const view = ref('movement');
const renewalDays = ref(30);

const views = computed(() => [
    { value: 'movement', label: t('subscriptions.view.movement') },
    { value: 'renewals', label: t('subscriptions.view.renewals') },
    { value: 'cohorts', label: t('subscriptions.view.cohorts') },
    { value: 'coverage', label: t('subscriptions.view.coverage') },
]);

const movement = useResource((signal) => api.movement({ ...filters.query, currency: filters.currency ?? undefined }, signal));
const renewals = useResource((signal) => api.renewals({ days: renewalDays.value, currency: filters.currency ?? undefined }, signal));
const cohorts = useResource((signal) => api.cohorts({ currency: filters.currency ?? undefined }, signal));
const coverage = useResource((signal) => api.coverage({ ...filters.query }, signal));

/*
 * The reason movement could not be measured — unless the banner above has just said it.
 *
 * The two sentences come from the same place often enough that printing both reads as a
 * stutter: the banner states the coverage, and an empty block repeating it word for word tells
 * a reader the screen is broken rather than that the mirror is young.
 */
const movementRefusal = computed(() => {
    const reason = basis(bridge.value);
    return !reason || reason === said(forRange.value) ? t('subscriptions.noMovementBody') : reason;
});

/** The coverage banner is wanted on every view, so it is loaded whatever the tab. */
const cover = computed(() => coverage.data.value?.data ?? null);
const forRange = computed(() => cover.value?.for_range ?? null);

/** Each coverage state gets a word and a tone, never a colour alone. */
const COVER_TONE = {
    covered: 'positive',
    partial: 'warning',
    not_covered: 'danger',
    not_observing: 'neutral',
};

function said(block) {
    if (!block) return null;
    return locale.value === 'ar' ? (block.detail_ar ?? block.detail) : block.detail;
}

function basis(block) {
    if (!block) return null;
    return locale.value === 'ar' ? (block.basis_ar ?? block.basis) : block.basis;
}

const bridge = computed(() => movement.data.value?.data ?? null);

/*
 * The movement bridge, as rows rather than tiles.
 *
 * Opening, new, expansion, contraction, churned and closing are one arithmetic statement, and
 * six cards in a grid break it into six unrelated facts. As a bridge the reader can check it:
 * the numbers add up down the column, and `reconciles` says whether the server agrees they do.
 */
const BRIDGE_ROWS = [
    { key: 'opening', sign: 0 },
    { key: 'new', sign: 1 },
    { key: 'expansion', sign: 1 },
    { key: 'contraction', sign: -1 },
    { key: 'churned', sign: -1 },
    { key: 'closing', sign: 0 },
];

const bridgeRows = computed(() => {
    const data = bridge.value;
    if (!data?.available) return [];

    return BRIDGE_ROWS.map((row) => ({
        id: row.key,
        label: t(`subscriptions.bridge.${row.key}`),
        sign: row.sign,
        emphasis: row.key === 'opening' || row.key === 'closing',
        value: data[row.key],
        count: data.counts?.[row.key] ?? null,
    })).filter((row) => row.value !== null && row.value !== undefined);
});

/*
 * How many decimals the bridge's amounts carry, read off the figures themselves rather than
 * assumed: KWD is three and AED is two, and the chart's tooltip must agree with the table
 * beside it to the last fils.
 */
const bridgeDecimals = computed(() => {
    const first = bridgeRows.value.find((row) => typeof row.value === 'string' && row.value.includes('.'));
    return first ? first.value.split('.')[1].length : 2;
});

const RATES = ['gross_revenue_retention', 'net_revenue_retention', 'revenue_churn', 'customer_churn'];

const rates = computed(() => {
    const given = bridge.value?.rates ?? {};
    return RATES.map((key) => ({ key, value: given[key] })).filter((rate) => rate.value !== null && rate.value !== undefined);
});

const renewalRows = computed(() => renewals.data.value?.data?.renewals ?? []);
const renewalTotals = computed(() => renewals.data.value?.data ?? null);

const renewalColumns = computed(() => [
    { key: 'customer_name', label: t('subscriptions.column.customer') },
    { key: 'plan_name', label: t('subscriptions.column.plan') },
    { key: 'due_on', label: t('subscriptions.column.dueOn') },
    { key: 'days_until', label: t('subscriptions.column.daysUntil'), numeric: true },
    { key: 'recurring_monthly', label: t('subscriptions.column.monthly'), numeric: true },
]);

const retention = computed(() => cohorts.data.value?.data?.retention ?? null);
const lifetime = computed(() => cohorts.data.value?.data?.lifetime ?? null);

/** One column per month of the horizon, so a cohort reads along a row. */
const cohortMonths = computed(() => {
    const horizon = retention.value?.horizon ?? 0;
    return Array.from({ length: horizon + 1 }, (unused, index) => index);
});

function reload() {
    coverage.load();
    if (view.value === 'movement') movement.load();
    if (view.value === 'renewals') renewals.load();
    if (view.value === 'cohorts') cohorts.load();
}

onMounted(reload);
watch(view, reload);
watch(renewalDays, () => view.value === 'renewals' && renewals.load());
watch(() => filters.analyticsQuery, reload, { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader
            :title="t('subscriptions.title')"
            :subtitle="t('subscriptions.subtitle')"
            show-range
            @open-filters="filterOpen = true"
        />

        <!-- Coverage first, and on every tab. A movement figure read without it is a true
             number that says something false. -->
        <UiCard v-if="forRange" class="cover" padded>
            <div class="cover__head">
                <StatusChip
                    :tone="COVER_TONE[forRange.state] ?? 'neutral'"
                    :label="t(`subscriptions.coverage.${forRange.state}`, {}, forRange.state)"
                />
                <span v-if="forRange.days_observed" class="cover__days">
                    {{ tn('subscriptions.daysObserved', forRange.days_observed, { n: forRange.days_observed }) }}
                </span>
                <span v-if="forRange.gap_days" class="cover__gap">
                    {{ tn('subscriptions.gapDays', forRange.gap_days, { n: forRange.gap_days }) }}
                </span>
            </div>
            <p class="cover__said">{{ said(forRange) }}</p>
        </UiCard>

        <SegmentedTabs v-model="view" :options="views" :aria-label="t('subscriptions.title')" />

        <!-- ── Movement ───────────────────────────────────────────────────────────── -->
        <template v-if="view === 'movement'">
            <StateBlock v-if="movement.state.value !== 'ready'" :state="movement.state.value" :rows="4" @retry="movement.load()" />
            <template v-else-if="!bridge?.available">
                <StateBlock
                    state="empty"
                    :title="t('subscriptions.noMovementTitle')"
                    :body="movementRefusal"
                />
            </template>
            <template v-else>
                <UiCard :title="t('subscriptions.bridgeTitle')" :subtitle="t('subscriptions.bridgeSubtitle')" padded>
                    <!--
                      The shape of the month before its figures: whether it was carried by new
                      business or lost to churn is the part a reader takes in at a glance, and
                      the table under it holds the exact amounts.
                    -->
                    <WaterfallChart
                        v-if="bridgeRows.length"
                        :steps="bridgeRows"
                        :currency="bridge.currency"
                        :decimals="bridgeDecimals"
                        :label="t('subscriptions.bridgeTitle')"
                        class="bridge__chart"
                    />

                    <table class="bridge">
                        <caption class="sr-only">{{ t('subscriptions.bridgeTitle') }}</caption>
                        <tbody>
                            <tr
                                v-for="row in bridgeRows"
                                :key="row.id"
                                :class="{ 'bridge__row--total': row.emphasis }"
                            >
                                <th scope="row">
                                    <span v-if="row.sign" class="bridge__sign" aria-hidden="true">{{ row.sign > 0 ? '+' : '−' }}</span>
                                    {{ row.label }}
                                </th>
                                <td class="bridge__value">
                                    <!--
                                      The parts, not a metric. The movement endpoint sends each
                                      amount as a plain decimal string — `Money::toResponseString()`
                                      — and `MoneyText`'s `metric` prop wants `{state, value}`, so
                                      a string there is read as unavailable and the whole bridge
                                      printed "not available" on every row the day it was answered.
                                      No test caught it and no screenshot showed it, because the
                                      demo database has no subscriptions to make the bridge answer.
                                    -->
                                    <MoneyText :value="row.value" :currency="bridge.currency" :decimals="bridgeDecimals" />
                                </td>
                                <td class="bridge__count">
                                    <span v-if="row.count !== null">{{ row.count }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <p class="bridge__check">
                        <StatusChip
                            :tone="bridge.reconciles ? 'positive' : 'warning'"
                            :label="bridge.reconciles ? t('subscriptions.reconciles') : t('subscriptions.doesNotReconcile')"
                        />
                        <span class="bridge__window">
                            {{ t('subscriptions.measuredBetween', { from: bridge.measured_from, to: bridge.measured_to }) }}
                        </span>
                    </p>
                </UiCard>

                <UiCard v-if="rates.length" :title="t('subscriptions.ratesTitle')" padded>
                    <dl class="rates">
                        <div v-for="rate in rates" :key="rate.key" class="rates__pair">
                            <dt>{{ t(`subscriptions.rate.${rate.key}`) }}</dt>
                            <dd dir="ltr">{{ rate.value }}%</dd>
                        </div>
                    </dl>
                    <p class="note">{{ basis(bridge) }}</p>
                </UiCard>

                <UiCard v-if="bridge.unconvertible?.length" :title="t('subscriptions.unconvertibleTitle')" padded>
                    <ul class="plain">
                        <li v-for="(row, index) in bridge.unconvertible" :key="index">{{ row.currency ?? row }}</li>
                    </ul>
                </UiCard>
            </template>
        </template>

        <!-- ── Renewals ───────────────────────────────────────────────────────────── -->
        <template v-else-if="view === 'renewals'">
            <div class="horizon">
                <label class="horizon__label" for="renewal-days">{{ t('subscriptions.withinDays') }}</label>
                <select id="renewal-days" v-model.number="renewalDays" class="horizon__select">
                    <option v-for="days in [7, 14, 30, 60, 90]" :key="days" :value="days">{{ days }}</option>
                </select>
            </div>

            <StateBlock v-if="renewals.state.value !== 'ready'" :state="renewals.state.value" :rows="4" @retry="renewals.load()" />
            <template v-else>
                <UiCard v-if="renewalTotals" padded>
                    <dl class="rates">
                        <div class="rates__pair">
                            <dt>{{ t('subscriptions.renewalsDue') }}</dt>
                            <dd><MoneyText :value="renewalTotals.total" :currency="renewalTotals.currency" /></dd>
                        </div>
                        <div class="rates__pair">
                            <dt>{{ t('subscriptions.renewalsCount') }}</dt>
                            <dd dir="ltr">{{ renewalTotals.count }}</dd>
                        </div>
                        <div class="rates__pair">
                            <dt>{{ t('subscriptions.renewalsCustomers') }}</dt>
                            <dd dir="ltr">{{ renewalTotals.customers }}</dd>
                        </div>
                        <div v-if="renewalTotals.overdue" class="rates__pair rates__pair--warn">
                            <dt>{{ t('subscriptions.renewalsOverdue') }}</dt>
                            <dd dir="ltr">{{ renewalTotals.overdue }}</dd>
                        </div>
                    </dl>
                </UiCard>

                <DataTable
                    :columns="renewalColumns"
                    :rows="renewalRows"
                    row-key="order_id"
                    :empty-text="t('subscriptions.noRenewals')"
                >
                    <template #cell-recurring_monthly="{ row }">
                        <span dir="ltr">{{ row.recurring_monthly }} {{ row.currency }}</span>
                    </template>
                    <template #cell-days_until="{ row }">
                        <span :class="{ 'overdue': row.days_until < 0 }" dir="ltr">{{ row.days_until }}</span>
                    </template>
                </DataTable>
            </template>
        </template>

        <!-- ── Cohorts ────────────────────────────────────────────────────────────── -->
        <template v-else-if="view === 'cohorts'">
            <StateBlock v-if="cohorts.state.value !== 'ready'" :state="cohorts.state.value" :rows="4" @retry="cohorts.load()" />
            <template v-else>
                <UiCard :title="t('subscriptions.retentionTitle')" padded>
                    <div v-if="retention?.cohorts?.length" class="cohorts">
                        <table class="cohorts__table">
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('subscriptions.column.cohort') }}</th>
                                    <th scope="col">{{ t('subscriptions.column.started') }}</th>
                                    <th v-for="month in cohortMonths" :key="month" scope="col" dir="ltr">
                                        {{ t('subscriptions.monthN', { n: month }) }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="cohort in retention.cohorts" :key="cohort.cohort">
                                    <th scope="row" dir="ltr">{{ cohort.cohort }}</th>
                                    <td dir="ltr">{{ cohort.started }}</td>
                                    <td v-for="month in cohortMonths" :key="month" dir="ltr">
                                        <span v-if="cohort.retained?.[month] !== undefined">{{ cohort.retained[month] }}%</span>
                                        <span v-else class="muted">—</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <StateBlock v-else state="empty" :title="t('subscriptions.noCohorts')" :body="basis(retention)" />
                    <p v-if="retention?.cohorts?.length" class="note">{{ basis(retention) }}</p>
                </UiCard>

                <UiCard :title="t('subscriptions.lifetimeTitle')" padded>
                    <dl v-if="lifetime && !lifetime.reason" class="rates">
                        <div class="rates__pair">
                            <dt>{{ t('subscriptions.lifetimeCompleted') }}</dt>
                            <dd dir="ltr">{{ lifetime.completed?.months ?? '—' }}</dd>
                        </div>
                        <div class="rates__pair">
                            <dt>{{ t('subscriptions.lifetimeRunning') }}</dt>
                            <dd dir="ltr">{{ lifetime.running?.months ?? '—' }}</dd>
                        </div>
                    </dl>
                    <StateBlock v-else state="empty" :title="t('subscriptions.noLifetime')" :body="basis(lifetime)" />
                    <p v-if="lifetime && !lifetime.reason" class="note">{{ basis(lifetime) }}</p>
                </UiCard>
            </template>
        </template>

        <!-- ── Coverage ───────────────────────────────────────────────────────────── -->
        <template v-else>
            <StateBlock v-if="coverage.state.value !== 'ready'" :state="coverage.state.value" :rows="3" @retry="coverage.load()" />
            <template v-else>
                <UiCard
                    v-for="connection in cover?.connections ?? []"
                    :key="connection.connection_id"
                    :title="connection.connection_name"
                    padded
                >
                    <div class="cover__head">
                        <StatusChip
                            :tone="connection.observing ? 'positive' : 'neutral'"
                            :label="connection.observing ? t('subscriptions.observing') : t('subscriptions.notObserving')"
                        />
                        <span v-if="connection.shape" class="muted" dir="ltr">{{ connection.shape }}</span>
                    </div>
                    <dl class="rates">
                        <div class="rates__pair">
                            <dt>{{ t('subscriptions.observedFrom') }}</dt>
                            <dd dir="ltr">{{ connection.observed_from ?? '—' }}</dd>
                        </div>
                        <div class="rates__pair">
                            <dt>{{ t('subscriptions.daysObservedLabel') }}</dt>
                            <dd dir="ltr">{{ connection.days_observed ?? 0 }}</dd>
                        </div>
                        <div class="rates__pair">
                            <dt>{{ t('subscriptions.gapLabel') }}</dt>
                            <dd dir="ltr">{{ connection.gap_days ?? 0 }}</dd>
                        </div>
                    </dl>
                </UiCard>

                <UiCard :title="t('subscriptions.periodsTitle')" padded>
                    <ul class="plain">
                        <li v-for="period in coverage.data.value?.meta?.periods ?? []" :key="period.range">
                            <strong dir="ltr">{{ period.range }}</strong>
                            <StatusChip
                                :tone="COVER_TONE[period.state] ?? 'neutral'"
                                :label="t(`subscriptions.coverage.${period.state}`, {}, period.state)"
                            />
                        </li>
                    </ul>
                    <p class="note">
                        {{ locale === 'ar' ? coverage.data.value?.meta?.note_ar : coverage.data.value?.meta?.note }}
                    </p>
                </UiCard>
            </template>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.cover {
    margin-block-end: 1rem;
}

.cover__head {
    display: flex;
    align-items: center;
    gap: 0.625rem;
    flex-wrap: wrap;
}

.cover__days,
.cover__gap {
    font-size: 0.8125rem;
    color: var(--text-muted);
    font-variant-numeric: tabular-nums;
}

.cover__gap {
    color: var(--warning-text);
}

.cover__said {
    margin: 0.5rem 0 0;
    font-size: 0.875rem;
    line-height: 1.7;
    color: var(--text-muted);
}

.bridge__chart {
    margin-block-end: 18px;
}
.bridge {
    width: 100%;
    border-collapse: collapse;
    font-variant-numeric: tabular-nums;
}

.bridge th {
    text-align: start;
    font-weight: 500;
    padding: 0.5rem 0;
    color: var(--text-muted);
}

.bridge td {
    text-align: end;
    padding: 0.5rem 0;
}

.bridge__sign {
    display: inline-block;
    inline-size: 1rem;
    color: var(--text-subtle);
}

.bridge__row--total th,
.bridge__row--total td {
    border-block-start: 1px solid var(--border-strong);
    font-weight: 650;
    color: var(--text);
}

.bridge__count {
    inline-size: 4rem;
    color: var(--text-muted);
    font-size: 0.8125rem;
}

.bridge__check {
    display: flex;
    align-items: center;
    gap: 0.625rem;
    flex-wrap: wrap;
    margin: 0.875rem 0 0;
}

.bridge__window {
    font-size: 0.8125rem;
    color: var(--text-muted);
}

.rates {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr));
    gap: 0.75rem 1.5rem;
    margin: 0;
}

.rates__pair dt {
    font-size: 0.8125rem;
    color: var(--text-muted);
}

.rates__pair dd {
    margin: 0.125rem 0 0;
    font-size: 1.125rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    color: var(--text);
}

.rates__pair--warn dd {
    color: var(--warning-text);
}

.note {
    margin: 0.75rem 0 0;
    font-size: 0.8125rem;
    line-height: 1.7;
    color: var(--text-muted);
}

.plain {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: 0.5rem;
}

.plain li {
    display: flex;
    align-items: center;
    gap: 0.625rem;
}

.horizon {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-block: 0.75rem;
}

.horizon__label {
    font-size: 0.8125rem;
    color: var(--text-muted);
}

.horizon__select {
    padding: 0.25rem 0.5rem;
    border: 1px solid var(--border);
    border-radius: var(--radius-sm);
    background: var(--surface);
    color: var(--text);
    font-variant-numeric: tabular-nums;
}

.cohorts {
    overflow-x: auto;
}

.cohorts__table {
    width: 100%;
    border-collapse: collapse;
    font-variant-numeric: tabular-nums;
    font-size: 0.875rem;
}

.cohorts__table th,
.cohorts__table td {
    padding: 0.375rem 0.625rem;
    text-align: end;
    white-space: nowrap;
}

.cohorts__table thead th {
    border-block-end: 1px solid var(--border);
    color: var(--text-muted);
    font-weight: 500;
}

.cohorts__table tbody th {
    text-align: start;
    font-weight: 600;
}

.muted {
    color: var(--text-subtle);
}

.overdue {
    color: var(--danger-text);
    font-weight: 600;
}

.sr-only {
    position: absolute;
    inline-size: 1px;
    block-size: 1px;
    overflow: hidden;
    clip-path: inset(50%);
    white-space: nowrap;
}
</style>
