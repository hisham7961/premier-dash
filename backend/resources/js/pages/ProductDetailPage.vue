<script setup>
import { computed, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import UiCard from '../components/UiCard.vue';
import MoneyText from '../components/MoneyText.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useI18n } from '../i18n/index.js';
import { formatNumber, formatDate } from '../lib/format.js';

const route = useRoute();
const { t, locale } = useI18n();

const { data, state, load, blocked } = useResource(() => records.product(route.params.id));
const product = computed(() => data.value?.data ?? null);

/*
 * The detail endpoint returns a single on-hand figure, not a breakdown — the per-location
 * rows live on /inventory/balances, which this page links to rather than duplicating.
 */
const onHand = computed(() => product.value?.quantity_on_hand ?? null);

onMounted(load);
</script>

<template>
    <PageBody>
        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <StateBlock v-else-if="!product" state="loading" :rows="5" />

        <template v-else>
            <PageHeader :title="product.name" :subtitle="product.sku">
                <template #actions>
                    <StatusChip v-if="product.brand" tone="brand" :label="product.brand.name" />
                    <StatusChip :tone="product.active ? 'positive' : 'neutral'" :label="product.active ? t('products.active') : t('products.inactive')" />
                </template>
            </PageHeader>

            <UiCard>
                <dl class="facts">
                    <div><dt>{{ t('products.sku') }}</dt><dd class="mono">{{ product.sku ?? '—' }}</dd></div>
                    <div><dt>{{ t('products.uom') }}</dt><dd>{{ product.unit ?? '—' }}</dd></div>
                    <div><dt>{{ t('products.price') }}</dt><dd><MoneyText :value="product.list_price" :currency="product.currency" :decimals="3" /></dd></div>
                    <div v-if="product.cost !== undefined">
                        <dt>{{ t('products.cost') }}</dt>
                        <dd><MoneyText :value="product.cost" :currency="product.currency" :decimals="3" /></dd>
                    </div>
                    <div v-if="product.synced_at"><dt>{{ t('freshness.lastUpdated') }}</dt><dd>{{ formatDate(product.synced_at, locale) }}</dd></div>
                </dl>
            </UiCard>

            <UiCard v-if="onHand !== null" :title="t('products.onHandTitle')">
                <div class="stock">
                    <p class="t-metric stock__value num">{{ formatNumber(onHand, { locale, decimals: 2 }) }}</p>
                    <p class="t-body-sm stock__label">{{ t('products.onHand') }} &middot; {{ product.unit ?? '' }}</p>
                    <router-link :to="`/stock?product_id=${product.id}`" class="stock__link">{{ t('products.seeByLocation') }}</router-link>
                </div>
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
.facts dt { font-size: 12.5px; font-weight: 600; color: var(--text-muted); margin-bottom: 3px; }
.facts dd { margin: 0; font-size: 15px; }
.stock { display: flex; flex-direction: column; gap: 2px; align-items: flex-start; }
.stock__value { margin: 0; }
.stock__label { margin: 0; color: var(--text-muted); }
.stock__link { margin-top: 8px; color: var(--brand-600); font-weight: 600; font-size: 13.5px; text-decoration: none; }
</style>
