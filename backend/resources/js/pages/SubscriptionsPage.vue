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
import FigureText from '../components/ui/FigureText.vue';
import LeadArea from '../components/layout/LeadArea.vue';
import UiCard from '../components/UiCard.vue';
import { isolateFigures } from '../components/figureText.js';
import { subscriptions as api } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { billingPeriodRow, coverageRow } from '../lib/subscriptionCoverage.js';

const WaterfallChart = defineAsyncComponent(() => import('../components/WaterfallChart.vue'));
const TrendChart = defineAsyncComponent(() => import('../components/TrendChart.vue'));
import { useFilterStore } from '../stores/filters.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';

const { t, tn, locale } = useI18n();

/*
 * What this business calls a subscriber — V3 §15. The `saas` profile is the one that renames a
 * customer to "Subscriber", and this is its own screen, so leaving the renewals column headed
 * "Customer" while the orders and invoices lists read "Subscriber" would be the half-translation
 * §15 is not worth having.
 *
 * The renewals card's own "Customers" / "العملاء" count keeps the ordinary word all the same,
 * and that is a decision rather than an oversight. The registry names a customer in the
 * singular only — "Subscriber", "المشترك" — so the only word available here is one that reads
 * "المشترك" over a count of twelve of them. A wrong word is worse than an ordinary one.
 * Pluralising belongs in `ActivityRegistry`, where the Arabic forms would be written by whoever
 * writes the rest of the Arabic, not in this screen; `docs/v3/BUSINESS_PROFILES.md` §8 lists
 * this label among the ones that stay at the default, and says why.
 */
const terminology = useTerminologyStore();
terminology.load();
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
const growth = useResource((signal) => api.series({ ...filters.query, currency: filters.currency ?? undefined }, signal));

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
/*
 * The two Coverage-tab cards read the payload through `lib/subscriptionCoverage.js` rather
 * than off the objects directly. The card used to read `connection_name`, `observed_from`,
 * `days_observed` and `gap_days`, none of which this endpoint sends: an untitled card
 * reporting zero days observed and zero days missing over a record holding two and eight.
 * An undefined property is silent in a template, so the mapping is a function now, and
 * `pages/subscriptionCoverageRows.test.mjs` runs it against the captured response.
 */
const coverageRows = computed(() => (cover.value?.connections ?? []).map(coverageRow));
const billingPeriods = computed(() =>
    (coverage.data.value?.meta?.periods ?? []).map((period) => billingPeriodRow(period, locale.value)),
);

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

const observed = computed(() => growth.data.value?.data ?? null);

/*
 * The growth line: what the book has been worth, at the dates this platform looked.
 *
 * Deliberately a list of OBSERVATIONS rather than a continuous month-by-month line. Odoo
 * keeps no history of what a subscription was worth, so the gap between two observations
 * holds no measurement, and the x axis is therefore the dates themselves rather than an even
 * run of months. A point the server could not value — a contract in a currency with no rate
 * that day — carries a null, which the chart leaves as a break rather than drawing at nought.
 */
const growthPoints = computed(() =>
    (observed.value?.points ?? []).map((point) => ({
        bucket: point.on,
        value: point.amount,
        count: point.subscriptions,
    })),
);

/** The decimals the observed amounts carry, read off the figures rather than assumed. */
const growthDecimals = computed(() => {
    const first = growthPoints.value.find((point) => typeof point.value === 'string' && point.value.includes('.'));
    return first ? first.value.split('.')[1].length : 2;
});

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

/** Bridge row key to the key the engine counts that movement's contracts under. */
const COUNT_KEYS = { expansion: 'expanded', contraction: 'contracted' };

