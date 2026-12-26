<script setup>
/* Whether the running of the workforce is well: of this office, and for whoever runs the installation over all of them, without the name of any company. */
import { computed, ref } from 'vue';
import HealthOf from '../../../components/workforce/ops/HealthOf.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t } = useI18n();
const word = (key, words) => t(`workforce.ops.health.${key}`, words);
const mayAll = computed(() => useAuthStore().can('workforce.administer'));
const whose = ref('office');
const kinds = computed(() => ['office', 'installation'].map((value) => ({ value, label: word(value) })));
const office = useWorkforceResource((ask) => ask('/health'), { ready: () => whose.value === 'office' });
const all = useWorkforceResource((ask) => ask('/running'), { of: 'center', ready: () => mayAll.value && whose.value === 'installation' });
const read = computed(() => (whose.value === 'office' ? office : all));
const now = computed(() => read.value.data.value?.data ?? null);
useWhileUnderWay(() => now.value !== null, () => read.value.again(), 60000);
</script>

<template>
  <WorkforcePage :title="t('workforce.ops.pages.health')" :subtitle="whose === 'office' ? word('subtitle', { hours: now?.hours ?? 24 }) : word('installationNote')">
    <SegmentedTabs v-if="mayAll" v-model="whose" :options="kinds" :aria-label="word('which')" />
    <ResourceState :key="whose" :resource="read" :rows="8"><HealthOf v-if="now" :now="now" /></ResourceState>
  </WorkforcePage>
</template>
