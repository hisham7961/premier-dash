<script setup>
/* Cases of taking a product back, or of correcting it where it is. Recording one tells nobody. */
import { computed, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import CaseList from '../../components/legal/products/CaseList.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ProductTabs from '../../components/legal/products/ProductTabs.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import { productFiles as api } from '../../api/endpoints.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCaseActs } from '../../components/legal/products/useCaseActs.js';
import { useDialog } from '../../composables/useDialog.js';
import { formatDate, formatList } from '../../lib/format.js';
import { inLocale } from '../../lib/bilingual.js';
import { recallTone } from '../../lib/legalProducts.js';
import { useI18n } from '../../i18n/index.js';
import { useTerminologyStore } from '../../stores/terminology.js';

const { t, locale } = useI18n();
const terminology = useTerminologyStore();
terminology.load();
const auth = useAuthStore();
const dialog = useDialog();
const { opening } = dialog;
const acts = useCaseActs(dialog);

// The page of a lot leads here with the article and the batch it told of. Only the form opens: a person fills it in and sends it.
const route = useRoute();
const router = useRouter();
onMounted(async () => {
    const { new: isNew, product, batch, ...rest } = route.query;
    if (!isNew || !auth.can('legal.manage_obligations') || !/^\d+$/.test(product ?? '')) return;

    await router.replace({ query: rest });
    const its = (await api.product(product).catch(() => null))?.data;
    await acts.openRecall({ product: its ? { id: its.id, name: its.name } : null, report: { batch }, seen: batch ? t('legal.products.recalls.seen', { batch }) : null });
});

const columns = computed(() => [
    { key: 'title', label: t('legal.products.recalls.title'), primary: true, prose: true },
    { key: 'product', label: terminology.term('product', t('legal.products.product')) },
    { key: 'markets', label: t('legal.products.recalls.markets') },
    { key: 'state', label: t('legal.shared.status'), sortable: true },
    { key: 'opened_at', label: t('legal.products.recalls.opened'), sortable: true, nowrap: true },
]);
</script>

<template>
  <LegalPage :title="t('legal.products.tabs.recalls')" :subtitle="t('legal.products.recalls.subtitle')">
    <template v-if="auth.can('legal.manage_obligations')" #actions>
      <UiButton variant="primary" :loading="opening === 'recall'" @click="acts.openRecall()">{{ t('legal.products.recalls.add') }}</UiButton>
    </template>

    <ProductTabs />

    <CaseList :label="t('legal.products.tabs.recalls')" :columns="columns" :load="api.recalls" path="/legal/products/recalls" :none="t('legal.products.recalls.none')">
      <template #title="{ row }">
        <router-link :to="`/legal/products/recalls/${row.id}`" class="title" @click.stop><bdi>{{ row.title }}</bdi></router-link>
        <span class="under"><span class="num">{{ row.reference }}</span> {{ t(`legal.products.recalls.kind.${row.kind}`) }}</span>
      </template>
      <template #product="{ row }"><bdi>{{ row.product }}</bdi></template>
      <template #markets="{ row }">{{ row.markets.length > 0 ? formatList(row.markets.map((market) => inLocale(market, 'name', locale)), locale) : t('legal.shared.notRecorded') }}</template>
      <template #state="{ row }"><StatusChip :tone="recallTone(row.state)" :label="t(`legal.products.recalls.state.${row.state}`)" /></template>
      <template #opened_at="{ row }">{{ formatDate(row.opened_at, locale) }}</template>
    </CaseList>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.title { font-weight: 500; color: var(--text); text-decoration: none; }
.title:hover { color: var(--brand-ink); text-decoration: underline; }
.under { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); margin-block-start: var(--space-1); font-size: var(--type-0); color: var(--text-muted); }
</style>
