<script setup>
/* What would have to turn out true of a market, a line for each thing nobody has shown yet: its ring is open until somebody does. */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The sentences of the server. */
    said: { type: Array, required: true },
    /** It is what the page leads with. */
    large: { type: Boolean, default: false },
    /** The page says itself what the lines are. */
    bare: { type: Boolean, default: false },
    /** Each line ends something: a stop in place of an open ring. */
    stops: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const lines = computed(() => sentencesOf(props.said, locale.value));
</script>

<template>
  <div class="holds" :class="{ 'holds--large': large, 'holds--stops': stops }">
    <p v-if="lines.length === 0" class="holds__none">{{ t('strategy.markets.market.nothingToHold') }}</p>
    <template v-else>
      <ul><li v-for="line in lines" :key="line">{{ isolateFigures(line) }}</li></ul>
      <p v-if="!bare" class="holds__note">{{ t('strategy.markets.market.hasToHoldNote') }}</p>
    </template>
  </div>
</template>

<style scoped>
.holds { display: grid; gap: var(--space-3); }
.holds ul { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.holds li { display: grid; grid-template-columns: 16px minmax(0, 1fr); gap: var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); }
.holds li::before { content: ''; inline-size: 16px; block-size: 16px; margin-block-start: calc((1lh - 16px) / 2); border: 2px dashed currentColor; border-radius: var(--corner-pill); }
.holds p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.holds .holds__none { font-size: var(--type-3); }
.holds--large ul { gap: var(--space-4); }
.holds--large li { grid-template-columns: 22px minmax(0, 1fr); font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.holds--large li::before { inline-size: 22px; block-size: 22px; border-color: var(--teal-hue); }
.holds--large .holds__note { color: var(--text-3); }
.holds--stops li::before { border: 5px solid var(--coral-hue); border-radius: var(--corner-mark); }
@media (max-width: 640px) { .holds--large li { font-size: var(--type-3); } }
</style>
