<script setup>
/*
 * Where a company stands: what is missing from its record, what its books say, and every kind of
 * record there is about it.
 *
 * What is missing is named. A share of a list is not a measure of compliance, and none is given.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import FigureStrip from '../../FigureStrip.vue';
import LackList from './LackList.vue';
import LeadFigure from '../../LeadFigure.vue';
import OpeningRows from '../OpeningRows.vue';
import OwnBooks from './OwnBooks.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import { countryName } from '../../../lib/countries.js';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDate, formatDateRange, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { nameOf, PART_TONES } from '../../../lib/entityWords.js';
import { partOf, partPath } from '../../../lib/entityParts.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const { entityId, catalogue } = useEntityRecord();

const twin = useAbout((entity, signal) => api.twin(entity, signal));
const data = computed(() => twin.data.value.data);

const missing = computed(() => data.value.record.not_recorded + data.value.record.falls_short);
const lead = computed(() => (missing.value > 0 ? tn('legal.twin.missing', missing.value) : t('legal.twin.nothingMissing')));

const COUNTS = [['falls_short', 'fallsShort'], ['not_recorded', 'notRecorded'], ['to_check', 'toCheck'], ['on_record', 'onRecord']];
const parts = computed(() => data.value.sections.map((section) => ({
    key: section.key,
    name: nameOf(section, locale.value),
    about: formatList(COUNTS.filter(([count]) => section[count] > 0).map(([count, word]) => tn(`legal.twin.${word}`, section[count])), locale.value),
    state: t(`legal.twin.state.${section.state}`),
    tone: PART_TONES[section.state],
    open: ['confirmed', 'unknown'].includes(section.state),
    section,
})));

/* ── What its books say ───────────────────────────────────────────────────────────────── */

const position = computed(() => data.value.position);
const figures = computed(() => [
    ...position.value.figures.map((figure) => ({
        key: `${figure.key}-${figure.window}`,
        label: `${nameOf(figure, locale.value)}${locale.value === 'ar' ? '، ' : ', '}${t(`legal.twin.window.${figure.window}`)}`,
        metric: figure.metric,
        kind: figure.currency ? 'money' : 'count',
        note: formatDateRange(figure.from, figure.to, locale.value),
    })),
    ...(position.value.tax ? ['collected', 'paid', 'net'].map((key) => ({
        key: `tax-${key}`, label: t(`legal.twin.tax.${key}`), metric: position.value.tax[key], kind: 'money',
        note: formatDateRange(position.value.tax.from, position.value.tax.to, locale.value),
    })) : []),
]);

/* ── What it owes ─────────────────────────────────────────────────────────────────────── */

const duties = computed(() => data.value.obligations);
const DUTY_STATES = ['non_compliant', 'at_risk', 'pending', 'under_review', 'unknown', 'compliant', 'not_applicable'];
const dutyFacts = computed(() => [
    ...DUTY_STATES.filter((state) => duties.value.counts[state] > 0)
        .map((state) => ({ key: state, label: t(`legal.twin.duty.${state}`), value: String(duties.value.counts[state]) })),
    { key: 'next', label: t('legal.twin.nextDue'), value: duties.value.next_due_on ? formatDate(duties.value.next_due_on, locale.value) : null },
    {
        key: 'uncovered', label: t('legal.twin.noRules'), sentence: true,
        value: duties.value.places_without_rules.length > 0 ? formatList(duties.value.places_without_rules.map((place) => nameOf(place, locale.value)), locale.value) : null,
    },
]);

/* ── The seven kinds of record ────────────────────────────────────────────────────────── */

