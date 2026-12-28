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
import LeadArea from '../components/layout/LeadArea.vue';
import NeedsYou from '../components/layout/NeedsYou.vue';
import Sheet from '../components/layout/Sheet.vue';
import SheetPart from '../components/layout/SheetPart.vue';
import Statement from '../components/charts/Statement.vue';
import Bars from '../components/charts/Bars.vue';
import FigureText from '../components/ui/FigureText.vue';
import ChangeBadge from '../components/ChangeBadge.vue';
import NoteLine from '../components/ui/NoteLine.vue';
import { isolateFigures } from '../components/figureText.js';
import { basisText, isEstimate } from '../lib/metric.js';
import { sayBasisAbove } from '../composables/useEstimates.js';
import MetricNotes from '../components/MetricNotes.vue';
import OpenableLink from '../components/legal/OpenableLink.vue';
import StateBlock from '../components/StateBlock.vue';
import DataTable from '../components/DataTable.vue';
import { analytics, records } from '../api/endpoints.js';
import StatusChip from '../components/StatusChip.vue';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatNumber } from '../lib/format.js';
import { formatDecimal, formatPercent } from '../lib/money.js';
import { ageingRow } from '../lib/ageing.js';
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
 * The sentence under the figure, where the answer holds what it takes: of every hundred that was invoiced, what was
 * left. The tile is named "net profit" either way; where the margin was not worked out no sentence is invented.
 */
