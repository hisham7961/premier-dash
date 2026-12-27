<script setup>
/* The places of an analysis with the points kept under each, and what is still missing where nothing is written. */
import { computed } from 'vue';
import LawCard from '../LawCard.vue';
import PointList from './PointList.vue';
import UiButton from '../../UiButton.vue';
import { countryName } from '../../../lib/countries.js';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    analysis: { type: Object, required: true },
    /** `(place) => void`, where this reader may write. */
    add: { type: Function, default: null },
    change: { type: Function, default: null },
});
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const drawn = computed(() => props.analysis.drawn);
const places = computed(() => drawn.value.places.map((one) => ({ ...one, called: sentenceOf(one.name, locale.value), points: props.analysis.items.filter(({ place }) => place.value === one.key) })));
</script>

<template>
  <div class="places">
    <section v-for="one in places" :key="one.key">
      <header>
        <h3>{{ one.called }}<span v-if="one.points.length > 0"> ({{ formatNumber(one.points.length, { locale }) }})</span></h3>
        <UiButton v-if="add" size="sm" variant="ghost" :aria-label="`${t('strategy.plans.points.add')}: ${one.called}`" @click="add(one.key)">{{ t('strategy.plans.points.add') }}</UiButton>
      </header>
      <PointList v-if="one.points.length > 0" :analysis="analysis" :points="one.points" :change="change" @done="emit('done')" />
      <p v-else>{{ isolateFigures(sentenceOf(one.missing, locale) ?? t('strategy.plans.points.noneHere')) }}</p>
      <template v-if="one.key === drawn.law_place"><LawCard v-for="law in drawn.law" :key="law.country" :standing="law.standing" :title="countryName(law.country, locale)" /></template>
    </section>
  </div>
</template>

<style scoped>
.places { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 26rem), 1fr)); gap: var(--space-5) var(--space-5); align-items: start; }
.places section { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); align-content: start; }
.places header { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); min-height: 40px; border-block-end: 1px solid var(--border); }
.places h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.places h3 span { font-weight: 400; color: var(--text-muted); }
.places p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
