<script setup>
/*
 * Finance: over these days, did the business make money, and where did the money go?
 *
 * The page leads with the end of that way — net profit — standing on the waterfall that walks net invoiced sales down
 * through cost of sales, operating expenses and the expenses nobody has said the kind of. The thirteen figures that
 * were equal tiles are the lines of one statement below it, each with its change and its share, so the order between
 * them is seen and not guessed. Nothing the page said before is gone: `docs/design/pages/finance.md` says where each
 * went.
 *
 * The ageing table is the one place where the figures must add up on screen, so the total row is the API's own `total`
 * rather than a sum computed here: if the two ever disagree, the server is right and the discrepancy should be visible
 * rather than papered over by a browser-side addition.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { onBeforeRouteUpdate, useRoute } from 'vue-router';
import ClosedPart from '../components/ClosedPart.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import FreshnessBanners from '../components/FreshnessBanners.vue';
import FreshnessLine from '../components/FreshnessLine.vue';
import PageComing from '../components/layout/PageComing.vue';
import LeadArea from '../components/layout/LeadArea.vue';
import Gripping from '../components/layout/Gripping.vue';
import Later from '../components/layout/Later.vue';
import RoundWay from '../components/layout/RoundWay.vue';
import Piece from '../components/layout/Piece.vue';
import TileGrid from '../components/layout/TileGrid.vue';
import Tile from '../components/layout/Tile.vue';
import Ages from '../components/marks/Ages.vue';
import Course from '../components/marks/Course.vue';
import Dial from '../components/marks/Dial.vue';
import Falls from '../components/current/Falls.vue';
import { useFalls } from '../composables/useFalls.js';
import Hundred from '../components/marks/Hundred.vue';
import Pair from '../components/marks/Pair.vue';
import Posts from '../components/marks/Posts.vue';
import Tiny from '../components/marks/Tiny.vue';
import Split from '../components/marks/Split.vue';
import UiIcon from '../components/UiIcon.vue';
import Sheet from '../components/layout/Sheet.vue';
import SheetPart from '../components/layout/SheetPart.vue';
import Statement from '../components/charts/Statement.vue';
import FigureText from '../components/ui/FigureText.vue';
import Untold from '../components/ui/Untold.vue';
import ChangeBadge from '../components/ChangeBadge.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import { isolateFigures } from '../components/figureText.js';
import { basisText, isAvailable, isEstimate, isRange, unavailableText } from '../lib/metric.js';
import { whyMissing } from '../lib/figureNotes.js';
import { basesOf, untoldOf } from '../lib/untold.js';
import { sayBasisAbove } from '../composables/useEstimates.js';
import MetricNotes from '../components/MetricNotes.vue';
import OpenableLink from '../components/legal/OpenableLink.vue';
import StateBlock from '../components/StateBlock.vue';
import DataTable from '../components/DataTable.vue';
import { analytics, cashFlow, records } from '../api/endpoints.js';
import StatusChip from '../components/StatusChip.vue';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useMayAct } from '../composables/useMayAct.js';
import { useNarrow } from '../composables/useNarrow.js';
import { useOpenable } from '../composables/useOpenable.js';
import { usePanel } from '../composables/usePanel.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatList, formatNumber } from '../lib/format.js';
import { formatDecimal, formatPercent } from '../lib/money.js';
import { ageingRow } from '../lib/ageing.js';
import DirectionMark from '../components/ui/DirectionMark.vue';

const filters = useFilterStore();
const auth = useAuthStore();
const { t, tn, locale } = useI18n();
const mayAct = useMayAct();

// A figure told elsewhere leads here with its books and its days. Before the first question is asked.
const follow = ({ query }) => filters.follow(query, auth.companies, auth.mayCombine);
follow(useRoute());
onBeforeRouteUpdate(follow);

const filterOpen = ref(false);
// The first question of the page: what leads it waits for nothing that is asked for the pieces beside it.
const { data, state, load, blocked } = useResource((signal) => analytics.finance(filters.query, signal), { immediate: true });

/*
 * What this business calls the party that owes it money — V3 §15. The same word the invoices
 * list is headed with: these are the people on those invoices, so the two must agree.
 */
const terminology = useTerminologyStore();
terminology.load();

const payload = computed(() => data.value?.data ?? null);
const meta = computed(() => payload.value?.meta ?? null);
const money = computed(() => ({ currency: meta.value?.reporting_currency ?? null, decimals: meta.value?.reporting_currency_decimals ?? 3 }));
/** The days the answer covers, in the words the period control uses, so the two never disagree. */
const period = computed(() => {
    const range = meta.value?.range ?? null;
    if (range === null) return null;
    if (range.preset && range.preset !== 'custom') return t(`range.${range.preset}`);

    return range.start && range.end ? `${formatDate(range.start, locale.value)} \u2013 ${formatDate(range.end, locale.value)}` : null;
});

const revenue = computed(() => payload.value?.revenue ?? null);
const profit = computed(() => payload.value?.profitability ?? null);
const capital = computed(() => payload.value?.working_capital ?? null);
const cash = computed(() => payload.value?.cash ?? null);
const against = computed(() => payload.value?.comparison ?? null);

/** Expenses nobody has said the kind of. Nearly every company has none, and is shown no figure for them. */
const hasUnknown = computed(() => {
    const amount = profit.value?.unclassified_expenses?.value;

    return amount !== null && amount !== undefined && Number(amount) !== 0;
});
/** Where the reader may not see that figure, or nobody has it, whether something waits is not known, and nothing here says that nothing does. */
const kinds = computed(() => profit.value?.unclassified_expenses ?? null);
const unseenMargin = computed(() => (isAvailable(profit.value?.gross_margin_percent) || isRange(profit.value?.gross_margin_percent) ? [] : untoldOf([
    { name: t('finance.gross_margin_percent'), metric: profit.value?.gross_margin_percent }, { name: t('look.gross'), metric: profit.value?.gross_profit },
], { t, locale: locale.value, least: 1 }).untold));
/*
 * Whoever may see neither the profit, nor the cash, nor what is owed reads what was sold as the figure that leads, and what is withheld by its
 * names under one reason beside it: eight pieces that each refuse one figure tell nobody anything.
 */
