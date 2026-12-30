<script setup>
/*
 * What each company has in hand and is owed, over what it owes itself: two bands on the scale of its own books, so that it is seen which of the two is
 * the longer. Every figure stands under them with what it was.
 */
import { computed } from 'vue';
import FigureThen from './FigureThen.vue';
import { booksOf, heldAndOwed } from '../../../lib/strategy/performance.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    rows: { type: Array, required: true },
    called: { type: Function, required: true },
});
const { t } = useI18n();
const HUES = { cash: 'azure', receivables: 'violet', payables: 'coral' };
/** A company without a figure is named where what it earned stands, and takes no room here. */
const books = computed(() => props.rows.flatMap((one) => booksOf(one).map((book) => ({ ...book, id: `${one.company_id}-${book.key}`, name: props.called(one.company_id), book: book.name, bands: heldAndOwed(book) }))));
</script>

<template>
  <div class="hold">
    <article v-for="one in books" :key="one.id">
      <h3><bdi>{{ one.name }}</bdi><small v-if="one.book"><bdi>{{ one.book }}</bdi></small></h3>
      <div v-if="one.bands" class="hold__bands" aria-hidden="true">
        <span><i v-if="one.bands.cash > 0" class="hue-azure" :style="{ inlineSize: `${one.bands.cash}%` }" /><i v-if="one.bands.receivables > 0" class="hue-violet" :style="{ inlineSize: `${one.bands.receivables}%` }" /></span>
        <span><i v-if="one.bands.payables > 0" class="hue-coral" :style="{ inlineSize: `${one.bands.payables}%` }" /></span>
      </div>
      <dl><div v-for="(hue, key) in HUES" :key="key"><dt><i :class="`hue-${hue}`" aria-hidden="true" />{{ t(`strategy.group.compare.figures.${key}`) }}</dt><dd><FigureThen :of="one[key]" /></dd></div></dl>
    </article>
  </div>
</template>

<style scoped>
.hold { display: flex; flex-direction: column; justify-content: space-evenly; gap: var(--space-6); block-size: 100%; }
.hold article { display: grid; gap: var(--space-3); min-width: 0; }
.hold h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.hold h3 small { display: block; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.hold__bands { display: grid; gap: var(--space-1); }
.hold__bands span { display: flex; gap: var(--space-1); block-size: 22px; }
.hold__bands i { min-inline-size: 4px; border-radius: var(--corner-mark); background: linear-gradient(to right, var(--hue-deep), var(--hue)); }
.hold dl { display: grid; gap: var(--space-2); margin: 0; }
.hold dl div { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); align-items: start; gap: 0 var(--space-3); }
.hold dt { display: flex; align-items: center; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.hold dt i { flex: none; inline-size: 12px; block-size: 12px; border-radius: var(--corner-mark); background: var(--hue); }
.hold dd { margin: 0; }
@media (max-width: 719px) { .hold dl { gap: var(--space-3); } .hold dl div { grid-template-columns: minmax(0, 1fr); } }
</style>
