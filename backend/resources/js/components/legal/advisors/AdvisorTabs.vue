<script setup>
/* The two lists about people from outside: who they are, and what each is engaged for. */
import { computed } from 'vue';
import ModuleTabs from '../ModuleTabs.vue';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const tabs = computed(() => [
    { to: '/legal/advisors', label: t('legal.adviser.tabs.people') },
    { to: '/legal/advisors/engagements', label: t('legal.adviser.tabs.engagements') },
]);
</script>

<template>
  <ModuleTabs :tabs="tabs" :label="t('legal.modules.advisors')" />
</template>
