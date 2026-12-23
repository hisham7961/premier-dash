<script setup>
/* The periods, and who may prepare, review and approve them. */
import { computed } from 'vue';
import ModuleTabs from '../ModuleTabs.vue';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const tabs = computed(() => [
    { to: '/legal/closing', label: t('legal.closing.tabs.periods') },
    { to: '/legal/closing/people', label: t('legal.closing.tabs.people') },
]);
</script>

<template>
  <ModuleTabs :tabs="tabs" :label="t('legal.closing.title')" />
</template>
