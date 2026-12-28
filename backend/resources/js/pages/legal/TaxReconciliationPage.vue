<script setup>
/*
 * What each set of books recorded of the tax on sales beside what the approved rules work out for
 * the same days. The two answer different questions, so they stand in columns of their own and the
 * only thing taken between them is the difference.
 */
import { computed } from 'vue';
import DataTable from '../../components/DataTable.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FactList from '../../components/legal/FactList.vue';
import FigureValue from '../../components/FigureValue.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import MoneyText from '../../components/MoneyText.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import TaxPositionTabs from '../../components/legal/tax/TaxPositionTabs.vue';
import { isolateFigures } from '../../components/figureText.js';
import { taxFigures as api } from '../../api/endpoints.js';
import { useEntityBooks } from '../../composables/useEntityBooks.js';
import { useEntityResource, useFilingPeriod } from '../../composables/useLegalScope.js';
import { inLocale } from '../../lib/bilingual.js';
import { formatDateTime } from '../../lib/format.js';
import { figureNotes } from '../../lib/figureNotes.js';
import { filingPeriodLabel } from '../../lib/filingPeriods.js';
import { bookKey } from '../../lib/legalEntities.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const { period } = useFilingPeriod();
const { closed } = useEntityBooks();
const compared = useEntityResource(
    (entity, signal) => api.reconciliation(entity, { from: period.value.from, to: period.value.to }, signal),
    () => period.value.key,
);
const found = computed(() => compared.data.value.data);
/* A year of sales is behind it, so it is kept until something it rests on changes. */
const workedOut = computed(() => {
    const at = compared.data.value.meta?.worked_out_at;

    return at ? isolateFigures(t('legal.frame.workedOutAt', { when: formatDateTime(at, locale.value) })) : null;
});
const word = (key, params) => t(`legal.taxWork.compare.${key}`, params);
const named = (row) => inLocale(row, 'label', locale.value);

/** Where the law works a tax out in a currency the books are not kept in, both are shown. */
const isRestated = (book) => book.measures.some(({ restated }) => restated !== null);
const columns = (book) => [
    { key: 'label', label: word('figure'), primary: true, prose: true },
    { key: 'recorded', label: word('recorded'), numeric: true },
    ...(isRestated(book) ? [{ key: 'restated', label: word('restated', { currency: book.tax.currency }), numeric: true }] : []),
    { key: 'modelled', label: word('modelled'), numeric: true },
    { key: 'difference', label: word('difference'), numeric: true },
];

/** Why a figure of the row is missing, once. That one of the two is missing is why there is no difference. */
const reasons = ({ recorded, restated, modelled }) => figureNotes(
    [recorded, restated, modelled].filter(Boolean).map((metric) => ({ label: '', metric })), { t, locale: locale.value },
).map(({ text }) => text);

const books = computed(() => found.value.books.map((book) => ({
    ...book,
    id: bookKey(book.company.id),
    // An entry of a company's own books says nothing of tax: one reason, and no table that repeats it.
    says: book.company.id !== null,
    net: book.measures.find(({ key }) => key === 'net'),
    columns: columns(book),
    rows: book.measures.map((measure) => ({ ...measure, id: measure.key, name: named(measure), about: inLocale(measure, 'note', locale.value), reasons: reasons(measure) })),
    facts: [
        { key: 'tax', label: t('legal.taxLedger.balances.tax'), value: named(book.tax) },
        { key: 'period', label: t('legal.filing.period'), value: filingPeriodLabel(period.value, t) },
        { key: 'books', label: t('legal.filing.books'), value: inLocale(book.company, 'name', locale.value) },
    ],
})));

const partColumns = computed(() => [
    { key: 'name', label: word('part'), primary: true, prose: true },
    { key: 'amount', label: word('amount'), numeric: true },
]);
const accountColumns = computed(() => [
    { key: 'name', label: word('account'), primary: true, prose: true },
    { key: 'balance', label: word('balance'), numeric: true },
]);
</script>

<template>
  <LegalPage :title="t('legal.tax.title')" :subtitle="t('legal.tax.subtitle')" entity period>
    <TaxPositionTabs />

    <ResourceState :resource="compared" :rows="6">
      <NothingYet v-if="books.length === 0" :text="t(closed ? 'legal.frame.closedBooks' : 'legal.taxWork.noBooks')" />
      <template v-for="book in books" :key="book.id">
        <LeadFigure :label="word('lead')" :metric="book.says ? book.net.difference : book.measures[0].recorded"><FactList :facts="book.facts" /></LeadFigure>

        <PageSection v-if="book.says" :title="word('title')" :subtitle="locale === 'ar' ? found.what_this_is.ar : found.what_this_is.en" framed>
          <template #actions><OpenableLink class="go" :to="{ name: 'legal.taxLedger' }">{{ t('legal.taxWork.openLedger') }}</OpenableLink></template>
          <DataTable class="measures" :columns="book.columns" :rows="book.rows">
            <template #cell-label="{ row }">
              <span>{{ row.name }}</span>
              <p class="remark">{{ row.about }}</p>
              <p v-for="why in row.reasons" :key="why" class="remark remark--why">{{ isolateFigures(why) }}</p>
            </template>
            <template v-for="key in ['recorded', 'restated', 'modelled', 'difference']" :key="key" #[`cell-${key}`]="{ value }">
              <FigureValue v-if="value" :metric="value" :signed="key === 'difference'" />
              <span v-else-if="key === 'modelled'" class="quiet">{{ word('notWorkedOut') }}</span>
            </template>
          </DataTable>
        </PageSection>

        <PageSection v-if="book.on_purchases.length > 0" :title="word('purchases')" framed>
          <DataTable :columns="partColumns" :rows="book.on_purchases.map((part) => ({ id: part.key, name: named(part), amount: part.amount }))">
            <template #cell-amount="{ value }"><FigureValue :metric="value" /></template>
          </DataTable>
        </PageSection>

        <PageSection v-if="book.accounts.length > 0" :title="word('accounts')" :subtitle="word('accountsNote')" framed>
          <DataTable :columns="accountColumns" :rows="book.accounts.map((row) => ({ ...row, id: row.account }))">
            <template #cell-name="{ row }"><bdi class="num">{{ row.code }}</bdi> <bdi>{{ row.name }}</bdi></template>
            <template #cell-balance="{ value }"><MoneyText :value="value" :currency="book.currency" /></template>
          </DataTable>
        </PageSection>
      </template>

      <ExplainNotes :notes="[!found.every_book_is_here && t('legal.taxWork.partial'), workedOut]" />
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.measures :deep(td) { vertical-align: top; }
.remark { max-width: 40rem; margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.remark--why { color: var(--text); }
.quiet { color: var(--text-muted); }
.go { color: var(--brand-ink); font-size: var(--type-1); font-weight: 500; }
</style>
