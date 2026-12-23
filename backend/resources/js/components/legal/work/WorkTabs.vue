<script setup>
/* What waits for the reader, and who has everything else. */
import { computed } from 'vue';
import ModuleTabs from '../ModuleTabs.vue';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const tabs = computed(() => [
    { to: '/legal/inbox', label: t('legal.inbox.title') },
    { to: '/legal/inbox/everybody', label: t('legal.everybody.title') },
]);
</script>

<template>
  <ModuleTabs :tabs="tabs" :label="t('legal.inbox.title')" />
</template>
