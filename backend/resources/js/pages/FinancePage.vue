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
import Falls from '../components/current/Falls.vue';
import Landscape from '../components/current/Landscape.vue';
import Strata from '../components/current/Strata.vue';
import WaterLine from '../components/current/WaterLine.vue';
import Tile from '../components/layout/Tile.vue';
import TileGrid from '../components/layout/TileGrid.vue';
import NeedsYou from '../components/layout/NeedsYou.vue';
import Sheet from '../components/layout/Sheet.vue';
import SheetPart from '../components/layout/SheetPart.vue';
import Statement from '../components/charts/Statement.vue';
import FigureText from '../components/ui/FigureText.vue';
import ChangeBadge from '../components/ChangeBadge.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import { isolateFigures } from '../components/figureText.js';
import { basisText, isAvailable, isEstimate } from '../lib/metric.js';
import { sayBasisAbove } from '../composables/useEstimates.js';
import MetricNotes from '../components/MetricNotes.vue';
import OpenableLink from '../components/legal/OpenableLink.vue';
import StateBlock from '../components/StateBlock.vue';
import DataTable from '../components/DataTable.vue';
import { analytics, cashFlow, records } from '../api/endpoints.js';
import StatusChip from '../components/StatusChip.vue';
import { useQuestion } from '../composables/useQuestion.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { formatBucket, formatDate, formatNumber } from '../lib/format.js';
import { formatDecimal, formatPercent } from '../lib/money.js';
import DirectionMark from '../components/ui/DirectionMark.vue';

const filters = useFilterStore();
const auth = useAuthStore();
const { t, tn, locale } = useI18n();

/*
 * What this business calls the party that owes it money — V3 §15. The same word the invoices
 * list is headed with: these are the people on those invoices, so the two must agree.
 */
const terminology = useTerminologyStore();
terminology.load();

// A figure told elsewhere leads here with its books and its days. Before the first question is asked.
const follow = ({ query }) => filters.follow(query, auth.companies, auth.mayCombine);
follow(useRoute());
onBeforeRouteUpdate(follow);

const filterOpen = ref(false);
const { data, state, load, blocked } = useResource((signal) => analytics.finance(filters.query, signal));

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
const opensKinds = computed(() => hasUnknown.value && auth.can('finance.view_expenses'));

/** What several of these figures are estimates for, said once above them where it is one and the same. */
const sharedBasis = computed(() => {
    const said = Object.values(profit.value ?? {}).filter((one) => isEstimate(one) && one.basis).map((one) => basisText(one, t, locale.value));

    return said.length > 1 && new Set(said).size === 1 ? said[0] : null;
});
sayBasisAbove(sharedBasis);
const ageing = computed(() => capital.value?.receivables_ageing ?? null);

/*
 * Where the answer holds what it takes: of every hundred that was invoiced, what was left. Where the margin was not worked out no sentence is invented.
 */
const leftShare = computed(() => {
    const [left, sales] = [Number(profit.value?.net_profit?.value), Number(revenue.value?.net_invoiced_sales?.value)];

    return Number.isFinite(left) && Number.isFinite(sales) && sales !== 0 ? formatNumber(((left / sales) * 100).toFixed(1), { locale: locale.value, decimals: 1 }) : null;
});
const finding = computed(() => (leftShare.value === null ? null : t('finance.leftOfHundred', { share: leftShare.value })));

const short = (value) => (value === null || value === undefined ? t('metric.unavailable') : formatDecimal(String(value), { compact: true, decimals: 0, locale: locale.value }));

/*
 * The current from the side. The revenue comes in on its accounts; the cost, each kind of operating expense and what has no kind yet fall out of
 * it. It is drawn only where the parts the server gave come to its own totals, to the last fils: a well that did not would be a lie of the drawing.
 */