const isWithheld = (metric) => metric?.reason === 'not_permitted' && !isAvailable(metric);
const seesLittle = computed(() => isAvailable(revenue.value?.net_invoiced_sales) && [profit.value?.net_profit, cash.value?.cash_position, capital.value?.receivables].every(isWithheld));
const withheld = computed(() => untoldOf([
    ...['credit_notes', 'ledger_revenue'].map((key) => ({ name: t(`finance.${key}`), metric: revenue.value?.[key] })),
    ...['net_profit', 'operating_profit', 'gross_profit', 'gross_margin_percent', 'cost_of_sales', 'operating_expenses', 'unclassified_expenses'].map((key) => ({ name: t(`finance.${key}`), metric: profit.value?.[key] })),
    { name: t('finance.cash_position'), metric: cash.value?.cash_position },
    ...['receivables', 'payables'].map((key) => ({ name: t(`finance.${key}`), metric: capital.value?.[key] })),
    ...(ageing.value ? [{ name: t('finance.ageing'), metric: ageing.value.current }] : []),
    ...(billed.read.state.value === 'forbidden' ? [{ name: t('look.invoicedCollected'), metric: profit.value?.net_profit }] : []),
], { t, locale: locale.value, least: 1 }).untold);
const opensKinds = computed(() => hasUnknown.value && auth.can('finance.view_expenses'));

/** What several of these figures are estimates for, said once above them where it is one and the same. */
const sharedBasis = computed(() => {
    const said = Object.values(profit.value ?? {}).filter((one) => isEstimate(one) && one.basis).map((one) => basisText(one, t, locale.value));

    return said.length > 1 && new Set(said).size === 1 ? said[0] : null;
});
sayBasisAbove(sharedBasis);
/** And where it is one alone, or they rest on different things, each basis with the figures it is of: a mark says it to a pointer and not to a finger. */
const restsOn = computed(() => basesOf([revenue, profit, cash, capital].flatMap((band) => Object.entries(band.value ?? {})).filter(([key]) => key !== 'receivables_ageing')
    .map(([key, metric]) => ({ name: t(`finance.${key}`), metric })), { t, locale: locale.value })
    .map(({ why, names }) => isolateFigures(why === sharedBasis.value ? why : `${formatList(names, locale.value)}: ${why}`)));
const ageing = computed(() => capital.value?.receivables_ageing ?? null);

const bands = computed(() => ({ revenue: revenue.value, profitability: profit.value }));

/**
 * The statement: every figure of the three bands, in the order of the books, each a line that opens. `isTotal` is a
 * line that stands on nought in the waterfall beside it; the rest are steps.
 */
const lines = computed(() => {
    if (payload.value === null) return [];
    const of = (band, key, more = {}) => {
        const metric = bands.value[band]?.[key] ?? capital.value?.[key] ?? cash.value?.[key] ?? null;
        const change = against.value?.[key] ?? null;

        return {
            key,
            name: t(`finance.${key}`),
            value: metric?.value ?? null,
            change: change?.percent?.value ?? null,
            isBetter: change?.favourable ?? null,
            note: isEstimate(metric) ? t('metric.estimate') : null,
            isGuess: isEstimate(metric),
            ...more,
        };
    };

    /*
     * The cost is taken from what the ledger booked, and the first line is what was invoiced. Where the two books differ, the step
     * between them stands as a line of its own, hatched, so that every bar ends where the next one begins; it is not explained, and is not
     * given a figure the server never sent.
     */
    const [billed, booked] = [revenue.value?.net_invoiced_sales?.value, revenue.value?.ledger_revenue?.value].map((v) => (v == null ? null : Number(v)));
    const between = billed === null || booked === null ? 0 : billed - booked;

    const all = [
        of('revenue', 'net_invoiced_sales', { isTotal: true, parts: [of('revenue', 'credit_notes'), ...(between === 0 ? [of('revenue', 'ledger_revenue')] : [])] }),
        ...(between === 0 ? [] : [
            { key: 'between', name: t('current.gap'), value: String(between), say: t('current.gapSay'), sign: -Math.sign(between), isUnknown: true, hue: 'graphite' },
            of('revenue', 'ledger_revenue', { isTotal: true }),
        ]),
        of('profitability', 'cost_of_sales', { sign: -1 }),
        of('profitability', 'gross_profit', { isTotal: true }),
        of('profitability', 'operating_expenses', { sign: -1, hue: 'coral' }),
        of('profitability', 'operating_profit', { isTotal: true }),
        ...(hasUnknown.value ? [of('profitability', 'unclassified_expenses', { sign: -1, isUnknown: true, hue: 'orchid' })] : []),
        of('profitability', 'net_profit', { isTotal: true }),
    ];

    // What is withheld stands by its names beside the figure that leads, and not once more on a row each.
    return seesLittle.value ? all.filter(({ value }) => value !== null) : all;
});

