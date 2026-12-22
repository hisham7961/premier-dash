<script setup>
/* Obligations that one record brought, as far as an approved rule of the country concerned says so. */
import { computed } from 'vue';
import FindingRows from '../FindingRows.vue';
import { useI18n } from '../../../i18n/index.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateRange } from '../../../lib/format.js';
import { APPLICABILITY_TONES } from '../../../lib/legalIndustries.js';

const props = defineProps({ duties: { type: Array, required: true } });

const { t, locale } = useI18n();
const rows = computed(() => props.duties.map((duty) => ({
    key: duty.id,
    name: inLocale(duty, 'title', locale.value),
    about: inLocale(duty.jurisdiction, 'name', locale.value),
    state: t(`legal.industries.applicability.${duty.applicability}`),
    tone: APPLICABILITY_TONES[duty.applicability],
    says: [
        duty.period_start ? formatDateRange(duty.period_start, duty.period_end, locale.value) : null,
        duty.due_on ? `${t('legal.industries.due')} ${formatDate(duty.due_on, locale.value)}` : null,
    ].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '),
})));
</script>

<template>
  <FindingRows :rows="rows" />
</template>
