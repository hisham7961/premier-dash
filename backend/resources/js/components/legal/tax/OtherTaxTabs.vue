<script setup>
/* The other taxes together, and the one of them that is worked out a supplier's document at a time. */
import { computed } from 'vue';
import ModuleTabs from '../ModuleTabs.vue';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const tabs = computed(() => [
    { to: '/legal/other-taxes', label: t('legal.taxWork.tabs.others') },
    { to: '/legal/other-taxes/withholding', label: t('legal.taxWork.tabs.withholding') },
]);
</script>

<template>
  <ModuleTabs :tabs="tabs" :label="t('legal.taxWork.tabs.othersLabel')" />
</template>
