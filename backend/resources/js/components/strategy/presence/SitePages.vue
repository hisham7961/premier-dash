<script setup>
/* The pages of the last reading: how each came, what it does not say of itself, and which articles and prices stand on it. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import FirstFew from '../../FirstFew.vue';
import StatusChip from '../../StatusChip.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import WebLink from './WebLink.vue';
import { PAGE_KINDS, dayOf, figureOf, labelOf, lacksOf, lookOf, waitOf } from '../../../lib/strategy/presence.js';
import { formatFacts, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { languageName } from '../../../lib/countries.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const props = defineProps({ site: { type: Number, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.site.${key}`, values);
const list = useStrategyList((ask, params) => ask(`/presence/sites/${props.site}/pages`, params), ['kind'], { under: 'pages', also: () => props.site });
const kinds = computed(() => [{ value: '', label: t('strategy.presence.any') }, ...PAGE_KINDS.map((value) => ({ value, label: t(`strategy.presence.pageKinds.${value}`) }))]);
const columns = computed(() => [
    { key: 'page', label: word('page'), primary: true, prose: true }, { key: 'state', label: word('pageState') }, { key: 'time', label: word('time'), numeric: true, sentence: true },
    { key: 'lacks', label: word('lacks'), prose: true },
]);
const priceOf = ({ price, list_price: usual }) => {
    const written = price?.amount && price.currency ? figureOf({ value: price.amount, currency: price.currency }, locale.value) : null;

    return written && [written, usual?.amount && usual.currency ? word('listPrice', { price: figureOf({ value: usual.amount, currency: usual.currency }, locale.value) }) : null, price.until ? word('until', { day: dayOf(price.until, locale.value) }) : null].filter(Boolean).join(' ');
};
const rows = computed(() => list.rows.value.map((one) => {
    const look = lookOf(one);

    return {
        ...one, name: one.title ?? null, look: { ...look, label: t(`strategy.presence.looks.${look.key}`) },
        about: formatFacts([labelOf(one.kind, locale.value), one.language ? languageName(one.language, locale.value) : null, one.redirects > 0 ? tn('strategy.presence.site.redirects', one.redirects) : null], locale.value),
        lacks: one.build === null ? null : formatList(lacksOf(one.build).map(({ key, n }) => (n === undefined ? t(`strategy.presence.lacks.${key}`) : tn(`strategy.presence.lacks.${key}`, n))), locale.value) || word('nothingLacks'),
        products: one.products.map((product, at) => ({
            key: at, name: product.name, doubts: (product.price?.doubts ?? []).length > 0,
            says: formatFacts([priceOf(product), product.availability ? t(`strategy.presence.stock.${product.availability}`) : null], locale.value),
        })),
    };
}));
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
            <span v-for="one in row.products.slice(0, 3)" :key="one.key" class="article"><bdi v-if="one.name !== row.name">{{ one.name }}</bdi> <span>{{ isolateFigures(one.says) }}</span><span v-if="one.doubts" class="more more--late">{{ word('doubt') }}</span></span>
          </template>
          <template #cell-state="{ row }">
            <div>
              <StatusChip :tone="row.look.tone" :label="row.look.label" />
              <span v-if="row.why" class="more">{{ sentenceOf(row.why, locale) }}</span>
            </div>
          </template>
          <template #cell-time="{ row }">{{ waitOf(row.milliseconds, t, locale) ?? t('strategy.presence.notKnown') }}</template>
          <template #cell-lacks="{ row }">{{ row.lacks === null ? t('strategy.presence.notKnown') : isolateFigures(row.lacks) }}</template>
        </DataTable>
      </FirstFew>
    </template>
  </CenterRegion>
</template>

<style scoped>
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.which { max-width: 16rem; margin-block-end: var(--space-3); }
.more { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.more--late { color: var(--warning-text); }
.article { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
</style>
