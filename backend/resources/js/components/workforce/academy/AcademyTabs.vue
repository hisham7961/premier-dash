<script setup>
/* The pages of the academy under its one title. */
import { computed } from 'vue';
import ModuleTabs from '../../legal/ModuleTabs.vue';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const PAGES = [['', 'tabs.staff'], ['/materials', 'pages.materials'], ['/exercises', 'pages.exercises'], ['/feedback', 'pages.feedback']];
const tabs = computed(() => PAGES.map(([to, key]) => ({ to: `/workforce/academy${to}`, label: t(`workforce.academy.${key}`) })));
</script>

<template>
  <ModuleTabs :tabs="tabs" :label="t('workforce.academy.pages.academy')"><template v-if="$slots.default" #default><slot /></template></ModuleTabs>
</template>
