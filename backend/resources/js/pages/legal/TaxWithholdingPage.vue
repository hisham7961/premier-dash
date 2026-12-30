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
import BooksAndRules from '../../components/legal/tax/BooksAndRules.vue';
import BookPicker from '../../components/legal/filings/BookPicker.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FigureText from '../../components/ui/FigureText.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListAndReading from '../../components/layout/ListAndReading.vue';
import NoteLine from '../../components/ui/NoteLine.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import OtherTaxTabs from '../../components/legal/tax/OtherTaxTabs.vue';
import Piece from '../../components/layout/Piece.vue';
import RecordHead from '../../components/layout/RecordHead.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowLine from '../../components/layout/RowLine.vue';
import TablePager from '../../components/TablePager.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import UiSelect from '../../components/UiSelect.vue';
import { figure, isolateFigures } from '../../components/figureText.js';
import { taxFigures as api } from '../../api/endpoints.js';
import { useInAddress } from '../../composables/useInAddress.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityBooks } from '../../composables/useEntityBooks.js';
import { useEntityResource, useFilingPeriod } from '../../composables/useLegalScope.js';
import { useStandingActs } from '../../components/legal/tax/useStandingActs.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { countryName } from '../../lib/countries.js';
import { figureNotes } from '../../lib/figureNotes.js';
import { filingPeriodLabel } from '../../lib/filingPeriods.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { isAvailable, unavailableText } from '../../lib/metric.js';
import { decimalSign, decimalsOf, formatDecimal, formatPercent } from '../../lib/money.js';
import { onSignal } from '../../lib/signal.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const comma = computed(() => (locale.value === 'ar' ? '، ' : ', '));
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
/** What was billed, what the rules hold back of it, and what the documents took off already: on one scale. */
const sizes = computed(() => {
    const { base, to_withhold: due, withheld_on_documents: held } = found.value.figures;

    return [{ key: 'base', name: word('base'), metric: base }, { key: 'due', name: word('lead'), metric: due, open: true }, { key: 'taken', name: word('taken'), metric: held }];
});
const figuresSay = computed(() => figureNotes(
    [...sizes.value.map(({ name, metric }) => ({ label: name, metric })), ...(found.value.figures.left_out ? [{ label: word('leftOut'), metric: found.value.figures.left_out }] : [])],
    { t, locale: locale.value, basis: true },
).map(({ text }) => text));
const options = computed(() => [
    { value: '', label: word('all') },
    ...found.value.states.filter(({ documents }) => documents > 0).map((one) => ({ value: one.key, label: word('option', { label: said(one), n: count(one.documents) }) })),
]);

/* ── Document by document ──────────────────────────────────────────────────────────────── */

const open = useInAddress('open');
const nameOf = ({ supplier }) => (supplier.name_withheld ? word('supplier') : asWritten(supplier.name ?? ''));
const supplierOf = ({ supplier }) => {
    const name = nameOf({ supplier });

    return supplier.country ? `${name} (${countryName(supplier.country, locale.value)})` : name;
};
const taken = ({ withheld_on_document: metric }) => isAvailable(metric) && decimalSign(metric.value) !== 0
    && word('atSource', { amount: figure(formatDecimal(metric.value, { decimals: decimalsOf(metric.value), locale: locale.value }), metric.currency) });

const rows = computed(() => (found.value.lines ?? []).map((line) => ({
    ...line,
    id: line.document.id,
    number: line.document.number,
    from: supplierOf(line),
    who: nameOf(line),
    country: line.supplier.country ? countryName(line.supplier.country, locale.value) : null,
    standing: line.state === 'withheld' ? [] : [said(line)],
    remarks: [
        line.document.is_credit && word('credit'),
        line.paid_for && word('paidFor', { what: said(line.paid_for) }),
        taken(line),
        line.treaty && `${said(line.treaty)}.`,
        line.treaty?.rate && word('treaty', { rate: percent(line.treaty.rate), article: asWritten(line.treaty.article) }),
        line.why && (locale.value === 'ar' ? line.why.ar : line.why.en),
        !isAvailable(line.tax) && !line.why && unavailableText(line.tax, t, locale.value),
    ].filter(Boolean),
})));

