<script setup>
/* The rows of the register: what a risk is, how it is marked, what it could cost, by when, and where its handling stands. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import OpenableName from '../../OpenableName.vue';
import PenaltyAmount from './PenaltyAmount.vue';
import RiskMarks from './RiskMarks.vue';
import { companyOf, underItsCompany, withCompany } from '../../../lib/everyCompany.js';
import { formatDate } from '../../../lib/format.js';
import { inLanguage, nameIn, titleOf } from '../../../lib/legalRisk.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    rows: { type: Array, required: true },
    /** They are of every company the reader may open, so each names its own. */
    every: { type: Boolean, default: false },
});

const { t, locale } = useI18n();

const columns = computed(() => withCompany([
    { key: 'title', label: t('legal.risk.risk'), primary: true, prose: true },
    { key: 'marks', label: t('legal.risk.marks') },
    { key: 'penalty', label: t('legal.risk.penalty') },
    { key: 'deadline', label: t('legal.risk.deadline'), nowrap: true },
    { key: 'handling', label: t('legal.risk.handling') },
], props.every, t('legal.frame.company')));

const page = (row) => ({ name: 'legal.risk', params: { risk: row.id }, query: underItsCompany(row, props.every) });

function placeAndDay(risk) {
    const date = formatDate(risk.detected_on, locale.value);
    const place = inLanguage(locale.value, risk.jurisdiction, risk.jurisdiction_ar);

    return place ? t('legal.risk.foundIn', { place, date }) : t('legal.risk.foundOn', { date });
}
</script>

<template>
  <div class="framed">
    <DataTable :columns="columns" :rows="rows" :row-to="page">
      <template #cell-company="{ row }"><bdi>{{ companyOf(row, locale) }}</bdi></template>
      <template #cell-title="{ row }">
        <OpenableName :to="page(row)" class="title" @click.stop>{{ nameIn(titleOf(row, locale) ?? t('legal.risk.titleWithheld')) }}</OpenableName>
        <span class="under">{{ isolateFigures(placeAndDay(row)) }}</span>
      </template>
      <template #cell-marks="{ row }"><RiskMarks :risk="row" /></template>
      <template #cell-penalty="{ row }"><PenaltyAmount :risk="row" /></template>
      <template #cell-deadline="{ row }">
        <span v-if="row.statutory_deadline" class="cell">
          <bdi>{{ formatDate(row.statutory_deadline, locale) }}</bdi>
          <span v-if="row.is_overdue" class="late">{{ t('legal.risk.passed') }}</span>
        </span>
        <span v-else class="quiet">{{ t('legal.risk.noDeadline') }}</span>
      </template>
      <template #cell-handling="{ row }">
        <span class="cell">
          {{ t(`legal.risk.remediation.${row.remediation_state}`) }}
          <span class="under">{{ row.responsible ?? t('legal.risk.unassigned') }}</span>
        </span>
      </template>
    </DataTable>
  </div>
</template>

<style scoped>
.cell { display: inline-block; }
.title { font-weight: 500; color: var(--text); text-decoration: none; }
.title:hover { color: var(--brand-ink); text-decoration: underline; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.late { display: block; font-size: var(--type-0); font-weight: 500; color: var(--danger-text); }
.quiet { color: var(--text-muted); }
@media (max-width: 640px) {
    .cell { text-align: end; }
}
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
}
</style>