/** Why a line of the statement or a band of the ages is not known, without what stands in the place of a figure already. */
const whyNone = (figures, said) => whyMissing(figures, { t, locale: locale.value }, said).map(isolateFigures);
const linesSay = computed(() => {
    if (seesLittle.value || payload.value === null) return [];
    const [sold, earned] = [revenue.value ?? {}, profit.value ?? {}];

    return whyNone(
        [...['credit_notes', 'ledger_revenue'].map((key) => [key, sold[key]]), ...['cost_of_sales', 'gross_profit', 'operating_expenses'].map((key) => [key, earned[key]])].map(([key, metric]) => ({ label: t(`finance.${key}`), metric })),
        [sold.net_invoiced_sales, earned.operating_profit, earned.net_profit, earned.gross_margin_percent],
    );
});
const bandsSay = computed(() => (ageing.value === null ? [] : whyNone(
    [...AGEING_ROWS.map((row) => ({ label: t(`finance.${row.label}`), metric: ageing.value[row.key] })), { label: t('finance.ageingTotal'), metric: ageing.value.total }],
    [capital.value?.receivables],
)));

/** The oldest band is the one that needs somebody, and the drawing says which. */
const oldestShare = computed(() => {
    const whole = Number(ageing.value?.total?.value);
    const old = Number(ageing.value?.overdue_90_plus?.value);

    return Number.isFinite(whole) && Number.isFinite(old) && whole > 0 ? (old / whole) * 100 : null;
});

/*
 * Where all that was booked as revenue went. The four parts are the server's own, and the band is drawn only where they come
 * to its revenue: a whole that does not add up is not a whole, and the statement below then says it line by line.
 */
const went = computed(() => {
    const parts = [
        ['net_profit', 'violet'], ['cost_of_sales', 'amber'], ['operating_expenses', 'coral'], ...(hasUnknown.value ? [['unclassified_expenses', 'orchid']] : []),
    ].map(([key, hue]) => ({ key, hue, name: t(`finance.${key}`), metric: profit.value?.[key] }));
    const whole = Number(revenue.value?.ledger_revenue?.value ?? NaN);
    const values = parts.map(({ metric }) => Number(metric?.value ?? NaN));
    if (values.some((v) => !(v >= 0)) || !(whole > 0) || Math.abs(values.reduce((all, v) => all + v, 0) - whole) > 0.01) return [];

    return parts.map(({ metric, ...one }) => ({ ...one, value: metric.value, open: isEstimate(metric) }));
});

/* The same way seen from the side, with every account and every kind of expense by its name. */
const left = computed(() => {
    const [net, sales] = [profit.value?.net_profit?.value, revenue.value?.ledger_revenue?.value].map((v) => Number(v ?? NaN));

    return Number.isFinite(net) && sales > 0 ? formatPercent((net / sales) * 100, { locale: locale.value, decimals: 1 }) : null;
});
const falls = useFalls(() => ({ revenue: revenue.value, profit: profit.value, share: left.value }));
const nearFall = ref(null);

/* What was invoiced and what came in, month by month, on one scale. */
const billed = usePanel('invoicing_trend', { byDay: true });
const received = usePanel('collection_trend', { byDay: true });
const invoiced = computed(() => billed.course('invoiced_total'));
const cameIn = computed(() => {
    const by = new Map(received.course('collections').map(({ key, value }) => [key, value]));

    return { name: t('look.collected'), values: invoiced.value.map(({ key }) => by.get(key) ?? null) };
});

/** What came in, period by period, for the block that says its sum. */
const taken = computed(() => received.course('collections'));

/* What the balance is expected to do in the thirty days ahead: today is known, the rest is not and is drawn so. */
const opens = useOpenable();
const narrow = useNarrow('row');
const ahead = useResource((signal) => cashFlow.statement({ ...filters.query, range: undefined }, signal));
const wayAhead = computed(() => {
    const said = ahead.data.value?.data;
    if (!said?.buckets?.length || said.opening_cash?.value == null || said.buckets.some(({ closing }) => closing?.value == null)) return [];

    return [{ key: 'today', name: t('look.today'), value: said.opening_cash.value }, ...said.buckets.map(({ bucket, closing }) => ({ key: bucket, name: formatDate(bucket, locale.value), value: closing.value }))];
});

/** Why there is no course ahead, in the server's reason for the first day it could not close. */
const noWay = computed(() => {
    const missing = ahead.data.value?.data?.buckets?.find(({ closing }) => closing?.value == null)?.closing;

    return missing ? unavailableText(missing, t, locale.value) : null;
});

/** The two days of it that count: the lowest balance and the last. */
const ends = computed(() => {
    const way = wayAhead.value;
    if (way.length < 2) return [];
    const low = way.reduce((found, one) => (Number(one.value) < Number(found.value) ? one : found));
    const say = (one) => formatDecimal(String(one.value), { compact: true, decimals: 0, locale: locale.value });

    // Where both read the same, it is one figure and is said once.
    return [{ key: 'low', name: t('current.lowest'), say: say(low) }, ...(say(low) === say(way.at(-1)) ? [] : [{ key: 'last', name: t('current.closing'), say: say(way.at(-1)) }])];
});

/*
 * Who settles late, measured from the ledger rather than read off the ageing buckets. Ageing
 * says what is owed now; this says what happened to everything already settled, which the
 * ageing table cannot show at all. It is not scoped to the selected period, because a habit
 * is not a month.
 */
const slowest = useResource((signal) => records.paymentBehaviour({}, signal));

const slowestRows = computed(() => slowest.data.value?.data?.rows ?? []);
const slowestMeta = computed(() => slowest.data.value?.data ?? null);

const slowestColumns = computed(() => [
    { key: 'name', label: terminology.term('customer', t('customers.name')) },
    { key: 'invoices', label: t('finance.invoices'), align: 'end', numeric: true },
    // `sentence`, because `delayText()` renders "3 days late" rather than a bare figure:
    // lining digits and the right edge, without the left-to-right override that reorders
    // the Arabic words around the number.
    { key: 'average_days', label: t('payment.averageDays'), align: 'end', numeric: true, sentence: true, figure: true },
    { key: 'worst_days', label: t('payment.worstDays'), align: 'end', numeric: true, sentence: true },
    { key: 'on_time', label: t('payment.onTime'), align: 'end', numeric: true },
]);

