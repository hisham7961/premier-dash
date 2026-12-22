<script setup>
/* What waits to be decided, and what may then be done outside. */
import { computed } from 'vue';
import ModuleTabs from '../ModuleTabs.vue';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const tabs = computed(() => [
    { to: '/legal/approvals', label: t('legal.outside.tabs.requests') },
    { to: '/legal/approvals/outside', label: t('legal.outside.tabs.outside') },
]);
</script>

<template>
  <ModuleTabs :tabs="tabs" :label="t('legal.approval.title')" />
</template>
