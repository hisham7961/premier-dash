<script setup>
/*
 * How far a business would do: what it came to, or why nothing can be said yet, over one bar whose parts are named under it. What stands in the
 * way whatever it came to stands with it.
 */
import { computed } from 'vue';
import ConfidenceNote from '../ConfidenceNote.vue';
import SaidLines from '../SaidLines.vue';
import ScoreBar from '../ScoreBar.vue';
import ScoreCard from '../ScoreCard.vue';
import { isolateFigures } from '../../figureText.js';
import { pointsOf, sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    name: { type: String, required: true },
    /** `fit` of a partner, as `ScoreDesk` worked it out. */
    fit: { type: Object, required: true },
    confidence: { type: Object, default: null },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.partner.${key}`, values);
const value = computed(() => pointsOf(props.fit.value, locale.value));
const parts = computed(() => (props.fit.parts ?? []).map((part) => ({ key: part.key, name: word(`parts.${part.key}`), says: pointsOf(part.value, locale.value) ?? t('strategy.parts.score.notKnown'), weight: Number(part.weight) || 1 })));
</script>

<template>
  <div class="fit">
    <p v-if="value !== null" class="fit__value">{{ isolateFigures(t('strategy.parts.score.of', { value })) }}</p>
    <p v-else class="fit__none">{{ isolateFigures(sentenceOf(fit.why_none, locale) ?? t('strategy.parts.score.none')) }}</p>
    <ScoreBar class="fit__bar" :parts="fit.parts ?? []" hue="teal" />
    <dl class="fit__parts"><div v-for="part in parts" :key="part.key" :style="{ flexGrow: part.weight }"><dt>{{ part.name }}</dt><dd>{{ part.says }}</dd></div></dl>
    <ScoreCard class="fit__made" parts-only :title="name" :score="fit" :name-of="(key) => word(`parts.${key}`)" />
    <p class="fit__note">{{ word('fitNote') }}</p>
    <ConfidenceNote v-if="confidence" :confidence="confidence" />
  </div>
</template>

<style scoped>
.fit { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.fit p { margin: 0; }
.fit .fit__value { font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.fit .fit__none { font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.fit__bar { max-inline-size: none; block-size: 18px; }
.fit__parts { display: flex; gap: var(--space-1); margin: 0; }
.fit__parts > div { flex: 1 1 0; min-width: 0; }
.fit__parts dt { font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-3); }
.fit__parts dd { margin: 0; font-size: var(--type-1); font-weight: var(--weight-name); }
.fit__made { --box-inset: 0px; --box-ground: transparent; }
.fit .fit__note { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
