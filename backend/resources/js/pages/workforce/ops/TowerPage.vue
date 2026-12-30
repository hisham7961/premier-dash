<script setup>
/* The control tower: what is wrong, what waits and what was finished, in the office in view or in each of the reader's offices. */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import ThisTower from '../../../components/workforce/ops/ThisTower.vue';
import TowersBeside from '../../../components/workforce/ops/TowersBeside.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceStore } from '../../../stores/workforce.js';

const { t } = useI18n();
const [route, router, store] = [useRoute(), useRouter(), useWorkforceStore()];
/** Whoever has one office is asked nothing about others. */
const hasSeveral = computed(() => store.offices.filter(store.isOpenFor).length > 1);
const view = computed(() => (hasSeveral.value && route.query.view === 'all' ? 'all' : 'one'));
const views = computed(() => ['one', 'all'].map((value) => ({ value, label: t(`workforce.ops.beside.${value}`) })));
/** It stands in the address, so that a link and the way back lead to it. */
const show = (value) => router.replace({ query: { ...route.query, view: value === 'all' ? 'all' : undefined, page: undefined } });
</script>

<template>
  <WorkforcePage :title="t('workforce.ops.pages.tower')" :subtitle="t(view === 'all' ? 'workforce.ops.beside.subtitle' : 'workforce.ops.tower.subtitle')">
    <template v-if="hasSeveral" #actions><SegmentedTabs :model-value="view" :options="views" :aria-label="t('workforce.ops.beside.which')" @update:model-value="show" /></template>
    <TowersBeside v-if="view === 'all'" />
    <ThisTower v-else />
  </WorkforcePage>
</template>
