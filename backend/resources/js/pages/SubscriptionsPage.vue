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
import DayLine from '../components/DayLine.vue';
import Gripping from '../components/layout/Gripping.vue';
import HeatGrid from '../components/charts/HeatGrid.vue';
import MoneyText from '../components/MoneyText.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import NothingYet from '../components/legal/NothingYet.vue';
import PageComing from '../components/layout/PageComing.vue';
import Reaches from '../components/marks/Reaches.vue';
import Tile from '../components/layout/Tile.vue';
import TileGrid from '../components/layout/TileGrid.vue';
import StatusChip from '../components/StatusChip.vue';
import Stretch from '../components/marks/Stretch.vue';
import SegmentedTabs from '../components/SegmentedTabs.vue';
import DataTable from '../components/DataTable.vue';
import FigureText from '../components/ui/FigureText.vue';
import { subscriptions as api } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { billingPeriodRow, coverageRow } from '../lib/subscriptionCoverage.js';

const WaterfallChart = defineAsyncComponent(() => import('../components/WaterfallChart.vue'));
const TrendChart = defineAsyncComponent(() => import('../components/TrendChart.vue'));
import { useFilterStore } from '../stores/filters.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatFacts, formatMonthRange } from '../lib/format.js';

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
const HORIZONS = [7, 14, 30, 60, 90];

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
/** Days in words, for the line of what falls due. */
const away = (days) => { const n = Math.abs(days); return days === 0 ? t('legal.frame.dueToday') : tn(days > 0 ? 'legal.frame.dueIn' : 'legal.frame.dueAgo', n, { n }); };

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

/** What falls due and what is past its day, along the days from today. A few are drawn, the nearest first; all of them stand in the list. */
const DRAWN = 8;
const dueLine = computed(() => [...overdueRows.value.slice(-3), ...renewalRows.value.slice(0, DRAWN)].map((row) => ({ key: String(row.order_id), name: row.customer_name ?? row.plan_name ?? '–', days: row.days_until })));
const next = computed(() => renewalRows.value[0] ?? null);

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

