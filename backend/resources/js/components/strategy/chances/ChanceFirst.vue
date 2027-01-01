<script setup>
/*
 * The one opportunity that is worth an hour now: the one that waits for an answer, else the one under way whose next step is due first, else
 * the first in the order among those that were only found. Which of the three it is stands over it.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import ProgressBar from '../../ProgressBar.vue';
import Tile from '../../layout/Tile.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf } from '../../../lib/strategy/chances.js';
import { onSignal } from '../../../lib/signal.js';
import { pointsOf, sentenceOf, sentencesOf, shareOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ one, as }`, as `firstOf` chose it. */
    chosen: { type: Object, required: true },
    mayWrite: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.pipeline.${key}`, values);
const title = computed(() => (props.chosen.as === 'asked' ? labelOf(props.chosen.one.stage, locale.value) : word(props.chosen.as)));
const one = computed(() => props.chosen.one);
const value = computed(() => pointsOf(one.value.score.value, locale.value));
const about = computed(() => formatFacts([labelOf(one.value.type, locale.value), one.value.country ? countryName(one.value.country, locale.value) : null, one.value.reopened ? word('reopened') : null].filter(Boolean), locale.value));
/** In whose hands it is. Of what was only just found, that nobody has it goes without saying. */
const whose = computed(() => (one.value.owner ? word('of', { name: asWritten(one.value.owner.name) }) : one.value.stage.value === 'discover' ? null : word('nobody')));
</script>

<template>
  <Tile v-bind="onSignal(mayWrite)" :title="title" :wide="12" :to="`/strategy/pipeline/${one.id}`" :grips="grips">
    <div class="first">
      <p class="first__name"><OpenableName :to="`/strategy/pipeline/${one.id}`"><bdi>{{ inLocale(one, 'title', locale) }}</bdi></OpenableName></p>
      <p>{{ about }}</p>
      <p v-if="value !== null" class="first__score">{{ isolateFigures(t('strategy.parts.score.of', { value })) }}</p>
      <template v-if="value !== null"><ProgressBar class="first__known" :percent="one.score.coverage" :height="8" aria-hidden="true" /><p>{{ isolateFigures(t('strategy.parts.coverage.says', { share: shareOf(one.score.coverage, locale) })) }}</p></template>
      <p v-else>{{ isolateFigures(sentenceOf(one.score.why_none, locale) ?? t('strategy.chances.priority.none')) }}</p>
      <p v-if="one.next_step" class="first__next">{{ isolateFigures(word(one.next_step_on ? 'nextOn' : 'next', { step: asWritten(one.next_step), day: one.next_step_on ? formatDate(one.next_step_on, locale) : null })) }}</p>
      <p v-if="whose">{{ isolateFigures(whose) }}</p>
      <p v-for="line in sentencesOf(one.blockers, locale)" :key="line" class="first__stops">{{ isolateFigures(word('inTheWay', { what: line })) }}</p>
    </div>
  </Tile>
</template>

<style scoped>
.first { display: grid; gap: var(--space-2); }
.first p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.first .first__name { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.first .first__score { margin-block-start: var(--space-2); font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.first .first__next { margin-block-start: var(--space-2); font-weight: var(--weight-name); }
</style>
