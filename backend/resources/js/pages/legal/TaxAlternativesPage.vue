<script setup>
/*
 * What the approved rules let a business do instead: the reliefs and treaty rates they name, what
 * each reads, and what the record says of it. Every one is for a qualified person to review, and one
 * the record does not show takes nothing off any figure here.
 */
import { computed } from 'vue';
import BookPicker from '../../components/legal/filings/BookPicker.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FactList from '../../components/legal/FactList.vue';
import FigureValue from '../../components/FigureValue.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StandingLead from '../../components/legal/StandingLead.vue';
import StatusChip from '../../components/StatusChip.vue';
import TaxPositionTabs from '../../components/legal/tax/TaxPositionTabs.vue';
import { isolateFigures } from '../../components/figureText.js';
import { taxFigures as api } from '../../api/endpoints.js';
import { useEntityBooks } from '../../composables/useEntityBooks.js';
import { useEntityResource, useFilingPeriod } from '../../composables/useLegalScope.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { filingPeriodLabel } from '../../lib/filingPeriods.js';
import { formatList, formatNumber } from '../../lib/format.js';
import { isAvailable, isRange, unavailableText } from '../../lib/metric.js';
import { useI18n } from '../../i18n/index.js';

const TONES = { record_meets_it: 'info', not_established: 'warning', record_does_not_meet_it: 'neutral' };

const { t, tn, locale } = useI18n();
const { books, book, closed, choose } = useEntityBooks();
const { period } = useFilingPeriod();
const offered = useEntityResource(
    async (entity, signal) => (book.value === null
        ? { data: null }
        : api.alternatives(entity, { company_id: book.value.id, from: period.value.from, to: period.value.to }, signal)),
    () => `${book.value?.id} ${period.value.key}`,
);
const found = computed(() => offered.data.value.data);
const word = (key, params) => t(`legal.taxWork.alternatives.${key}`, params);
const said = (row, key) => inLocale(row, key, locale.value);
const comma = computed(() => (locale.value === 'ar' ? '، ' : ', '));
const known = (metric) => isAvailable(metric) || isRange(metric);

function source({ rule, treaty }) {
    if (treaty) return treaty.articles.length > 0 ? word('byTreaty', { version: asWritten(treaty.version), articles: asWritten(formatList(treaty.articles, locale.value)) }) : null;

    return rule && word('byRule', { rule: asWritten(rule.rule_key), version: asWritten(rule.rule_version_label) });
}

const rows = computed(() => found.value.alternatives.map((one) => {
    const worth = one.takes_off ?? one.would_take_off;

    return {
        key: one.id,
        title: said(one, 'title'),
        about: [
            [said(one, 'tax_label'), said(one.place, 'name'), one.treatment && said(one.treatment, 'label')].filter(Boolean).join(comma.value),
            one.scope,
            one.covers && tn(`legal.taxWork.alternatives.${one.covers.kind}`, one.covers.count, { n: formatNumber(one.covers.count, { locale: locale.value }) }),
            one.covers?.kind_not_said > 0 && tn('legal.tax.linesOfNoKind', one.covers.kind_not_said, { n: formatNumber(one.covers.kind_not_said, { locale: locale.value }) }),
            source(one),
        ].filter(Boolean),
        standing: said(one, 'standing_label'),
        tone: TONES[one.standing],
        review: said(one.review, 'label'),
        conditions: one.conditions.map((condition) => ({ key: condition.input, line: word('condition', { what: said(condition, 'label'), state: said(condition, 'record_label') }) })),
        worth,
        worthLabel: worth && word(one.takes_off ? 'takesOff' : 'wouldTakeOff'),
        why: worth && !known(worth) ? unavailableText(worth, t, locale.value) : null,
    };
}));

const facts = computed(() => [
    { key: 'period', label: t('legal.filing.period'), value: filingPeriodLabel(period.value, t) },
    { key: 'books', label: t('legal.filing.books'), value: book.value.name },
]);
const standing = computed(() => (rows.value.length > 0
    ? tn('legal.taxWork.alternatives.some', rows.value.length, { n: formatNumber(rows.value.length, { locale: locale.value }) })
    : word('none')));
const why = computed(() => (rows.value.length > 0 || !found.value.none ? inLocale(offered.data.value.meta, 'note', locale.value) : unavailableText(found.value.none, t, locale.value)));
const notes = computed(() => [...new Set(found.value.alternatives.flatMap((one) => one.rests_on.map((line) => (locale.value === 'ar' ? line.ar : line.en))))]);
</script>

<template>
  <LegalPage :title="t('legal.tax.title')" :subtitle="t('legal.tax.subtitle')" entity period>
    <template #choices><BookPicker :books="books" :book="book" @choose="choose" /></template>
    <TaxPositionTabs />

    <ResourceState :resource="offered" :rows="6">
      <NothingYet v-if="found === null" :text="t(closed ? 'legal.frame.closedBooks' : 'legal.taxWork.noBooks')" />
      <template v-else>
        <StandingLead :label="word('lead')" :standing="standing" :why="why"><FactList :facts="facts" /></StandingLead>

        <PageSection v-for="row in rows" :key="row.key" :title="row.title">
          <template #actions><StatusChip :tone="row.tone" :label="row.standing" /></template>
          <div class="offer">
            <div class="offer__what">
              <p v-for="line in row.about" :key="line">{{ isolateFigures(line) }}</p>
              <p class="offer__review">{{ row.review }}.</p>
            </div>
            <div v-if="row.conditions.length > 0" class="offer__reads">
              <h3>{{ word('conditions') }}</h3>
              <ul><li v-for="condition in row.conditions" :key="condition.key">{{ isolateFigures(condition.line) }}</li></ul>
            </div>
            <div v-if="row.worth" class="offer__worth">
              <h3>{{ row.worthLabel }}</h3>
              <p class="offer__figure"><FigureValue :metric="row.worth" /></p>
              <p v-if="row.why" class="offer__why">{{ isolateFigures(row.why) }}</p>
            </div>
          </div>
        </PageSection>

        <ExplainNotes :notes="notes" />
      </template>
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.offer { display: grid; gap: var(--space-3) var(--space-6); padding: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); background: var(--surface); border-radius: var(--radius-lg); }
.offer p, .offer ul { margin: 0; }
.offer h3 { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.offer ul { padding: 0; list-style: none; }
.offer .offer__review { margin-block-start: var(--space-2); font-weight: 500; }
.offer__figure { font-size: var(--type-4); font-weight: 500; }
.offer__why { font-size: var(--type-1); color: var(--text-muted); }
@media (min-width: 900px) {
    .offer { grid-template-columns: minmax(0, 5fr) minmax(0, 4fr) minmax(0, 4fr); }
}
</style>
