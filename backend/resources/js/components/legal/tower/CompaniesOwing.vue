<script setup>
/*
 * Every company beside the others: what it owes, how much of that is shown to be met, and all of
 * them together. A count opens the duties it counted.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FigureValue from '../../FigureValue.vue';
import { useI18n } from '../../../i18n/index.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/legalDuty.js';

const props = defineProps({
    companies: { type: Array, required: true },
    /** The group's own figures, for the last row. */
    figures: { type: Object, required: true },
});

const { t, locale } = useI18n();

/** Each count of a company's duties, the figure that adds them up, and how it is drawn when it is not nought. */
const COUNTS = [
    { key: 'in_breach', label: 'inBreach', all: 'obligations_in_breach', tone: 'danger' },
    { key: 'overdue', label: 'overdue', all: 'obligations_overdue', tone: 'danger' },
    { key: 'due_soon', label: 'dueSoon', all: 'obligations_due_soon' },
    { key: 'at_risk', label: 'atRisk', all: 'obligations_at_risk', tone: 'warning' },
    { key: 'unknown', label: 'complianceUnknown', all: 'obligations_compliance_unknown' },
];

const columns = computed(() => [
    { key: 'name', label: t('legal.tower.company'), primary: true, prose: true },
    ...COUNTS.map(({ key, label }) => ({ key, label: t(`legal.tower.${label}`), numeric: true })),
    { key: 'met', label: t('legal.tower.shareMet'), numeric: true },
]);

const rows = computed(() => props.companies.map((company) => ({
    id: company.id,
    name: inLocale(company, 'name', locale.value),
    to: company.link,
    about: inOneLine([
        asWritten(inLocale(company.place, 'name', locale.value) ?? ''),
        !company.is_running && t('legal.tower.notActive'),
        company.is_running && !company.is_present && t('legal.tower.elsewhere'),
        company.places.covered === 0 && t('legal.tower.noRulesThere'),
    ], locale.value),
    links: company.duties.links,
    ...Object.fromEntries(COUNTS.map(({ key }) => [key, company.duties[key]])),
    met: company.met,
})));

const totals = computed(() => (rows.value.length < 2 ? null : {
    ...Object.fromEntries(COUNTS.map(({ key, all }) => [key, props.figures[all]?.value ?? null])),
    met: props.figures.compliance_score,
}));
</script>

<template>
  <div class="framed">
    <DataTable :columns="columns" :rows="rows" :totals="totals" :totals-label="t('legal.tower.allCompanies')">
      <template #cell-name="{ row }">
        <router-link :to="row.to" class="name"><bdi>{{ row.name }}</bdi></router-link>
        <span v-if="row.about" class="under">{{ row.about }}</span>
      </template>
      <template v-for="column in COUNTS" :key="column.key" #[`cell-${column.key}`]="{ row, value, isTotal }">
        <router-link v-if="value > 0 && !isTotal" :to="row.links[column.key]" class="count" :class="column.tone && `count--${column.tone}`">
          {{ formatNumber(value, { locale }) }}
        </router-link>
        <span v-else-if="value !== null" :class="{ quiet: value === 0 }">{{ formatNumber(value, { locale }) }}</span>
      </template>
      <template #cell-met="{ value }"><FigureValue :metric="value" kind="percent" /></template>
    </DataTable>
  </div>
</template>

<style scoped>
.name { font-weight: 600; color: var(--text); text-decoration: none; }
.name:hover, .count:hover { text-decoration: underline; }
.under { display: block; font-size: 13px; color: var(--text-muted); }
.count { font-weight: 600; color: var(--brand-ink); text-decoration: none; }
.count--danger { color: var(--danger-text); }
.count--warning { color: var(--warning-text); }
.quiet { color: var(--text-muted); }
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
}
</style>
