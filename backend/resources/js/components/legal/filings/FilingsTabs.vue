<script setup>
/* The register of filings, and what they are made from. */
import { computed } from 'vue';
import ModuleTabs from '../ModuleTabs.vue';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const tabs = computed(() => [
    { to: '/legal/filings', label: t('legal.filing.tabs.register') },
    { to: '/legal/filings/reports', label: t('legal.filing.tabs.reports') },
    { to: '/legal/filings/adjustments', label: t('legal.filing.tabs.adjustments') },
    { to: '/legal/filings/forms', label: t('legal.filing.tabs.forms') },
    { to: '/legal/filings/taxonomies', label: t('legal.filing.tabs.taxonomies') },
    { to: '/legal/filings/connections', label: t('legal.filing.tabs.connections') },
]);
</script>

<template>
  <ModuleTabs :tabs="tabs" :label="t('legal.filing.tabs.label')" />
</template>
