<script setup>
/*
 * What still lies with us of the batches a case is about, on the amber of goods: each batch with what is on hand and where, for that is
 * what can be held back this minute. One the books do not hold says so. What went out of a batch and what came back is written down
 * nowhere, and the server's own sentence says it.
 */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ batch, in_the_books }` */
    batches: { type: Array, required: true },
    /** The answer about the batches of the product, once it is there. */
    stock: { type: Object, default: null },
    mayWiden: { type: Boolean, default: false },
    opening: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['widen']);
const { t, locale } = useI18n();

const lots = computed(() => props.batches.map((row) => {
    const held = row.in_the_books ? props.stock?.batches.find(({ name }) => name === row.batch) : null;

    return {
        name: row.batch, isStrange: !row.in_the_books, many: held ? formatNumber(held.on_hand, { locale: locale.value }) : null, isGone: held !== undefined && held !== null && Number(held.on_hand) === 0,
        places: held?.places.map(({ location }) => location) ?? [], until: held?.expires_on ? t('legal.products.recalls.lasts', { on: formatDate(held.expires_on, locale.value) }) : null,
    };
}));
const isKnown = computed(() => lots.value.some(({ many }) => many !== null));
</script>

<template>
  <Tile hue="amber" :title="t(isKnown ? 'legal.products.recalls.withUs' : 'legal.products.recalls.concerned')" :grips="grips" :wide="12">
    <p v-if="lots.length === 0" class="none">{{ t('legal.products.recalls.noBatch') }}</p>
    <ul v-else class="lots" :class="{ 'is-one': lots.length === 1 }">
      <li v-for="lot in lots" :key="lot.name">
        <p class="lots__name"><b><bdi>{{ lot.name }}</bdi></b> <span v-if="lot.until">{{ isolateFigures(lot.until) }}</span></p>
        <p v-if="lot.isGone" class="lots__gone">{{ t('legal.products.recalls.gone') }}</p>
        <p v-else-if="lot.many !== null" class="lots__many"><b>{{ lot.many }}</b> <span><bdi v-for="place in lot.places" :key="place">{{ place }}</bdi></span></p>
        <p v-if="lot.isStrange">{{ isolateFigures(t('legal.products.recalls.batchNotInBooks', { batch: asWritten(lot.name) })) }}</p>
      </li>
    </ul>
    <template v-if="mayWiden || (isKnown && stock.history)" #foot>
      <div class="foot">
        <p v-if="isKnown && stock.history">{{ inLocale(stock.history, 'text', locale) }}</p>
        <UiButton v-if="mayWiden" size="sm" :loading="opening" @click="$emit('widen')">{{ t('legal.products.recalls.widen') }}</UiButton>
      </div>
    </template>
  </Tile>
</template>

<style scoped>
.none { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); }
.lots { display: grid; grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); gap: var(--space-4) var(--space-5); margin: 0; padding: 0; list-style: none; }
.lots p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.lots__name { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); }
.lots__name b { font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.lots__many { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); }
.lots__many b { font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.is-one .lots__many b { font-size: var(--type-6); line-height: var(--leading-tight); }
.lots__many bdi + bdi { margin-inline-start: var(--space-3); }
.lots .lots__gone { font-size: var(--type-3); font-weight: var(--weight-name); }
.foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.foot p { flex: 1 1 14rem; margin: 0; }
</style>
