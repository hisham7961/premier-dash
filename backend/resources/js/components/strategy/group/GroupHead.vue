<script setup>
/*
 * The sister pages of everything about several companies, in one row with what the page is narrowed by (the slot). Which companies the answer
 * holds stands in the bar and in the page itself; who of those asked for is not in it says `GroupNotes`, under what leads.
 */
import { computed } from 'vue';
import ModuleTabs from '../../legal/ModuleTabs.vue';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const TABS = { portfolio: '', portfolioCompare: '/compare', portfolioCapital: '/capital', portfolioRecords: '/records' };
const tabs = computed(() => Object.entries(TABS).map(([key, path]) => ({ to: `/strategy/portfolio${path}`, label: t(`strategy.group.tabs.${key}`) })));
</script>

<template>
  <ModuleTabs v-if="$slots.default" :tabs="tabs" :label="t('strategy.group.tabs.label')"><slot /></ModuleTabs>
  <ModuleTabs v-else :tabs="tabs" :label="t('strategy.group.tabs.label')" />
</template>
