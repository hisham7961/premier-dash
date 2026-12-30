<script setup>
/*
 * One piece beside the answer of a market file: `persons` what only a person can decide, `ends` what runs out along its days, each with
 * the next one asked for from here, `goods` what is sold and held of the product.
 */
import EndsAlong from './EndsAlong.vue';
import MarketAskRows from './MarketAskRows.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { calledBy } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    piece: { type: String, required: true }, // persons | ends | goods
    /** What the piece is of, as `FileStanding` worked it out. */
    rows: { type: Array, required: true },
    acts: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
    opening: { type: String, default: null },
});
const { t } = useI18n();
const act = (row) => t(`legal.products.file.${row.ending.what === 'safety_document' ? 'assignReview' : 'assignRenewal'}`);
</script>

<template>
  <Tile v-if="piece === 'persons'" :rank="acts.mayAssign ? 'signal' : null" :hue="acts.mayAssign ? null : 'orchid'" :title="t('legal.products.file.states.for_a_person')" :grips="grips" :wide="12">
    <MarketAskRows :rows="rows" :acts="acts" :opening="opening" on-signal />
  </Tile>
  <Tile v-else-if="piece === 'ends'" :title="t('legal.products.one.next')" :grips="grips" :wide="12">
    <EndsAlong :items="rows" :label="t('legal.products.one.next')">
      <template v-if="rows.some(({ ending }) => ending)" #act="{ row }">
        <UiButton
          v-if="row.ending" size="sm" :loading="opening === `renew-${row.key}`" :aria-label="calledBy(act(row), row.name)"
          @click="acts.renew(row.ending, row.under)"
        >{{ act(row) }}</UiButton>
      </template>
    </EndsAlong>
  </Tile>
  <Tile v-else hue="amber" :title="t('legal.products.backToBooks')" :grips="grips" :wide="12">
    <dl class="goods">
      <div v-for="row in rows" :key="row.key">
        <dt>{{ row.label }}</dt>
        <dd>{{ isolateFigures(row.value) }}</dd>
        <dd v-if="row.note" class="goods__note">{{ isolateFigures(row.note) }}</dd>
      </div>
    </dl>
  </Tile>
</template>

<style scoped>
.goods { display: grid; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); gap: var(--space-4) var(--space-5); margin: 0; }
.goods dt { font-size: var(--type-1); }
.goods dd { margin: 0; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-tight); overflow-wrap: anywhere; }
.goods .goods__note { margin-block-start: var(--space-1); font-size: var(--type-1); font-weight: var(--weight-text); line-height: var(--leading-body); }
</style>
