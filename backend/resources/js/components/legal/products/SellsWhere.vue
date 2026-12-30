<script setup>
/*
 * Where one product is sold, and what is on file for it there: a place a line, its bar as long as what went there.
 *
 * Teal is sold under a file in force, coral where none is. A figure that cannot be given is a hatched stub and says so, and where the
 * figures are withheld or counted in units that differ the bars stay away. The place is the way to its file.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import ProductQuantity from './ProductQuantity.vue';
import StatusChip from '../../StatusChip.vue';
import Stretch from '../../marks/Stretch.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale, inOneLine } from '../../../lib/bilingual.js';
import { stateTone } from '../../../lib/legalProducts.js';
import { isAvailable } from '../../../lib/metric.js';
import { decimalSign } from '../../../lib/money.js';
import { onFileThere, placesOf, soldTo } from '../../../lib/productTrade.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The answer of `/legal/products/{id}`: its files and what is sold where. */
    product: { type: Object, required: true },
});
const { t, locale } = useI18n();

const places = computed(() => placesOf(props.product));
const isOneEntity = computed(() => new Set(props.product.files.map(({ legal_entity: entity }) => entity)).size <= 1);
const several = computed(() => new Set(props.product.trade.countries.map(({ company_id: company }) => company)).size > 1);
/** One product is counted in one unit nearly always. Where it is not, no bar can be laid beside another. */
const isMeasured = computed(() => new Set(places.value.filter(({ sold }) => sold && isAvailable(sold)).map(({ sold }) => JSON.stringify(sold.meta?.units ?? null))).size === 1);
const amount = (metric) => (metric && isAvailable(metric) && decimalSign(metric.value) > 0 ? Number(metric.value) : 0);
const most = computed(() => Math.max(1, ...places.value.map(({ sold }) => amount(sold))));

const asFile = (file) => ({
    id: file.id, market: inLocale(file.market, 'name', locale.value), state: file.status.status,
    told: [t(`legal.products.role.${file.role}`), isOneEntity.value ? null : file.legal_entity].filter(Boolean),
});
const rows = computed(() => places.value.map(({ key, line, files, sold }) => {
    const kept = files.map(asFile);
    const [first] = kept;
    const isAlone = kept.length === 1;

    return {
        key, sold, name: line ? soldTo(line.country, locale.value) : first.market, to: isAlone ? `/legal/products/files/${first.id}` : null,
        state: isAlone ? first.state : null, files: isAlone ? [] : kept,
        under: inOneLine([...(isAlone ? first.told : []), several.value ? line?.company : null].filter(Boolean), locale.value),
        why: line?.flag && line.flag !== 'no_file' ? onFileThere(line, { t, locale: locale.value }) : null,
        isMissing: line?.flag === 'no_file', hue: line?.flag ? 'coral' : 'teal', long: (amount(sold) / most.value) * 100,
        isUnknown: Boolean(sold) && !isAvailable(sold),
    };
}));
</script>

<template>
  <ul class="sells" :aria-label="t('legal.products.one.markets')">
    <li v-for="row in rows" :key="row.key">
      <p class="sells__name">
        <OpenableName v-if="row.to" :to="row.to" class="sells__to"><bdi>{{ row.name }}</bdi></OpenableName>
        <bdi v-else class="sells__to">{{ row.name }}</bdi>
        <span v-if="row.under" class="sells__under">{{ row.under }}</span>
      </p>
      <span class="sells__state">
        <StatusChip v-if="row.isMissing" tone="danger" :label="t('legal.products.trade.soldNoFile')" />
        <StatusChip v-else-if="row.state" :tone="stateTone(row.state)" :label="t(`legal.products.state.${row.state}`)" />
      </span>
      <p v-if="row.sold" class="sells__sold"><ProductQuantity :metric="row.sold" /></p>
      <span v-if="row.sold && isMeasured" class="sells__lane" aria-hidden="true">
        <span v-if="row.isUnknown" class="sells__stub"><Stretch look="unknown" :round="10" /></span>
        <span v-else-if="row.long > 0" :style="{ inlineSize: `max(var(--space-2), ${row.long}%)` }"><Stretch :hue="row.hue" :round="10" /></span>
      </span>
      <p v-if="row.why" class="sells__why">{{ isolateFigures(row.why) }}</p>
      <p v-for="file in row.files" :key="file.id" class="sells__file">
        <OpenableName :to="`/legal/products/files/${file.id}`" class="sells__to">{{ file.market }}</OpenableName>
        <span class="sells__under">{{ inOneLine(file.told, locale) }}</span>
        <StatusChip :tone="stateTone(file.state)" :label="t(`legal.products.state.${file.state}`)" />
      </p>
    </li>
  </ul>
</template>

<style scoped>
.sells { container-type: inline-size; display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.sells li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: var(--space-1) var(--space-4); }
.sells p { margin: 0; }
.sells__name { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); }
.sells__to { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); text-decoration: none; overflow-wrap: anywhere; }
a.sells__to:hover { text-decoration: underline; text-underline-offset: 3px; }
.sells__under, .sells__why { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.sells__state { justify-self: end; }
.sells__lane { display: block; grid-column: 1 / -1; block-size: var(--space-5); border-radius: var(--corner-pill); background: var(--control); }
.sells__lane > span { display: block; block-size: 100%; }
.sells__lane :deep(svg) { block-size: 100%; }
.sells__stub { inline-size: var(--space-7); }
.sells__sold { grid-column: 1 / -1; font-size: var(--type-1); font-weight: var(--weight-name); }
.sells__why, .sells__file { grid-column: 1 / -1; }
.sells__file { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); }
@container (min-width: 520px) {
    .sells li { grid-template-columns: minmax(0, 1fr) auto auto; }
    .sells__sold { grid-column: 3; grid-row: 1; min-inline-size: 9rem; text-align: end; }
    .sells__state { grid-column: 2; grid-row: 1; }
}
</style>
