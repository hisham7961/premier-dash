<script setup>
/*
 * Tax held back from suppliers abroad, a document at a time: who was paid, for what, the rate that
 * governs it and what to hold back. A document no rule covers and one nobody can settle say so and
 * are not nought.
 *
 * A treaty may allow a lower rate. The rules are asked for each supplier, and the whole rate stands
 * until an adviser has concluded that the supplier may claim it.
 */
import { computed, ref, watch } from 'vue';
import BookPicker from '../../components/legal/filings/BookPicker.vue';
import DataTable from '../../components/DataTable.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FactList from '../../components/legal/FactList.vue';
import FigureStrip from '../../components/FigureStrip.vue';
import FigureValue from '../../components/FigureValue.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import OtherTaxTabs from '../../components/legal/tax/OtherTaxTabs.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import { figure, isolateFigures } from '../../components/figureText.js';
import { taxFigures as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityBooks } from '../../composables/useEntityBooks.js';
import { useEntityResource, useFilingPeriod } from '../../composables/useLegalScope.js';
import { useStandingActs } from '../../components/legal/tax/useStandingActs.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { countryName } from '../../lib/countries.js';
import { filingPeriodLabel } from '../../lib/filingPeriods.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { isAvailable, unavailableText } from '../../lib/metric.js';
import { decimalSign, decimalsOf, formatDecimal, formatPercent } from '../../lib/money.js';
import { useI18n } from '../../i18n/index.js';

const TONES = { nothing_is_withheld: 'neutral', not_covered: 'warning', not_settled: 'warning', country_not_recorded: 'warning' };

const { t, locale } = useI18n();
const { entityId, books, book, closed, choose } = useEntityBooks();
const { period } = useFilingPeriod();
const word = (key, params) => t(`legal.taxWork.withholding.${key}`, params);

const state = ref('');
const page = ref(1);
watch([entityId, () => book.value?.id, () => period.value.key], () => { state.value = ''; page.value = 1; });
watch(state, () => { page.value = 1; });

const schedule = useEntityResource(
    async (entity, signal) => (book.value === null ? { data: null } : api.withholding(entity, {
        company_id: book.value.id, from: period.value.from, to: period.value.to,
        state: state.value || undefined, page: page.value,
    }, signal)),
    () => `${book.value?.id} ${period.value.key} ${state.value} ${page.value}`,
);
const found = computed(() => schedule.data.value.data);
const meta = computed(() => schedule.data.value.meta);
const said = (row, key = 'label') => inLocale(row, key, locale.value);
const count = (n) => formatNumber(n, { locale: locale.value });
const percent = (rate) => formatPercent(rate, { locale: locale.value, decimals: decimalsOf(rate, 0) });

/** Entries of a company's own books name no supplier and no document, so there are none to go through. */
const byDocument = computed(() => found.value.at_home !== null);
const facts = computed(() => [
    { key: 'period', label: t('legal.filing.period'), value: filingPeriodLabel(period.value, t) },
    { key: 'books', label: t('legal.filing.books'), value: book.value.name },
    ...(byDocument.value ? [{ key: 'home', label: word('atHome'), value: count(found.value.at_home) }] : []),
]);
const figures = computed(() => {
    const { base, withheld_on_documents: taken, left_out: leftOut } = found.value.figures;

    return [
        { key: 'base', label: word('base'), metric: base },
        { key: 'taken', label: word('taken'), metric: taken },
        ...(leftOut ? [{ key: 'left', label: word('leftOut'), metric: leftOut, tone: 'warning' }] : []),
    ];
});
const options = computed(() => [
    { value: '', label: word('all') },
    ...found.value.states.filter(({ documents }) => documents > 0).map((one) => ({ value: one.key, label: word('option', { label: said(one), n: count(one.documents) }) })),
]);

/* ── Document by document ──────────────────────────────────────────────────────────────── */

const columns = computed(() => [
    { key: 'document', label: word('document'), primary: true, prose: true },
    { key: 'base', label: word('amount'), numeric: true },
    { key: 'rate', label: word('rate'), numeric: true },
    { key: 'tax', label: word('tax'), numeric: true },
]);
const supplierOf = ({ supplier }) => {
    const name = supplier.name_withheld ? word('supplier') : asWritten(supplier.name ?? '');

    return supplier.country ? `${name} (${countryName(supplier.country, locale.value)})` : name;
};
const taken = ({ withheld_on_document: metric }) => isAvailable(metric) && decimalSign(metric.value) !== 0
    && word('atSource', { amount: figure(formatDecimal(metric.value, { decimals: decimalsOf(metric.value), locale: locale.value }), metric.currency) });