/** A signed day count written as a direction and a word, never as a colour alone. */
function delayText(days) {
    const value = Number(days);
    if (!Number.isFinite(value)) return '—';
    if (value === 0) return t('payment.sameDay');

    const size = formatNumber(Math.abs(value).toFixed(Number.isInteger(value) ? 0 : 1), {
        locale: locale.value,
        decimals: Number.isInteger(value) ? 0 : 1,
    });

    return value < 0
        ? t('payment.daysEarly', { count: size })
        : t('payment.daysLate', { count: size });
}

/** Paid early is the good way, and points up. */
const delayOf = (days) => (Number(days) < 0 ? 'up' : 'down');

const AGEING_ROWS = [
    { key: 'current', label: 'ageingCurrent' },
    { key: 'overdue_1_30', label: 'overdue_1_30', short: '1–30' },
    { key: 'overdue_31_60', label: 'overdue_31_60', short: '31–60' },
    { key: 'overdue_61_90', label: 'overdue_61_90', short: '61–90' },
    { key: 'overdue_90_plus', label: 'overdue_90_plus', short: '90+' },
];

/*
 * How one ageing band is drawn — see `lib/ageing.js`. A band in credit (an unapplied credit note, an unmatched
 * receipt) has no length and keeps its word instead, which reads as money owed back rather than as a broken screen.
 */
const ageingBars = computed(() => (ageing.value === null ? [] : AGEING_ROWS.map((row) => {
    const band = ageingRow(ageing.value[row.key], ageing.value.total);

    return {
        key: row.key,
        name: t(`finance.${row.label}`),
        short: row.key === 'current' ? null : row.short,
        value: ageing.value[row.key]?.value ?? null,
        // A band in credit is owed back: it has no share of what is owed, and its word says so.
        share: band.measured && !band.credit ? band.share / 100 : undefined,
        note: band.credit ? t('finance.ageingCredit') : null,
    };
})));

/** Beside the profit: what was sold and what the work itself earned. */
const beside = computed(() => [
    { key: 'net_invoiced_sales', metric: revenue.value?.net_invoiced_sales, change: against.value?.net_invoiced_sales },
    { key: 'operating_profit', metric: profit.value?.operating_profit, change: against.value?.operating_profit },
]);

/** What is owed by the business as a share of what is owed to it. */
const forOne = computed(() => {
    const ours = Number(capital.value?.receivables?.value ?? NaN), theirs = Number(capital.value?.payables?.value ?? NaN);

    return ours > 0 && theirs >= 0 && theirs <= ours ? ((theirs / ours) * 100).toFixed(2) : null;
});
/** Where more is owed than is owed to the business, the hundred is what is owed, and the dots are how much of it is covered. */
const covered = computed(() => {
    const ours = Number(capital.value?.receivables?.value ?? NaN), theirs = Number(capital.value?.payables?.value ?? NaN);

    return ours >= 0 && theirs > ours ? ((ours / theirs) * 100).toFixed(2) : null;
});

const seesLatePayers = computed(() => !auth.closedPartOf('finance', 'latePayers'));

onMounted(() => { if (opens('/cash-flow')) ahead.load(); });

// Settlement history is not scoped to the period, so it is fetched once rather than on every filter change. It stands at the end of the
// page, and is asked for once the page has its first answer: the server is not busy with it while somebody waits for the first figure.
const stop = watch(state, (now) => {
    if (['idle', 'loading'].includes(now)) return;
    if (seesLatePayers.value) slowest.load();
    stop();
});

