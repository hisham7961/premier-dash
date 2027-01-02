<script setup>
/*
 * Where each company sold: a line for each country, a column for each book, so that a country two of them sell in is seen at once. A bar is measured on
 * the largest country of its own book, and never on another's. Only the largest countries of a book are sent, and it says of how many.
 */
import { computed } from 'vue';
import FigureValue from '../../FigureValue.vue';
import LinesBeside from './LinesBeside.vue';
import NothingYet from '../../legal/NothingYet.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { isAvailable } from '../../../lib/metric.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ company_id, state, said?, books: [{ name, currency, total, countries_in_all, rows }] }]` */
    rows: { type: Array, required: true },
    called: { type: Function, required: true },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.group.compare.${key}`, values);
const count = (n) => formatNumber(n, { locale: locale.value });
const nameOf = ({ keys, labels }) => (keys?.country ? countryName(keys.country, locale.value) : null) ?? labels?.country ?? word('noCountry');
const metricOf = (row) => row?.metrics.invoiced_revenue ?? null;
const numberOf = (row) => (isAvailable(metricOf(row)) ? Number(metricOf(row).value) : null);
const books = computed(() => props.rows.flatMap((one) => (one.books ?? []).map((book, index) => {
    const of = Object.fromEntries(book.rows.map((row) => [nameOf(row), row]));

    return { key: `${one.company_id}-${index}`, name: props.called(one.company_id), note: book.name, book, of, most: Math.max(0, ...book.rows.map((row) => numberOf(row) ?? 0)) };
})));
/** A country more of them sell in stands first, then the one that weighs most in a book. */
const countries = computed(() => {
    const names = [...new Set(books.value.flatMap(({ of }) => Object.keys(of)))];
    const weight = (name) => books.value.reduce((sum, { of, most }) => sum + (of[name] && most > 0 ? (numberOf(of[name]) ?? 0) / most : 0), 0);

    return names.sort((one, other) => weight(other) - weight(one)).map((name) => ({ key: name, label: name }));
});
const share = ({ key }, { of, most }) => (of[key] && most > 0 && numberOf(of[key]) > 0 ? (numberOf(of[key]) / most) * 100 : null);
/** Whose figures are not there, those with one reason in one line, and of which book only the largest countries are. */
const silent = computed(() => [...Map.groupBy(props.rows.filter(({ state }) => state !== 'told'), (one) => sentenceOf(one.said, locale.value))].map(([why, of]) => `${formatList(of.map((one) => asWritten(props.called(one.company_id))), locale.value)}${of.length > 1 ? `. ${word('forEach')}` : ':'} ${why}`));
const said = computed(() => [
    ...silent.value,
    ...books.value.filter(({ book }) => book.rows.length === 0).map(({ name }) => `${asWritten(name)}: ${word('noSales')}`),
    ...books.value.filter(({ book }) => book.countries_in_all > book.rows.length).map(({ name, book }) => `${asWritten(name)}: ${word('firstOf', { n: count(book.rows.length), of: count(book.countries_in_all) })}`),
]);
const groups = computed(() => [{ key: 'countries', hue: 'violet', lines: [...countries.value, { key: 'total', label: word('allCountries'), isTotal: true }] }]);
</script>

<template>
  <div class="regions">
    <LinesBeside v-if="countries.length > 0" :columns="books" :groups="groups" :caption="word('regions')" :share="share">
      <template #cell="{ line, column }">
        <strong v-if="line.isTotal"><FigureValue :metric="column.book.total" /></strong>
        <FigureValue v-else-if="column.of[line.key]" class="regions__sum" :metric="metricOf(column.of[line.key])" />
        <span v-else class="regions__none"><span aria-hidden="true">–</span><span class="sr-only">{{ word(column.book.countries_in_all > column.book.rows.length ? 'notAmongFirst' : 'noSales') }}</span></span>
      </template>
    </LinesBeside>
    <NothingYet v-else-if="said.length === 0" :text="word('noSales')" />
    <p v-for="line in said" :key="line">{{ isolateFigures(line) }}</p>
  </div>
</template>

<style scoped>
.regions { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.regions__sum, .regions strong { justify-self: start; font-size: var(--type-2); font-weight: var(--weight-figure); }
.regions strong { font-size: var(--type-3); }
.regions__none { color: var(--text-3); }
.regions p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
