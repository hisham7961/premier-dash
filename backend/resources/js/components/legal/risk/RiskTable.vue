<script setup>
/* The rows of the register: what a risk is, how it is marked, what it could cost, by when, and where its handling stands. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import DueDay from '../DueDay.vue';
import NameCell from '../NameCell.vue';
import PenaltyAmount from './PenaltyAmount.vue';
import RiskMarks from './RiskMarks.vue';
import { companyOf, underItsCompany, withCompany } from '../../../lib/everyCompany.js';
import { formatDate } from '../../../lib/format.js';
import { inLanguage, nameIn, titleOf } from '../../../lib/legalRisk.js';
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
    { key: 'handling', label: t('legal.risk.handling') },
    { key: 'penalty', label: t('legal.risk.penalty'), align: 'end' },
    { key: 'deadline', label: t('legal.risk.deadline'), align: 'end', nowrap: true, figure: true },
], props.every, t('legal.frame.company')));

const page = (row) => ({ name: 'legal.risk', params: { risk: row.id }, query: underItsCompany(row, props.every) });

function placeAndDay(risk) {
    const date = formatDate(risk.detected_on, locale.value);
    const place = inLanguage(locale.value, risk.jurisdiction, risk.jurisdiction_ar);

    return place ? t('legal.risk.foundIn', { place, date }) : t('legal.risk.foundOn', { date });
}
</script>

<template>
  <DataTable :columns="columns" :rows="rows" :row-to="page">
    <template #cell-company="{ row }"><bdi>{{ companyOf(row, locale) }}</bdi></template>
    <template #cell-title="{ row }"><NameCell :to="page(row)" :name="nameIn(titleOf(row, locale) ?? t('legal.risk.titleWithheld'))" :under="[placeAndDay(row)]" /></template>
    <template #cell-marks="{ row }"><RiskMarks :risk="row" /></template>
    <template #cell-handling="{ row }">
      <span class="cell">{{ t(`legal.risk.remediation.${row.remediation_state}`) }}<bdi class="under">{{ row.responsible ?? t('legal.risk.unassigned') }}</bdi></span>
    </template>
    <template #cell-penalty="{ row }"><PenaltyAmount :risk="row" /></template>
    <template #cell-deadline="{ row }"><DueDay :on="row.statutory_deadline" :over="row.is_closed === true">{{ t('legal.risk.noDeadline') }}</DueDay></template>
  </DataTable>
</template>

<style scoped>
.cell { display: inline-grid; }
.under { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
