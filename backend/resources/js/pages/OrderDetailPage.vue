<script setup>
import { computed, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import AskButton from '../components/AskButton.vue';
import UiCard from '../components/UiCard.vue';
import StatusChip from '../components/StatusChip.vue';
import MoneyText from '../components/MoneyText.vue';
import StateBlock from '../components/StateBlock.vue';
import DataTable from '../components/DataTable.vue';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useI18n } from '../i18n/index.js';
import { formatDate, formatNumber } from '../lib/format.js';

const route = useRoute();
const { t, locale } = useI18n();

const { data, state, load, blocked } = useResource(() => records.order(route.params.id));
const order = computed(() => data.value?.data ?? null);
const items = computed(() => (order.value?.items ?? []).filter((item) => !item.is_note));

// Every line of one document is priced in the document's own currency, so the heading
// carries it once instead of each cell repeating it.
const inCurrency = (label) => (order.value?.currency
    ? t('app.inCurrency', { label, currency: order.value.currency })
    : label);

const STATE_TONES = { sale: 'positive', done: 'brand', draft: 'neutral', sent: 'info', cancel: 'danger' };

const columns = computed(() => [
    { key: 'description', label: t('orders.product') },
    { key: 'quantity', label: t('orders.quantity'), align: 'end', numeric: true },
    { key: 'unit_price', label: inCurrency(t('orders.unitPrice')), align: 'end', numeric: true },
    { key: 'subtotal', label: inCurrency(t('orders.subtotal')), align: 'end', numeric: true },
]);

onMounted(load);
</script>

<template>
    <PageBody>
        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <StateBlock v-else-if="!order" state="loading" :rows="5" />

        <template v-else>
            <PageHeader :title="order.number" :subtitle="order.customer?.name">
                <template #actions>
                    <AskButton kind="order" :id="order.id" :label="order.number" />
                    <StatusChip :tone="STATE_TONES[order.state] ?? 'neutral'" :label="t(`orders.states.${order.state}`, {}, order.state)" />
                </template>
            </PageHeader>

            <UiCard>
                <dl class="facts">
                    <div><dt>{{ t('orders.date') }}</dt><dd>{{ formatDate(order.date_order, locale) }}</dd></div>
                    <div v-if="order.commitment_date"><dt>{{ t('orders.delivery') }}</dt><dd>{{ formatDate(order.commitment_date, locale) }}</dd></div>
                    <div><dt>{{ t('orders.salesperson') }}</dt><dd>{{ order.salesperson ?? '—' }}</dd></div>
                    <div><dt>{{ t('sales.excluding_tax') }}</dt><dd><MoneyText :value="order.amount_untaxed" :currency="order.currency" :decimals="3" /></dd></div>
                    <div><dt>{{ t('sales.tax') }}</dt><dd><MoneyText :value="order.amount_tax" :currency="order.currency" :decimals="3" /></dd></div>
                    <div><dt>{{ t('orders.amount') }}</dt><dd class="facts__strong"><MoneyText :value="order.amount_total" :currency="order.currency" :decimals="3" /></dd></div>
                </dl>
            </UiCard>

            <UiCard :title="t('orders.lines')" padded="false">
                <DataTable
                    v-if="items.length"
                    :columns="columns"
                    :rows="items"
                    :empty-text="t('table.noResults')"
                >
                    <template #cell-quantity="{ row }">{{ formatNumber(row.quantity, { locale, decimals: 2 }) }}</template>
                    <template #cell-unit_price="{ row }">
                        <MoneyText :value="row.unit_price" :currency="row.currency" :decimals="3" :show-currency="false" />
                    </template>
                    <template #cell-subtotal="{ row }">
                        <MoneyText :value="row.subtotal" :currency="row.currency" :decimals="3" :show-currency="false" />
                    </template>
                </DataTable>
                <StateBlock v-else state="forbidden" :body="t('orders.detailForbidden')" :retryable="false" />
            </UiCard>
        </template>
    </PageBody>
</template>

<style scoped>
.facts {
    display: grid;
    gap: 14px;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    margin: 0;
}
.facts dt {
    font-size: 12.5px;
    font-weight: 600;
    color: var(--text-muted);
    margin-bottom: 3px;
}
.facts dd {
    margin: 0;
    font-size: 15px;
}
.facts__strong { font-weight: 700; }
</style>
