<script setup>
/*
 * Finance.
 *
 * The ageing table is the one place where the figures must add up on screen, so the total
 * row is the API's own `total` rather than a sum computed here: if the two ever disagree,
 * the server is right and the discrepancy should be visible rather than papered over by a
 * browser-side addition.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { onBeforeRouteUpdate, useRoute } from 'vue-router';
import ClosedPart from '../components/ClosedPart.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import FreshnessBanners from '../components/FreshnessBanners.vue';
import FreshnessLine from '../components/FreshnessLine.vue';
import MetricGrid from '../components/MetricGrid.vue';
import { isolateFigures } from '../components/figureText.js';
import { basisText, isEstimate } from '../lib/metric.js';
import { sayBasisAbove } from '../composables/useEstimates.js';
import MetricTile from '../components/MetricTile.vue';
import MetricNotes from '../components/MetricNotes.vue';
import UiCard from '../components/UiCard.vue';
import MoneyText from '../components/MoneyText.vue';
import OpenableLink from '../components/legal/OpenableLink.vue';
import ProgressBar from '../components/ProgressBar.vue';
import StateBlock from '../components/StateBlock.vue';
import DataTable from '../components/DataTable.vue';
import { analytics, records } from '../api/endpoints.js';
import StatusChip from '../components/StatusChip.vue';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { formatNumber } from '../lib/format.js';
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
/** Expenses nobody has said the kind of. Nearly every company has none, and is shown no figure for them. */
const hasUnknown = computed(() => {
    const amount = payload.value?.profitability?.unclassified_expenses?.value;

    return amount !== null && amount !== undefined && Number(amount) !== 0;
});
const opensKinds = computed(() => hasUnknown.value && auth.can('finance.view_expenses'));

/** What several of these figures are estimates for, said once above them where it is one and the same. */
const sharedBasis = computed(() => {
    const said = Object.values(payload.value?.profitability ?? {}).filter((one) => isEstimate(one) && one.basis).map((one) => basisText(one, t, locale.value));

    return said.length > 1 && new Set(said).size === 1 ? said[0] : null;
});
sayBasisAbove(sharedBasis);
const ageing = computed(() => payload.value?.working_capital?.receivables_ageing ?? null);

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
    { key: 'current', label: 'ageingCurrent', tone: 'positive' },
    { key: 'overdue_1_30', label: 'overdue_1_30', tone: 'warning' },
    { key: 'overdue_31_60', label: 'overdue_31_60', tone: 'warning' },
    { key: 'overdue_61_90', label: 'overdue_61_90', tone: 'danger' },
    { key: 'overdue_90_plus', label: 'overdue_90_plus', tone: 'danger' },
];

/* Share of the total, for the bar only. The figure beside it is always the server's. */
/*
 * How one ageing band is drawn — see `lib/ageing.js`.
 *
 * This used to be a bare percentage, and `ProgressBar` clamps a negative one to zero: a band
 * in credit (an unapplied credit note, an unmatched receipt) drew an empty track beside a
 * figure like "-190.000", which reads as a broken screen rather than as money owed back to
 * a customer.
 */
