<script setup>
/* The pages that stand under one title: those of the quality, or those of the performance of an office. One short choice of the page, its days, stands beside them in a hand too. */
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

<template>
  <ModuleTabs class="quality-tabs" :tabs="tabs" :label="t(`workforce.quality.pages.${of}`)"><template v-if="$slots.default" #default><slot /></template></ModuleTabs>
</template>

<style scoped>
@media (max-width: 899px) { .quality-tabs.quality-tabs { flex-direction: row; align-items: center; gap: var(--space-2); } .quality-tabs > :deep(.tabs__pages) { flex: 1 1 0; } }
/* Where the names of the pages need the whole row, the choice goes on under them. */
@media (max-width: 374px) { .quality-tabs.quality-tabs { flex-direction: column; align-items: stretch; } .quality-tabs > :deep(.tabs__pages) { flex: none; } }
</style>