/** A treaty with the supplier's country that nobody has asked about: until somebody does, the whole rate stands. */
const unasked = computed(() => (meta.value.may_ask ? rows.value.find(({ treaty }) => treaty && !treaty.determination_id) ?? null : null));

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
        <LeadArea :form="byDocument ? 'step' : null" :label="byDocument ? word('lead') : word('base')" :period="filingPeriodLabel(period, t)" :metric="byDocument ? found.figures.to_withhold : found.figures.base" :finding="t('legal.taxWork.fromBooks', { name: asWritten(book.name) })">
          <BooksAndRules v-if="byDocument" :rows="sizes" :led="found.figures.to_withhold" />
          <template v-if="byDocument" #beside="{ grips }">
            <Tile v-if="unasked" rank="signal" :title="word('ask')" :grips="grips">
              <p class="asks">{{ isolateFigures(unasked.from) }}</p>
              <p class="says">{{ said(unasked.treaty) }}.</p>
              <UiButton class="act" variant="primary" @click="acts.askTreaty(unasked)">{{ word('ask') }}</UiButton>
            </Tile>
            <Tile v-else-if="found.figures.left_out" v-bind="onSignal(meta.may_ask)" :title="word('leftOut')" :grips="grips"><p class="figure"><FigureText :metric="found.figures.left_out" /></p></Tile>
            <Tile v-else :title="t('legal.taxLedger.title')" hue="graphite" :grips="grips"><p class="act"><OpenableLink class="go" :to="{ name: 'legal.taxLedger' }">{{ t('legal.taxWork.openLedger') }}</OpenableLink></p></Tile>
          </template>
          <template v-if="byDocument" #others>
            <Tile :title="word('documents')" hue="sky">
              <dl class="counts">
                <div v-for="one in found.states.filter(({ documents }) => documents > 0)" :key="one.key"><dt>{{ said(one) }}</dt><dd class="num">{{ count(one.documents) }}</dd></div>
                <div><dt>{{ word('atHome') }}</dt><dd class="num">{{ count(found.at_home) }}</dd></div>
                <div v-if="unasked && found.figures.left_out"><dt>{{ word('leftOut') }}</dt><dd><FigureText :metric="found.figures.left_out" /></dd></div>
              </dl>
            </Tile>
          </template>
        </LeadArea>
        <NoteLine v-if="byDocument" marked :notes="figuresSay" />
        <NoteLine v-if="byDocument && meta.names_withheld" :notes="[t('legal.shared.namesWithheld')]" />

        <template v-if="byDocument">
          <NothingYet v-if="meta.documents_withheld" :text="word('hidden')" />
          <ListAndReading v-else v-model:chosen="open" :items="rows" :label="word('documents')" :name-of="(row) => row.number">
            <template #bar><label class="sr-only" for="which-documents">{{ word('which') }}</label><UiSelect id="which-documents" v-model="state" :options="options" /></template>
            <template #nothing><NothingYet :text="word('none')" /></template>
            <template #item="{ item: row }">
              <RowLine :name="row.who" :also="row.country" :mark="row.number" :day="row.document.date" :when="formatDate(row.document.date, locale)" :standing="row.standing" :figure-label="word('tax')"><FigureText :metric="row.tax" /></RowLine>
            </template>
            <template #reading="{ item: row }">
              <RecordHead
                :level="3" :name="row.number" :under="[row.from, formatDate(row.document.date, locale)].join(comma)" :figure-label="word('tax')"
                :told="[{ key: 'base', label: word('amount'), metric: row.base }, { key: 'rate', label: word('rate'), value: row.rate === null ? null : percent(row.rate) }]"
              >
                <template #figure><FigureText :metric="row.tax" /></template>
              </RecordHead>
              <Piece class="reading">
                <p v-if="row.standing.length > 0" class="asks">{{ row.standing[0] }}</p>
                <p v-if="row.tax?.basis" class="says">{{ isolateFigures(inLocale(row.tax, 'basis', locale)) }}</p>
                <p v-for="remark in row.remarks" :key="remark" class="says">{{ isolateFigures(remark) }}</p>
                <p v-if="row.treaty && meta.may_ask" class="act">
                  <OpenableLink v-if="row.treaty.determination_id" class="go" :to="{ name: 'legal.taxStanding' }">{{ word('question') }}</OpenableLink>
                  <UiButton v-else size="sm" @click="acts.askTreaty(row)">{{ word('ask') }}</UiButton>
                </p>
              </Piece>
            </template>
            <template v-if="meta.last_page > 1" #foot><TablePager :meta="meta" :per-page-options="[meta.per_page]" @page="page = $event" /></template>
          </ListAndReading>
        </template>
        <p v-if="unasked || !byDocument || found.figures.left_out" class="act"><OpenableLink class="go" :to="{ name: 'legal.taxLedger' }">{{ t('legal.taxWork.openLedger') }}</OpenableLink></p>

        <ExplainNotes :notes="[inLocale(meta, 'note', locale)]" />
      </template>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.asks { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.says { margin: var(--space-2) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); }
.figure { margin: 0; font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.says:has(+ .act) { margin-block-end: var(--space-4); }
.act { align-self: flex-start; margin: auto 0 0; padding-block-start: var(--space-3); }
button.act { padding-block-start: 0; }
.go { font-size: var(--type-1); font-weight: var(--weight-name); color: inherit; }
.counts { display: grid; gap: var(--space-2); margin: 0; font-size: var(--type-1); }
.counts > div { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-4); }
.counts dd { margin: 0; font-size: var(--type-3); font-weight: var(--weight-figure); }
.reading { display: grid; justify-items: start; margin-block-start: var(--frame-gap); padding: var(--space-5); color: var(--text-2); }
.reading .asks { color: var(--text); }
.reading > :first-child { margin-block-start: 0; }
</style>
