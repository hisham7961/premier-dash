<script setup>
/* How bad a risk is and how sure anybody is of it, in words that carry a colour. */
import StatusChip from '../../StatusChip.vue';
import { SEVERITY_TONES, STANDING_TONES } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ risk: { type: Object, required: true } });

const { t } = useI18n();
</script>

<template>
  <span class="marks">
    <StatusChip :tone="SEVERITY_TONES[risk.severity]" :label="t(`legal.risk.severity.${risk.severity}`)" />
    <StatusChip v-if="risk.is_proposal" tone="brand" :label="t('legal.risk.proposed')" />
    <StatusChip v-else :tone="STANDING_TONES[risk.determination]" :label="t(`legal.risk.determination.${risk.determination}`)" />
  </span>
</template>

<style scoped>
.marks { display: inline-flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
</style>