/** The month a cohort began in, the way the reader reads months. */
const beganIn = ({ cohort }) => (/^\d{4}-\d{2}$/.test(cohort) ? formatMonthRange(cohort, cohort, locale.value) : cohort);
/** The cohorts against the months, as shares. A month nobody observed has none, and is no nought. */
const cohortGrid = computed(() => ({
    rows: (retention.value?.cohorts ?? []).map((cohort) => ({ key: cohort.cohort, name: formatFacts([beganIn(cohort), cohort.subscriptions], locale.value) })),
    columns: cohortMonths.value.map((month) => ({ key: String(month), name: t('subscriptions.monthN', { n: month }) })),
    values: (retention.value?.cohorts ?? []).map((cohort) => cohortMonths.value.map((month) => cohortAt(cohort, month)?.retention_percent ?? null)),
}));
const lives = computed(() => (hasLifetime.value ? [
    { key: 'completed', label: t('subscriptions.lifetimeCompleted'), days: lifetime.value.completed?.mean_days, rests: lifetime.value.completed?.subscriptions },
    { key: 'median', label: t('subscriptions.lifetimeMedian'), days: lifetime.value.completed?.median_days, rests: null },
    { key: 'running', label: t('subscriptions.lifetimeRunning'), days: lifetime.value.running?.mean_days_so_far, rests: lifetime.value.running?.subscriptions },
].filter(({ days }) => days != null) : []));
const longest = computed(() => Math.max(1, ...lives.value.map(({ days }) => Number(days))));
/** How long each way of recurring is, against the longest of them. */
const longestCycle = computed(() => Math.max(1, ...billingPeriods.value.map(({ monthsPerCycle }) => Number(monthsPerCycle) || 0)));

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

        <!-- How far the observations reach stands before any figure and on every tab: a movement read without it is a true
             number that says something false. The ordinary state carries no mark, and the words of the server are kept whole. -->
        <div class="top">
            <SegmentedTabs v-model="view" :options="views" :aria-label="t('subscriptions.title')" />
            <p v-if="forRange && !(view === 'movement' && movement.isReady.value && !bridge?.available)" class="cover">
                <StatusChip v-if="!coverIsUsual" :tone="COVER_TONE[forRange.state] ?? 'neutral'" :label="t(`subscriptions.coverage.${forRange.state}`, {}, forRange.state)" />
                <span v-if="forRange.days_observed">{{ tn('subscriptions.daysObserved', forRange.days_observed, { n: forRange.days_observed }) }}</span>
                <b v-if="forRange.gap_days">{{ tn('subscriptions.gapDays', forRange.gap_days, { n: forRange.gap_days }) }}</b>
                <span>{{ said(forRange) }}</span>
            </p>
        </div>

        <!-- ── Movement ───────────────────────────────────────────────────────────── -->
        <template v-if="view === 'movement'">
            <PageComing v-if="movement.state.value !== 'ready'" :state="movement.state.value" :rows="[96, 260]" @retry="movement.load()" />

            <!-- No day was looked at: that is all there is to say, with what starts it. -->
            <NothingYet v-else-if="!bridge?.available && !(forRange?.days_observed > 0)" :text="`${t('subscriptions.noMovementTitle')}.`" :means="[...new Set([said(forRange) ?? movementRefusal, movementRefusal])].filter(Boolean).join(' ')" shape="columns" />

            <!-- Nothing can be compared yet: the days that were looked at and the days that were not, and what starts it. -->
            <Tile v-else-if="!bridge?.available" rank="lead" :wide="12" :title="t('subscriptions.noMovementTitle')">
                <div class="unseen">
                    <p v-if="forRange" class="unseen__many big">{{ forRange.days_observed ?? 0 }}<small>{{ t('subscriptions.daysObservedLabel') }}</small></p>
                    <p v-if="forRange?.gap_days" class="unseen__why">{{ tn('subscriptions.gapDays', forRange.gap_days, { n: forRange.gap_days }) }}</p>
                    <span class="unseen__days hatched" dir="ltr" aria-hidden="true"><i /></span>
                    <p class="unseen__why">{{ said(forRange) ?? movementRefusal }}</p>
                    <p v-if="movementRefusal !== said(forRange)" class="unseen__why">{{ movementRefusal }}</p>
                </div>
            </Tile>

            <template v-else>
                <Gripping form="step" :rows="[120, 330]">
                    <template #lead="{ grips }">
                        <!-- What the book is worth now, and the steps that led there from where it stood. -->
                        <Tile rank="lead" :grips="grips" :title="t('subscriptions.closingLabel')" :period="t('subscriptions.measuredBetween', { from: formatDate(bridge.measured_from, locale), to: formatDate(bridge.measured_to, locale) })">
                            <p class="worth big"><FigureText :metric="closing" /></p>
                            <WaterfallChart v-if="bridgeRows.length" class="push" :steps="bridgeRows" :currency="bridge.currency" :decimals="bridgeDecimals" :label="t('subscriptions.bridgeTitle')" :height="280" />
                        </Tile>
                    </template>
                    <template #beside="{ grips }">
                        <Tile :hue="moved < 0 ? 'coral' : 'violet'" :grips="grips" :title="t('subscriptions.netChange')">
                            <p class="moved big"><FigureText v-if="moved !== null" :value="String(moved)" :currency="bridge.currency" :decimals="bridgeDecimals" signed /></p>
                            <p class="quiet">{{ finding }}</p>
                        </Tile>
                    </template>
                    <Tile :title="t('subscriptions.bridgeTitle')">
                        <table class="bridge">
                            <caption class="sr-only">{{ t('subscriptions.bridgeTitle') }}</caption>
                            <tbody>
                                <tr v-for="row in bridgeRows" :key="row.id" :class="{ 'is-total': row.emphasis }">
                                    <th scope="row"><span v-if="row.sign" aria-hidden="true">{{ row.sign > 0 ? '+' : '−' }}</span>{{ row.label }}</th>
                                    <td class="bridge__count">{{ row.count ?? '' }}</td>
                                    <!-- The amounts come as plain decimal strings and not as a metric, so the parts are given. -->
                                    <td><MoneyText :value="row.value" :currency="bridge.currency" :decimals="bridgeDecimals" /></td>
                                </tr>
                            </tbody>
                        </table>
                        <template v-if="!bridge.reconciles" #foot><StatusChip tone="warning" :label="t('subscriptions.doesNotReconcile')" /></template>
                        <template v-else #foot><span class="quiet">{{ t('subscriptions.reconciles') }}</span></template>
                    </Tile>
                </Gripping>

                <TileGrid>
                    <!-- Only the days this platform looked appear: a smooth line through a month nobody saw would draw what does not exist. -->
                    <Tile v-if="growthPoints.length > 1" :wide="rates.length || ratesWithheld ? 7 : 12" :title="t('subscriptions.growthTitle')">
                        <TrendChart :points="growthPoints" :currency="observed.currency" :decimals="growthDecimals" :label="t('subscriptions.growthTitle')" :height="240" />
                        <NoteLine :notes="[t('subscriptions.growthSubtitle'), basis(observed), ...(observed.unconvertible ?? []).map((row) => t('subscriptions.growthUnconvertible', { currency: row.currency, n: row.subscriptions }))].filter(Boolean)" />
                    </Tile>
                    <Tile v-if="rates.length || ratesWithheld" :wide="growthPoints.length > 1 ? 5 : 12" :title="t('subscriptions.ratesTitle')">
                        <Reaches v-if="rates.length" class="hue-violet" :height="170" :items="rates.map((rate) => ({ key: rate.key, name: t(`subscriptions.rate.${rate.key}`), value: rate.value }))" />
                        <p v-if="ratesWithheld" class="quiet">{{ ratesReason }}</p>
                        <NoteLine v-if="basis(bridge)" :notes="[basis(bridge)]" />
                    </Tile>
                    <Tile v-if="bridge.unconvertible?.length" rank="quiet" :wide="12" :title="t('subscriptions.unconvertibleTitle')">
                        <ul class="plain"><li v-for="(row, index) in bridge.unconvertible" :key="index">{{ tn('subscriptions.unconvertibleLine', row.subscriptions ?? 0, { currency: row.currency ?? row }) }}</li></ul>
                    </Tile>
                </TileGrid>
            </template>
        </template>

        <!-- ── Renewals ───────────────────────────────────────────────────────────── -->
        <template v-else-if="view === 'renewals'">
            <!-- Over how many days it is asked can be changed where the answer to one of them does not come. -->
            <div v-if="renewals.blocked.value" class="within" role="group" :aria-label="t('subscriptions.withinDays')">
                <span>{{ t('subscriptions.withinDays') }}</span>
                <button v-for="days in HORIZONS" :key="days" type="button" class="within__one" :aria-pressed="renewalDays === days ? 'true' : 'false'" @click="renewalDays = days">{{ tn('subscriptions.lifetimeDays', days, { n: days }) }}</button>
            </div>
            <PageComing v-if="renewals.state.value !== 'ready'" :state="renewals.state.value" :rows="[96, 200]" @retry="renewals.load()" />
            <template v-else>
                <Gripping form="step" :rows="[110, 190]">
                    <template #lead="{ grips }">
                        <Tile rank="lead" :grips="next || renewalTotals.overdue_count ? grips : {}" :title="t('subscriptions.renewalsDue')">
                            <div class="within" role="group" :aria-label="t('subscriptions.withinDays')">
                                <span>{{ t('subscriptions.withinDays') }}</span>
                                <button v-for="days in HORIZONS" :key="days" type="button" class="within__one" :aria-pressed="renewalDays === days ? 'true' : 'false'" @click="renewalDays = days">{{ tn('subscriptions.lifetimeDays', days, { n: days }) }}</button>
                            </div>
                            <p class="worth big"><MoneyText :value="renewalTotals.total" :currency="renewalTotals.currency" /></p>
                            <p class="quiet counts"><span>{{ t('subscriptions.renewalsCount') }} <b>{{ renewalTotals.count }}</b></span><span>{{ t('subscriptions.renewalsCustomers') }} <b>{{ renewalTotals.customers }}</b></span></p>
                            <DayLine v-if="dueLine.length" class="push" :items="dueLine" :label="t('subscriptions.renewalsDue')" :today="t('range.today')" :write="away" :height="210" />
                            <p v-else class="none">{{ t('subscriptions.noRenewals') }}</p>
                        </Tile>
                    </template>
                    <!-- What is past its day needs somebody; where nothing is, the next one that falls due. -->
                    <template v-if="renewalTotals.overdue_count" #beside="{ grips }">
                        <Tile hue="coral" :grips="grips" :title="t('subscriptions.renewalsOverdue')">
                            <p class="moved big">{{ renewalTotals.overdue_count }}</p>
                            <p class="push"><span class="quiet">{{ t('subscriptions.renewalsOverdueDue') }}</span><MoneyText class="moved__least big" :value="renewalTotals.overdue_total" :currency="renewalTotals.currency" /></p>
                        </Tile>
                    </template>
                    <template v-else-if="next" #beside="{ grips }">
                        <Tile hue="violet" :grips="grips" :title="away(next.days_until)">
                            <p class="name"><bdi>{{ next.customer_name }}</bdi></p>
                            <p class="quiet">{{ next.plan_name }}</p>
                            <p class="push"><span class="quiet">{{ t('subscriptions.column.monthly') }}</span><MoneyText class="moved__least big" :value="next.recurring_monthly" :currency="next.recurring_currency" /></p>
                        </Tile>
                    </template>
                    <Tile v-if="renewalTotals.overdue_count && next" :title="away(next.days_until)">
                        <p class="name"><bdi>{{ next.customer_name }}</bdi></p>
                        <p class="quiet"><MoneyText :value="next.recurring_monthly" :currency="next.recurring_currency" /> · {{ next.plan_name }}</p>
                    </Tile>
                    <!-- A total that left contracts out says which. -->
                    <Tile v-if="renewalTotals?.unconvertible?.length" :title="t('subscriptions.unconvertibleTitle')">
                        <ul class="plain"><li v-for="(row, index) in renewalTotals.unconvertible" :key="index">{{ tn('subscriptions.unconvertibleLine', row.subscriptions ?? 0, { currency: row.currency }) }}: <MoneyText :value="row.amount" :currency="row.currency" /></li></ul>
                    </Tile>
                </Gripping>

                <!-- What Odoo has left behind is in no total of the window, so it stands in a list of its own. -->
                <Tile v-for="list in [{ key: 'overdue', title: t('subscriptions.renewalsOverdueTitle'), rows: overdueRows }, { key: 'due', title: t('subscriptions.renewalsCount'), rows: renewalRows }].filter(({ rows }) => rows.length)" :key="list.key" :wide="12" :title="list.title" :period="String(list.rows.length)">
                    <DataTable :columns="renewalColumns" :rows="list.rows" row-key="order_id" :empty-text="t('subscriptions.noRenewals')">
                        <!-- The contract's own currency, which is the one this figure is in: the window's is of the total. -->
                        <template #cell-recurring_monthly="{ row }"><MoneyText :value="row.recurring_monthly" :currency="row.recurring_currency" /></template>
                        <template #cell-due_on="{ row }"><bdi>{{ formatDate(row.due_on, locale) }}</bdi></template>
                        <template #cell-days_until="{ row }"><span :class="{ overdue: row.days_until < 0 }" dir="ltr">{{ row.days_until }}</span></template>
                    </DataTable>
                </Tile>

                <NoteLine v-if="renewalTotals?.notes?.length" class="foot" :notes="renewalTotals.notes.map((note) => (locale === 'ar' ? note.ar : note.en))" />
            </template>
        </template>

        <!-- ── Cohorts ────────────────────────────────────────────────────────────── -->
        <template v-else-if="view === 'cohorts'">
            <PageComing v-if="cohorts.state.value !== 'ready'" :state="cohorts.state.value" :wide="8" :reach="0" :rows="[240, 120]" @retry="cohorts.load()" />
            <TileGrid v-else>
                <!-- Everybody who began in one month is a row, and how many of them are left runs along the months. A month nobody looked at is no nought. -->
                <Tile rank="lead" :wide="8" :title="t('subscriptions.retentionTitle')">
                    <template v-if="retention?.cohorts?.length">
                        <HeatGrid class="cohorts" v-bind="cohortGrid" kind="percent" hue="violet" is-time :label="t('subscriptions.retentionTitle')" :row-height="46" />
                        <ul class="sr-only"><li v-for="cohort in retention.cohorts" :key="cohort.cohort">{{ beganIn(cohort) }}:{{ ' ' }}<template v-for="period in cohort.periods ?? []" :key="period.offset">{{ t('subscriptions.monthN', { n: period.offset }) }}{{ ' ' }}{{ tn('subscriptions.stillBilling', period.still_billing ?? 0) }}{{ ' ' }}</template></li></ul>
                    </template>
                    <div v-else class="unseen"><span class="unseen__grid" aria-hidden="true"><i v-for="n in 10" :key="n" class="hatched" :style="{ inlineSize: `${(11 - n) * 10}%` }" /></span><p class="none">{{ t('subscriptions.noCohorts') }}</p></div>
                    <NoteLine v-if="basis(retention)" :notes="[basis(retention)]" marked />
                </Tile>
                <Tile :wide="4" :hue="lives.length ? 'orchid' : null" :title="t('subscriptions.lifetimeTitle')">
                    <ul v-if="lives.length" class="lives">
                        <li v-for="one in lives" :key="one.key">
                            <p class="moved big">{{ tn('subscriptions.lifetimeDays', Math.round(Number(one.days)), { n: one.days }) }}</p>
                            <span class="lives__bar" aria-hidden="true"><i :style="{ inlineSize: `${(Number(one.days) / longest) * 100}%` }" /></span>
                            <p>{{ one.label }}<small v-if="one.rests !== null">{{ ' ' }}{{ tn('subscriptions.lifetimeRests', one.rests ?? 0) }}</small></p>
                        </li>
                    </ul>
                    <p v-else class="none">{{ t('subscriptions.noLifetime') }}</p>
                    <NoteLine v-if="basis(lifetime)" class="push" :notes="[basis(lifetime)]" marked />
                </Tile>
            </TileGrid>
        </template>

        <!-- ── Coverage ───────────────────────────────────────────────────────────── -->
        <template v-else>
            <PageComing v-if="coverage.state.value !== 'ready'" :state="coverage.state.value" :wide="7" :reach="0" :rows="[180, 180]" @retry="coverage.load()" />
            <TileGrid v-else>
                <Tile v-for="(connection, index) in coverageRows" :key="connection.id" :rank="index === 0 ? 'lead' : null" :wide="coverageRows.length > 1 ? 6 : 7" :title="connection.name ?? t('subscriptions.unnamedConnection')" :period="connection.shape">
                    <!-- A connection that has no record of observing has not observed nothing: it has observed nowhere, and says a dash. -->
                    <p class="worth big">{{ connection.daysObserved ?? '–' }}<small>{{ t('subscriptions.daysObservedLabel') }}</small></p>
                    <span class="seen" aria-hidden="true"><i v-if="connection.daysObserved" class="seen__yes" :style="{ flexGrow: connection.daysObserved }" /><i class="seen__no hatched" :style="{ flexGrow: connection.daysObserved ? connection.gapDays || 0 : 1 }" /></span>
                    <dl class="facts">
                        <div><dt>{{ connection.observing ? t('subscriptions.observing') : t('subscriptions.notObserving') }}</dt><dd /></div>
                        <div><dt>{{ t('subscriptions.gapLabel') }}</dt><dd>{{ connection.gapDays ?? '–' }}</dd></div>
                        <div><dt>{{ t('subscriptions.observedFrom') }}</dt><dd><bdi>{{ connection.observedFrom ? formatDate(connection.observedFrom, locale) : '–' }}</bdi></dd></div>
                    </dl>
                </Tile>
                <!-- How often a contract can recur: each way as long as its months. One that is no exact number of them is hatched. -->
                <Tile :wide="coverageRows.length === 1 ? 5 : 12" :title="t('subscriptions.periodsTitle')">
                    <ul class="cycles">
                        <li v-for="period in billingPeriods" :key="period.key">
                            <b>{{ period.label }}</b><span class="quiet">{{ Number.isInteger(Number(period.monthsPerCycle)) ? tn('subscriptions.cycleMonths', Number(period.monthsPerCycle)) : t('subscriptions.monthsPerCycle', { n: period.monthsPerCycle }) }}</span><span v-if="!period.exact" class="quiet">{{ t('subscriptions.cycleApproximate') }}</span>
                            <Stretch class="cycles__bar" hue="violet" :look="period.exact ? 'full' : 'open'" :round="5" :style="{ inlineSize: `${Math.max(2, (Number(period.monthsPerCycle) / longestCycle) * 100)}%` }" />
                        </li>
                    </ul>
                    <NoteLine class="push" :notes="[locale === 'ar' ? coverage.data.value?.meta?.note_ar : coverage.data.value?.meta?.note].filter(Boolean)" marked />
                </Tile>
            </TileGrid>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.top { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); }
