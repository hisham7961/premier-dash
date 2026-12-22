<script setup>
/* The pages about products and their markets. */
import { computed } from 'vue';
import ModuleTabs from '../ModuleTabs.vue';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const tabs = computed(() => [
    { to: '/legal/products', label: t('legal.products.tabs.markets') },
    { to: '/legal/products/recalls', label: t('legal.products.tabs.recalls') },
    { to: '/legal/products/reports', label: t('legal.products.tabs.reports') },
    { to: '/legal/products/parties', label: t('legal.products.tabs.parties') },
]);
</script>

<template>
  <ModuleTabs :tabs="tabs" :label="t('legal.products.title')" />
</template>
