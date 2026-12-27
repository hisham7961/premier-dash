<script setup>
/* Where each company sold, book by book. Only the largest countries of a book are drawn, and it says of how many. */
import { computed } from 'vue';
import BarList from '../../BarList.vue';
import FigureValue from '../../FigureValue.vue';
import NothingYet from '../../legal/NothingYet.vue';
import { callsBy } from '../../../lib/strategy/group.js';
import { countryName } from '../../../lib/countries.js';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ company_id, state, said?, books: [{ name, currency, total, countries_in_all, rows }] }]` */
    rows: { type: Array, required: true },
    scope: { type: Object, required: true },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.group.compare.${key}`, values);
const count = (n) => formatNumber(n, { locale: locale.value });
const called = computed(() => callsBy(props.scope, locale.value));
const nameOf = ({ keys, labels }) => (keys?.country ? countryName(keys.country, locale.value) : null) ?? labels?.country ?? word('noCountry');
const companies = computed(() => props.rows.map((one) => ({
    ...one, name: called.value(one.company_id),
    books: (one.books ?? []).map((book) => ({
        ...book, isMore: book.countries_in_all > book.rows.length,
        bars: book.rows.map((row, index) => ({ id: index, label: nameOf(row), value: row.metrics.invoiced_revenue?.value ?? null })),
    })),
})));
</script>

<template>
  <div class="regions">
    <section v-for="one in companies" :key="one.company_id">
      <h3><bdi>{{ one.name }}</bdi></h3>
      <NothingYet v-if="one.state !== 'told'" :text="sentenceOf(one.said, locale)" />
      <article v-for="book in one.books" :key="book.name">
        <p class="regions__book"><bdi>{{ book.name }}</bdi><strong><FigureValue :metric="book.total" /></strong></p>
        <BarList :rows="book.bars" :currency="book.currency" :decimals="book.total?.decimals ?? 2" :empty-text="word('noSales')" />
        <p v-if="book.isMore" class="regions__more">{{ isolateFigures(word('firstOf', { n: count(book.rows.length), of: count(book.countries_in_all) })) }}</p>
      </article>
    </section>
  </div>
</template>

<style scoped>
.regions { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); gap: var(--space-5); align-items: start; }
.regions section { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); min-width: 0; }
.regions h3 { margin: 0; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.regions article { padding: var(--space-4) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.regions__book { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-3); margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.regions__book strong { color: var(--text); }
.regions__more { margin: var(--space-2) 0 0; font-size: var(--type-1); color: var(--text-muted); }
</style>