function bar(key) {
    return ageingRow(ageing.value?.[key], ageing.value?.total);
}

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

            <section>
                <h2 class="t-h3 heading">{{ t('finance.revenue') }}</h2>
                <MetricGrid :columns="3">
                    <MetricTile
                        :label="t('finance.net_invoiced_sales')"
                        :metric="payload?.revenue?.net_invoiced_sales"
                        :percent="payload?.comparison?.net_invoiced_sales?.percent"
                        :direction="payload?.comparison?.net_invoiced_sales?.direction"
                        :favourable="payload?.comparison?.net_invoiced_sales?.favourable"
                        icon="invoices"
                        accent="brand"
                        compact
                    />
                    <MetricTile :label="t('finance.credit_notes')" :metric="payload?.revenue?.credit_notes" icon="refund" accent="warning" compact />
                    <MetricTile :label="t('finance.ledger_revenue')" :metric="payload?.revenue?.ledger_revenue" icon="ledger" accent="info" compact />
                </MetricGrid>

                <!-- All three tiles in the grid above, `credit_notes` included. It was the one
                     figure on this card with nothing to say whether it is already netted out of
                     net invoiced sales — it is, so subtracting one tile from the other
                     double-counts the credits. `MetricNotes` drops a key the server does not
                     describe, so this line is only half of it: see the handoff for
                     `KpiDefinitions::credit_notes`. -->
                <MetricNotes source="kpis" :metrics="['net_invoiced_sales', 'credit_notes', 'ledger_revenue']" />
            </section>

            <section>
                <h2 class="t-h3 heading">{{ t('finance.profitability') }}</h2>
                <p v-if="sharedBasis || opensKinds" class="unknown">
                    {{ isolateFigures(sharedBasis) }}
                    <router-link v-if="opensKinds" to="/finance/account-kinds">{{ t('accountKinds.give') }}</router-link>
                </p>
                <MetricGrid :columns="hasUnknown ? 4 : 3">
                    <MetricTile :label="t('finance.cost_of_sales')" :metric="payload?.profitability?.cost_of_sales" icon="purchases" accent="warning" inverted compact />
                    <MetricTile :label="t('finance.gross_profit')" :metric="payload?.profitability?.gross_profit" icon="profit" accent="positive" compact />
                    <MetricTile :label="t('finance.gross_margin_percent')" :metric="payload?.profitability?.gross_margin_percent" kind="percent" icon="percent" accent="positive" />
                    <MetricTile :label="t('finance.operating_expenses')" :metric="payload?.profitability?.operating_expenses" icon="expenses" accent="danger" inverted compact />
                    <MetricTile :label="t('finance.operating_profit')" :metric="payload?.profitability?.operating_profit" icon="profit" accent="positive" compact />
                    <MetricTile v-if="hasUnknown" :label="t('finance.unclassified_expenses')" :metric="payload?.profitability?.unclassified_expenses" icon="expenses" accent="warning" inverted compact />
                    <MetricTile
                        :label="t('finance.net_profit')"
                        :metric="payload?.profitability?.net_profit"
                        :percent="payload?.comparison?.net_profit?.percent"
                        :direction="payload?.comparison?.net_profit?.direction"
                        :favourable="payload?.comparison?.net_profit?.favourable"
                        icon="targets"
                        accent="positive"
                        compact
                    />
                </MetricGrid>

                <MetricNotes source="kpis" :metrics="['cost_of_sales', 'gross_profit', 'gross_margin_percent', 'operating_expenses', 'operating_profit', ...(hasUnknown ? ['unclassified_expenses'] : []), 'net_profit']" />
            </section>

            <section>
                <h2 class="t-h3 heading">{{ t('finance.workingCapital') }}</h2>
                <MetricGrid :columns="4">
                    <MetricTile :label="t('finance.receivables')" :metric="payload?.working_capital?.receivables" icon="receivables" accent="warning" compact />
                    <MetricTile :label="t('finance.payables')" :metric="payload?.working_capital?.payables" icon="payables" accent="danger" compact />
                    <MetricTile :label="t('finance.collections')" :metric="payload?.cash?.collections" icon="collections" accent="info" compact />
                    <MetricTile :label="t('finance.cash_position')" :metric="payload?.cash?.cash_position" icon="cash" accent="positive" compact />
                </MetricGrid>

                <MetricNotes source="kpis" :metrics="['receivables', 'payables', 'collections', 'cash_position']" />
            </section>

            <UiCard v-if="ageing" :title="t('finance.ageing')">
                <table class="ageing">
                    <tbody>
                        <tr v-for="row in AGEING_ROWS" :key="row.key">
                            <th scope="row" class="ageing__label">{{ t(`finance.${row.label}`) }}</th>
                            <td class="ageing__bar">
                                <!--
                                    A band in credit is marked rather than drawn: a bar has no
                                    negative length, and an empty track beside a negative
                                    figure reads as a fault. The marker is in the row, so it
                                    is in the accessible name of the row too.
                                -->
                                <StatusChip
                                    v-if="bar(row.key).credit"
                                    tone="info"
                                    :label="t('finance.ageingCredit')"
                                />
                                <ProgressBar
                                    v-else-if="bar(row.key).measured"
                                    :percent="bar(row.key).share"
                                    :tone="row.tone"
                                    :height="8"
                                    :label="t(`finance.${row.label}`)"
                                />
                            </td>
                            <td class="ageing__value num"><MoneyText :metric="ageing[row.key]" /></td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row" class="ageing__label">{{ t('finance.ageingTotal') }}</th>
                            <td />
                            <td class="ageing__value ageing__value--total num"><MoneyText :metric="ageing.total" /></td>
                        </tr>
                    </tfoot>
                </table>

                <MetricNotes source="kpis" :metrics="['receivables_ageing']" />
            </UiCard>

            <ClosedPart part="latePayers" />
            <UiCard v-if="seesLatePayers" :title="t('payment.slowest')" :padded="false">
                <DataTable
                    :columns="slowestColumns"
                    :rows="slowestRows"
                    row-key="id"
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

                <template #footer>
                    <p class="slowest__note">
                        <span v-if="slowestMeta?.excluded_too_few">
                            {{ tn('payment.excludedTooFew', slowestMeta.excluded_too_few, { count: slowestMeta.excluded_too_few }) }}
                        </span>
                        {{ locale === 'ar' ? slowestMeta?.caveat_ar : slowestMeta?.caveat }}
                    </p>
                </template>
            </UiCard>
        </template>

        <!--
            The reporting currency and the tax basis in force, as the dashboard already shows
            them. /finance was the one page with no basis chip, and it is the page the switch
            moves most: `FinanceMetrics::netInvoicedSales()` reads `amount_total` or
            `amount_untaxed` from `$context->includeTax` at runtime, so an owner who set the
            filter to "Including tax" read 1,050.000 as net invoiced sales with nothing on the
            screen saying which basis that figure was on. (The ⓘ beneath the card still states
            a single, basis-blind formula from `KpiDefinitions`; that is a server-side fix and
            is in the handoff. This chip is the part the client can state truthfully.)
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
.unknown { max-width: 78ch; margin: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.unknown a { color: var(--brand-ink); text-decoration-line: underline; font-weight: 500; white-space: nowrap; }
.page__footnote {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    flex-wrap: wrap;
    margin: 0;
    color: var(--text-muted);
}
.page__go { color: var(--brand-ink); }

.heading { margin: 0 0 var(--space-2); }
.slowest__name { font-weight: 500; }
.slowest__late {
    display: block;
    font-size: var(--type-0);
    color: var(--text-muted);
}
.slowest__note {
    margin: 0;
    font-size: var(--type-0);
    color: var(--text-muted);
}
.slowest__note span { display: block; }
.ageing {
    width: 100%;
    border-collapse: collapse;
}
.ageing th,
.ageing td {
    padding: var(--space-2) var(--space-2);
    vertical-align: middle;
}
.ageing__label {
    text-align: start;
    font-weight: 500;
    font-size: var(--type-1);
    color: var(--text);
    white-space: nowrap;
}
.ageing__bar { width: 55%; }
.ageing__value {
    text-align: end;
    font-weight: 500;
    white-space: nowrap;
}
.ageing tfoot th,
.ageing tfoot td {
    border-top: 1px solid var(--border-strong);
    padding-top: var(--space-3);
}
.ageing__value--total { font-weight: 500; }
</style>
