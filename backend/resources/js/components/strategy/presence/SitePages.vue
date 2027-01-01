<script setup>
/*
 * The pages of the last reading, by what kind of page each is: how long it took as a bar, the longest as long as its place, which articles and
 * prices stand on it, and what is wrong with it. The kind and the language stand once at the head of each kind.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FilterBar from '../../legal/FilterBar.vue';
import FirstFew from '../../FirstFew.vue';
import ListNotes from '../../legal/ListNotes.vue';
import StatusChip from '../../StatusChip.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import WebLink from './WebLink.vue';
import { formatFacts, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { languageName } from '../../../lib/countries.js';
import { PAGE_KINDS, dayOf, figureOf, labelOf, lacksOf, lookOf, waitOf } from '../../../lib/strategy/presence.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useUsualState } from '../../../composables/useUsualState.js';

const props = defineProps({ site: { type: Number, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.site.${key}`, values);
const list = useStrategyList((ask, params) => ask(`/presence/sites/${props.site}/pages`, params), ['kind'], { under: 'pages', also: () => props.site });
const kinds = computed(() => [{ value: '', label: t('strategy.presence.any') }, ...PAGE_KINDS.map((value) => ({ value, label: t(`strategy.presence.pageKinds.${value}`) }))]);
const priceOf = ({ price, list_price: usual }) => {
    const written = price?.amount && price.currency ? figureOf({ value: price.amount, currency: price.currency }, locale.value) : null;

    return written && [written, usual?.amount && usual.currency ? word('listPrice', { price: figureOf({ value: usual.amount, currency: usual.currency }, locale.value) }) : null, price.until ? word('until', { day: dayOf(price.until, locale.value) }) : null].filter(Boolean).join(' ');
};
const rows = computed(() => list.rows.value.map((one) => {
    const look = lookOf(one);

    return {
        ...one, name: one.title ?? null, state: t(`strategy.presence.looks.${look.key}`), tone: look.tone,
        kindName: labelOf(one.kind, locale.value), tongue: one.language ? languageName(one.language, locale.value) : null, more: one.redirects > 0 ? tn('strategy.presence.site.redirects', one.redirects) : null,
        lacks: one.build === null ? null : formatList(lacksOf(one.build).map(({ key, n }) => (n === undefined ? t(`strategy.presence.lacks.${key}`) : tn(`strategy.presence.lacks.${key}`, n))), locale.value) || word('nothingLacks'),
        products: one.products.map((product, at) => ({
            key: at, name: product.name, doubts: (product.price?.doubts ?? []).length > 0,
            says: formatFacts([priceOf(product), product.availability ? t(`strategy.presence.stock.${product.availability}`) : null], locale.value),
        })),
    };
}));
const { isSaid, usual } = useUsualState(() => rows.value);
/** What most of them lack is said once. */
const usualLack = computed(() => theUsual(rows.value.map(({ lacks }) => lacks)) ?? undefined);
const notes = computed(() => [...usual.value, usualLack.value ? word('lacksMost', { what: usualLack.value }) : null].filter(Boolean));
/** By kind, with the language all of a kind are written in: where it is not known of one, it is said of none but those it is known of. */
const byKind = (some) => {
    const all = new Map();
    for (const row of some) all.set(row.kindName, [...(all.get(row.kindName) ?? []), row]);

    return [...all].map(([name, pages]) => {
        const tongues = new Set(pages.map(({ tongue }) => tongue));
        const tongue = tongues.size === 1 ? [...tongues][0] : null;

        return { name, tongue, pages: pages.map((row) => ({ ...row, about: formatFacts([tongue ? null : row.tongue, row.more].filter(Boolean), locale.value) })) };
    });
};
/** The longest of those listed is as long as a bar can be. */
const slowest = computed(() => Math.max(1, ...rows.value.map(({ milliseconds }) => milliseconds ?? 0)));
</script>

