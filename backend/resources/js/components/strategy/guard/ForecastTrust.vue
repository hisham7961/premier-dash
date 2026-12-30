<script setup>
/*
 * How often each figure came in as it was said: a dot for every forecast whose days are over, full where what came in was within its range. Choosing a
 * figure here brings it into the lead, and the chosen one stands on lime. Below three they are too few to judge, and it says so.
 */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { percentOf } from '../../../lib/strategy/guard.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    figures: { type: Array, required: true },
    /** The key of the one in the lead. */
    at: { type: String, required: true },
    grips: { type: Object, default: () => ({}) },
});
const chosen = defineModel({ type: String, default: null });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.forecasts.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });
/** More than this are counted and no longer drawn. */
const DRAWN = 24;
const rows = computed(() => props.figures.map(({ key, name, good }) => ({
    key, name, dots: good && good.checked <= DRAWN ? Array.from({ length: good.checked }, (_, index) => index < good.within) : [],
    says: good && good.checked > 0 ? word('withinOf', { n: count(good.within), all: count(good.checked) }) : word('notYet'),
    off: good && good.off_on_average !== null ? word('offOnAverage', { percent: percentOf(good.off_on_average, locale.value) }) : good ? word('tooFew') : null, isJudged: good !== null && good.off_on_average !== null,
})));
const isTooFew = computed(() => rows.value.some(({ isJudged }) => !isJudged));
</script>

<template>
  <Tile :title="word('reliability')" :wide="12" :grips="grips">
    <div class="trust">
      <ul>
        <li v-for="row in rows" :key="row.key">
          <button type="button" :class="{ 'is-at': row.key === at }" :aria-pressed="row.key === at ? 'true' : 'false'" @click="chosen = row.key">
            <strong>{{ row.name }}</strong>
            <span v-if="row.dots.length > 0" class="trust__dots" aria-hidden="true"><i v-for="(isWithin, index) in row.dots" :key="index" :class="{ 'is-within': isWithin }" /></span>
            <span>{{ isolateFigures(row.says) }}</span><span v-if="row.off">{{ isolateFigures(row.off) }}</span>
          </button>
        </li>
      </ul>
      <p>{{ word(isTooFew ? 'reliabilityNote' : 'reliabilityHow') }}</p>
    </div>
  </Tile>
</template>

<style scoped>
.trust { display: flex; flex-direction: column; gap: var(--space-4); block-size: 100%; }
.trust ul { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.trust button { display: grid; justify-items: start; gap: var(--space-1); inline-size: 100%; padding: var(--space-3) var(--space-4); font: inherit; font-size: var(--type-1); line-height: var(--leading-body); text-align: start; color: var(--text-2); background: transparent; border: 0; border-radius: var(--corner-inner); cursor: pointer; }
.trust button:hover { background: var(--tile); }
.trust strong { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
.trust button.is-at, .trust button.is-at strong { color: var(--lime-on); }
.trust button.is-at { background: var(--lime-hue); }
.trust__dots { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.trust__dots i { inline-size: 14px; block-size: 14px; border: 2px solid currentcolor; border-radius: 50%; }
.trust__dots .is-within { background: currentcolor; }
.trust p { margin: auto 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
