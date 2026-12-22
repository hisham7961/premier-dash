<script setup>
/* The pages about what a business does. */
import { computed } from 'vue';
import ModuleTabs from '../ModuleTabs.vue';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const tabs = computed(() => [
    { to: '/legal/industries', label: t('legal.industries.tabs.business') },
    { to: '/legal/industries/coverage', label: t('legal.industries.tabs.coverage') },
]);
</script>

<template>
  <ModuleTabs :tabs="tabs" :label="t('legal.industries.title')" />
</template>
