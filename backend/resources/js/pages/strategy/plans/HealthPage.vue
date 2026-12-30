<script setup>
/*
 * How a company stands as a whole: the score leads on black, round it a petal for each part it is made of; how it moved lies beside, and how
 * each part is worked out is told part by part when it is pressed.
 */
import { computed } from 'vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import ScoreRose from '../../../components/strategy/ScoreRose.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import TrendChart from '../../../components/TrendChart.vue';
import { formatDate, formatList, quantityDecimals } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { decimalSign } from '../../../lib/money.js';
import { pointsOf, sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.health.${key}`, values);
const isNarrow = useNarrow('row');
const read = useStrategyResource((ask) => ask('/strategic-health'));
const told = computed(() => read.data.value?.data ?? null);
const nameOf = (key) => sentenceOf(told.value.names[key], locale.value);
const how = computed(() => Object.entries(told.value.how).map(([key, said]) => ({ key, name: nameOf(key), said: sentenceOf(said, locale.value) })));

const points = computed(() => told.value.trend.points.filter(({ value }) => value !== null));
/** Points out of a hundred are no money and have no currency to say how fine they are: the drawing writes them as the score beside it is written. */
const places = computed(() => Math.max(0, ...points.value.map(({ value }) => quantityDecimals(value))));
const change = computed(() => {
    const value = told.value.trend.change;

    return value === null ? null : word(decimalSign(value) === 0 ? 'same' : decimalSign(value) > 0 ? 'rose' : 'fell', { by: pointsOf(String(value).replace('-', ''), locale.value), day: formatDate(points.value.at(-2)?.on, locale.value) });
});
</script>

<template>
  <StrategyPage :title="t('strategy.plans.pages.health')" :subtitle="word('subtitle')">
    <ResourceState :resource="read" :rows="8">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" :rows="[340]" @retry="again" /></template>
      <div v-if="told" class="health">
        <Tile v-if="!told.is_shown" rank="lead" :title="word('score')" :wide="12"><p class="health__none">{{ word('notShown', { needs: formatList(told.needs.map((one) => sentenceOf(one, locale)), locale) }) }}</p></Tile>
        <Gripping v-else form="step" :rows="[340]">
          <template #lead="{ grips }"><ScoreRose :title="word('score')" :score="told.score" :name-of="nameOf" :confidence="told.confidence" :notes="told.comparable ? [sentenceOf(told.comparable, locale)] : []" :grips="grips" :size="300" /></template>
          <template #beside="{ grips }">
            <Tile :title="word('trend')" :wide="5" :grips="grips">
              <p v-if="told.trend.withheld" class="health__note">{{ t('strategy.parts.region.withheld') }}</p>
              <p v-if="change" class="health__change">{{ isolateFigures(change) }}</p>
              <p v-if="told.trend.why_not_compared" class="health__note">{{ sentenceOf(told.trend.why_not_compared, locale) }}</p>
              <TrendChart v-if="points.length > 1" class="health__course" :points="points.map((one) => ({ bucket: one.on, value: one.value }))" :decimals="places" grain="day" :height="isNarrow ? 220 : 300" :label="word('trend')" />
            </Tile>
          </template>
        </Gripping>
        <Tile :title="word('how')" :wide="12"><p class="aside">{{ word('howNote') }}</p>
          <p v-if="told.business_model.length > 0" class="health__note">{{ word('model', { names: formatList(told.business_model.map((one) => sentenceOf(one, locale)), locale) }) }}</p>
          <div class="health__how"><FoldedPart v-for="one in how" :key="one.key" :label="one.name"><p>{{ isolateFigures(one.said) }}</p></FoldedPart></div>
        </Tile>
      </div>
    </ResourceState>
  </StrategyPage>
</template>

<style scoped>
.aside { margin: calc(-1 * var(--space-2)) 0 var(--space-3); max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.health { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.health > :nth-child(n) { grid-column: 1 / -1; }
.health p { margin: 0; }
.health__none { font-size: var(--type-4); line-height: var(--leading-head); }
.health__note, .health__how p { max-width: 75ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.health__change { font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-word); }
/* The last figure stands on a plate over the line, clear of the words before it. */
.health__course { margin-block-start: var(--space-6); }
.health__how { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); align-items: start; gap: 0 var(--space-5); margin-block-start: var(--space-2); }
</style>
