<script setup>
/* What the registers of the business hold, as a report, for an adviser who was given it by name. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import NothingYet from '../../components/legal/NothingYet.vue';
import PortalFrame from '../../components/legal/portal/PortalFrame.vue';
import ReportsPanel from '../../components/legal/compliance/panels/ReportsPanel.vue';
import { useComplianceActions } from '../../composables/useComplianceActions.js';
import { useMyEngagement } from '../../composables/useMyEngagement.js';
import { useI18n } from '../../i18n/index.js';

const { t } = useI18n();
const route = useRoute();
const mine = useMyEngagement();
const none = computed(() => !(mine.engagement.value?.pages ?? []).some((one) => one.startsWith('report:')));
const begins = computed(() => (typeof route.query.report === 'string' ? route.query.report : null));
const actions = useComplianceActions(() => {});
</script>

<template>
  <PortalFrame :title="t('legal.portal.tabs.reports')" :mine="mine">
    <NothingYet v-if="none" :text="t('legal.portal.assigned.none')" />
    <ReportsPanel v-else :key="`${mine.entityId.value} ${begins}`" :entity="mine.entityId.value" :actions="actions" :begins="begins" />
  </PortalFrame>
</template>
