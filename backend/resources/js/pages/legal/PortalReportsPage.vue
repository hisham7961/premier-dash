<script setup>
/* What the registers of the business hold, as a report, for an adviser whose engagement opens them. */
import PortalFrame from '../../components/legal/portal/PortalFrame.vue';
import ReportsPanel from '../../components/legal/compliance/panels/ReportsPanel.vue';
import { useComplianceActions } from '../../composables/useComplianceActions.js';
import { useMyEngagement } from '../../composables/useMyEngagement.js';
import { useI18n } from '../../i18n/index.js';

const { t } = useI18n();
const mine = useMyEngagement();
const actions = useComplianceActions(() => {});
</script>

<template>
  <PortalFrame :title="t('legal.portal.tabs.reports')" :mine="mine">
    <ReportsPanel :key="mine.entityId.value" :entity="mine.entityId.value" :actions="actions" />
  </PortalFrame>
</template>