const accountName = (row) => String(row.labels.account ?? '—').replace(/^\d+\s+/, '');
const incomes = useQuestion(() => ({ metrics: ['ledger_revenue'], dimensions: ['account'], limit: 12 }));
const spendings = useQuestion(() => ({ metrics: ['operating_expenses'], dimensions: ['account'], limit: 40 }));
const comesTo = (rows, metric, whole) => Math.abs(rows.reduce((sum, row) => sum + Number(row.metrics[metric]?.value ?? 0), 0) - Number(whole)) < 0.5;
const INCOME = ['petrol', 'sky', 'aqua', 'teal'];
const SPENT = ['coral', 'ember', 'coral', 'ember'];
const falls = computed(() => {
    const [income, cost, opex, net] = [revenue.value?.ledger_revenue, profit.value?.cost_of_sales, profit.value?.operating_expenses, profit.value?.net_profit].map((one) => one?.value ?? null);
    if ([income, cost, opex, net].includes(null) || !(Number(income) > 0) || Number(net) <= 0) return null;
    const paid = spendings.rows.value.filter((row) => Number(row.metrics.operating_expenses?.value) > 0);
    const came = incomes.rows.value.filter((row) => Number(row.metrics.ledger_revenue?.value) > 0);
    const byKind = paid.length > 0 && comesTo(paid, 'operating_expenses', opex);
    const kinds = byKind ? paid.slice(0, 4) : [];
    const rest = byKind ? paid.slice(4).reduce((sum, row) => sum + Number(row.metrics.operating_expenses.value), 0) : 0;
    const drops = [
        { key: 'cost_of_sales', name: t('current.cost'), value: cost, say: short(cost), hue: 'gold' },
        ...(byKind ? kinds.map((row, n) => ({ key: `spent-${n}`, name: accountName(row), value: row.metrics.operating_expenses.value, say: short(row.metrics.operating_expenses.value), hue: SPENT[n] })) : [{ key: 'operating_expenses', name: t('finance.operating_expenses'), value: opex, say: short(opex), hue: 'coral' }]),
        ...(rest > 0 ? [{ key: 'spent-rest', name: t('current.others'), value: rest, say: short(rest), hue: 'coral' }] : []),
        ...(hasUnknown.value ? [{ key: 'unclassified_expenses', name: t('current.unclassified'), value: profit.value.unclassified_expenses.value, say: short(profit.value.unclassified_expenses.value), hue: 'ember', isUnsure: true }] : []),
    ];
    const lastSpent = drops.filter(({ key }) => key !== 'unclassified_expenses').at(-1).key;

    return {
        total: income, drops,
        sources: came.length > 0 && comesTo(came, 'ledger_revenue', income)
            ? came.slice(0, 4).map((row, n) => ({ key: `came-${n}`, name: accountName(row), value: row.metrics.ledger_revenue.value, say: short(row.metrics.ledger_revenue.value), hue: INCOME[n] }))
            : [{ key: 'came', name: t('finance.ledger_revenue'), value: income, say: short(income), hue: 'petrol' }],
        marks: [
            { after: null, name: t('finance.ledger_revenue'), say: short(income) },
            { after: 'cost_of_sales', name: t('current.gross'), say: short(profit.value.gross_profit?.value) },
            { after: lastSpent, name: t('finance.operating_profit'), say: short(profit.value.operating_profit?.value) },
        ],
        goal: { key: 'net', name: t('finance.net_profit'), value: net, say: short(net), share: leftShare.value === null ? short(net) : `${leftShare.value}%` },
    };
});
const near = ref(null);

/* The level of the cash over the days to come, as the cash-flow statement expects it. */
const ahead = useResource((signal) => cashFlow.statement({ companies: filters.query.companies, days: 30 }, signal));
const level = computed(() => {
    const answer = ahead.data.value?.data;
    if (!answer?.buckets?.length || !isAvailable(answer.opening_cash)) return null;

    return {
        opening: answer.opening_cash, closing: answer.closing_cash, lowest: answer.minimum_cash,
        points: [{ key: 'now', name: t('current.opening'), value: answer.opening_cash.value }, ...answer.buckets.map((one) => ({ key: one.bucket, name: formatDate(one.bucket.slice(0, 10), locale.value), value: isAvailable(one.closing) ? one.closing.value : null, isAhead: true }))],
    };
});

