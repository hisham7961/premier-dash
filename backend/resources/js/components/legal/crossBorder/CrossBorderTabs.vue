<script setup>
/* The pages about business across borders. */
import { computed } from 'vue';
import ModuleTabs from '../ModuleTabs.vue';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const tabs = computed(() => [
    { to: '/legal/cross-border', label: t('legal.crossBorder.tabs.supplies') },
    { to: '/legal/cross-border/classifications', label: t('legal.crossBorder.tabs.kinds') },
    { to: '/legal/cross-border/by-country', label: t('legal.crossBorder.tabs.dealings') },
    { to: '/legal/cross-border/presence', label: t('legal.crossBorder.tabs.presence') },
    { to: '/legal/cross-border/related-parties', label: t('legal.crossBorder.tabs.parties') },
    { to: '/legal/cross-border/agreements', label: t('legal.crossBorder.tabs.agreements') },
    { to: '/legal/cross-border/transfer-pricing', label: t('legal.crossBorder.tabs.pricing') },
    { to: '/legal/cross-border/treaties', label: t('legal.crossBorder.tabs.treaties') },
    { to: '/legal/cross-border/entities', label: t('legal.crossBorder.tabs.entities') },
]);
</script>

<template>
  <ModuleTabs :tabs="tabs" :label="t('legal.crossBorder.title')" />
</template>
