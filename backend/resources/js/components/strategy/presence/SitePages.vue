<script setup>
/* The pages of the last reading: how each came, what it does not say of itself, and which articles and prices stand on it. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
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
const columns = computed(() => [
    { key: 'page', label: word('page'), primary: true, prose: true }, { key: 'time', label: word('time'), numeric: true, sentence: true  },
]);
const priceOf = ({ price, list_price: usual }) => {
    const written = price?.amount && price.currency ? figureOf({ value: price.amount, currency: price.currency }, locale.value) : null;

    return written && [written, usual?.amount && usual.currency ? word('listPrice', { price: figureOf({ value: usual.amount, currency: usual.currency }, locale.value) }) : null, price.until ? word('until', { day: dayOf(price.until, locale.value) }) : null].filter(Boolean).join(' ');
};
const rows = computed(() => list.rows.value.map((one) => {
    const look = lookOf(one);

    return {
        ...one, name: one.title ?? null, state: t(`strategy.presence.looks.${look.key}`), tone: look.tone,
        about: formatFacts([labelOf(one.kind, locale.value), one.language ? languageName(one.language, locale.value) : null, one.redirects > 0 ? tn('strategy.presence.site.redirects', one.redirects) : null], locale.value),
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
/** The longest of those listed is as long as a bar can be. */
const slowest = computed(() => Math.max(1, ...rows.value.map(({ milliseconds }) => milliseconds ?? 0)));
</script>

<template>
  <CenterRegion :title="word('pages')" :subtitle="word('pagesSubtitle')" :resource="list.resource">
    <p v-if="rows.length === 0 && !list.isNarrowed.value" class="note">{{ word('noPages') }}</p>
    <template v-else>
      <UiField class="which" :label="t('strategy.presence.kind')" for-id="site-pages-kind"><UiSelect id="site-pages-kind" :options="kinds" :model-value="list.filters.value.kind" @update:model-value="list.set({ kind: $event })" /></UiField>
      <p v-if="rows.length === 0" class="note">{{ t('strategy.presence.findings.noneSo') }}</p>
      <FirstFew v-else v-slot="{ rows: some }" :rows="rows" :most="12">
        <DataTable :columns="columns" :rows="some">
          <template #cell-page="{ row }">
            <WebLink :address="row.address" :label="row.name" />
            <span class="more">{{ row.about }}</span>
            <span v-if="row.lacks !== usualLack" class="more">{{ word('lacks') }}: {{ row.lacks === null ? t('strategy.presence.notKnown') : isolateFigures(row.lacks) }}</span>
            <span v-if="isSaid(row) || row.why" class="how"><StatusChip :tone="row.tone" :label="row.state" /><span v-if="row.why" class="more">{{ sentenceOf(row.why, locale) }}</span></span>
            <span v-for="one in row.products.slice(0, 3)" :key="one.key" class="article"><bdi v-if="one.name !== row.name">{{ one.name }}</bdi> <span>{{ isolateFigures(one.says) }}</span><span v-if="one.doubts" class="more more--late">{{ word('doubt') }}</span></span>
          </template>
          <template #cell-time="{ row }"><span class="took">{{ waitOf(row.milliseconds, t, locale) ?? t('strategy.presence.notKnown') }}<i v-if="row.milliseconds" :style="{ inlineSize: `${Math.max(4, (row.milliseconds / slowest) * 100)}%` }" aria-hidden="true" /></span></template>
        </DataTable>
      </FirstFew>
      <ListNotes v-if="notes.length > 0" :notes="notes" />
    </template>
  </CenterRegion>
</template>

<style scoped>
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.which { max-width: 16rem; margin-block-end: var(--space-3); }
.more { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.more--late { color: var(--watch); }
.article { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.how { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin-block-start: var(--space-1); }
.took { display: grid; justify-items: end; gap: var(--space-1); min-inline-size: 6rem; }
.took i { block-size: 6px; border-radius: 3px; background: var(--teal-hue); }
</style>
