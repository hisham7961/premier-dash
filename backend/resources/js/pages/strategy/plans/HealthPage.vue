<script setup>
/*
 * How a company stands as a whole: the score leads with the parts it is made of, how it moved lies beside, and how each part is
 * worked out stands beneath.
 */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import ScoreCard from '../../../components/strategy/ScoreCard.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TrendChart from '../../../components/TrendChart.vue';
import { formatDate, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { decimalSign } from '../../../lib/money.js';
import { pointsOf, sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.health.${key}`, values);
/** Points out of a hundred, which are no money and have no currency to say how fine they are. */
const WHOLE = 0;
const read = useStrategyResource((ask) => ask('/strategic-health'));
const told = computed(() => read.data.value?.data ?? null);
const nameOf = (key) => sentenceOf(told.value.names[key], locale.value);
const how = computed(() => Object.entries(told.value.how).map(([key, said]) => ({ key, name: nameOf(key), said: sentenceOf(said, locale.value) })));

const points = computed(() => told.value.trend.points.filter(({ value }) => value !== null));
const change = computed(() => {
    const value = told.value.trend.change;

    return value === null ? null : word(decimalSign(value) === 0 ? 'same' : decimalSign(value) > 0 ? 'rose' : 'fell', { by: pointsOf(String(value).replace('-', ''), locale.value), day: formatDate(points.value.at(-2)?.on, locale.value) });
});
</script>

<template>
  <StrategyPage :title="t('strategy.plans.pages.health')" :subtitle="word('subtitle')">
    <div class="health" :class="{ 'health--both': told?.is_shown }">
      <CenterRegion :title="word('title')" :resource="read">
        <ScoreCard v-if="told.is_shown" :title="word('score')" :score="told.score" :name-of="nameOf" :confidence="told.confidence" />
        <p v-if="told.is_shown && told.comparable" class="health__note">{{ sentenceOf(told.comparable, locale) }}</p>
        <NothingYet v-if="!told.is_shown" :text="word('notShown', { needs: formatList(told.needs.map((one) => sentenceOf(one, locale)), locale) })" />
      </CenterRegion>
      <CenterRegion v-if="told?.is_shown" :title="word('trend')" :withheld="told.trend.withheld">
        <p v-if="change" class="health__note">{{ isolateFigures(change) }}</p>
        <p v-if="told.trend.why_not_compared" class="health__note">{{ sentenceOf(told.trend.why_not_compared, locale) }}</p>
        <TrendChart v-if="points.length > 1" :points="points.map((one) => ({ bucket: one.on, value: one.value }))" :decimals="WHOLE" grain="day" :label="word('trend')" />
      </CenterRegion>
    </div>
    <CenterRegion v-if="told" :title="word('how')" :subtitle="word('howNote')">
      <dl class="health__how"><div v-for="one in how" :key="one.key"><dt>{{ one.name }}</dt><dd>{{ isolateFigures(one.said) }}</dd></div></dl>
      <p v-if="told.business_model.length > 0" class="health__note">{{ word('model', { names: formatList(told.business_model.map((one) => sentenceOf(one, locale)), locale) }) }}</p>
    </CenterRegion>
  </StrategyPage>
</template>

<style scoped>
.health { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
@media (min-width: 1100px) { .health--both { grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); } }
.health__note { margin: var(--space-2) 0 0; max-width: 75ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.health__how { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); gap: var(--space-3) var(--space-5); margin: 0 0 var(--space-3); }
.health__how dt { font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.health__how dd { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
