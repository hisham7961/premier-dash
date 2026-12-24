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
.regions { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); gap: 24px; align-items: start; }
.regions section { display: grid; grid-template-columns: minmax(0, 1fr); gap: 10px; min-width: 0; }
.regions h3 { margin: 0; font-size: 15px; font-weight: 600; line-height: 1.6; color: var(--text); }
.regions article { padding: 14px 16px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.regions__book { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 12px; margin: 0 0 8px; font-size: 14px; line-height: 1.7; color: var(--text-muted); }
.regions__book strong { color: var(--text); }
.regions__more { margin: 8px 0 0; font-size: 13px; color: var(--text-muted); }
</style>
