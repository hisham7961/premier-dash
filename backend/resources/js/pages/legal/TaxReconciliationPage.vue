<script setup>
/*
 * What each set of books recorded of the tax on sales beside what the approved rules work out for
 * the same days. The two answer different questions, so they stand in columns of their own and the
 * only thing taken between them is the difference.
 */
import { computed } from 'vue';
import DataTable from '../../components/DataTable.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import BooksAndRules from '../../components/legal/tax/BooksAndRules.vue';
import FigureValue from '../../components/FigureValue.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import MeasureTile from '../../components/legal/tax/MeasureTile.vue';
import MeasuresBeside from '../../components/legal/tax/MeasuresBeside.vue';
import MoneyText from '../../components/MoneyText.vue';
import NoteLine from '../../components/ui/NoteLine.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import TaxPositionTabs from '../../components/legal/tax/TaxPositionTabs.vue';
import Untold from '../../components/ui/Untold.vue';
import Waterfall from '../../components/charts/Waterfall.vue';
import { isolateFigures } from '../../components/figureText.js';
import { taxFigures as api } from '../../api/endpoints.js';
import { useEntityBooks } from '../../composables/useEntityBooks.js';
import { useEntityResource, useFilingPeriod } from '../../composables/useLegalScope.js';
import { inLocale } from '../../lib/bilingual.js';
import { formatDateTime } from '../../lib/format.js';
import { figureNotes } from '../../lib/figureNotes.js';
import { filingPeriodLabel } from '../../lib/filingPeriods.js';
import { bookKey } from '../../lib/legalEntities.js';
import { isAvailable, unavailableText } from '../../lib/metric.js';
import { untoldOf } from '../../lib/untold.js';
import { decimalSign } from '../../lib/money.js';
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

/** Why a figure of the row is missing, once. That one of the two is missing is why there is no difference. */
const reasons = ({ recorded, restated, modelled }) => figureNotes(
    [recorded, restated, modelled].filter(Boolean).map((metric) => ({ label: '', metric })), { t, locale: locale.value },
).map(({ text }) => text);

/**
 * From what the books come to, to what the rules come to: the tax on sales moves it one way, what may be recovered the other. A part
 * that is the same on both sides is no step. Every size is the server's; where they do not meet the total the drawing says so.
 */
function wayBetween(book, measure) {
    const [net, charged, recoverable] = ['net', 'charged', 'recoverable'].map(measure);
    if (isRestated(book) || ![net?.recorded, net?.modelled, charged?.difference, recoverable?.difference].every(isAvailable)) return [];

    const turn = (row, adds) => ({ key: row.key, name: `${word('difference')}: ${named(row)}`, short: named(row), value: String(row.difference.value).replace(/^-/u, ''), sign: decimalSign(row.difference.value) * adds, colour: 'sky' });

    return [
        { key: 'books', name: word('recorded'), value: net.recorded.value },
        ...[[charged, 1], [recoverable, -1]].filter(([row]) => decimalSign(row.difference.value) !== 0).map(([row, adds]) => turn(row, adds)),
        { key: 'rules', name: word('modelled'), value: net.modelled.value },
    ];
}

/** A measure as it is written: its name, what it counts, and why a side of it is missing. */
const written = (row) => ({ ...row, name: named(row), about: inLocale(row, 'note', locale.value), reasons: reasons(row) });
/** The parts of the tax on purchases. Those without a figure are named together with the reason, or its word where the lead gives the reason already. */
function purchasesOf(book) {
    const { told, untold } = untoldOf(book.on_purchases.map((part) => ({ id: part.key, name: named(part), metric: part.amount })), { t, locale: locale.value });
    const led = unavailableText(book.measures[0].recorded, t, locale.value);

    return { told, untold: untold.map((one) => (one.why === led ? { ...one, why: t('metric.unavailable') } : one)) };
}
/** The difference leads, or its word where one side is missing. These stand in the first window beside it, and the others side by side under it. */
const FIRST = ['net', 'paid', 'outstanding'];