const finding = computed(() => {
    const left = Number(profit.value?.net_profit?.value);
    const sales = Number(revenue.value?.net_invoiced_sales?.value);
    if (!Number.isFinite(left) || !Number.isFinite(sales) || sales === 0) return null;

    return t('finance.leftOfHundred', { share: formatNumber(((left / sales) * 100).toFixed(1), { locale: locale.value, decimals: 1 }) });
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

/*
 * How one ageing band is drawn — see `lib/ageing.js`. A band in credit (an unapplied credit note, an unmatched
 * receipt) has no length and keeps its word instead, which reads as money owed back rather than as a broken screen.
 */
const ageingBars = computed(() => (ageing.value === null ? [] : AGEING_ROWS.map((row) => {
    const band = ageingRow(ageing.value[row.key], ageing.value.total);

    return {
        key: row.key,
        name: t(`finance.${row.label}`),
        value: ageing.value[row.key]?.value ?? null,
        // A band in credit is owed back: it has no share of what is owed, and its word says so.
        share: band.measured && !band.credit ? band.share / 100 : undefined,
        note: band.credit ? t('finance.ageingCredit') : null,
    };
})));

const CAPITAL = [
    { key: 'receivables', band: 'working_capital' },
    { key: 'payables', band: 'working_capital' },
    { key: 'collections', band: 'cash' },
    { key: 'cash_position', band: 'cash' },
];

const capitalFigures = computed(() => CAPITAL.map((one) => ({
    key: one.key,
    label: t(`finance.${one.key}`),
    metric: (one.band === 'cash' ? cash.value : capital.value)?.[one.key] ?? null,
})));

const seesLatePayers = computed(() => !auth.closedPartOf('finance', 'latePayers'));

onMounted(() => {
    load();

    // Settlement history is not scoped to the period, so it is fetched once rather than on
    // every filter change.
    if (seesLatePayers.value) slowest.load();
});

watch(() => filters.query, () => load(), { deep: true });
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
                The end of the way, on the way itself. The waterfall is the page's one great instrument: it carries
                every step the server stated, says where the steps do not come to the total, and hatches the amount
                nobody has placed yet.
            -->
            <LeadArea
                :label="t('finance.net_profit')"
                :finding="finding"
                :period="period"
                :metric="profit?.net_profit"
                :facts="[
                    { key: 'sales', label: t('finance.net_invoiced_sales'), metric: revenue?.net_invoiced_sales },
                    { key: 'margin', label: t('finance.gross_margin_percent'), metric: profit?.gross_margin_percent, kind: 'percent' },
                    { key: 'cash', label: t('finance.cash_position'), metric: cash?.cash_position },
                ]"
            >
                <template #change>
                    <ChangeBadge
                        v-if="against?.net_profit"
                        :percent="against.net_profit.percent"
                        :points="against.net_profit.points"
                        :direction="against.net_profit.direction"
                        :favourable="against.net_profit.favourable"
                        show-label
                    />
                    <span v-if="against?.net_profit?.previous" class="lead__before">
                        {{ t('metric.previous') }}: <FigureText :metric="against.net_profit.previous" :show-currency="false" />
                    </span>
                </template>

                <template #beside>
                    <NeedsYou
                        :title="t('finance.needsYou')"
                        :items="waiting"
                        :nothing="t('finance.nothingWaits')"
                    >
                        <template #acts="{ item }">
                            <OpenableLink v-if="item.key === 'kinds' && opensKinds" class="waits__act" to="/finance/account-kinds">
                                {{ t('accountKinds.give') }}
                            </OpenableLink>
                            <OpenableLink v-else-if="item.key === 'old'" class="waits__act" to="/invoices">
                                {{ t('nav.invoices') }}
                            </OpenableLink>
                        </template>
                    </NeedsYou>
                </template>
            </LeadArea>

            <!--
                The statement. Every figure that was a tile is a line here, with its change against the period before
                and its share of what was invoiced; revenue per ledger and credit notes open under net invoiced sales,
                because they say the same money another way.
            -->
            <Sheet :title="t('finance.statement')" :period="period">
                <SheetPart flush>
                    <Statement
                        :rows="lines"
                        :currency="money.currency"
                        :decimals="money.decimals"
                        :label="t('finance.statement')"
                        :against="t('metric.previous')"
                        :height="300"
                    />
                </SheetPart>

                <SheetPart>
                    <NoteLine v-if="sharedBasis" :notes="[isolateFigures(sharedBasis)]" marked />
                    <p v-if="opensKinds" class="statement__act">
                        <router-link to="/finance/account-kinds">{{ t('accountKinds.give') }}</router-link>
                    </p>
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

            <!--
                What the business is owed and owes, and how old the first of those is. The ageing keeps its bands, its
                total as the server sent it, and the word for a band that is in credit.
            -->
            <Sheet :title="t('finance.workingCapital')" :period="period">
                <SheetPart>
                    <dl class="capital">
                        <div v-for="one in capitalFigures" :key="one.key">
                            <dt>{{ one.label }}</dt>
                            <dd class="figure-column"><FigureText :metric="one.metric" reason /></dd>
                        </div>
                    </dl>
                </SheetPart>

                <SheetPart v-if="ageing" :title="t('finance.ageing')" flush>
                    <Bars
                        :items="ageingBars"
                        :currency="money.currency"
                        :decimals="money.decimals"
                        :label="t('finance.ageing')"
                        :notes="oldestShare === null ? [] : [t('finance.ageingFinding', { share: formatPercent(oldestShare, { locale, decimals: 0 }) })]"
                        shares
                    />
                    <p class="capital__total">
                        <span>{{ t('finance.ageingTotal') }}</span>
                        <span class="figure-column"><FigureText :metric="ageing.total" /></span>
                    </p>
                </SheetPart>

                <SheetPart>
                    <MetricNotes source="kpis" :metrics="['receivables', 'payables', 'collections', 'cash_position', 'receivables_ageing']" />
                </SheetPart>
            </Sheet>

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
                        <template #cell-average_days="{ row }"><DirectionMark v-if="Number(row.average_days)" :direction="delayOf(row.average_days)" /> {{ delayText(row.average_days) }}</template>
                        <template #cell-worst_days="{ row }"><DirectionMark v-if="Number(row.worst_days)" :direction="delayOf(row.worst_days)" /> {{ delayText(row.worst_days) }}</template>
                        <template #cell-on_time="{ row }">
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
.waits__act { font-weight: 500; text-decoration-line: underline; }
.lead__before { font-size: var(--type-1); color: var(--text-2); }
.statement__act { margin: var(--space-2) 0 0; font-size: var(--type-1); }
.statement__act a { color: inherit; text-decoration-line: underline; }

.capital {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
    gap: var(--space-5) var(--space-6);
    margin: 0;
}
.capital div { display: flex; flex-direction: column; gap: var(--space-1); min-width: 0; }
.capital dt { font-size: var(--type-1); color: var(--text-2); }
.capital dd { margin: 0; font-size: var(--type-4); font-weight: 400; }
.capital__total {
    display: flex;
    justify-content: space-between;
    gap: var(--space-4);
    margin: var(--space-4) var(--table-inset) 0;
    padding-block-start: var(--space-3);
    border-block-start: 1px solid var(--edge);
    font-weight: 500;
}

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
.slowest__late {
    display: block;
    font-size: var(--type-0);
    color: var(--text-2);
}
</style>