.cover { display: flex; flex: 1 1 320px; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.cover b { font-weight: var(--weight-name); color: var(--text); }
.worth { margin: 0; font-size: clamp(34px, 4.4vw, 62px); line-height: var(--leading-tight); }
.worth small, .unseen__many small { margin-inline-start: var(--space-3); font-size: var(--type-2); font-weight: var(--weight-text); color: var(--text-2); }
.moved { margin: 0; font-size: var(--type-5); line-height: var(--leading-tight); }
.moved__least { display: block; font-size: var(--type-5); line-height: var(--leading-tight); }
.name { margin: 0; font-size: var(--type-4); font-weight: var(--weight-name); }
.quiet, .none { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.none { font-size: var(--type-2); }
.counts { display: flex; gap: var(--space-4); }
.counts b { font-weight: var(--weight-name); color: var(--text); }
.push { margin-block-start: auto; padding-block-start: var(--space-4); }
.unseen { display: grid; gap: var(--space-4); }
.unseen__many { margin: 0; font-size: var(--type-7); line-height: var(--leading-tight); }
.unseen__days { block-size: 92px; border-radius: var(--corner-inner); }
.unseen__days i { display: block; inline-size: 14px; block-size: 100%; border-radius: var(--corner-pill); background: var(--now); margin-inline-start: auto; }
.unseen__why { max-inline-size: 72ch; margin: 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.unseen__grid { display: grid; gap: var(--space-1); }
.unseen__grid i { block-size: 18px; border-radius: var(--corner-mark); }
.within { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1); margin-block-end: var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.within__one { min-block-size: 36px; padding-inline: var(--space-3); border: 0; border-radius: var(--corner-pill); background: var(--up); color: var(--text-2); font: inherit; cursor: pointer; }
.within__one[aria-pressed='true'] { background: var(--bone); color: var(--on-bone); }
.bridge { inline-size: 100%; border-collapse: collapse; font-size: var(--type-1); }
.bridge th { padding-block: var(--space-2); font-weight: var(--weight-word); text-align: start; color: var(--text-2); }
.bridge th span { display: inline-block; inline-size: 2ch; }
.bridge td { text-align: end; }
.bridge__count { color: var(--text-3); }
.bridge .is-total :is(th, td) { font-weight: var(--weight-name); color: var(--text); }
.plain { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); color: var(--text-2); }
.overdue { color: var(--critical); font-weight: var(--weight-name); }
.lives { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.lives p { margin: 0; font-size: var(--type-1); }
.lives .moved { font-size: var(--type-5); }
.lives__bar { display: block; block-size: 14px; margin-block: var(--space-2); overflow: hidden; border-radius: var(--corner-pill); background: var(--rest); }
.lives__bar i { display: block; block-size: 100%; border-radius: inherit; background: var(--on, var(--hue)); }
.seen { display: flex; gap: var(--space-1); block-size: 64px; margin-block: var(--space-4); }
.seen i { border-radius: var(--corner-small); min-inline-size: 6px; }
.seen__yes { background: var(--teal-hue); }
.facts { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin: 0; font-size: var(--type-1); }
.facts div { display: flex; gap: var(--space-2); }
.facts dt { color: var(--text-2); }
.facts dd { margin: 0; font-weight: var(--weight-name); }
.cycles { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); }
.cycles li { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: var(--space-1) var(--space-3); }
.cycles b { font-weight: var(--weight-name); }
.cycles .quiet { margin: 0; }
.cycles__bar { flex: none; block-size: 12px; }
.cycles li::after { content: ''; flex: 1 1 100%; order: 3; }
.cycles__bar { order: 4; margin-inline-end: auto; }
.foot { padding-inline: var(--space-2); }
</style>