watch(() => filters.query, () => { load(); if (opens('/cash-flow')) ahead.load(); }, { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader :title="t('finance.title')" show-range @open-filters="filterOpen = true">
            <template #actions>
                <FreshnessLine :freshness="meta?.freshness" />
            </template>
        </PageHeader>

        <PageComing v-if="blocked || (state === 'loading' && !payload)" :state="state" form="bay" :reach="262" :rows="[492, 236]" @retry="load" />

        <template v-else>
            <FreshnessBanners :freshness="meta?.freshness" :demo-mode="auth.demoMode" />

            <LeadArea
                v-if="seesLittle" :label="t('finance.net_invoiced_sales')" :period="period" :metric="revenue.net_invoiced_sales" :to="opens('/invoices')"
            >
                <template v-if="against?.net_invoiced_sales" #change>
                    <ChangeBadge v-if="isAvailable(against.net_invoiced_sales.percent)" :percent="against.net_invoiced_sales.percent" :direction="against.net_invoiced_sales.direction" :favourable="against.net_invoiced_sales.favourable" />
                    <span v-if="against.net_invoiced_sales.previous">{{ t('metric.previous') }}: <FigureText :metric="against.net_invoiced_sales.previous" :show-currency="false" /></span>
                </template>
                <template #beside><Tile :wide="12" :title="t('finance.withheld')"><Untold :groups="withheld" /></Tile></template>
            </LeadArea>
            <Gripping v-else form="bay" :wide="4" :reach="falls ? 262 : 114" :rows="falls ? [492, 236] : [286, 250]">
              <template #lead="{ grips }">
              <!-- The end of the way, and the band every booked dinar went along. The balance grips into its corner. -->
              <Piece as="section" hue="ink" class="end tile--row" :grips="grips" aria-labelledby="end-name">
                <div class="end__top">
                  <div>
                    <h2 id="end-name" class="end__name">{{ t('finance.net_profit') }} <span v-if="period"><bdi>{{ period }}</bdi></span></h2>
                    <p class="end__figure big"><FigureText :metric="profit?.net_profit" reason /></p>
                    <div class="end__under">
                      <span v-if="isAvailable(against?.net_profit?.percent) || isAvailable(against?.net_profit?.points)" class="moved"><ChangeBadge :percent="against.net_profit.percent" :points="against.net_profit.points" :direction="against.net_profit.direction" :favourable="against.net_profit.favourable" /></span>
                      <span v-if="against?.net_profit?.previous && isAvailable(profit?.net_profit)" class="end__before">{{ t('metric.previous') }}: <FigureText :metric="against.net_profit.previous" :show-currency="false" /></span>
                    </div>
                  </div>
                  <dl class="end__beside">
                    <div v-for="one in beside" :key="one.key">
                      <dt>{{ t(`finance.${one.key}`) }}</dt>
                      <dd class="big"><FigureText :metric="one.metric" :show-currency="false" reason /></dd>
                      <dd v-if="one.change" class="end__moved">
                        <Pair v-if="one.change?.previous?.value != null" :now="one.metric?.value ?? null" :before="one.change.previous.value" hue="violet" :open="isEstimate(one.metric)" />
                        <ChangeBadge v-if="one.change" :percent="one.change.percent" :points="one.change.points" :direction="one.change.direction" :favourable="one.change.favourable" />
                      </dd>
                    </div>
                  </dl>
                </div>
                <Falls v-if="falls" v-model:near="nearFall" class="end__falls" v-bind="falls" :label="t('current.accounts')" :height="336" :most="150" :start="124" />
                <Split v-else-if="went.length" class="end__band" :parts="went" :label="t('finance.ledger_revenue')" :height="66" />
              </Piece>
              </template>

              <!-- Money in hand, and where the documents say it goes. -->
              <template #beside>
              <Piece as="section" :hue="isAvailable(cash?.cash_position) ? 'azure' : null" class="hand tile--row" :cuts="opens('/cash-flow') ? { be: [62, 62] } : {}" aria-labelledby="hand-name">
                <h2 id="hand-name" class="hand__name">{{ t('finance.cash_position') }}</h2>
                <p class="hand__figure big"><FigureText :metric="cash?.cash_position" reason /></p>
                <template v-if="wayAhead.length">
                  <p class="hand__say">{{ t('look.cash30') }}</p>
                  <dl v-if="falls" class="hand__ends">
                    <div v-for="one in ends" :key="one.key"><dt>{{ one.name }}</dt><dd class="num">{{ one.say }}</dd></div>
                  </dl>
                  <Course class="hand__way" :points="wayAhead" :label="t('look.cash30')" :height="falls ? 330 : 206" :currency="money.currency" :decimals="money.decimals" />
                </template>
                <!-- A course that is withheld or breaks off leaves its room with the reason in it, and not empty. -->
                <template v-else-if="noWay">
                  <p class="hand__say">{{ t('look.cash30') }}</p>
                  <p class="hand__why">{{ noWay }}</p>
                </template>
                <template v-if="opens('/cash-flow')" #cut><RoundWay :to="opens('/cash-flow')" :label="t('look.cash30')" /></template>
              </Piece>
              </template>

              <!-- What was invoiced as columns, what came in as a course over them. -->
              <Tile class="at-both" :title="t('look.invoicedCollected')" :to="'/invoices'">
                <template #acts>
                  <p v-if="invoiced.length" class="keys"><span><i class="keys__post" />{{ t('look.invoiced') }}</span><span><i class="keys__line" />{{ t('look.collected') }}</span></p>
                </template>
                <Posts v-if="invoiced.length" class="push" :items="invoiced" :line="cameIn" hue="violet" :height="172" :label="t('look.invoicedCollected')" :currency="money.currency" :decimals="money.decimals" />
                <Untold v-else-if="billed.read.state.value === 'forbidden'" :groups="[{ why: t('metric.reason.not_permitted'), names: [t('look.invoiced'), t('look.collected')] }]" />
                <StateBlock v-else-if="billed.read.blocked.value || billed.read.isReady.value" :state="billed.read.blocked.value ? billed.read.state.value : 'empty'" depth="line" @retry="billed.read.load" />
              </Tile>

              <Tile class="at-margin" :title="t('finance.gross_margin_percent')">
                <Untold v-if="unseenMargin.length" :groups="unseenMargin" />
                <div v-else class="margin">
                  <Dial :value="profit?.gross_margin_percent?.value ?? null" :open="isEstimate(profit?.gross_margin_percent)" :label="t('finance.gross_margin_percent')" :size="216" :thick="34" hue="violet">
                    <span class="margin__figure big"><FigureText :metric="profit?.gross_margin_percent" kind="percent" reason /></span>
                  </Dial>
                  <p class="margin__of"><span>{{ t('look.gross') }}</span><b class="num"><FigureText :metric="profit?.gross_profit" :show-currency="false" /></b></p>
                </div>
              </Tile>

            </Gripping>

            <Later>
            <TileGrid v-if="!seesLittle">
              <!-- What is owed to the business, by how long it has been owed: every band with its amount to the last figure and its share. -->
              <Piece v-if="ageing" as="section" :hue="isAvailable(capital?.receivables) ? 'coral' : null" class="owed tile--row" :cuts="opens('/invoices') ? { te: [62, 62] } : {}" aria-labelledby="owed-name">
                <div class="owed__says">
                  <h2 id="owed-name" class="hand__name">{{ t('finance.receivables') }}</h2>
                  <p class="owed__figure big"><FigureText :metric="capital?.receivables" reason /></p>
                  <p v-if="oldestShare !== null" class="owed__old">{{ t('finance.ageingFinding', { share: formatPercent(oldestShare, { locale, decimals: 0 }) }) }}</p>
                </div>
                <Ages v-if="ageingBars.some(({ value }) => value !== null)" class="owed__ages" :items="ageingBars" :label="t('finance.ageing')" :height="narrow ? 150 : 190" :named="narrow" />
                <!-- Where no band may be seen the reason over them says it once, and no row repeats it. -->
                <dl v-if="ageingBars.some(({ value }) => value !== null)" class="bands" :aria-label="t('finance.ageing')">
                  <div v-for="one in ageingBars" :key="one.key">
                    <dt>{{ one.name }}</dt>
                    <dd class="bands__sum"><FigureText :metric="ageing[one.key]" :show-currency="false" /></dd>
                    <dd v-if="one.note || one.share !== undefined" class="bands__share">{{ one.note ?? formatPercent(one.share * 100, { locale, decimals: 1 }) }}</dd>
                  </div>
                  <!-- The books and the bands are two sums of the server; where they part, both are said. -->
                  <div v-if="ageing.total?.value != null && ageing.total.value !== capital?.receivables?.value" class="bands__all">
                    <dt>{{ t('finance.ageingTotal') }}</dt>
                    <dd class="bands__sum"><FigureText :metric="ageing.total" :show-currency="false" /></dd>
                  </div>
                </dl>
                <NoteLine class="owed__why" :notes="bandsSay" />
                <template v-if="opens('/invoices')" #cut><RoundWay :to="opens('/invoices')" :label="t('nav.invoices')" /></template>
              </Piece>

              <!-- What waits for a decision of somebody here. -->
              <Piece as="section" :hue="hasUnknown ? (mayAct ? 'lime' : 'graphite') : null" class="waits" :aria-label="t('finance.needsYou')">
                <template v-if="hasUnknown">
                  <p class="waits__kind"><UiIcon name="alert" :size="16" />{{ t('finance.needsYou') }}</p>
                  <h2 class="waits__name">{{ t('finance.unclassified_expenses') }}</h2>
                  <p class="waits__figure big"><FigureText :metric="profit?.unclassified_expenses" /></p>
                  <OpenableLink v-if="opensKinds" class="waits__act" to="/finance/account-kinds">{{ t('accountKinds.give') }}</OpenableLink>
                  <p v-else class="waits__note">{{ t('finance.kindsMeans') }}</p>
                </template>
                <template v-else-if="kinds && !isAvailable(kinds)">
                  <p class="waits__kind">{{ t('finance.unclassified_expenses') }}</p>
                  <p class="waits__why"><FigureText :metric="kinds" reason /></p>
                </template>
                <p v-else class="waits__quiet"><UiIcon name="done" :size="20" />{{ t('finance.nothingWaits') }}</p>
              </Piece>

              <Tile :wide="ageing ? 4 : 6" :title="t('finance.payables')">
                <p class="owe__figure big"><FigureText :metric="capital?.payables" :show-currency="false" reason /></p>
                <template v-if="forOne !== null">
                  <Hundred class="push" hue="coral" :value="forOne" :open="isEstimate(capital?.payables)" :across="25" :label="`${t('finance.payables')} / ${t('finance.receivables')}: ${forOne}%`" />
                  <p class="owe__of">{{ formatPercent(forOne, { locale, decimals: 0 }) }} {{ t('look.ofOwedToUs') }}</p>
                </template>
                <template v-else-if="covered !== null">
                  <Hundred class="push" hue="azure" :value="covered" :open="isEstimate(capital?.receivables)" :across="25" :label="`${t('finance.receivables')} / ${t('finance.payables')}: ${covered}%`" />
                  <p class="owe__of">{{ t('look.coversOfOwed', { share: formatPercent(covered, { locale, decimals: 0 }) }) }}</p>
                </template>
              </Tile>
            </TileGrid>

            <!--
                The statement. Every figure that was a tile is a line here, with its change against the period before
                and its share of what was invoiced; revenue per ledger and credit notes open under net invoiced sales,
                because they say the same money another way.
            -->
            <Sheet :title="t('finance.statement')" :period="period">
                <SheetPart>
                    <Statement
                        :rows="lines"
                        :currency="money.currency"
                        :decimals="money.decimals"
                        :label="t('finance.statement')"
                        :against="t('metric.previous')"
                        :share-name="`${t('chart.kit.share')} ${t('current.ofInvoiced')}`"
                        :height="300"
                    />
                </SheetPart>

                <SheetPart>
                    <NoteLine :notes="[...linesSay, ...restsOn]" marked />
                    <MetricNotes
                        source="kpis"
                        :metrics="[
                            'net_invoiced_sales', 'credit_notes', 'ledger_revenue',
                            'cost_of_sales', 'gross_profit', 'gross_margin_percent',
                            'operating_expenses', 'operating_profit',
                            ...(hasUnknown ? ['unclassified_expenses'] : []), 'net_profit',
                        ]"
                    />
                </SheetPart>
            </Sheet>

            <ClosedPart part="latePayers" />
            <!-- What came in, beside who keeps it waiting. -->
            <TileGrid>
                <Tile class="came" :hue="isAvailable(cash?.collections) ? 'azure' : null" :wide="seesLatePayers ? 4 : 12" :title="t('finance.collections')" :period="period">
                    <p class="capital__in big"><FigureText :metric="cash?.collections" reason /></p>
                    <Tiny v-if="isAvailable(cash?.collections) && taken.length > 1" class="capital__course" :values="taken.map(({ value }) => value)" hue="chalk" :height="narrow ? 168 : 300" :label="t('finance.collections')" />
                    <p v-if="isAvailable(cash?.collections) && taken.length > 1" class="capital__days"><bdi>{{ taken[0].short ?? taken[0].name }}</bdi><bdi>{{ taken.at(-1).short ?? taken.at(-1).name }}</bdi></p>
                    <template #foot><MetricNotes source="kpis" :metrics="['receivables', 'payables', 'collections', 'cash_position', 'receivables_ageing']" /></template>
                </Tile>
            <Sheet v-if="seesLatePayers" class="slow" :title="t('payment.slowest')">
                <SheetPart flush>
                    <DataTable
                        :columns="slowestColumns"
                        :rows="slowestRows"
                        row-key="id"
                        :most="6"
                        :loading="slowest.isLoading.value && !slowestRows.length"
                        :state="slowest.state.value"
                        :empty-text="t('payment.rankEmpty')"
                        :row-to="(row) => `/customers/${row.id}`"
                        @retry="slowest.load()"
                    >
                        <template #cell-name="{ row }">
                            <span class="slowest__name" dir="auto">{{ row.name }}</span>
                        </template>
                        <template #cell-invoices="{ row }">{{ formatNumber(row.invoices, { locale, decimals: 0 }) }}</template>
                        <template #cell-average_days="{ row }"><DirectionMark v-if="Number(row.average_days)" :direction="delayOf(row.average_days)" /> {{ delayText(row.average_days) }}</template>
                        <template #cell-worst_days="{ row }"><DirectionMark v-if="Number(row.worst_days)" :direction="delayOf(row.worst_days)" /> {{ delayText(row.worst_days) }}</template>
                        <template #cell-on_time="{ row }">
                            <span class="habit"><span class="habit__bar" aria-hidden="true"><i v-for="n in Math.min(40, row.on_time + row.late)" :key="n" :class="{ late: n > row.on_time }" /></span>
                            <b>{{ formatNumber(row.on_time, { locale, decimals: 0 }) }}</b>
                            <small class="slowest__late">{{ t('payment.late') }} {{ formatNumber(row.late, { locale, decimals: 0 }) }}</small></span>
                        </template>
                    </DataTable>
                </SheetPart>

                <template #foot>
                    <NoteLine
                        :notes="[
                            slowestMeta?.excluded_too_few ? tn('payment.excludedTooFew', slowestMeta.excluded_too_few, { count: slowestMeta.excluded_too_few }) : null,
                            locale === 'ar' ? slowestMeta?.caveat_ar : slowestMeta?.caveat,
                        ]"
                    />
                </template>
            </Sheet>
            </TileGrid>

        <!--
            The reporting currency and the tax basis in force. `FinanceMetrics::netInvoicedSales()` reads
            `amount_total` or `amount_untaxed` from `$context->includeTax` at runtime, so which basis a figure is on
            belongs on the screen that shows it.
        -->
        <p v-if="meta" class="t-body-sm page__footnote">
            <StatusChip tone="neutral" :label="meta.reporting_currency" />
            <StatusChip
                tone="neutral"
                :label="meta.tax_basis === 'including_tax' ? t('filters.includingTax') : t('filters.excludingTax')"
            />
            <!-- The way in for whoever works with tax and has nothing to do in the compliance center. -->
            <OpenableLink class="page__go" :to="{ name: 'legal.tax' }">{{ t('admin.tax.title') }}</OpenableLink>
        </p>
            </Later>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.at-both :deep(.tile__head) { margin-block-end: 0; }
