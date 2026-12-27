<script setup>
/*
 * Where one product stands in each market, on the product's own page beside its sales and stock.
 * The file itself is one link away.
 */
import DataTable from '../../DataTable.vue';
import ProductQuantity from './ProductQuantity.vue';
import ResourceState from '../../ResourceState.vue';
import SoldWithoutAFile from './SoldWithoutAFile.vue';
import StatusChip from '../../StatusChip.vue';
import UiCard from '../../UiCard.vue';
import { computed } from 'vue';
import { productFiles as api } from '../../../api/endpoints.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';
import { inLocale } from '../../../lib/bilingual.js';
import { daysText, daysTone, paperName, stateTone } from '../../../lib/legalProducts.js';

const props = defineProps({
    productId: { type: [Number, String], required: true },
});

const { t, tn, locale } = useI18n();
const product = useCompanyResource((signal) => api.product(props.productId, signal), () => props.productId);
const files = computed(() => product.data.value?.data.files ?? []);
const trade = computed(() => product.data.value?.data.trade ?? null);

const columns = computed(() => [
    { key: 'market', label: t('legal.products.market'), primary: true },
    { key: 'role', label: t('legal.products.roleLabel') },
    { key: 'status', label: t('legal.products.file.standing') },
    { key: 'next', label: t('legal.products.one.next') },
    ...(trade.value?.sales.withheld === null ? [{ key: 'sold', label: t('legal.products.trade.sold'), numeric: true, align: 'end' }] : []),
]);
</script>

<template>
  <UiCard :title="t('legal.products.one.markets')" :padded="false">
    <template #actions>
      <router-link :to="`/legal/products/${productId}`" class="all">{{ t('legal.products.card.open') }}</router-link>
    </template>
    <ResourceState :resource="product" :rows="2">
      <SoldWithoutAFile :lines="trade.countries" class="sold" />
      <p v-if="files.length === 0" class="t-body-sm none">{{ t('legal.products.card.none') }}</p>
      <DataTable v-else :columns="columns" :rows="files" :row-to="(row) => `/legal/products/files/${row.id}`">
        <template #cell-market="{ row }">
          <router-link :to="`/legal/products/files/${row.id}`" class="market" @click.stop>{{ inLocale(row.market, 'name', locale) }}</router-link>
        </template>
        <template #cell-role="{ value }">{{ t(`legal.products.role.${value}`) }}</template>
        <template #cell-status="{ row }"><StatusChip :tone="stateTone(row.status.status)" :label="t(`legal.products.state.${row.status.status}`)" /></template>
        <template #cell-sold="{ row }"><ProductQuantity :metric="row.trade.sold" /></template>
        <template #cell-next="{ row }">
          <span v-if="!row.next_expiry" class="quiet">{{ t('app.none') }}</span>
          <span v-else class="next">
            <StatusChip :tone="daysTone(row.next_expiry.days)" :label="daysText(row.next_expiry.days, { t, tn })" />
            {{ paperName(row.next_expiry, t) }}
          </span>
        </template>
      </DataTable>
    </ResourceState>
  </UiCard>
</template>

<style scoped>
.all { color: var(--brand-ink); font-weight: 500; font-size: var(--type-1); text-decoration-line: underline; }
.all:hover { text-decoration: underline; }
.market { color: var(--text); font-weight: 500; text-decoration: none; }
.market:hover { text-decoration: underline; }
.none { margin: 0; padding: 0 var(--space-5) var(--space-4); color: var(--text-muted); max-width: 65ch; }
.sold { margin: 0 var(--space-4) var(--space-3); }
.quiet { color: var(--text-muted); }
.next { display: inline-flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); color: var(--text-muted); font-size: var(--type-1); }
</style>
