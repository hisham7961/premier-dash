<script setup>
/*
 * Reports that a product hurt somebody. The list says that a report exists, how serious it was and
 * where it stands, and nothing about the person.
 */
import { computed } from 'vue';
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
import { formatDate } from '../../lib/format.js';
import { inLocale } from '../../lib/bilingual.js';
import { reportTone, severityTone } from '../../lib/legalProducts.js';
import { useI18n } from '../../i18n/index.js';
import { useTerminologyStore } from '../../stores/terminology.js';

const { t, locale } = useI18n();
const terminology = useTerminologyStore();
terminology.load();
const auth = useAuthStore();
const dialog = useDialog();
const { opening } = dialog;
const acts = useCaseActs(dialog);

const columns = computed(() => [
    { key: 'product', label: terminology.term('product', t('legal.products.product')), primary: true },
    { key: 'market', label: t('legal.products.market') },
    { key: 'severity', label: t('legal.products.reports.severity'), sortable: true },
    { key: 'state', label: t('legal.shared.status') },
    { key: 'reported_on', label: t('legal.products.reports.reported'), sortable: true, nowrap: true },
]);
</script>

<template>
  <LegalPage :title="t('legal.products.tabs.reports')" :subtitle="t('legal.products.reports.subtitle')">
    <template v-if="auth.can('legal.manage_obligations')" #actions>
      <UiButton variant="primary" :loading="opening === 'report'" @click="acts.recordReport()">{{ t('legal.products.reports.add') }}</UiButton>
    </template>

    <ProductTabs />

    <CaseList :label="t('legal.products.tabs.reports')" :columns="columns" :load="api.reports" path="/legal/products/reports" :none="t('legal.products.reports.none')">
      <template #product="{ row }">
        <router-link :to="`/legal/products/reports/${row.id}`" class="title" @click.stop><bdi>{{ row.product }}</bdi></router-link>
        <span class="under"><span class="num">{{ row.reference }}</span> {{ t(`legal.products.reports.kindOfSource.${row.source}`) }}</span>
      </template>
      <template #market="{ row }">{{ inLocale(row, 'market', locale) ?? t('legal.shared.notRecorded') }}</template>
      <template #severity="{ row }"><StatusChip :tone="severityTone(row.severity)" :label="t(`legal.products.reports.howSerious.${row.severity}`)" /></template>
      <template #state="{ row }"><StatusChip :tone="reportTone(row.state)" :label="t(`legal.products.reports.state.${row.state}`)" /></template>
      <template #reported_on="{ row }">{{ formatDate(row.reported_on, locale) }}</template>
    </CaseList>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.title { font-weight: 500; color: var(--text); text-decoration: none; }
.title:hover { color: var(--brand-ink); text-decoration: underline; }
.under { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); margin-block-start: var(--space-1); font-size: var(--type-0); color: var(--text-muted); }
</style>
