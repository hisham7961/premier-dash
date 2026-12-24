<script setup>
/* How much something presses, for whatever waits and whatever was found. */
import StatusChip from '../StatusChip.vue';
import { useI18n } from '../../i18n/index.js';

defineProps({
    /** One of `Severity::ALL`. */
    severity: { type: String, required: true },
});

const TONES = { critical: 'danger', high: 'warning', medium: 'info' };
const { t } = useI18n();
</script>

<template>
  <StatusChip :tone="TONES[severity] ?? 'neutral'" :label="t(`strategy.parts.severity.${severity}`)" />
</template>
