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
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import FreshnessBanners from '../components/FreshnessBanners.vue';
import FreshnessLine from '../components/FreshnessLine.vue';
import MetricGrid from '../components/MetricGrid.vue';
import MetricTile from '../components/MetricTile.vue';
import MetricNotes from '../components/MetricNotes.vue';
import UiCard from '../components/UiCard.vue';
import MoneyText from '../components/MoneyText.vue';
import ProgressBar from '../components/ProgressBar.vue';
import StateBlock from '../components/StateBlock.vue';
import DataTable from '../components/DataTable.vue';
import { analytics, records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { formatNumber } from '../lib/format.js';

const filters = useFilterStore();
const auth = useAuthStore();
const { t, tn, locale } = useI18n();

/*
 * What this business calls the party that owes it money — V3 §15. The same word the invoices
 * list is headed with: these are the people on those invoices, so the two must agree.
 */
const terminology = useTerminologyStore();
terminology.load();

const filterOpen = ref(false);
const { data, state, load, blocked } = useResource((signal) => analytics.finance(filters.query, signal));

const payload = computed(() => data.value?.data ?? null);
const meta = computed(() => payload.value?.meta ?? null);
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
    { key: 'average_days', label: t('payment.averageDays'), align: 'end', numeric: true },
    { key: 'worst_days', label: t('payment.worstDays'), align: 'end', numeric: true },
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
        ? `▲ ${t('payment.daysEarly', { count: size })}`
        : `▼ ${t('payment.daysLate', { count: size })}`;
}

const AGEING_ROWS = [
    { key: 'current', label: 'ageingCurrent', tone: 'positive' },
    { key: 'overdue_1_30', label: 'overdue_1_30', tone: 'warning' },
    { key: 'overdue_31_60', label: 'overdue_31_60', tone: 'warning' },
    { key: 'overdue_61_90', label: 'overdue_61_90', tone: 'danger' },
    { key: 'overdue_90_plus', label: 'overdue_90_plus', tone: 'danger' },
];

/* Share of the total, for the bar only. The figure beside it is always the server's. */
function share(key) {
    const total = Number(ageing.value?.total?.value ?? 0);
    const value = Number(ageing.value?.[key]?.value ?? 0);
    if (!Number.isFinite(total) || total <= 0) return 0;
    return (value / total) * 100;
}

onMounted(() => {
    load();

    // Settlement history is not scoped to the period, so it is fetched once rather than on
    // every filter change.
    if (auth.can('finance.view_receivables')) slowest.load();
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
                        icon="▤"
                        accent="brand"
                        compact
                    />
                    <MetricTile :label="t('finance.credit_notes')" :metric="payload?.revenue?.credit_notes" icon="↩" accent="warning" compact />
                    <MetricTile :label="t('finance.ledger_revenue')" :metric="payload?.revenue?.ledger_revenue" icon="☷" accent="info" compact />
                </MetricGrid>

                <MetricNotes source="kpis" :metrics="['net_invoiced_sales', 'ledger_revenue']" />
            </section>

            <section>
                <h2 class="t-h3 heading">{{ t('finance.profitability') }}</h2>
                <MetricGrid :columns="5">
                    <MetricTile :label="t('finance.cost_of_sales')" :metric="payload?.profitability?.cost_of_sales" icon="▽" accent="warning" inverted compact />
                    <MetricTile :label="t('finance.gross_profit')" :metric="payload?.profitability?.gross_profit" icon="◑" accent="positive" compact />
                    <MetricTile :label="t('finance.gross_margin_percent')" :metric="payload?.profitability?.gross_margin_percent" kind="percent" icon="%" accent="positive" />
                    <MetricTile :label="t('finance.operating_expenses')" :metric="payload?.profitability?.operating_expenses" icon="▼" accent="danger" inverted compact />
                    <MetricTile
                        :label="t('finance.net_profit')"
                        :metric="payload?.profitability?.net_profit"
                        :percent="payload?.comparison?.net_profit?.percent"
                        :direction="payload?.comparison?.net_profit?.direction"
                        :favourable="payload?.comparison?.net_profit?.favourable"
                        icon="◉"
                        accent="positive"
                        compact
                    />
                </MetricGrid>

                <MetricNotes source="kpis" :metrics="['cost_of_sales', 'gross_profit', 'gross_margin_percent', 'operating_expenses', 'net_profit']" />
            </section>

            <section>
                <h2 class="t-h3 heading">{{ t('finance.workingCapital') }}</h2>
                <MetricGrid :columns="4">
                    <MetricTile :label="t('finance.receivables')" :metric="payload?.working_capital?.receivables" icon="↗" accent="warning" compact />
                    <MetricTile :label="t('finance.payables')" :metric="payload?.working_capital?.payables" icon="↘" accent="danger" compact />
                    <MetricTile :label="t('finance.collections')" :metric="payload?.cash?.collections" icon="⤓" accent="info" compact />
                    <MetricTile :label="t('finance.cash_position')" :metric="payload?.cash?.cash_position" icon="■" accent="positive" compact />
                </MetricGrid>

                <MetricNotes source="kpis" :metrics="['receivables', 'payables', 'collections', 'cash_position']" />
            </section>

            <UiCard v-if="ageing" :title="t('finance.ageing')">
                <table class="ageing">
                    <tbody>
                        <tr v-for="row in AGEING_ROWS" :key="row.key">
                            <th scope="row" class="ageing__label">{{ t(`finance.${row.label}`) }}</th>
                            <td class="ageing__bar">
                                <ProgressBar :percent="share(row.key)" :tone="row.tone" :height="8" :label="t(`finance.${row.label}`)" />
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

            <UiCard v-if="auth.can('finance.view_receivables')" :title="t('payment.slowest')" padded="false">
                <DataTable
                    :columns="slowestColumns"
                    :rows="slowestRows"
                    row-key="id"
                    :loading="slowest.isLoading.value && !slowestRows.length"
                    :error="slowest.blocked.value"
                    :empty-text="t('payment.rankEmpty')"
                    :row-to="(row) => `/customers/${row.id}`"
                    @retry="slowest.load()"
                >
                    <template #cell-name="{ row }">
                        <span class="slowest__name" dir="auto">{{ row.name }}</span>
                    </template>
                    <template #cell-invoices="{ row }">{{ formatNumber(row.invoices, { locale, decimals: 0 }) }}</template>
                    <template #cell-average_days="{ row }">{{ delayText(row.average_days) }}</template>
                    <template #cell-worst_days="{ row }">{{ delayText(row.worst_days) }}</template>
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

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.heading { margin: 0 0 10px; }
.slowest__name { font-weight: 600; }
.slowest__late {
    display: block;
    font-size: 11px;
    color: var(--text-muted);
}
.slowest__note {
    margin: 0;
    font-size: 12px;
    color: var(--text-muted);
}
.slowest__note span { display: block; }
.ageing {
    width: 100%;
    border-collapse: collapse;
}
.ageing th,
.ageing td {
    padding: 9px 8px;
    vertical-align: middle;
}
.ageing__label {
    text-align: start;
    font-weight: 500;
    font-size: 14px;
    color: var(--text);
    white-space: nowrap;
}
.ageing__bar { width: 55%; }
.ageing__value {
    text-align: end;
    font-weight: 600;
    white-space: nowrap;
}
.ageing tfoot th,
.ageing tfoot td {
    border-top: 1px solid var(--border-strong);
    padding-top: 12px;
}
.ageing__value--total { font-weight: 700; }
</style>