const wordFor = (list, key) => nameOf((catalogue.offered[list] ?? []).find((one) => one.key === key), locale.value);
const SAYS = {
    legal_entity: (row) => nameOf(row, locale.value),
    erp_company: (row) => row.name,
    branch: (row) => nameOf(row, locale.value),
    establishment: (row) => `${nameOf(row, locale.value)} (${wordFor('establishment_kinds', row.use) ?? row.use})`,
    warehouse: (row) => row.name,
    tax_registration: (row) => [wordFor('registration_kinds', row.kind) ?? row.kind, nameOf(row.where, locale.value) ?? countryName(row.where?.code, locale.value)].filter(Boolean).join(' '),
    planned_scenario: (row) => nameOf(row, locale.value),
};
const kinds = computed(() => Object.entries(SAYS).map(([kind, says]) => ({
    key: kind,
    label: t(`legal.twin.kind.${kind}`),
    // Each kind is named even where there is none: a branch nobody recorded is not a branch that does not exist.
    value: formatList(data.value.records[kind].map(says), locale.value) || t('legal.record.none'),
    note: kind === 'warehouse' && data.value.records.warehouse.some(({ stands_for: place }) => place === null) ? t('legal.twin.warehouseNote') : null,
})));
</script>

<template>
  <ResourceState :resource="twin" :rows="8">
    <LeadFigure :label="t('legal.twin.lead')" :statement="lead">
      <template #answer>
        <p v-if="data.record.to_check > 0" class="twin__also">{{ tn('legal.twin.alsoToCheck', data.record.to_check) }}</p>
      </template>
      <FactList
        :facts="[
          { key: 'papers', label: t('legal.twin.papers'), value: t('legal.twin.papersOf', { with: data.evidence.with_a_paper, all: data.evidence.recorded }), sentence: true },
          { key: 'checked', label: t('legal.twin.checked'), value: t('legal.twin.papersOf', { with: data.evidence.checked, all: data.evidence.recorded }), sentence: true },
          { key: 'proposed', label: t('legal.twin.proposed'), value: data.evidence.proposed_by_a_model > 0 ? String(data.evidence.proposed_by_a_model) : null },
          { key: 'on', label: t('legal.shared.asOf'), value: formatDate(data.as_of, locale) },
        ]"
      />
    </LeadFigure>

    <PageSection :title="t('legal.twin.parts')">
      <OpeningRows v-slot="{ row }" :rows="parts">
        <LackList v-if="row.section.state !== 'healthy'" :findings="row.section.findings" />
        <p v-else class="twin__also">{{ t('legal.twin.partWhole') }}</p>
        <router-link class="twin__go" :to="partPath(entityId, partOf(row.key))">{{ t('legal.twin.open', { part: row.name }) }}</router-link>
      </OpeningRows>
    </PageSection>

    <PageSection :title="t('legal.twin.books')" :subtitle="position.companies_to_confirm > 0 ? tn('legal.twin.toConfirm', position.companies_to_confirm) : null">
      <FigureStrip v-if="position.companies_counted > 0" :figures="figures" />
      <p v-else class="twin__none">{{ t('legal.twin.noBooks') }}</p>
    </PageSection>
    <OwnBooks :books="position.own_books" />

    <PageSection :title="t('legal.twin.duties')">
      <div class="twin__card">
        <FactList v-if="duties.on_record > 0" :facts="dutyFacts" />
        <p v-else class="twin__also">{{ t('legal.twin.noDuties') }}</p>
        <p v-if="duties.unanswered > 0" class="twin__also">{{ isolateFigures(tn('legal.twin.unanswered', duties.unanswered)) }}</p>
      </div>
    </PageSection>

    <PageSection :title="t('legal.twin.kinds')" :subtitle="t('legal.twin.kindsBody')">
      <div class="twin__card"><FactList :facts="kinds" /></div>
    </PageSection>
  </ResourceState>
</template>

<style scoped>
.twin__also { margin: 6px 0 0; font-size: 14px; line-height: 1.7; color: var(--text-muted); }
.twin__go { display: inline-block; margin-block-start: 8px; font-size: 13.5px; font-weight: 600; color: var(--brand-ink); }
.twin__card { padding: 8px 16px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.twin__none { margin: 0; padding: 12px 16px; border: 1px dashed var(--border-control); border-radius: var(--radius-lg); font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
</style>
