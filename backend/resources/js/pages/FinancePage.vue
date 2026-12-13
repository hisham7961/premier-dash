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
import UiCard from '../components/UiCard.vue';
import MoneyText from '../components/MoneyText.vue';
import ProgressBar from '../components/ProgressBar.vue';
import StateBlock from '../components/StateBlock.vue';
import { analytics } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';

const filters = useFilterStore();
const auth = useAuthStore();
const { t } = useI18n();

const filterOpen = ref(false);
const { data, state, load, blocked } = useResource((signal) => analytics.finance(filters.query, signal));

const payload = computed(() => data.value?.data ?? null);
const meta = computed(() => payload.value?.meta ?? null);
const ageing = computed(() => payload.value?.working_capital?.receivables_ageing ?? null);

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

onMounted(load);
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
                        icon="▤"
                        accent="brand"
                        compact
                    />
                    <MetricTile :label="t('finance.credit_notes')" :metric="payload?.revenue?.credit_notes" icon="↩" accent="warning" compact />
                    <MetricTile :label="t('finance.ledger_revenue')" :metric="payload?.revenue?.ledger_revenue" icon="☷" accent="info" compact />
                </MetricGrid>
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
                        icon="◉"
                        accent="positive"
                        compact
                    />
                </MetricGrid>
            </section>

            <section>
                <h2 class="t-h3 heading">{{ t('finance.workingCapital') }}</h2>
                <MetricGrid :columns="4">
                    <MetricTile :label="t('finance.receivables')" :metric="payload?.working_capital?.receivables" icon="↗" accent="warning" compact />
                    <MetricTile :label="t('finance.payables')" :metric="payload?.working_capital?.payables" icon="↘" accent="danger" compact />
                    <MetricTile :label="t('finance.collections')" :metric="payload?.cash?.collections" icon="⤓" accent="info" compact />
                    <MetricTile :label="t('finance.cash_position')" :metric="payload?.cash?.cash_position" icon="■" accent="positive" compact />
                </MetricGrid>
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
            </UiCard>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.heading { margin: 0 0 10px; }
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
