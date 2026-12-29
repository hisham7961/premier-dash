<script setup>
/*
 * How much of what one company spent is of no kind known, as the hatched end of all of it. One tile for each company and currency: what
 * two of them spent is never one figure.
 */
import CompanyChip from '../CompanyChip.vue';
import FigureText from '../ui/FigureText.vue';
import Tile from '../layout/Tile.vue';
import { useI18n } from '../../i18n/index.js';

defineProps({
    part: { type: Object, required: true },
    rank: { type: String, default: null },
    wide: { type: Number, default: 12 },
    /** Whether it has to say whose it is. */
    named: Boolean,
});
const { t, tn } = useI18n();
</script>

<template>
  <Tile :rank="rank" :wide="wide" :title="t('accountKinds.unknownIs')">
    <template v-if="named" #acts><CompanyChip :company-id="part.company.id" size="sm" /></template>
    <p class="sum big"><FigureText :value="part.unknown.amount" :currency="part.currency" :decimals="part.unknown.decimals" /></p>
    <div v-if="part.share_percent !== null" class="whole" aria-hidden="true"><i :style="{ inlineSize: `max(6px, ${part.share_percent}%)` }" /></div>
    <template #foot>
      <p class="of">{{ part.postings === 0 ? t('accountKinds.allKnown') : part.share_percent === null ? tn('accountKinds.postings', part.postings) : t('accountKinds.share', { share: part.share_percent, postings: tn('accountKinds.postings', part.postings) }) }}<template v-if="part.without_an_account > 0">. {{ tn('accountKinds.withoutAccount', part.without_an_account) }}</template></p>
    </template>
  </Tile>
</template>

<style scoped>
.sum { margin: 0; font-size: var(--type-7); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.whole { display: flex; block-size: 28px; margin-block-start: var(--space-5); overflow: hidden; border-radius: var(--corner-small); background: linear-gradient(90deg, var(--teal), var(--teal-deep)); }
.whole i { margin-inline-start: auto; background: repeating-linear-gradient(135deg, var(--coral) 0 3px, var(--tile) 3px 7px); box-shadow: 0 0 0 3px var(--tile); }
.of { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@media (max-width: 640px) { .sum { font-size: var(--type-6); } }
</style>