const months = useQuestion(() => ({ metrics: ['ledger_revenue', 'operating_profit', 'operating_expenses'], grain: 'month', limit: 60 }));
const land = computed(() => {
    const course = months.course.value;
    const values = (key) => course.map((row) => (isAvailable(row.metrics[key]) ? row.metrics[key].value : null));

    return {
        points: course.map((row) => ({ key: row.bucket, name: formatBucket(row.bucket, 'month', locale.value, { long: true }), short: formatNumber(Number(row.bucket.slice(5, 7)), { locale: locale.value }) })),
        rows: [
            { key: 'revenue', name: t('finance.revenue'), hue: 'sky', values: values('ledger_revenue') },
            { key: 'profit', name: t('finance.operating_profit'), hue: 'teal', values: values('operating_profit') },
            { key: 'spent', name: t('current.operating'), hue: 'coral', values: values('operating_expenses') },
        ],
    };
});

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
            ...more,
        };
    };

    return [
        of('revenue', 'net_invoiced_sales', { isTotal: true, parts: [of('revenue', 'credit_notes'), of('revenue', 'ledger_revenue')] }),
        of('profitability', 'cost_of_sales', { sign: -1 }),
        of('profitability', 'gross_profit', { isTotal: true }),
        of('profitability', 'operating_expenses', { sign: -1 }),
        of('profitability', 'operating_profit', { isTotal: true }),
        ...(hasUnknown.value ? [of('profitability', 'unclassified_expenses', { sign: -1, isUnknown: true })] : []),
        of('profitability', 'net_profit', { isTotal: true }),
    ];
});

/** The oldest band is the one that needs somebody, and the drawing says which. */
const oldestShare = computed(() => {
    const whole = Number(ageing.value?.total?.value);
    const old = Number(ageing.value?.overdue_90_plus?.value);

    return Number.isFinite(whole) && Number.isFinite(old) && whole > 0 ? (old / whole) * 100 : null;
});

/**
 * Beside the lead: what waits on this page, the heaviest first. A matter here is one whose figure is on this page and
 * whose act is one press away; its words come out of the dictionary with the server's own amount in them.
 */
