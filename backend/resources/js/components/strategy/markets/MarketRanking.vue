<script setup>
/*
 * Markets by how they stand to each other, and why: what is known of each lies beside the others, and the one that is pressed is read next
 * to it on the signal, with what would have to turn out true and what the compliance center holds under both. One whose score cannot be
 * worked out stays, with the reason, and has no place in the order.
 */
import { computed, ref } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import Gripping from '../../layout/Gripping.vue';
import LawCard from '../LawCard.vue';
import MarketWeave from './MarketWeave.vue';
import SaidLines from '../SaidLines.vue';
import ScoreCard from '../ScoreCard.vue';
import Tile from '../../layout/Tile.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { formatDate, formatFacts, formatList } from '../../../lib/format.js';
import { labelOf } from '../../../lib/strategy/markets.js';
import { pointsOf, sentenceOf, shareOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ market, score, sure, assumed_parts, law, has_to_hold }]`, those with a place first. */
    markets: { type: Array, required: true },
    day: { type: String, default: null },
    /** What is said once of all of them. */
    notes: { type: Array, default: () => [] },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.ranking.${key}`, values);
const chosen = ref(null);
/** Until somebody presses one it is the first with a place, or else the one most is known of. */
const best = computed(() => (props.markets[0]?.score.value !== null ? props.markets[0] : [...props.markets].sort((one, other) => Number(other.score.coverage) - Number(one.score.coverage))[0]) ?? null);
const open = computed(() => props.markets.find(({ market }) => market.id === chosen.value) ?? best.value);
const nameOf = (market) => inLocale(market, 'name', locale.value);
/** What is sure to be there without the missing parts, and what there could be with them. */
const spanOf = ({ sure }) => (sure && sure.least !== sure.most ? word('span', { least: pointsOf(sure.least, locale.value), most: pointsOf(sure.most, locale.value) }) : null);
const points = computed(() => (open.value ? pointsOf(open.value.score.value, locale.value) : null));
const partName = (key) => t(`strategy.markets.ranking.parts.${key}`);
</script>

<template>
  <div v-if="open" class="ranking">
    <Gripping form="step" :wide="8" :rows="[230, 120]">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="t('strategy.markets.expansion.ranking')" :wide="12" :grips="grips">
          <MarketWeave :markets="markets" :chosen="open.market.id" @choose="chosen = $event" />
          <template #foot><p class="note">{{ notes.join(' ') }}</p></template>
        </Tile>
      </template>
      <template #beside="{ grips }">
        <Tile rank="signal" class="why" :title="nameOf(open.market)" :to="`/strategy/markets/${open.market.id}`" :wide="12" :grips="grips" aria-live="polite">
          <p class="why__figure"><template v-if="points !== null"><bdi class="why__points">{{ isolateFigures(t('strategy.parts.score.of', { value: points })) }}</bdi></template><template v-else><b class="big num">{{ isolateFigures(shareOf(open.score.coverage, locale)) }}</b><span>{{ word('isKnown') }}</span></template></p>
          <p v-if="points === null">{{ isolateFigures(sentenceOf(open.score.why_none, locale) ?? word('noScore')) }}</p>
          <template v-else><p v-if="spanOf(open)">{{ isolateFigures(spanOf(open)) }}</p><p>{{ isolateFigures(word('knownIs', { share: shareOf(open.score.coverage, locale) })) }}</p></template>
          <p v-if="open.assumed_parts.length > 0">{{ word('assumed', { parts: formatList(open.assumed_parts.map(partName), locale) }) }}</p>
          <SaidLines class="why__holds" :said="open.has_to_hold" :title="open.has_to_hold.length > 0 ? t('strategy.markets.market.hasToHold') : null" />
        </Tile>
      </template>
    </Gripping>
    <CenterRegion :title="t('strategy.markets.market.law')" :subtitle="formatFacts([nameOf(open.market), day ? formatDate(day, locale) : null], locale)">
      <LawCard :standing="open.law" />
      <ScoreCard :key="open.market.id" class="parts" parts-only :title="nameOf(open.market)" :score="open.score" :name-of="partName" />
    </CenterRegion>
  </div>
</template>

<style scoped>
.ranking { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--gap-tiles, 10px); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.why p { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.why .why__figure { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); }
.why__figure b { font-size: var(--type-7); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.why__points { font-size: var(--type-6); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.parts { margin-block-start: var(--space-4); }
.why .why__holds { margin-block-start: var(--space-4); }
</style>
