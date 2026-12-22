<script setup>
/* Where the company is registered, where it owes tax, and which tax matters the rules cover. */
import { computed } from 'vue';
import ModuleTabs from '../ModuleTabs.vue';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const tabs = computed(() => [
    { to: '/legal/tax-registrations', label: t('legal.taxRegister.tabs.registered') },
    { to: '/legal/tax-registrations/standing', label: t('legal.taxRegister.tabs.standing') },
    { to: '/legal/tax-registrations/matters', label: t('legal.taxRegister.tabs.matters') },
]);
</script>

<template>
  <ModuleTabs :tabs="tabs" :label="t('legal.taxRegister.tabs.label')" />
</template>