<template>
  <CenterRegion :title="word('pages')" :subtitle="word('pagesSubtitle')" :resource="list.resource">
    <p v-if="rows.length === 0 && !list.isNarrowed.value" class="note">{{ word('noPages') }}</p>
    <template v-else>
      <FilterBar class="which"><UiField :label="t('strategy.presence.kind')" for-id="site-pages-kind"><UiSelect id="site-pages-kind" :options="kinds" :model-value="list.filters.value.kind" @update:model-value="list.set({ kind: $event })" /></UiField></FilterBar>
      <p v-if="rows.length === 0" class="note">{{ t('strategy.presence.findings.noneSo') }}</p>
      <FirstFew v-else v-slot="{ rows: some }" :rows="rows" :most="12">
        <section v-for="kind in byKind(some)" :key="kind.name" class="leaves">
          <header><h3>{{ kind.name }}</h3><p v-if="kind.tongue">{{ kind.tongue }}</p></header>
          <ul>
            <li v-for="row in kind.pages" :key="row.address">
              <span class="leaf__name"><WebLink :address="row.address" :label="row.name" /><b>{{ waitOf(row.milliseconds, t, locale) ?? t('strategy.presence.notKnown') }}</b></span>
              <span class="leaf__took" :class="{ 'is-unknown': !row.milliseconds }" aria-hidden="true"><i v-if="row.milliseconds" :style="{ inlineSize: `${Math.max(4, (row.milliseconds / slowest) * 100)}%` }" /></span>
              <span v-for="one in row.products.slice(0, 3)" :key="one.key" class="article"><bdi v-if="one.name !== row.name">{{ one.name }}</bdi> <span>{{ isolateFigures(one.says) }}</span><span v-if="one.doubts" class="more more--late">{{ word('doubt') }}</span></span>
              <span v-if="row.about" class="more">{{ row.about }}</span>
              <span v-if="row.lacks !== usualLack" class="more">{{ word('lacks') }}: {{ row.lacks === null ? t('strategy.presence.notKnown') : isolateFigures(row.lacks) }}</span>
              <span v-if="isSaid(row) || row.why" class="how"><StatusChip :tone="row.tone" :label="row.state" /><span v-if="row.why" class="more">{{ sentenceOf(row.why, locale) }}</span></span>
            </li>
          </ul>
        </section>
      </FirstFew>
      <ListNotes v-if="notes.length > 0" :notes="notes" />
    </template>
  </CenterRegion>
</template>

<style scoped>
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.which { margin-block-end: var(--space-4); }
.more { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.more--late { color: var(--watch); }
.article { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.how { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin-block-start: var(--space-1); }
.leaves { display: grid; gap: var(--space-3) var(--space-5); }
.leaves { margin-block-end: var(--space-2); }
.leaves + .leaves { margin-block-start: var(--space-5); }
.leaves h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.leaves header p { margin: var(--space-1) 0 0; font-size: var(--type-1); color: var(--text-3); }
.leaves ul { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 16rem), 1fr)); gap: var(--space-4) var(--space-5); margin: 0; padding: 0; list-style: none; }
.leaves li { display: grid; align-content: start; gap: var(--space-1); min-inline-size: 0; }
.leaf__name { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-3); font-size: var(--type-2); }
.leaf__name > :first-child { min-inline-size: 0; overflow-wrap: anywhere; }
.leaf__name b { flex: none; font-size: var(--type-1); font-weight: var(--weight-word); }
.leaf__took { display: block; block-size: 10px; border-radius: var(--corner-pill); background: var(--ring-rest); }
.leaf__took.is-unknown { background: repeating-linear-gradient(135deg, var(--rest-lit) 0 1.5px, transparent 1.5px 6px); }
.leaf__took i { display: block; block-size: 100%; border-radius: inherit; background: linear-gradient(90deg, var(--teal-deep), var(--teal-lit)); }
[dir='rtl'] .leaf__took i { background: linear-gradient(270deg, var(--teal-deep), var(--teal-lit)); }
@media (min-width: 1000px) { .leaves { grid-template-columns: 11rem minmax(0, 1fr); } }
</style>
