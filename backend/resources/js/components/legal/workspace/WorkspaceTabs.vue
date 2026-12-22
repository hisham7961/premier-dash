<script setup>
/* The three parts of the legal assistant. Whoever may not ask it still reads the other two. */
import { computed } from 'vue';
import ModuleTabs from '../ModuleTabs.vue';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const auth = useAuthStore();
const tabs = computed(() => [
    ...(auth.can('ai.use') ? [{ to: '/legal/workspace', label: t('legal.workspace.tabs.ask') }] : []),
    { to: '/legal/workspace/reviews', label: t('legal.workspace.tabs.reviews') },
    { to: '/legal/workspace/history', label: t('legal.workspace.tabs.history') },
]);
</script>

<template>
  <ModuleTabs :tabs="tabs" :label="t('legal.workspace.tabs.label')" />
</template>
