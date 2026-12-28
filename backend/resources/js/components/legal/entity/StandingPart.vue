<script setup>
/*
 * Where a company stands: what is missing from its record, what its books say, and every kind of
 * record there is about it.
 *
 * What is missing is named. A share of a list is not a measure of compliance, and none is given.
 * What is recorded and withheld from this reader is not missing, and is said to be withheld.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import FigureStrip from '../../FigureStrip.vue';
import LackList from './LackList.vue';
import LeadFigure from '../../LeadFigure.vue';
import OpeningRows from '../OpeningRows.vue';
import OwnBooks from './OwnBooks.vue';
import PageSection from '../../PageSection.vue';
import RecordKinds from './RecordKinds.vue';
import ResourceState from '../../ResourceState.vue';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDate, formatDateRange, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { lacking, nameOf, PART_TONES } from '../../../lib/entityWords.js';
import { partOf, partPath } from '../../../lib/entityParts.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const { t, tn, locale } = useI18n();
const opens = useOpenable();
const { entityId } = useEntityRecord();

const twin = useAbout((entity, signal) => api.twin(entity, signal));
const data = computed(() => twin.data.value.data);

const missing = computed(() => data.value.record.not_recorded + data.value.record.falls_short);
const lead = computed(() => {
    if (missing.value > 0) return tn('legal.twin.missing', missing.value);

    return t(data.value.record.withheld > 0 ? 'legal.twin.nothingMissingSeen' : 'legal.twin.nothingMissing');
});
/** What it lacks, by name. A long list names the first of them, and the parts below hold every one. */
const NAMED = 8;
const lacks = computed(() => {
    const absent = data.value.sections.flatMap(({ findings }) => findings)
        .filter(({ state, because }) => ['confirmed', 'unknown'].includes(state) && because !== 'not_yours_to_see');
    const every = [...new Set(lacking(absent, locale.value).flatMap((line) => line.names))];

    return formatList([...every.slice(0, NAMED), every.length > NAMED ? tn('legal.twin.others', every.length - NAMED) : null], locale.value);
});

/** How many of what is recorded. Out of nothing, a count says nothing and is left out. */
const outOf = (some) => (data.value.evidence.recorded > 0 ? t('legal.twin.papersOf', { with: some, all: data.value.evidence.recorded }) : null);

const COUNTS = [
    ['falls_short', 'fallsShort'], ['not_recorded', 'notRecorded'], ['withheld', 'withheld'], ['to_check', 'toCheck'], ['on_record', 'onRecord'],
];
const parts = computed(() => data.value.sections.map((section) => ({
    key: section.key,
    name: nameOf(section, locale.value),
    about: formatList(COUNTS.filter(([count]) => section[count] > 0).map(([count, word]) => tn(`legal.twin.${word}`, section[count])), locale.value) || t('legal.twin.partEmpty'),
    state: t(`legal.twin.state.${section.state}`),
    tone: PART_TONES[section.state],
    // What is missing is named above. What is wrong is opened, because it has to be put right.
    open: section.state === 'confirmed',
    section,
})));

/* ── What its books say ───────────────────────────────────────────────────────────────── */

const position = computed(() => data.value.position);
/** A company that is not on Odoo is read from the entries of its own books. */
const ownEntries = computed(() => position.value.books?.read_from === 'own_entries');
const saidOfBooks = computed(() => (locale.value === 'ar' ? position.value.books?.said_ar : position.value.books?.said));
/** Its taxes are read line by line over the same year, where that year is one a tax page can be asked for. */
const taxLines = computed(() => {
    const [year, begins] = [position.value.tax?.from?.slice(0, 4), position.value.tax?.from?.slice(4)];

    return begins === '-01-01' ? opens(`/legal/tax-position/reconciliation?entity=${entityId.value}&period=${year}`) : null;
});
const figures = computed(() => [
    ...position.value.figures.map((figure) => ({
        key: `${figure.key}-${figure.window}`,
        label: `${nameOf(figure, locale.value)}${locale.value === 'ar' ? '، ' : ', '}${t(`legal.twin.window.${figure.window}`)}`,
        metric: figure.metric,
        kind: figure.currency ? 'money' : 'count',
        note: formatDateRange(figure.from, figure.to, locale.value),
    })),
    ...(position.value.tax ? ['collected', 'paid', 'net'].map((key) => ({
        key: `tax-${key}`, label: t(`legal.twin.tax.${key}`), metric: position.value.tax[key], kind: 'money', to: taxLines.value,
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
</script>

<template>
  <ResourceState :resource="twin" :rows="8">
    <LeadFigure :label="t('legal.twin.lead')" :statement="lead">
      <template #answer>
        <p v-if="lacks" class="twin__lacks">{{ lacks }}</p>
        <p v-if="data.record.to_check > 0" class="twin__also">{{ tn('legal.twin.alsoToCheck', data.record.to_check) }}</p>
        <p v-if="data.record.withheld > 0" class="twin__also">{{ tn('legal.twin.alsoWithheld', data.record.withheld) }}</p>
      </template>
      <FactList
        :facts="[
          { key: 'papers', label: t('legal.twin.papers'), value: outOf(data.evidence.with_a_paper), sentence: true },
          { key: 'checked', label: t('legal.twin.checked'), value: outOf(data.evidence.checked), sentence: true },
          { key: 'proposed', label: t('legal.twin.proposed'), value: data.evidence.proposed_by_a_model > 0 ? String(data.evidence.proposed_by_a_model) : null },
          { key: 'on', label: t('legal.shared.asOf'), value: formatDate(data.as_of, locale) },
        ]"
      />
    </LeadFigure>

    <PageSection :title="t('legal.twin.parts')">
      <OpeningRows v-slot="{ row }" :rows="parts">
        <LackList v-if="row.section.findings.length > 0" :findings="row.section.findings" />
        <p v-else-if="row.section.state === 'healthy'" class="twin__also">{{ t('legal.twin.partWhole') }}</p>
        <router-link class="twin__go" :to="partPath(entityId, partOf(row.key))">{{ t('legal.twin.open', { part: row.name }) }}</router-link>
      </OpeningRows>
    </PageSection>

    <PageSection :title="t(ownEntries ? 'legal.twin.booksOwn' : 'legal.twin.books')" :subtitle="position.companies_to_confirm > 0 ? tn('legal.twin.toConfirm', position.companies_to_confirm) : null">
      <FigureStrip v-if="position.companies_counted > 0 || ownEntries" :figures="figures" />
      <p v-else class="twin__none">{{ t('legal.twin.noBooks') }}</p>
      <p v-if="saidOfBooks && (ownEntries || position.companies_counted > 0)" class="twin__also">{{ saidOfBooks }}</p>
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
      <div class="twin__card"><RecordKinds :records="data.records" /></div>
    </PageSection>
  </ResourceState>
</template>

<style scoped>
.twin__lacks { margin: var(--space-2) 0 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); }
.twin__also { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.twin__go { display: inline-block; margin-block-start: var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.twin__card { padding: var(--space-2) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.twin__none { margin: 0; padding: var(--space-3) var(--space-4); border: 1px dashed var(--border-control); border-radius: var(--radius-lg); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
