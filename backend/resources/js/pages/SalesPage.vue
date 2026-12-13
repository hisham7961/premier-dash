<script setup>
import { computed, onMounted, ref, watch, defineAsyncComponent } from 'vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import FreshnessBanners from '../components/FreshnessBanners.vue';
import FreshnessLine from '../components/FreshnessLine.vue';
import MetricGrid from '../components/MetricGrid.vue';
import MetricTile from '../components/MetricTile.vue';
import UiCard from '../components/UiCard.vue';
import BarList from '../components/BarList.vue';
import StateBlock from '../components/StateBlock.vue';
import { analytics } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';

const TrendChart = defineAsyncComponent(() => import('../components/TrendChart.vue'));

const filters = useFilterStore();
const auth = useAuthStore();
const { t } = useI18n();

const filterOpen = ref(false);
const { data, state, load, blocked } = useResource((signal) => analytics.sales(filters.query, signal));

const payload = computed(() => data.value?.data ?? null);
const totals = computed(() => payload.value?.totals ?? {});
const meta = computed(() => payload.value?.meta ?? null);
const currency = computed(() => meta.value?.reporting_currency ?? null);
const decimals = computed(() => totals.value?.excluding_tax?.decimals ?? 2);

const tiles = computed(() => [
    { key: 'excluding_tax', kind: 'money', icon: 'sales', accent: 'brand' },
    { key: 'including_tax', kind: 'money', icon: 'cash', accent: 'info' },
    { key: 'tax', kind: 'money', icon: 'percent', accent: 'neutral' },
    { key: 'order_count', kind: 'count', icon: 'orders', accent: 'brand' },
    { key: 'average_order_value', kind: 'money', icon: 'average', accent: 'info' },
    { key: 'open_quotations', kind: 'money', icon: 'pending', accent: 'warning' },
    { key: 'units_sold', kind: 'quantity', icon: 'inventory', accent: 'positive' },
]);

onMounted(load);
watch(() => filters.query, () => load(), { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader :title="t('sales.title')" show-range @open-filters="filterOpen = true">
            <template #actions>
                <FreshnessLine :freshness="meta?.freshness" />
            </template>
        </PageHeader>

        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <StateBlock v-else-if="state === 'loading' && !payload" state="loading" :rows="6" />

        <template v-else>
            <FreshnessBanners :freshness="meta?.freshness" :demo-mode="auth.demoMode" />

            <MetricGrid :columns="4">
                <MetricTile
                    v-for="tile in tiles"
                    :key="tile.key"
                    :label="t(`sales.${tile.key}`)"
                    :metric="totals[tile.key]"
                    :percent="tile.key === 'excluding_tax' ? payload?.comparison?.confirmed_orders?.percent : null"
                    :kind="tile.kind"
                    :icon="tile.icon"
                    :accent="tile.accent"
                    compact
                />
            </MetricGrid>

            <UiCard :title="t('dashboard.trend')">
                <TrendChart
                    v-if="payload?.trend?.points?.length"
                    :points="payload.trend.points"
                    :currency="payload.trend.total?.currency"
                    :decimals="payload.trend.total?.decimals ?? 2"
                    :label="t('dashboard.trend')"
                />
                <StateBlock v-else state="empty" :retryable="false" :body="t('table.noResults')" />
            </UiCard>

            <div class="split">
                <UiCard :title="t('sales.topCustomers')">
                    <BarList
                        :rows="payload?.top_customers ?? []"
                        label-key="name"
                        count-key="orders"
                        count-label="sales.orders"
                        :currency="currency"
                        :decimals="decimals"
                    />
                </UiCard>

                <UiCard :title="t('sales.topProducts')">
                    <BarList
                        :rows="payload?.top_products ?? []"
                        label-key="name"
                        secondary-key="sku"
                        :currency="currency"
                        :decimals="decimals"
                    />
                </UiCard>

                <UiCard :title="t('sales.topBrands')">
                    <BarList :rows="payload?.top_brands ?? []" label-key="name" :currency="currency" :decimals="decimals" />
                </UiCard>

                <UiCard :title="t('sales.bySalesperson')">
                    <BarList
                        :rows="payload?.by_salesperson ?? []"
                        count-key="count"
                        count-label="sales.orders"
                        :currency="currency"
                        :decimals="decimals"
                    />
                </UiCard>

                <UiCard v-if="(payload?.by_company ?? []).length > 1" :title="t('sales.byCompany')">
                    <BarList
                        :rows="payload.by_company"
                        count-key="count"
                        count-label="sales.orders"
                        :currency="currency"
                        :decimals="decimals"
                    />
                </UiCard>
            </div>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.split {
    display: grid;
    gap: 16px;
    grid-template-columns: 1fr;
}
@media (min-width: 900px) {
    .split { grid-template-columns: 1fr 1fr; }
}
</style>