.push { margin-block-start: auto; }
.end { display: flex; flex-direction: column; padding: var(--space-5) var(--space-5) var(--space-4); }
.end__top { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-3) var(--space-6); }
.end__name { margin: 0; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-head); }
.end__name span { color: var(--text-3); font-weight: 400; }
.end__figure { margin: var(--space-1) 0 0; font-size: clamp(36px, 4.6vw, 66px); line-height: var(--leading-tight); font-weight: var(--weight-name); }
.end__under { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-block-start: var(--space-2); }
.end__before { font-size: var(--type-1); color: var(--text-3); }
.end__beside { display: flex; gap: var(--space-6); margin: 0; }
.end__beside > div { display: grid; align-content: start; justify-items: start; gap: var(--space-2); inline-size: 186px; }
@media (max-width: 719px) { .end__beside { flex: 1 1 100%; gap: var(--space-4); } .end__beside > div { flex: 1 1 0; inline-size: auto; min-inline-size: 0; } }
.end__beside .end__moved { display: grid; justify-items: start; gap: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-text); }
.end__beside .end__moved > :first-child { inline-size: 100%; }
.end__beside dt { font-size: var(--type-1); color: var(--text-2); }
.end__beside dd { margin: 0; white-space: nowrap; font-size: var(--type-5); font-weight: var(--weight-name); line-height: var(--leading-tight); }
@media (max-width: 719px) { .end__beside dd { font-size: var(--type-4); } }
.end__band { margin-block-start: auto; padding-block-start: var(--space-4); }
.moved { display: inline-flex; padding: var(--space-1) var(--space-3); border-radius: var(--corner-pill); background: var(--control); }

