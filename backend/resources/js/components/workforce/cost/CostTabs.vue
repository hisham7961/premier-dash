<script setup>
/* The month, the budgets, the lines of the ledger and the workload of one office. */
import { computed } from 'vue';
import ModuleTabs from '../../legal/ModuleTabs.vue';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const tabs = computed(() => [
    { to: '/workforce/costs', label: t('workforce.cost.tabs.month') },
    { to: '/workforce/costs/budgets', label: t('workforce.cost.pages.budgets') },
    { to: '/workforce/costs/lines', label: t('workforce.cost.pages.lines') },
    { to: '/workforce/costs/load', label: t('workforce.cost.pages.load') },
]);
</script>

<template><ModuleTabs :tabs="tabs" :label="t('workforce.cost.tabs.label')" /></template>