const bridgeRows = computed(() => {
    const data = bridge.value;
    if (!data?.available) return [];

    return BRIDGE_ROWS.map((row) => ({
        id: row.key,
        label: t(`subscriptions.bridge.${row.key}`),
        sign: row.sign,
        emphasis: row.key === 'opening' || row.key === 'closing',
        value: data[row.key],
        // The engine counts contracts in the past tense — `expanded`, `contracted` — while a
        // bridge row is named for the movement. They agreed for four of the six rows, so the
        // two that disagreed simply showed no count against the live API and nobody noticed.
        count: data.counts?.[COUNT_KEYS[row.key] ?? row.key] ?? null,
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

/*
 * Withheld is not absent. Where too many renewals could not be matched to a successor the server
 * publishes no rate and a sentence saying so, naming the count — the owner's decision of
 * 2026-12-19 — and dropping the card would leave the reader with nothing where four figures were.
 */
const ratesWithheld = computed(() => bridge.value?.rates_withheld === true);

const ratesReason = computed(() => {
    if (!bridge.value) return null;
    return locale.value === 'ar'
        ? (bridge.value.rates_reason_ar ?? bridge.value.rates_reason)
        : bridge.value.rates_reason;
});

/*
 * The lead of the movement view: what the book is worth at the end of the window, and in a sentence which way it
 * moved. The page used to open with the coverage card and four tabs, so its own question — did the recurring book
 * grow or shrink, and what moved it — was answered only by reading six rows of a table halfway down.
 *
 * The figure is the server's own `closing`; the sentence compares it with `opening` and says nothing more than the
 * direction, because by how much is the fact beside it and the bridge below says where it came from. Where movement
 * could not be measured the lead carries the server's own refusal in words and no figure at all.
 */
const closing = computed(() => (bridge.value?.available
    ? { state: 'ok', value: bridge.value.closing, currency: bridge.value.currency, decimals: bridgeDecimals.value }
    : null));
const moved = computed(() => {
    const data = bridge.value;
    if (!data?.available || data.opening == null || data.closing == null) return null;

    return Number(data.closing) - Number(data.opening);
});
const finding = computed(() => {
    if (moved.value === null) return null;
    if (moved.value === 0) return t('subscriptions.finding.flat');

    return moved.value > 0 ? t('subscriptions.finding.grew') : t('subscriptions.finding.shrank');
});
const leadFacts = computed(() => {
    const data = bridge.value;
    if (!data?.available) return [];

    return [
        { key: 'new', label: t('subscriptions.bridge.new'), metric: { state: 'ok', value: data.new, currency: data.currency, decimals: bridgeDecimals.value }, kind: 'money' },
        { key: 'churned', label: t('subscriptions.bridge.churned'), metric: { state: 'ok', value: data.churned, currency: data.currency, decimals: bridgeDecimals.value }, kind: 'money' },
        ...(forRange.value?.days_observed
            ? [{ key: 'observed', label: t('subscriptions.daysObservedLabel'), text: String(forRange.value.days_observed) }]
            : []),
    ];
});

/*
 * What the coverage says, in words, wherever the reader is.
 *
 * It was a card of its own with a coloured chip on every tab, including the ordinary case: a book fully observed is
 * the state nobody has to do anything about, and it was the loudest thing on the screen. The sentence the server
 * writes is kept whole; only the state that is not ordinary still carries a mark.
 */
const coverIsUsual = computed(() => forRange.value?.state === 'covered');

const renewalRows = computed(() => renewals.data.value?.data?.renewals ?? []);
/*
 * The backlog, as its own list.
 *
 * `renewals` holds what bills on or after today and `overdue_renewals` what Odoo has left behind;
 * the endpoint publishes them apart because they answer different questions, and the count and
 * total beside the window describe the first alone. Rendering only the first would drop the
 * second from the screen, so both tables are here.
 */
const overdueRows = computed(() => renewals.data.value?.data?.overdue_renewals ?? []);
const renewalTotals = computed(() => renewals.data.value?.data ?? null);

const renewalColumns = computed(() => [
    { key: 'customer_name', label: terminology.term('customer', t('subscriptions.column.customer')) },
    { key: 'plan_name', label: t('subscriptions.column.plan') },
    { key: 'due_on', label: t('subscriptions.column.dueOn') },
    { key: 'days_until', label: t('subscriptions.column.daysUntil'), numeric: true },
    { key: 'recurring_monthly', label: t('subscriptions.column.monthly'), numeric: true },
]);

const retention = computed(() => cohorts.data.value?.data?.retention ?? null);
const lifetime = computed(() => cohorts.data.value?.data?.lifetime ?? null);

/** One column per month of the horizon, so a cohort reads along a row. */
/*
 * The month columns the table needs: as far as the longest cohort has actually been followed,
 * never further. The engine stops a cohort's row at today rather than padding it, so taking
 * the horizon alone printed twelve columns of dashes against a mirror three months old.
 */
const cohortMonths = computed(() => {
    const horizon = retention.value?.horizon ?? 0;
    const followed = (retention.value?.cohorts ?? []).reduce(
        (furthest, cohort) => (cohort.periods ?? []).reduce((high, period) => Math.max(high, period.offset ?? 0), furthest),
        0,
    );

    return Array.from({ length: Math.min(followed, horizon) + 1 }, (unused, index) => index);
});

/** Whether any lifetime figure was measurable at all. */
const hasLifetime = computed(() => {
    const measured = lifetime.value;
    if (!measured || measured.reason) return false;

    return measured.completed?.mean_days != null
        || measured.completed?.median_days != null
        || measured.running?.mean_days_so_far != null;
});

/** What a cohort was at the month `offset` months after it began, or undefined. */
function cohortAt(cohort, offset) {
    return (cohort.periods ?? []).find((period) => period.offset === offset);
}

function reload() {
    coverage.load();
    if (view.value === 'movement') {
        movement.load();
        // The line and the bridge are the same observations asked two different questions, so
        // they are fetched together and the tab shows whichever of them can be answered.
        growth.load();
    }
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

        <!-- Coverage before any movement figure, and on every tab. A movement figure read without it is a true
             number that says something false. The state that is ordinary carries no mark and no colour; what the
             server wrote about the window is kept word for word. -->
        <p v-if="forRange" class="cover">
            <StatusChip
                v-if="!coverIsUsual"
                :tone="COVER_TONE[forRange.state] ?? 'neutral'"
                :label="t(`subscriptions.coverage.${forRange.state}`, {}, forRange.state)"
            />
            <span v-if="forRange.gap_days" class="cover__gap">
                {{ tn('subscriptions.gapDays', forRange.gap_days, { n: forRange.gap_days }) }}
            </span>
            <span class="cover__said">{{ said(forRange) }}</span>
        </p>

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
                <!-- The answer first: what the book is worth now, and which way it went. -->
                <!--
                  The panel is named for what it holds and the figure leads; the sentence stands under the figure as
                  a reading, never as the heading (SYSTEM.md, 28 December).
                -->
                <LeadArea
                    :label="t('subscriptions.closingLabel')"
                    :metric="closing"
                    :facts="leadFacts"
                >
                    <template #change>
                        <span v-if="finding" class="reading">{{ finding }}</span>
                        <span v-if="moved !== null && moved !== 0" class="change">
                            {{ t('subscriptions.netChange') }}
                            <FigureText
                                :value="String(moved)"
                                :currency="bridge.currency"
                                :decimals="bridgeDecimals"
                                signed
                                :tone="moved > 0 ? 'in' : 'out'"
                            />
                        </span>
                    </template>
                </LeadArea>

                <!--
                  What the book has BEEN, before how it changed. Only the dates this platform
                  observed appear: Odoo keeps no history of a subscription's worth, so a smooth
                  line through an unobserved month would draw data that does not exist.
                -->
                <UiCard
                    v-if="growthPoints.length > 1"
                    :title="t('subscriptions.growthTitle')"
                    :subtitle="t('subscriptions.growthSubtitle')"
                    padded
                >
                    <TrendChart
                        :points="growthPoints"
                        :currency="observed.currency"
                        :decimals="growthDecimals"
                        :label="t('subscriptions.growthTitle')"
                        :height="220"
                    />
                    <p class="note">{{ basis(observed) }}</p>
                    <ul v-if="observed.unconvertible?.length" class="plain note">
                        <li v-for="(row, index) in observed.unconvertible" :key="index">
                            {{ t('subscriptions.growthUnconvertible', { currency: row.currency, n: row.subscriptions }) }}
                        </li>
                    </ul>
                </UiCard>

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

                <UiCard v-if="rates.length || ratesWithheld" :title="t('subscriptions.ratesTitle')" padded>
                    <dl v-if="rates.length" class="rates">
                        <div v-for="rate in rates" :key="rate.key" class="rates__pair">
                            <dt>{{ t(`subscriptions.rate.${rate.key}`) }}</dt>
                            <dd dir="ltr">{{ rate.value }}%</dd>
                        </div>
                    </dl>
                    <p v-if="ratesWithheld" class="note">{{ ratesReason }}</p>
                    <p class="note">{{ basis(bridge) }}</p>
                </UiCard>

                <UiCard v-if="bridge.unconvertible?.length" :title="t('subscriptions.unconvertibleTitle')" padded>
                    <ul class="plain">
                        <li v-for="(row, index) in bridge.unconvertible" :key="index">
                            {{ tn('subscriptions.unconvertibleLine', row.subscriptions ?? 0, { currency: row.currency ?? row }) }}
                        </li>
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
                        <div v-if="renewalTotals.overdue_count" class="rates__pair rates__pair--warn">
                            <dt>{{ t('subscriptions.renewalsOverdue') }}</dt>
                            <dd dir="ltr">{{ renewalTotals.overdue_count }}</dd>
                        </div>
                        <div v-if="renewalTotals.overdue_count" class="rates__pair rates__pair--warn">
                            <dt>{{ t('subscriptions.renewalsOverdueDue') }}</dt>
                            <dd><MoneyText :value="renewalTotals.overdue_total" :currency="renewalTotals.currency" /></dd>
                        </div>
                    </dl>
                    <ul v-if="renewalTotals.notes?.length" class="plain note">
                        <li v-for="(note, index) in renewalTotals.notes" :key="index">{{ isolateFigures(locale === 'ar' ? note.ar : note.en) }}</li>
                    </ul>
                </UiCard>

                <DataTable
                    :columns="renewalColumns"
                    :rows="renewalRows"
                    row-key="order_id"
                    :empty-text="t('subscriptions.noRenewals')"
                >
                    <template #cell-recurring_monthly="{ row }">
                        <!-- The contract's own currency, which is the one this figure is in: the
                             window's `currency` is the reporting one and belongs to the total. A
                             row key of `currency` does not exist, so this printed a bare number. -->
                        <MoneyText :value="row.recurring_monthly" :currency="row.recurring_currency" />
                    </template>
                    <template #cell-days_until="{ row }">
                        <span :class="{ 'overdue': row.days_until < 0 }" dir="ltr">{{ row.days_until }}</span>
                    </template>
                </DataTable>

                <!-- The backlog: dates Odoo has not moved on. Kept out of the window's count and
                     total above, and shown here so no row leaves the screen. -->
                <UiCard v-if="overdueRows.length" :title="t('subscriptions.renewalsOverdueTitle')" padded>
                    <DataTable
                        :columns="renewalColumns"
                        :rows="overdueRows"
                        row-key="order_id"
                        :empty-text="t('subscriptions.noRenewals')"
                    >
                        <template #cell-recurring_monthly="{ row }">
                            <MoneyText :value="row.recurring_monthly" :currency="row.recurring_currency" />
                        </template>
                        <template #cell-days_until="{ row }">
                            <span class="overdue" dir="ltr">{{ row.days_until }}</span>
                        </template>
                    </DataTable>
                </UiCard>

                <!-- A window total that quietly left out four contracts in dirhams is a total an
                     owner would act on. The endpoint lists them; this says so. -->
                <UiCard v-if="renewalTotals?.unconvertible?.length" :title="t('subscriptions.unconvertibleTitle')" padded>
                    <ul class="plain note">
                        <li v-for="(row, index) in renewalTotals.unconvertible" :key="index">
                            {{ tn('subscriptions.unconvertibleLine', row.subscriptions ?? 0, { currency: row.currency }) }}:
                            <MoneyText :value="row.amount" :currency="row.currency" />
                        </li>
                    </ul>
                </UiCard>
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
                                <!-- A cohort row carries `periods`, one entry per month end that has
                                     already passed, each saying whether anybody was observing then.
                                     This read `cohort.retained[month]` and `cohort.started`, neither
                                     of which the engine sends, so every cell was a dash and the size
                                     column was blank. -->
                                <tr v-for="cohort in retention.cohorts" :key="cohort.cohort">
                                    <th scope="row" dir="ltr">{{ cohort.cohort }}</th>
                                    <td dir="ltr">{{ cohort.subscriptions }}</td>
                                    <td v-for="month in cohortMonths" :key="month" dir="ltr">
                                        <!-- A month nobody observed prints a dash, not a nought: a
                                             retention of nought would say the cohort left in a month
                                             when nothing was being measured. -->
                                        <span
                                            v-if="cohortAt(cohort, month)?.retention_percent != null"
                                            :title="tn('subscriptions.stillBilling', cohortAt(cohort, month).still_billing ?? 0)"
                                        >{{ cohortAt(cohort, month).retention_percent }}%</span>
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
                    <!-- Days, which is what Odoo's own start and end dates measure, and each
                         figure beside the number of contracts it rests on: an average of three
                         finished contracts is an average of three finished contracts. This read
                         `completed.months` and `running.months`, which the engine does not send. -->
                    <dl v-if="hasLifetime" class="rates">
                        <div v-if="lifetime.completed?.mean_days != null" class="rates__pair">
                            <dt>
                                {{ t('subscriptions.lifetimeCompleted') }}
                                <span class="rates__rests">{{ tn('subscriptions.lifetimeRests', lifetime.completed.subscriptions ?? 0) }}</span>
                            </dt>
                            <dd dir="ltr">{{ tn('subscriptions.lifetimeDays', Math.round(Number(lifetime.completed.mean_days)), { n: lifetime.completed.mean_days }) }}</dd>
                        </div>
                        <div v-if="lifetime.completed?.median_days != null" class="rates__pair">
                            <dt>{{ t('subscriptions.lifetimeMedian') }}</dt>
                            <dd dir="ltr">{{ tn('subscriptions.lifetimeDays', Math.round(Number(lifetime.completed.median_days)), { n: lifetime.completed.median_days }) }}</dd>
                        </div>
                        <div v-if="lifetime.running?.mean_days_so_far != null" class="rates__pair">
                            <dt>
                                {{ t('subscriptions.lifetimeRunning') }}
                                <span class="rates__rests">{{ tn('subscriptions.lifetimeRests', lifetime.running.subscriptions ?? 0) }}</span>
                            </dt>
                            <dd dir="ltr">{{ tn('subscriptions.lifetimeDays', Math.round(Number(lifetime.running.mean_days_so_far)), { n: lifetime.running.mean_days_so_far }) }}</dd>
                        </div>
                    </dl>
                    <StateBlock v-else state="empty" :title="t('subscriptions.noLifetime')" :body="basis(lifetime)" />
                    <p v-if="hasLifetime" class="note">{{ basis(lifetime) }}</p>
                </UiCard>
            </template>
        </template>

        <!-- ── Coverage ───────────────────────────────────────────────────────────── -->
        <template v-else>
            <StateBlock v-if="coverage.state.value !== 'ready'" :state="coverage.state.value" :rows="3" @retry="coverage.load()" />
            <template v-else>
                <UiCard
                    v-for="connection in coverageRows"
                    :key="connection.id"
                    :title="connection.name ?? t('subscriptions.unnamedConnection')"
                    padded
                >
                    <div class="cover__head">
                        <StatusChip
                            :tone="connection.observing ? 'positive' : 'neutral'"
                            :label="connection.observing ? t('subscriptions.observing') : t('subscriptions.notObserving')"
                        />
                        <span v-if="connection.shape" class="muted" dir="ltr">{{ connection.shape }}</span>
                    </div>
                    <!-- An unmeasured count prints the em dash, never a nought: a connection with
                         no observation record has not observed nothing, it has observed nowhere. -->
                    <dl class="rates">
                        <div class="rates__pair">
                            <dt>{{ t('subscriptions.observedFrom') }}</dt>
                            <dd dir="ltr">{{ connection.observedFrom ?? '—' }}</dd>
                        </div>
                        <div class="rates__pair">
                            <dt>{{ t('subscriptions.daysObservedLabel') }}</dt>
                            <dd dir="ltr">{{ connection.daysObserved ?? '—' }}</dd>
                        </div>
                        <div class="rates__pair">
                            <dt>{{ t('subscriptions.gapLabel') }}</dt>
                            <dd dir="ltr">{{ connection.gapDays ?? '—' }}</dd>
                        </div>
                    </dl>
                </UiCard>

                <!--
                    The billing periods a contract can recur on, which is what `meta.periods`
                    holds: `BillingPeriod::toArray()`, with each cycle's month-equivalent and
                    whether that equivalence is exact. This card used to read `period.range` and
                    `period.state` — neither of which is sent — and drew four rows reading
                    `subscriptions.coverage.undefined`, with an undefined `:key` behind them.
                    It now says what the payload says, and the per-range coverage state the old
                    heading reached for is the card at the top of the page, on every tab.
                -->
                <UiCard :title="t('subscriptions.periodsTitle')" padded>
                    <ul class="plain">
                        <li v-for="period in billingPeriods" :key="period.key">
                            <strong>{{ period.label }}</strong>
                            <span class="muted" dir="ltr">
                                {{ t('subscriptions.monthsPerCycle', { n: period.monthsPerCycle }) }}
                            </span>
                            <StatusChip
                                :tone="period.exact ? 'positive' : 'neutral'"
                                :label="period.exact ? t('subscriptions.cycleExact') : t('subscriptions.cycleApproximate')"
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
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: var(--space-1) var(--space-3);
    margin: 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
}

.reading { font-size: var(--type-1); color: var(--text-2); }
.change { display: inline-flex; align-items: baseline; gap: var(--space-2); font-size: var(--type-1); color: var(--text-muted); }

.cover__head {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    flex-wrap: wrap;
}

.cover__days,
.cover__gap {
    font-size: var(--type-1);
    color: var(--text-muted);
    font-variant-numeric: tabular-nums;
}

.cover__gap {
    color: var(--warning-text);
}

.cover__said { min-width: 0; }

.bridge__chart {
    margin-block-end: var(--space-4);
}
.bridge {
    width: 100%;
    border-collapse: collapse;
    font-variant-numeric: tabular-nums;
}

.bridge th {
    text-align: start;
    font-weight: 500;
    padding: var(--space-2) 0;
    color: var(--text-muted);
}

.bridge td {
    text-align: var(--side-of-figures);
    padding: var(--space-2) 0;
}

.bridge__sign {
    display: inline-block;
    inline-size: 1rem;
    color: var(--text-subtle);
}

.bridge__row--total th,
.bridge__row--total td {
    border-block-start: 1px solid var(--border-strong);
    font-weight: 500;
    color: var(--text);
}

.bridge__count {
    inline-size: 4rem;
    color: var(--text-muted);
    font-size: var(--type-1);
}

.bridge__check {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    flex-wrap: wrap;
    margin: var(--space-3) 0 0;
}

.bridge__window {
    font-size: var(--type-1);
    color: var(--text-muted);
}

.rates {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr));
    gap: var(--space-3) var(--space-5);
    margin: 0;
}

.rates__pair dt {
    font-size: var(--type-1);
    color: var(--text-muted);
}

.rates__pair dd {
    margin: var(--space-1) 0 0;
    font-size: var(--type-3);
    font-weight: 500;
    font-variant-numeric: tabular-nums;
    color: var(--text);
}

.rates__pair--warn dd {
    color: var(--warning-text);
}

.note {
    margin: var(--space-3) 0 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
}

.plain {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: var(--space-2);
}

.plain li {
    display: flex;
    align-items: center;
    gap: var(--space-2);
}

.horizon {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    margin-block: var(--space-3);
}

.horizon__label {
    font-size: var(--type-1);
    color: var(--text-muted);
}

.horizon__select {
    padding: var(--space-1) var(--space-2);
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
    font-size: var(--type-1);
}

.cohorts__table th,
.cohorts__table td {
    padding: var(--space-2) var(--space-3);
    text-align: var(--side-of-figures);
    white-space: nowrap;
}

.cohorts__table thead th {
    border-block-end: 1px solid var(--border);
    color: var(--text-muted);
    font-weight: 500;
}

.cohorts__table tbody th {
    text-align: start;
    font-weight: 500;
}

.muted {
    color: var(--text-subtle);
}

.overdue {
    color: var(--danger-text);
    font-weight: 500;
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