.hand { display: flex; flex-direction: column; padding: var(--space-5) var(--space-5) var(--space-4); }
.hand__name { margin: 0; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-head); }
.hand__figure { margin: var(--space-1) 0 0; font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-name); }
.hand__ends { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-5); margin: var(--space-4) 0 0; }
.hand__ends dt { font-size: var(--type-0); line-height: var(--leading-head); }
.hand__ends dd { margin: 0; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-tight); }
.hand__say { margin: var(--space-2) 0 0; font-size: var(--type-1); }
.hand__why { max-inline-size: 34ch; margin: auto 0; font-size: var(--type-3); line-height: var(--leading-body); font-weight: var(--weight-word); }
.hand__way { margin-block: auto 0; margin-inline-end: var(--space-8); }

.keys { display: flex; gap: var(--space-4); margin: 0; font-size: var(--type-0); color: var(--text-2); }
.keys span { display: flex; align-items: center; gap: var(--space-2); }
.keys__post { inline-size: 12px; block-size: 12px; border-radius: var(--corner-mark); background: var(--violet); }
.keys__line { inline-size: 18px; block-size: 3px; border-radius: var(--corner-mark); background: var(--azure-lit); }
.at-both { --line-hue: var(--azure-lit); }
.margin { display: grid; justify-items: center; align-content: end; flex: 1; gap: var(--space-2); }
.margin__figure { font-size: var(--type-5); font-weight: var(--weight-name); line-height: var(--leading-tight); }
.margin__of { display: flex; justify-content: space-between; inline-size: 100%; margin: 0; font-size: var(--type-1); color: var(--text-2); }
.margin__of b { color: var(--text); font-weight: var(--weight-name); }

