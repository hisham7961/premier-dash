<script setup>
/*
 * What each company earned: its profit large, and under it a bar as long as its revenue in which the profit is the part that was left. The share of
 * every hundred is what can be read across two currencies; the sums are each company's own. Where none of them has a figure and all for one
 * reason, that reason is said once for all of them, with the way out of it (`#way`).
 */
import { computed } from 'vue';
import FigureThen from './FigureThen.vue';
import FigureValue from '../../FigureValue.vue';
import OpenableName from '../../OpenableName.vue';
import { booksOf, leftOf } from '../../../lib/strategy/performance.js';
import { isAvailable } from '../../../lib/metric.js';
import { isolateFigures } from '../../figureText.js';
import { pageOf } from '../../../lib/strategy/group.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ company_id, state, figures, net_margin }]` */
    rows: { type: Array, required: true },
    called: { type: Function, required: true },
    /** What a company earns with, and why it has no figures: each a sentence or nothing. */
    noteOf: { type: Function, required: true },
    whyOf: { type: Function, required: true },
});
const { t } = useI18n();
const word = (key, values) => t(`strategy.group.compare.${key}`, values);
const companies = computed(() => props.rows.map((one) => ({ id: one.company_id, name: props.called(one.company_id), note: props.noteOf(one.company_id), books: booksOf(one).map((book) => ({ ...book, left: leftOf(book) })), why: props.whyOf(one) })));
const isDrawn = computed(() => companies.value.some(({ books }) => books.some(({ left }) => left)));
const shared = computed(() => (companies.value.length > 1 && companies.value.every(({ books, why }) => books.length === 0 && why && why === companies.value[0].why) ? companies.value[0].why : null));
</script>

<template>
  <div class="earn" :class="{ 'is-shared': shared }" :style="shared ? { '--lines': companies.length } : null">
    <article v-for="one in companies" :key="one.id">
      <header><h3><OpenableName :to="pageOf('/strategy/knowledge', one.id)"><bdi>{{ one.name }}</bdi></OpenableName></h3><p v-if="one.note">{{ one.note }}</p></header>
      <p v-if="one.books.length === 0 && !shared" class="earn__why"><i aria-hidden="true" />{{ isolateFigures(one.why ?? t('strategy.parts.notKnown')) }}</p>
      <div v-for="book in one.books" :key="book.key" class="earn__book">
        <h4 v-if="book.name"><bdi>{{ book.name }}</bdi></h4>
        <dl>
          <div class="earn__profit"><dt>{{ word('figures.net_profit') }}</dt><dd><FigureThen :of="book.net_profit" /></dd></div>
          <div><dt>{{ word('figures.ledger_revenue') }}</dt><dd><FigureThen :of="book.ledger_revenue" /></dd></div>
          <div v-if="book.margin"><dt>{{ word('margin') }}</dt><dd><FigureValue class="earn__margin" :metric="isAvailable(book.margin) ? book.margin : null" kind="percent" /></dd></div>
        </dl>
        <span v-if="book.left" class="earn__bar" :class="{ 'is-loss': book.left.isLoss }" aria-hidden="true"><i :style="{ inlineSize: `${book.left.share}%` }" /></span>
      </div>
    </article>
    <div v-if="shared" class="earn__shared"><p>{{ word('forEach') }}</p><strong>{{ isolateFigures(shared) }}</strong><slot name="way" /></div>
    <p v-if="isDrawn" class="earn__key" aria-hidden="true"><span><i />{{ word('left') }}</span><span><i class="is-rest" />{{ word('spent') }}</span></p>
  </div>
</template>

<style scoped>
.earn { display: flex; flex-direction: column; justify-content: space-evenly; gap: var(--space-6); block-size: 100%; }
.earn p, .earn dl, .earn dd { margin: 0; }
.earn article { display: grid; gap: var(--space-3); min-width: 0; }
.earn header { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); font-size: var(--type-1); color: var(--text-3); }
.earn h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); overflow-wrap: anywhere; }
.earn h4 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-text); color: var(--text-2); }
.earn__book { display: grid; gap: var(--space-3); min-width: 0; }
.earn dl { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 4fr) auto; align-items: end; gap: var(--space-3) var(--space-5); --then-size: var(--type-4); }
.earn dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.earn__profit { --then-size: var(--type-5); }
.earn__margin { display: block; font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.earn dl > :last-child:not(:first-child) { align-self: start; }
.earn__bar { position: relative; display: block; block-size: 40px; border-radius: var(--corner-small); background: color-mix(in srgb, var(--violet-hue) 24%, transparent); overflow: hidden; }
.earn__bar i { display: block; min-inline-size: 6px; block-size: 100%; border-radius: var(--corner-small); background: linear-gradient(to right, var(--violet-deep), var(--violet-hue)); }
[dir='rtl'] .earn__bar i { background: linear-gradient(to left, var(--violet-deep), var(--violet-hue)); }
.earn .earn__bar.is-loss i { background: var(--coral-hue); }
.earn__why { display: flex; align-items: center; gap: var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.earn__why i { flex: 0 0 3rem; block-size: 2px; background: repeating-linear-gradient(to right, var(--text-3) 0 6px, transparent 6px 12px); }
/* The companies stand in one line, and the reason that holds for each of them leads under them. */
.earn.is-shared { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 18rem), max-content)); justify-content: start; align-content: start; gap: var(--space-4) var(--space-6); }
.earn__shared { grid-column: 1 / -1; display: grid; justify-items: start; gap: var(--space-2); font-size: var(--type-2); color: var(--text-3); }
.earn__shared strong { max-inline-size: 40ch; margin-block-end: var(--space-2); font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); color: var(--text); text-wrap: balance; }
@media (min-width: 1080px) {
    .earn.is-shared { grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); justify-content: stretch; align-content: center; }
    .earn.is-shared article { grid-column: 1; align-content: start; }
    .earn__shared { grid-area: 1 / 2 / span var(--lines); align-self: center; }
}
.earn__key { display: flex; gap: var(--space-4); font-size: var(--type-1); color: var(--text-3); }
.earn__key span { display: inline-flex; align-items: center; gap: var(--space-2); }
.earn__key i { inline-size: 12px; block-size: 12px; border-radius: var(--corner-mark); background: var(--violet-hue); }
.earn__key i.is-rest { background: color-mix(in srgb, var(--violet-hue) 24%, transparent); }
@media (max-width: 719px) { .earn dl { grid-template-columns: minmax(0, 1fr); } .earn dl > :last-child:not(:first-child) { display: flex; align-items: baseline; justify-content: space-between; } .earn__margin { font-size: var(--type-4); } }
</style>
