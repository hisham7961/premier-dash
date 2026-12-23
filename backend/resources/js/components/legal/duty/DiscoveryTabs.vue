<script setup>
/* Which duties apply: to every company in view, and to one of them with the reason for each. */
import { computed } from 'vue';
import ModuleTabs from '../ModuleTabs.vue';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const tabs = computed(() => [
    { to: '/legal/discovery', label: t('legal.applies.tabs.all') },
    { to: '/legal/discovery/duties', label: t('legal.applies.tabs.one') },
]);
</script>

<template>
  <ModuleTabs :tabs="tabs" :label="t('legal.applies.title')" />
</template>
