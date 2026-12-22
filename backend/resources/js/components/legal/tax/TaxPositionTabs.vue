<script setup>
/* The position, what stands beside it in the books, how it was worked out, and what the law allows instead. */
import { computed } from 'vue';
import ModuleTabs from '../ModuleTabs.vue';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const auth = useAuthStore();
const mayReadModelled = computed(() => auth.can('legal.view_financial_exposure'));
const tabs = computed(() => [
    { to: '/legal/tax-position', label: t('legal.taxWork.tabs.position') },
    { to: '/legal/tax-position/reconciliation', label: t('legal.taxWork.tabs.compare') },
    ...(mayReadModelled.value ? [
        { to: '/legal/tax-position/workings', label: t('legal.taxWork.tabs.working') },
        { to: '/legal/tax-position/alternatives', label: t('legal.taxWork.tabs.alternatives') },
    ] : []),
]);
</script>

<template>
  <ModuleTabs :tabs="tabs" :label="t('legal.taxWork.tabs.label')" />
</template>
