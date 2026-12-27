<script setup>
/* What was written down about this engagement, as the business reads it too. */
import ActivityList from '../../components/legal/advisors/ActivityList.vue';
import PortalFrame from '../../components/legal/portal/PortalFrame.vue';
import { myEngagement as api } from '../../api/endpoints.js';
import { useMyEngagement } from '../../composables/useMyEngagement.js';
import { useI18n } from '../../i18n/index.js';

const { t } = useI18n();
const mine = useMyEngagement();
</script>

<template>
  <PortalFrame :title="t('legal.portal.tabs.log')" :mine="mine">
    <p class="about">{{ t('legal.portal.log') }}</p>
    <ActivityList :key="mine.entityId.value" :load="(params, signal) => api.activity(mine.entityId.value, params, signal)" />
  </PortalFrame>
</template>

<style scoped>
.about { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