.owed { display: flex; flex-direction: column; grid-column: 1 / -1; padding: var(--space-5) var(--space-5) var(--space-4); }
.owed__says { padding-inline-end: var(--space-8); }
.owed__figure { margin: var(--space-1) 0 var(--space-1); font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.owed__why { margin-block-start: var(--space-3); }
.owed__old { margin: 0; font-size: var(--type-2); line-height: var(--leading-head); }
.owed__ages { margin-block-start: auto; padding-block-start: var(--space-3); }
.bands { display: grid; grid-auto-flow: column; grid-template-columns: repeat(5, minmax(0, 1fr)); margin: var(--space-2) 0 0; }
.bands > div { display: grid; justify-items: center; align-content: start; text-align: center; }
.bands dt { font-size: var(--type-1); }
.bands dd { margin: 0; }
.bands__sum { font-size: var(--type-1); font-weight: var(--weight-name); white-space: nowrap; }
.bands__share { font-size: var(--type-0); }
.bands > .bands__all { grid-row: 2; grid-column: 1 / -1; display: flex; justify-content: space-between; margin-block-start: var(--space-3); padding-block-start: var(--space-2); border-block-start: 1px solid color-mix(in srgb, currentColor 40%, transparent); }
.owe__figure { margin: 0 0 var(--space-3); font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-name); }
.owe__of { margin: var(--space-2) 0 0; font-size: var(--type-0); color: var(--text-2); }

.waits { display: flex; flex-direction: column; align-items: start; padding: var(--space-5) var(--space-5) var(--space-4); }
.waits__kind { display: flex; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-1); font-weight: 500; }
.waits__name { margin: var(--space-1) 0 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.waits__figure { margin: var(--space-2) 0 var(--space-3); font-size: var(--type-5); font-weight: var(--weight-name); line-height: var(--leading-tight); }
.waits__act { display: inline-flex; align-items: center; min-block-size: 44px; margin-block-start: auto; padding-inline: var(--space-5); border-radius: var(--corner-pill); background: var(--on); color: var(--off); font-size: var(--type-1); font-weight: 500; text-decoration: none; }
.waits__why { margin: var(--space-2) 0 0; }
.waits__note { margin: auto 0 0; font-size: var(--type-1); }
.waits__quiet { display: flex; align-items: center; gap: var(--space-2); margin: auto; font-weight: 500; }

@media (max-width: 640px) { :is(.end, .hand, .owed, .waits) { padding-inline: var(--space-4); } }
@media (min-width: 1100px) { .owed { grid-column: span 8; grid-row: span 2; } .waits { grid-column: span 4; min-block-size: 200px; } .waits:first-child { grid-column: span 6; } }
@media (max-width: 719px) { .owed__figure { font-size: var(--type-5); } }
/* On a phone the bands are read as lines, each with its amount and its share. */
@media (max-width: 640px) {
    .bands { grid-auto-flow: row; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); margin-block-start: var(--space-4); }
    .bands > div, .bands > .bands__all { grid-row: auto; display: grid; grid-template-columns: minmax(0, 1fr) auto 3.6rem; align-items: baseline; justify-items: start; gap: var(--space-2); text-align: start; }
    .bands > .bands__all { margin-block-start: 0; }
    .bands__share { justify-self: end; }
}
.end__falls { margin-block-start: auto; }
.is-gripping .end__falls { margin-inline-end: var(--clear); }
.is-gripping .end__band { margin-inline-end: var(--clear); }

@media (min-width: 1320px) { .slow { grid-column: span 8; } }
.slow { min-inline-size: 0; margin: 0; }
/* Beside each other only where the table keeps its columns. */
@media (max-width: 1319px) { .slow, .came.came { grid-column: 1 / -1; } }
.capital__course { margin-block: auto 0; }
/* Time runs from the left in both languages, and the two days stand under the ends of it. */
.capital__days { direction: ltr; display: flex; justify-content: space-between; margin: var(--space-2) 0 var(--space-3); font-size: var(--type-0); }
.capital__in { margin: 0 0 var(--space-5); font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
@media (max-width: 719px) { .capital__in { font-size: var(--type-5); } }

.page__footnote {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    flex-wrap: wrap;
    margin: 0;
    color: var(--text-2);
}
.page__go { color: var(--text); }

.slowest__name { font-weight: 500; }
.habit { display: inline-flex; align-items: center; gap: var(--space-2); }
.habit__bar { display: flex; gap: var(--space-1); }
.habit__bar i { inline-size: 5px; block-size: 18px; border-radius: var(--corner-mark); background: var(--aqua); }
.habit__bar i.late { background: var(--coral); }
.slowest__late {
    font-size: var(--type-0);
    color: var(--text-2);
}
</style>
