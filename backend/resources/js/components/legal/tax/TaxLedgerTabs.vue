<script setup>
/* What is owed and paid, and the three registers a finance team keeps beside the books. */
import { computed } from 'vue';
import ModuleTabs from '../ModuleTabs.vue';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const tabs = computed(() => [
    { to: '/legal/tax-ledger', label: t('legal.taxLedger.tabs.owed') },
    ...['credits', 'provisions', 'results'].map((register) => ({ to: `/legal/tax-ledger/${register}`, label: t(`legal.taxLedger.tabs.${register}`) })),
]);
</script>

<template>
  <ModuleTabs :tabs="tabs" :label="t('legal.taxLedger.tabs.label')" />
</template>
