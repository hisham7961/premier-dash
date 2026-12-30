<script setup>
/*
 * What a product is made of now: an ingredient a line, its bar as long as its share of the whole, hatched where nobody stated it.
 * The versions before are folded under it, each in a line with why it was changed.
 */
import FoldedPart from '../FoldedPart.vue';
import Stretch from '../../marks/Stretch.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { plainDecimal } from '../../../lib/legalProducts.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    version: { type: Object, required: true },
    earlier: { type: Array, default: () => [] },
});
const { t, locale } = useI18n();
const under = ({ purpose, identifier }) => inOneLine([purpose, identifier].filter(Boolean), locale.value);
const share = (row) => (row.percentage === null ? row.name : `${asWritten(row.name)} ${plainDecimal(row.percentage)}%`);
</script>

<template>
  <ul class="made" :aria-label="t('legal.products.one.ingredients')">
    <li v-for="row in version.ingredients" :key="row.name">
      <p class="made__name"><b><bdi>{{ row.name }}</bdi></b> <span class="made__under"><bdi>{{ under(row) }}</bdi></span></p>
      <b v-if="row.percentage !== null" class="num">{{ plainDecimal(row.percentage) }}%</b>
      <span v-else class="made__under">{{ t('legal.products.one.shareUnknown') }}</span>
      <span class="made__lane" aria-hidden="true">
        <Stretch v-if="row.percentage === null" look="unknown" :round="6" />
        <Stretch v-else hue="sky" :round="6" :style="{ inlineSize: `max(var(--space-1), ${Number(row.percentage)}%)` }" />
      </span>
    </li>
  </ul>
  <FoldedPart v-if="earlier.length > 0" :label="t('legal.products.one.earlier')">
    <div v-for="before in earlier" :key="before.id" class="made__before">
      <p><b>{{ isolateFigures(t('legal.shared.version', { v: before.version })) }}</b></p>
      <p>{{ isolateFigures(formatList(before.ingredients.map(share), locale)) }}</p>
      <p v-if="before.reason"><bdi>{{ before.reason }}</bdi></p>
    </div>
  </FoldedPart>
</template>

<style scoped>
.made { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.made li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-1) var(--space-4); }
.made p { margin: 0; }
.made__under { font-size: var(--type-1); color: var(--text-2); }
.made__lane { grid-column: 1 / -1; block-size: var(--space-3); border-radius: var(--corner-mark); background: var(--control); }
.made__lane > :deep(svg) { block-size: 100%; }
.made__before { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.made__before p { margin: 0; }
.made__before + .made__before { margin-block-start: var(--space-3); }
</style>
