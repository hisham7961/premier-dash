<script setup>
/*
 * How bad a risk is, and under it how sure anybody is of it. Two judgements, so two lines: only what is critical, high or
 * still a proposal carries a colour, because a colour on every row says nothing.
 */
import StatusChip from '../../StatusChip.vue';
import { SEVERITY_TONES } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ risk: { type: Object, required: true }, /** How sure most of a list are, said once under it: such a one keeps the word for whoever hears the page. */ usual: { type: String, default: null } });

const { t } = useI18n();
const LOUD = ['danger', 'warning'];
</script>

<template>
  <span class="marks">
    <StatusChip v-if="LOUD.includes(SEVERITY_TONES[risk.severity])" :tone="SEVERITY_TONES[risk.severity]" :label="t(`legal.risk.severity.${risk.severity}`)" />
    <span v-else>{{ t(`legal.risk.severity.${risk.severity}`) }}</span>
    <StatusChip v-if="risk.is_proposal" tone="brand" :label="t('legal.risk.proposed')" />
    <span v-else class="marks__sure" :class="{ 'sr-only': risk.determination === usual }">{{ t(`legal.risk.determination.${risk.determination}`) }}</span>
  </span>
</template>

<style scoped>
.marks { display: inline-flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }
.marks__sure { font-size: var(--type-1); color: var(--text-3); }
</style>