const books = computed(() => found.value.books.map((book) => {
    const rows = book.measures.map(written);
    const measure = (key) => rows.find((one) => one.key === key);
    const [net, paid, owed] = FIRST.map(measure);

    return {
        ...book, net, paid, owed,
        id: bookKey(book.company.id),
        // An entry of a company's own books says nothing of tax: one reason, and no table that repeats it.
        says: book.company.id !== null,
        isOwed: [owed?.modelled, owed?.recorded].filter(isAvailable).slice(0, 1).some(({ value }) => decimalSign(value) > 0),
        way: wayBetween(book, measure),
        restatedIn: isRestated(book) ? book.tax.currency : null,
        // What the measure that leads counts is said under the page where it has no piece of its own.
        about: isAvailable(net.difference) ? null : `${net.name}: ${net.about}`,
        sides: [
            { key: 'books', name: word('recorded'), metric: net.restated ?? net.recorded },
            { key: 'rules', name: word('modelled'), metric: net.modelled, open: true },
        ],
        ...purchasesOf(book),
        rest: rows.filter(({ key }) => !FIRST.includes(key)),
        facts: [
            { key: 'tax', label: t('legal.taxLedger.balances.tax'), text: named(book.tax), isWord: true },
            { key: 'books', label: t('legal.filing.books'), text: inLocale(book.company, 'name', locale.value), isWord: true },
        ],
    };
}));

const partColumns = computed(() => [
    { key: 'name', label: word('part'), primary: true, prose: true },
    { key: 'metric', label: word('amount'), numeric: true },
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
        <LeadArea v-if="book.says" :form="book.owed ? 'bay' : null" :rows="[380, 200]" :label="word('lead')" :period="filingPeriodLabel(period, t)" :metric="book.net.difference" :facts="book.facts" facts-told>
          <Waterfall v-if="book.way.length > 0" :steps="book.way" :label="word('lead')" :currency="book.net.modelled.currency" :decimals="book.net.modelled.decimals" :height="230" />
          <template v-else>
            <h3 class="of">{{ book.net.name }}</h3>
            <BooksAndRules :rows="book.sides" />
            <NoteLine v-if="book.net.reasons.length > 0" class="why" :notes="book.net.reasons" />
          </template>
          <template v-if="book.owed" #beside="{ grips }"><MeasureTile :row="book.owed" full :hue="book.isOwed ? 'coral' : 'sky'" :grips="grips" /></template>
          <template #others>
            <!-- Where there is no difference the lead says this measure itself, with both its sides. -->
            <MeasureTile v-if="isAvailable(book.net.difference)" :row="book.net" />
            <MeasureTile v-if="book.paid" :row="book.paid"><OpenableLink class="go" :to="{ name: 'legal.taxLedger' }">{{ t('legal.taxWork.openLedger') }}</OpenableLink></MeasureTile>
          </template>
        </LeadArea>
        <LeadArea v-else :label="word('lead')" :period="filingPeriodLabel(period, t)" :metric="book.measures[0].recorded" :facts="book.facts" facts-told />

        <Sheet v-if="book.says || book.on_purchases.length > 0 || book.accounts.length > 0">
          <SheetPart v-if="book.rest.length > 0 && book.says" :title="word('title')" :note="locale === 'ar' ? found.what_this_is.ar : found.what_this_is.en">
            <MeasuresBeside :rows="book.rest" :restated-in="book.restatedIn" />
          </SheetPart>
          <SheetPart v-if="book.on_purchases.length > 0" :title="word('purchases')" flush>
            <DataTable v-if="book.told.length > 0" :columns="partColumns" :rows="book.told">
              <template #cell-metric="{ value }"><FigureValue :metric="value" /></template>
            </DataTable>
            <Untold class="untold" :groups="book.untold" />
          </SheetPart>
          <SheetPart v-if="book.accounts.length > 0" :title="word('accounts')" :note="word('accountsNote')" flush>
            <DataTable :columns="accountColumns" :rows="book.accounts.map((row) => ({ ...row, id: row.account }))">
              <template #cell-name="{ row }"><bdi class="num">{{ row.code }}</bdi> <bdi>{{ row.name }}</bdi></template>
              <template #cell-balance="{ value }"><MoneyText :value="value" :currency="book.currency" :decimals="book.net?.recorded?.decimals ?? null" /></template>
            </DataTable>
          </SheetPart>
        </Sheet>
      </template>

      <ExplainNotes :notes="[...new Set(books.map(({ says, about }) => says && about)), !found.every_book_is_here && t('legal.taxWork.partial'), workedOut]" />
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.of { margin: 0 0 var(--space-3); font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.untold { padding: var(--space-3) var(--space-5) var(--space-5); }
.why { margin-block-start: var(--space-3); }
.go { margin-block-end: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); color: inherit; }
</style>