const rows = computed(() => (found.value.lines ?? []).map((line) => ({
    ...line,
    id: line.document.id,
    number: line.document.number,
    remarks: [
        word('line', { supplier: supplierOf(line), on: formatDate(line.document.date, locale.value) }),
        line.document.is_credit && word('credit'),
        line.paid_for && word('paidFor', { what: said(line.paid_for) }),
        taken(line),
        line.treaty && `${said(line.treaty)}.`,
        line.treaty?.rate && word('treaty', { rate: percent(line.treaty.rate), article: asWritten(line.treaty.article) }),
        line.why && (locale.value === 'ar' ? line.why.ar : line.why.en),
        !isAvailable(line.tax) && !line.why && unavailableText(line.tax, t, locale.value),
    ].filter(Boolean),
})));

const dialog = useDialog(() => schedule.load());
const acts = useStandingActs(dialog, entityId);
</script>

<template>
  <LegalPage :title="word('title')" :subtitle="word('subtitle')" entity period>
    <template #choices><BookPicker :books="books" :book="book" @choose="choose" /></template>
    <OtherTaxTabs />

    <ResourceState :resource="schedule" :rows="8">
      <NothingYet v-if="found === null" :text="t(closed ? 'legal.frame.closedBooks' : 'legal.taxWork.noBooks')" />
      <template v-else>
        <LeadFigure :label="word('lead')" :metric="byDocument ? found.figures.to_withhold : found.figures.base">
          <FactList :facts="facts" />
          <OpenableLink class="go" :to="{ name: 'legal.taxLedger' }">{{ t('legal.taxWork.openLedger') }}</OpenableLink>
        </LeadFigure>
        <FigureStrip v-if="byDocument" :figures="figures" basis />

        <PageSection v-if="byDocument" :title="word('documents')" :subtitle="meta.names_withheld ? t('legal.shared.namesWithheld') : null" :framed="rows.length > 0">
          <template #actions>
            <UiField :label="word('which')" for-id="which-documents"><UiSelect id="which-documents" v-model="state" :options="options" /></UiField>
          </template>
          <NothingYet v-if="meta.documents_withheld" :text="word('hidden')" />
          <NothingYet v-else-if="rows.length === 0" :text="word('none')" />
          <template v-else>
            <DataTable class="documents" :columns="columns" :rows="rows">
              <template #cell-document="{ row }">
                <span class="number"><bdi>{{ row.number }}</bdi></span>
                <StatusChip v-if="row.state !== 'withheld'" :tone="TONES[row.state]" :label="said(row)" />
                <p v-for="remark in row.remarks" :key="remark" class="remark">{{ isolateFigures(remark) }}</p>
                <p v-if="row.treaty && meta.may_ask" class="acts">
                  <OpenableLink v-if="row.treaty.determination_id" class="go" :to="{ name: 'legal.taxStanding' }">{{ word('question') }}</OpenableLink>
                  <UiButton v-else size="sm" @click="acts.askTreaty(row)">{{ word('ask') }}</UiButton>
                </p>
              </template>
              <template #cell-base="{ value }"><FigureValue :metric="value" /></template>
              <template #cell-rate="{ value }"><span v-if="value !== null">{{ percent(value) }}</span></template>
              <template #cell-tax="{ value }"><FigureValue :metric="value" /></template>
            </DataTable>
            <TablePager v-if="meta.last_page > 1" :meta="meta" :per-page-options="[meta.per_page]" @page="page = $event" />
          </template>
        </PageSection>

        <ExplainNotes :notes="[inLocale(meta, 'note', locale)]" />
      </template>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.documents :deep(td) { vertical-align: top; }
.number { margin-inline-end: var(--space-2); font-weight: 500; }
.remark { max-width: 40rem; margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.acts { margin: var(--space-2) 0 0; }
.go { color: var(--brand-ink); font-size: var(--type-1); font-weight: 500; }
</style>
