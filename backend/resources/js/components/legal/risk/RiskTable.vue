<script setup>
/*
 * The rows of the register: what a risk is, how it is marked, by when, where its handling stands, and what it could cost. In a hand the
 * amount stands beside the name, and under the name its day, where there is one.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import DueDay from '../DueDay.vue';
import ListNotes from '../ListNotes.vue';
import NameCell from '../NameCell.vue';
import PenaltyAmount from './PenaltyAmount.vue';
import RiskMarks from './RiskMarks.vue';
import { inOneLine } from '../../../lib/bilingual.js';
import { companyOf, underItsCompany, withCompany } from '../../../lib/everyCompany.js';
import { formatDate } from '../../../lib/format.js';
import { inLanguage, nameIn, titleOf } from '../../../lib/legalRisk.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';

const props = defineProps({
    rows: { type: Array, required: true },
    /** They are of every company the reader may open, so each names its own. */
    every: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const inHand = useNarrow('row');

const columns = computed(() => withCompany([
    { key: 'title', label: t('legal.risk.risk'), primary: true, prose: true },
    { key: 'marks', label: t('legal.risk.marks') },
    { key: 'deadline', label: t('legal.risk.deadline'), nowrap: true },
    { key: 'handling', label: t('legal.risk.handling') },
    { key: 'penalty', label: t('legal.risk.penalty'), align: 'end', figure: true },
], props.every, t('legal.frame.company')));

const handled = (row) => t(`legal.risk.remediation.${row.remediation_state}`);
const holder = (row) => row.responsible ?? t('legal.risk.unassigned');
/** How most of them are handled, and by whom, is said once under them. */
const usual = computed(() => (props.rows.length < 4 ? [] : [theUsual(props.rows.map(handled)), theUsual(props.rows.map(holder))]));
/** So have most of them no legal day, and most are only possible: what more than half of a list says is no news in any row. */
const most = (is) => props.rows.length >= 4 && props.rows.filter(is).length * 2 > props.rows.length;
const hasNoDay = (row) => !row.statutory_deadline;
const isDayless = computed(() => most(hasNoDay));
const usualSure = computed(() => (most((row) => row.determination === 'possible' && !row.is_proposal) ? 'possible' : null));
const notes = computed(() => {
    const said = [...usual.value, isDayless.value && t('legal.case.noDeadline'), usualSure.value && t(`legal.risk.determination.${usualSure.value}`)].filter(Boolean);

    // One sentence for all of them, so that only its first word begins with a capital.
    return said.length === 0 ? [] : [t('legal.frame.mostRows', { state: inOneLine(said.map((word, i) => (i === 0 ? word : word.charAt(0).toLocaleLowerCase(locale.value) + word.slice(1))), locale.value) })];
});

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
    <template #cell-title="{ row }"><NameCell :to="page(row)" :name="nameIn(titleOf(row, locale) ?? t('legal.risk.titleWithheld'))" :under="[placeAndDay(row), inHand && row.statutory_deadline && `${t('legal.risk.deadline')}: ${formatDate(row.statutory_deadline, locale)}`]" /></template>
    <template #cell-marks="{ row }"><RiskMarks :risk="row" :usual="usualSure" /></template>
    <template #cell-handling="{ row }">
      <span class="cell"><span :class="{ 'sr-only': handled(row) === usual[0] }">{{ handled(row) }}</span><bdi class="under" :class="{ 'sr-only': holder(row) === usual[1] }">{{ holder(row) }}</bdi></span>
    </template>
    <template #cell-penalty="{ row }"><PenaltyAmount :risk="row" /></template>
    <template #cell-deadline="{ row }"><span v-if="isDayless && hasNoDay(row)" class="sr-only">{{ t('legal.risk.noDeadline') }}</span><DueDay v-else :on="row.statutory_deadline" :over="row.is_closed === true">{{ t('legal.risk.noDeadline') }}</DueDay></template>
  </DataTable>
  <ListNotes v-if="notes.length > 0" :notes="notes" class="usual" />
</template>

<style scoped>
/* Under the rows, on the line of their names. */
.usual { padding: var(--space-3) var(--table-inset) var(--space-4); }
.cell { display: inline-grid; }
.under { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
