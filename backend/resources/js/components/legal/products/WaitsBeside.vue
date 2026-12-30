<script setup>
/*
 * One piece beside the places of a product: `missing` the countries it goes to with no file, each opened from here; `open` what is open
 * against it; `ends` its papers along their days; `holds` what its companies have in stock.
 */
import EndsAlong from './EndsAlong.vue';
import HappenedRows from './HappenedRows.vue';
import ProductQuantity from './ProductQuantity.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { calledBy } from '../../../lib/bilingual.js';
import { soldTo } from '../../../lib/productTrade.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    piece: { type: String, required: true }, // missing | open | ends | holds
    /** What the piece is of, as the page worked it out. */
    rows: { type: Array, required: true },
    ahead: { type: Number, default: 90 },
    /** What can be recorded beside it: `{ key, label }`, sent back with `start`. */
    acts: { type: Array, default: () => [] },
    grips: { type: Object, default: () => ({}) },
    opening: { type: String, default: null },
});
defineEmits(['open', 'start']);
const { t, locale } = useI18n();
</script>

<template>
  <Tile v-if="piece === 'missing'" rank="signal" :title="t('legal.products.trade.soldNoFile')" :grips="grips" :wide="12">
    <ul class="waits">
      <li v-for="(line, i) in rows" :key="`${line.company_id}-${line.country.code}`">
        <b class="waits__name">{{ soldTo(line.country, locale) }}</b>
        <UiButton
          size="sm" :variant="i === 0 ? 'primary' : 'secondary'" :loading="opening === 'file'"
          :aria-label="calledBy(t('legal.products.one.openFile'), soldTo(line.country, locale))" @click="$emit('open', line)"
        >{{ t('legal.products.one.openFile') }}</UiButton>
      </li>
    </ul>
  </Tile>
  <Tile v-else-if="piece === 'open'" hue="coral" :title="t('legal.products.openNow')" :grips="grips" :wide="12">
    <HappenedRows :rows="rows" :label="t('legal.products.openNow')" on-block />
    <template v-if="acts.length > 0" #foot>
      <div class="starts"><UiButton v-for="act in acts" :key="act.key" size="sm" :loading="opening === act.key" @click="$emit('start', act)">{{ act.label }}</UiButton></div>
    </template>
  </Tile>
  <Tile v-else-if="piece === 'ends'" :title="t('legal.products.one.next')" :grips="grips" :wide="12">
    <EndsAlong :items="rows" :label="t('legal.products.one.next')" :ahead="ahead" />
  </Tile>
  <Tile v-else hue="amber" :title="t('legal.products.trade.stock')" :grips="grips" :wide="12">
    <dl class="holds">
      <div v-for="row in rows" :key="row.company"><dt v-if="rows.length > 1">{{ row.entity }}</dt><dd><ProductQuantity :metric="row.metric" /></dd></div>
    </dl>
  </Tile>
</template>

<style scoped>
.waits { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.waits li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.waits__name { font-size: var(--type-3); font-weight: var(--weight-name); }
.starts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.holds { display: grid; gap: var(--space-2); margin: 0; }
.holds dt { font-size: var(--type-1); }
.holds dd { margin: 0; font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
</style>
