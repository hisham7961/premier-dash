<script setup>
/* What is said of a place beside its law: that it is switched off, always; how far it is supported, where that is not what holds for all of them. */
import StatusChip from '../../StatusChip.vue';
import { said } from '../../../lib/legalDuty.js';
import { SUPPORT_TONES } from '../../../lib/legalLaw.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ place: { type: Object, required: true }, isUsual: Boolean });
const { t, locale } = useI18n();
</script>

<template>
  <p v-if="place.is_switched_off || !isUsual"><StatusChip v-if="place.is_switched_off" tone="warning" :label="t('legal.place.off.is')" /><StatusChip v-else :tone="SUPPORT_TONES[place.support.code] ?? 'neutral'" :label="said(place.support, locale)" /></p>
</template>
