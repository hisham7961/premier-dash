<script setup>
/* The pages that stand under one title: those of the quality, or those of the performance of an office. */
import { computed } from 'vue';
import ModuleTabs from '../../legal/ModuleTabs.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ of: { type: String, default: 'quality' } });

const { t } = useI18n();
const PAGES = {
    quality: [['/workforce/quality', 'tabs.overview'], ['/workforce/quality/reviews', 'pages.reviews'], ['/workforce/quality/rules', 'pages.rules']],
    performance: [['/workforce/performance', 'tabs.staff'], ['/workforce/performance/advice', 'pages.advice']],
};
const tabs = computed(() => PAGES[props.of].map(([to, key]) => ({ to, label: t(`workforce.quality.${key}`) })));
</script>

<template><ModuleTabs :tabs="tabs" :label="t(`workforce.quality.pages.${of}`)" /></template>