const waiting = computed(() => {
    const out = [];
    const old = ageing.value?.overdue_90_plus ?? null;

    /*
     * Each matter is its name and its figure: "Overdue 90+" over 5,307,700.600 KWD. The sentence these two used to be
     * written into said nothing the pair does not, so there is none -- the figure leads, as it does on every signal.
     */
    if (old !== null && Number(old.value) > 0) {
        out.push({
            key: 'old',
            kind: t('finance.overdue_90_plus'),
            figure: { metric: old },
            isLate: true,
            to: '/invoices',
        });
    }
    if (hasUnknown.value) {
        out.push({
            key: 'kinds',
            kind: t('finance.unclassified_expenses'),
            figure: { metric: profit.value?.unclassified_expenses },
            // What the figure costs the reader: the only part of the old sentence the pair of name and figure left unsaid.
            title: t('finance.kindsMeans'),
            to: opensKinds.value ? '/finance/account-kinds' : null,
        });
    }

    return out;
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
    { key: 'average_days', label: t('payment.averageDays'), align: 'end', numeric: true, sentence: true },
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
    { key: 'overdue_1_30', label: 'overdue_1_30' },
    { key: 'overdue_31_60', label: 'overdue_31_60' },
    { key: 'overdue_61_90', label: 'overdue_61_90' },
    { key: 'overdue_90_plus', label: 'overdue_90_plus' },
];

const AGE_HUES = ['aqua', 'sand', 'gold', 'coral', 'ember'];
/* A band in credit is owed back: it has no room in the band and keeps its sign and its word. */
const ages = computed(() => (ageing.value === null ? [] : AGEING_ROWS.map((row, n) => {
    const value = ageing.value[row.key]?.value ?? null;

    return { key: row.key, hue: AGE_HUES[n], value, name: Number(value) < 0 ? `${t(`finance.${row.label}`)} (${t('finance.ageingCredit')})` : t(`finance.${row.label}`) };
})));

const CAPITAL = [
    { key: 'receivables', band: 'working_capital' },
    { key: 'payables', band: 'working_capital' },
    { key: 'collections', band: 'cash' },
    { key: 'cash_position', band: 'cash' },
];

const OWN = { receivables: 'sky', payables: 'coral', collections: 'teal', cash_position: 'lime' };
const capitalFigures = computed(() => CAPITAL.map((one) => ({
    key: one.key,
    hue: OWN[one.key],
    label: t(`finance.${one.key}`),
    metric: (one.band === 'cash' ? cash.value : capital.value)?.[one.key] ?? null,
})));

const capitalTop = computed(() => Math.max(1, ...capitalFigures.value.map(({ metric }) => Number(metric?.value ?? 0))));
const worstOf = computed(() => Math.max(1, ...slowestRows.value.map(({ worst_days: worst }) => Number(worst) || 0)));
const dayShare = (days) => `${(Math.max(0, Number(days) || 0) / worstOf.value) * 100}%`;

const seesLatePayers = computed(() => !auth.closedPartOf('finance', 'latePayers'));

onMounted(() => {
    load();
    ahead.load();

    // Settlement history is not scoped to the period, so it is fetched once rather than on
    // every filter change.
    if (seesLatePayers.value) slowest.load();
});

watch(() => filters.query, () => { load(); ahead.load(); }, { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader :title="t('finance.title')" show-range @open-filters="filterOpen = true">
            <template #actions>
                <FreshnessLine :freshness="meta?.freshness" />
            </template>
        </PageHeader>

        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <StateBlock v-else-if="state === 'loading' && !payload" state="loading" :rows="6" />

        <template v-else>
            <FreshnessBanners :freshness="meta?.freshness" :demo-mode="auth.demoMode" />

            <!--
                The page's one great instrument: the revenue from the side, with every expense falling out of it at its gate, the figures the
                books stop at on the water, and beneath it the level of the cash over the days to come.
            -->
            <Tile class="great" rank="lead" :title="t('current.accounts')" :period="period" :wide="12">
                <template #acts>
                    <span v-for="one in [{ key: 'sales', label: t('finance.net_invoiced_sales'), metric: revenue?.net_invoiced_sales }, { key: 'margin', label: t('finance.gross_margin_percent'), metric: profit?.gross_margin_percent, kind: 'percent' }]" :key="one.key" class="great__fact">{{ one.label }} <b><FigureText :metric="one.metric" :kind="one.kind ?? 'money'" :show-currency="false" /></b></span>
                </template>
                <div class="great__top">
                    <p class="great__figure"><FigureText :metric="profit?.net_profit" reason /></p>
                    <div class="great__beside">
                        <b>{{ t('finance.net_profit') }}</b>
                        <span class="great__moved"><ChangeBadge v-if="against?.net_profit" :percent="against.net_profit.percent" :points="against.net_profit.points" :direction="against.net_profit.direction" :favourable="against.net_profit.favourable" show-label />
                        <span v-if="against?.net_profit?.previous" class="lead__before">{{ t('metric.previous') }}: <FigureText :metric="against.net_profit.previous" :show-currency="false" /></span></span>
                    </div>
                    <p v-if="finding" class="great__reading">{{ finding }}</p>
                </div>
                <div v-if="falls" class="great__way"><Falls v-model:near="near" :label="t('current.accounts')" :sources="falls.sources" :drops="falls.drops" :marks="falls.marks" :goal="falls.goal" :total="falls.total" :height="330" :most="158" /></div>
                <div v-if="level" class="deep">
                    <p class="deep__end"><b>{{ t('current.cashAhead') }}</b><strong><FigureText :metric="level.opening" compact :show-currency="false" /></strong><span>{{ t('current.opening') }}</span></p>
                    <WaterLine :label="t('current.cashAhead')" :points="level.points" :say="short" :height="104" />
                    <p class="deep__end deep__end--far"><strong><FigureText :metric="level.closing" compact :show-currency="false" /></strong><span>{{ t('current.closing') }}, {{ t('current.expected') }}</span></p>
                </div>
            </Tile>

            <TileGrid>
                <NeedsYou class="waits" :title="t('finance.needsYou')" :items="waiting" :nothing="t('finance.nothingWaits')">
                    <template #acts="{ item }">
                        <OpenableLink v-if="item.key === 'kinds' && opensKinds" class="waits__act" to="/finance/account-kinds">{{ t('accountKinds.give') }}</OpenableLink>
                        <OpenableLink v-else-if="item.key === 'old'" class="waits__act" to="/invoices">{{ t('nav.invoices') }}</OpenableLink>
                    </template>
                </NeedsYou>
                <Tile v-if="land.points.length > 1" :title="t('current.years')" :wide="5" tint="sky">
                    <Landscape :label="t('current.years')" :points="land.points" :rows="land.rows" :say="short" :height="178" />
                </Tile>
                <Tile v-if="ageing" :title="t('current.dueCurve')" :wide="4" tint="coral" to="/invoices">
                    <p class="say"><strong><FigureText :metric="ageing.total" :show-currency="false" /></strong><span v-if="oldestShare !== null">{{ t('finance.ageingFinding', { share: formatPercent(oldestShare, { locale, decimals: 0 }) }) }}</span></p>
                    <Strata :label="t('finance.ageing')" :parts="ages" :say="short" :height="58" :columns="2" />
                </Tile>
            </TileGrid>

            <!--
                The statement. Every figure that was a tile is a line here, with its change against the period before
                and its share of what was invoiced; revenue per ledger and credit notes open under net invoiced sales,
                because they say the same money another way.
            -->
            <TileGrid>
                <Tile :title="t('finance.statement')" :period="period" :wide="8">
                    <Statement :rows="lines" :currency="money.currency" :decimals="money.decimals" :label="t('finance.statement')" :against="t('metric.previous')" :height="300" />
                    <template #foot>
                        <NoteLine v-if="sharedBasis" :notes="[isolateFigures(sharedBasis)]" marked />
                        <p v-if="opensKinds" class="statement__act"><router-link to="/finance/account-kinds">{{ t('accountKinds.give') }}</router-link></p>
                        <MetricNotes
                            source="kpis"
                            :metrics="[
                                'net_invoiced_sales', 'credit_notes', 'ledger_revenue',
                                'cost_of_sales', 'gross_profit', 'gross_margin_percent',
                                'operating_expenses', 'operating_profit',
                                ...(hasUnknown ? ['unclassified_expenses'] : []), 'net_profit',
                            ]"
                        />
                    </template>
                </Tile>
                <div class="aside">
                    <Tile :title="t('finance.workingCapital')" tint="teal" class="aside__one">
                        <dl class="stand">
                            <div v-for="one in capitalFigures" :key="one.key" :style="{ '--a': `var(--${one.hue}-a)`, '--b': `var(--${one.hue}-b)` }">
                                <dd><FigureText :metric="one.metric" compact :show-currency="false" reason /></dd>
                                <i aria-hidden="true"><i :style="{ blockSize: `${(Number(one.metric?.value ?? 0) / capitalTop) * 100}%` }" /></i>
                                <dt>{{ one.label }}</dt>
                            </div>
                        </dl>
                        <template #foot><MetricNotes source="kpis" :metrics="['receivables', 'payables', 'collections', 'cash_position', 'receivables_ageing']" /></template>
                    </Tile>
                </div>
            </TileGrid>

            <ClosedPart part="latePayers" />
            <Sheet v-if="seesLatePayers" :title="t('payment.slowest')">
                <SheetPart flush>
                    <DataTable
                        :columns="slowestColumns"
                        :rows="slowestRows"
                        row-key="id"
                        :most="8"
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
                        <template #cell-average_days="{ row }"><span class="lag" aria-hidden="true"><i class="lag__worst" :style="{ inlineSize: dayShare(row.worst_days) }" /><i class="lag__usual" :style="{ inlineSize: dayShare(row.average_days) }" /></span><DirectionMark v-if="Number(row.average_days)" :direction="delayOf(row.average_days)" /> {{ delayText(row.average_days) }}</template>
                        <template #cell-worst_days="{ row }"><DirectionMark v-if="Number(row.worst_days)" :direction="delayOf(row.worst_days)" /> {{ delayText(row.worst_days) }}</template>
                        <template #cell-on_time="{ row }">
                            <span class="pips" aria-hidden="true"><i v-for="n in Math.min(16, row.on_time + row.late)" :key="n" :class="{ 'is-late': n > row.on_time }" /></span>
                            {{ formatNumber(row.on_time, { locale, decimals: 0 }) }}
                            <small class="slowest__late">{{ t('payment.late') }} {{ formatNumber(row.late, { locale, decimals: 0 }) }}</small>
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
        </template>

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

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.great__way { overflow-x: auto; overflow-y: clip; }
@media (min-width: 900px) { .great__way { overflow: visible; } }
.waits__act { font-weight: 500; text-decoration-line: underline; }
.lead__before { font-size: var(--type-1); color: var(--text-2); }
.statement__act { margin: var(--space-2) 0 0; font-size: var(--type-1); }
.statement__act a { color: inherit; text-decoration-line: underline; }

.great :deep(.tile__head) { margin-block-end: 0; }
.great__fact { font-size: var(--type-0); color: var(--text-2); }
.great__fact b { margin-inline-start: 4px; font-size: 15px; color: var(--text); }
.great__fact + .great__fact { margin-inline-start: 14px; }
.great__top { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 4px 18px; margin-block-end: 14px; }
.great__figure { margin: 0; font-size: 54px; line-height: 1.05; font-weight: 700; letter-spacing: -0.035em; }
.great__figure :deep(.fig__code) { font-size: 17px; letter-spacing: 0; }
.great__figure :deep(.fig__after) { font-size: 0.55em; }
.great__beside { display: grid; padding-block-end: 5px; font-size: var(--type-1); line-height: 1.35; }
.great__beside b { font-size: 15px; font-weight: 600; }
.great__moved { display: flex; flex-wrap: wrap; gap: 0 14px; }
.great__reading { margin: 0; margin-inline-start: auto; padding-block-end: 5px; font-size: 16px; font-weight: 600; color: var(--accent-ink); }
.deep { display: grid; grid-template-columns: 138px minmax(0, 1fr) 118px; align-items: center; gap: 12px; margin: 8px -20px -14px; padding: 10px 20px 12px; border-radius: 0 0 22px 22px; background: linear-gradient(180deg, rgb(47 208 189 / 0.10), rgb(47 208 189 / 0.02)); }
.deep__end { display: grid; margin: 0; font-size: var(--type-0); line-height: 1.3; color: var(--text-2); }
.deep__end strong { font-size: 24px; line-height: 1.2; font-weight: 700; color: var(--text); }
.deep__end--far strong { color: var(--out); }
.say { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 12px; margin: -4px 0 10px; font-size: var(--type-0); color: var(--text-2); }
.say strong { font-size: 27px; line-height: 1.25; font-weight: 700; letter-spacing: -0.03em; color: var(--text); }
.aside { display: grid; gap: 10px; min-width: 0; grid-column: 1 / -1; }
.stand { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; block-size: 100%; min-block-size: 190px; margin: 0; }
.stand > div { display: grid; grid-template-rows: auto 1fr auto; gap: 5px; min-width: 0; text-align: center; }
.stand dd { margin: 0; font-size: 17px; font-weight: 700; }
.stand > div > i { display: flex; align-items: flex-end; border-radius: 12px; background: color-mix(in srgb, var(--b) 10%, transparent); }
.stand i i { display: block; inline-size: 100%; border-radius: 12px 12px 5px 5px; background: linear-gradient(180deg, var(--a), var(--b)); box-shadow: inset 0 3px 0 -1px var(--shine); }
.stand dt { min-block-size: 2.5em; font-size: 11.5px; line-height: 1.25; color: var(--text-2); }
@media (min-width: 1100px) { .aside { grid-column: span 4; } }
@media (prefers-reduced-motion: no-preference) { .stand i i { animation: mark-rise 0.7s var(--spring) 0.1s both; transform-origin: bottom; } }

.page__footnote {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    flex-wrap: wrap;
    margin: 0;
    color: var(--text-2);
}
.page__go { color: var(--text); }

.slowest__name { font-weight: 600; }
/* From the day it was due to what is usual with them, and thin on to the worst there was. */
.lag { position: relative; display: inline-block; inline-size: min(190px, 16vw); block-size: 15px; margin-inline-end: 12px; vertical-align: middle; }
.lag i { position: absolute; inset-inline-start: 0; }
.lag__worst { inset-block: 6px; border-radius: 9px; background: color-mix(in srgb, var(--coral-b) 38%, transparent); }
.lag__worst::after { content: ''; position: absolute; inset-inline-end: -4px; inset-block-start: -3px; inline-size: 9px; block-size: 9px; border: 2px solid var(--coral-b); border-radius: 99px; background: var(--tile-a); }
.lag__usual { inset-block: 0; border-radius: 7px; background: linear-gradient(180deg, var(--coral-a), var(--coral-b)); box-shadow: inset 0 2px 0 -0.5px var(--shine); }
.pips { display: inline-flex; gap: 3px; margin-inline-end: 8px; vertical-align: middle; }
.pips i { inline-size: 7px; block-size: 15px; border-radius: 3px; background: linear-gradient(180deg, var(--teal-a), var(--teal-b)); }
.pips .is-late { background: linear-gradient(180deg, var(--gold-a), var(--gold-b)); }
.slowest__late {
    margin-inline-start: 6px;
    font-size: var(--type-0);
    color: var(--text-2);
}
</style>
