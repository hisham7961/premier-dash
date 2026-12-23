<script setup>
/* An adviser's own pages about one engagement. The reports are among them where it opens them. */
import { computed } from 'vue';
import ModuleTabs from '../ModuleTabs.vue';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const tabs = computed(() => [
    { to: '/legal/portal', label: t('legal.portal.tabs.start') },
    { to: '/legal/portal/reviews', label: t('legal.portal.tabs.reviews') },
    { to: '/legal/portal/requests', label: t('legal.portal.tabs.requests') },
    { to: '/legal/portal/notes', label: t('legal.portal.tabs.notes') },
    { to: '/legal/portal/papers', label: t('legal.portal.tabs.papers') },
    { to: '/legal/portal/reports', label: t('legal.portal.tabs.reports') },
    { to: '/legal/portal/log', label: t('legal.portal.tabs.log') },
]);
</script>

<template>
  <ModuleTabs :tabs="tabs" :label="t('legal.portal.title')" />
</template>
