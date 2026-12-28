<script setup>
/* Every limit on bringing a product into one market, with the rule it rests on, those that ended included. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import UiButton from '../../UiButton.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { plainDecimal } from '../../../lib/legalProducts.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    file: { type: Object, required: true },
    acts: { type: Object, required: true },
});
const { t, locale } = useI18n();
const date = (value) => formatDate(value, locale.value);

const columns = computed(() => [
    { key: 'kind', label: t('legal.shared.kind'), primary: true },
    { key: 'quota', label: t('legal.products.file.quota') },
    { key: 'rule', label: t('legal.shared.rule'), prose: true },
    { key: 'effective_from', label: t('legal.shared.from'), nowrap: true },
    { key: 'effective_to', label: t('legal.shared.until'), nowrap: true },
]);
const quota = (row) => (row.quota_quantity ? `${formatNumber(plainDecimal(row.quota_quantity), { locale: locale.value })} ${row.quota_unit}` : null);
</script>

<template>
  <PageSection :title="t('legal.products.file.limits')" :framed="file.restrictions.length > 0">
    <template v-if="acts.mayWrite && acts.importRules" #actions>
      <UiButton size="sm" @click="acts.addLimit()">{{ t('legal.products.file.addLimit') }}</UiButton>
    </template>
    <NothingYet v-if="file.restrictions.length === 0" :text="t(`legal.products.file.${acts.importRules ? 'limitsNone' : 'limitNoRule'}`)" />
    <DataTable v-else :columns="columns" :rows="file.restrictions">
      <template #cell-kind="{ row }">
        {{ t(`legal.products.file.limitKind.${row.kind}`) }}
        <span class="under"><bdi>{{ inLocale(row, 'summary', locale) }}</bdi></span>
      </template>
      <template #cell-quota="{ row }"><bdi>{{ quota(row) }}</bdi></template>
      <template #cell-rule="{ row }">{{ inLocale(row, 'rule_title', locale) }}</template>
      <template #cell-effective_from="{ value }">{{ date(value) }}</template>
      <template #cell-effective_to="{ value }">{{ value ? date(value) : t('legal.shared.openEnded') }}</template>
    </DataTable>
  </PageSection>
</template>

<style scoped>
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); color: var(--text-muted); }
</style>
