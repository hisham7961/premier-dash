<script setup>
/*
 * Obligations that one record brought, as far as an approved rule of the country concerned says so. What falls due first stands first,
 * its day and how far away it is at the end of its line. Where the page names the country already, no line says it again.
 */
import { computed } from 'vue';
import DateDue from '../compliance/DateDue.vue';
import FindingRows from '../FindingRows.vue';
import { useI18n } from '../../../i18n/index.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDateRange } from '../../../lib/format.js';
import { APPLICABILITY_TONES } from '../../../lib/legalIndustries.js';

const props = defineProps({
    duties: { type: Array, required: true },
    /** The country is named over the list. */
    placed: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const rows = computed(() => [...props.duties].sort((a, b) => String(a.due_on ?? '9').localeCompare(String(b.due_on ?? '9'))).map((duty) => ({
    key: duty.id,
    name: inLocale(duty, 'title', locale.value),
    about: props.placed ? null : inLocale(duty.jurisdiction, 'name', locale.value),
    state: t(`legal.industries.applicability.${duty.applicability}`),
    tone: APPLICABILITY_TONES[duty.applicability],
    says: duty.period_start ? formatDateRange(duty.period_start, duty.period_end, locale.value) : null,
    due: duty.due_on,
})));
</script>

<template>
  <FindingRows :rows="rows">
    <template #act="{ row }"><span class="falls"><template v-if="row.due"><span class="falls__word">{{ t('legal.industries.due') }}</span> <DateDue :on="row.due" /></template></span></template>
  </FindingRows>
</template>

<style scoped>
.falls { min-inline-size: calc(var(--space-8) * 3); display: inline-flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); padding-inline-start: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }

.falls__word { color: var(--text-2); }
</style>
