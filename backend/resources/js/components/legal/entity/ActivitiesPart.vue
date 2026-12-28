<script setup>
/*
 * What a company is licensed to do, what it does, and where it sells and buys.
 *
 * What Odoo shows stands beside what somebody stated and never takes its place.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FactSection from './FactSection.vue';
import FigureValue from '../../FigureValue.vue';
import PageSection from '../../PageSection.vue';
import ReportLink from '../ReportLink.vue';
import ResourceState from '../../ResourceState.vue';
import StatusChip from '../../StatusChip.vue';
import { countryName } from '../../../lib/countries.js';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDateRange, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { nameIn } from '../../../lib/legalRisk.js';
import { activityName, nameOf } from '../../../lib/entityWords.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const { facts } = useEntityRecord();

const twin = useAbout((entity, signal) => api.twin(entity, signal));
const footprint = useAbout((entity, signal) => api.footprint(entity, signal));

const labelOf = (id) => activityName((facts.data.value?.data ?? []).find((fact) => fact.id === id), locale.value);
const compared = computed(() => twin.data.value?.data.sections.find(({ key }) => key === 'activities')?.compared ?? null);

const TONES = { licensed: 'positive', not_licensed: 'danger', not_matched: 'warning', nothing_licensed_on_record: 'warning' };
const against = computed(() => (compared.value?.actual ?? []).map((one) => ({
    id: one.fact_id, does: labelOf(one.fact_id), licence: labelOf(one.matched_id),
    standing: { label: t(`legal.activity.${one.standing}`), tone: TONES[one.standing] },
})));
const unused = computed(() => formatList((compared.value?.licensed_only ?? []).map(labelOf).filter(Boolean), locale.value));
const comparison = computed(() => [
    { key: 'does', label: t('legal.activity.does'), primary: true },
    { key: 'licence', label: t('legal.activity.licence') },
    { key: 'standing', label: t('legal.activity.standing') },
]);

/* ── What Odoo shows ──────────────────────────────────────────────────────────────────── */

const seen = computed(() => footprint.data.value?.data ?? null);
const sides = computed(() => (seen.value?.sides ?? []).map((side) => {
    const several = side.observed.companies.length > 1;

    return {
        key: side.about,
        name: nameOf(side, locale.value),
        state: side.observed.state,
        columns: [
            { key: 'country', label: t('legal.shared.country'), primary: true },
            // Two companies are two sets of books. Their rows stand apart and are never added.
            ...(several ? [{ key: 'company', label: t('legal.shared.company') }] : []),
            ...side.observed.metrics.map((metric) => ({ key: metric, label: t(`legal.activity.metric.${metric}`), numeric: true })),
            { key: 'stated', label: t('legal.activity.stated') },
        ],
        metrics: side.observed.metrics,
        rows: [
            ...side.observed.rows.map((row) => ({
                id: `${row.company_id}-${row.country}`, country: countryName(row.country, locale.value) ?? t('legal.activity.noCountry'),
                company: side.observed.companies.find(({ id }) => id === row.company_id)?.name, ...row.figures,
                stated: row.country !== null && !side.seen_and_not_stated.includes(row.country),
            })),
            ...(side.stated_and_not_seen ?? []).map((code) => ({ id: `stated-${code}`, country: countryName(code, locale.value), stated: true })),
        ],
    };
}));
</script>

<template>
  <FactSection kind="licensed_activity" />
  <FactSection kind="actual_activity" />

  <PageSection v-if="against.length > 0" :title="t('legal.activity.compared')" :subtitle="t('legal.activity.comparedBody')" framed>
    <DataTable :columns="comparison" :rows="against">
      <template #cell-does="{ value }"><bdi>{{ value }}</bdi></template>
      <template #cell-licence="{ value }"><bdi v-if="value">{{ value }}</bdi><span v-else>{{ t('legal.record.none') }}</span></template>
      <template #cell-standing="{ value }"><StatusChip :tone="value.tone" :label="value.label" /></template>
    </DataTable>
  </PageSection>
  <p v-if="unused" class="beside">{{ t('legal.activity.unused', { what: nameIn(unused) }) }}</p>

  <FactSection kind="licence" />
  <FactSection kind="certificate" />
  <ReportLink report="legal_licences" of="company" />
  <FactSection kind="market" />

  <FactSection kind="customer_country" />
  <FactSection kind="supplier_country" />
  <ResourceState :resource="footprint" :rows="3">
    <PageSection v-for="(side, index) in sides" :key="side.key" :title="t('legal.activity.inBooks', { what: side.name })" :subtitle="index === 0 ? isolateFigures(t('legal.activity.seenBetween', { span: formatDateRange(seen.from, seen.to, locale) })) : null" :framed="side.rows.length > 0">
      <DataTable v-if="side.rows.length > 0" :columns="side.columns" :rows="side.rows">
        <template #cell-country="{ value }"><bdi>{{ value }}</bdi></template>
        <template #cell-company="{ value }"><bdi>{{ value }}</bdi></template>
        <template v-for="metric in side.metrics" :key="metric" #[`cell-${metric}`]="{ value }">
          <FigureValue v-if="value" :metric="value" kind="count" />
          <span v-else>{{ t('legal.activity.notSeen') }}</span>
        </template>
        <template #cell-stated="{ value }">{{ t(value ? 'legal.activity.isStated' : 'legal.activity.isNotStated') }}</template>
      </DataTable>
      <p v-else class="beside beside--none">{{ t(`legal.activity.seen.${side.state}`) }}</p>
    </PageSection>
    <p v-if="seen.books.to_confirm > 0" class="beside">{{ tn('legal.twin.toConfirm', seen.books.to_confirm) }}</p>
  </ResourceState>
</template>

<style scoped>
.beside { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.beside--none { padding: var(--space-3) var(--space-4); border: 1px dashed var(--border-control); border-radius: var(--radius-lg); }
</style>
