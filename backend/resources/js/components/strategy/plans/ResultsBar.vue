<script setup>
/* How the key results of a plan stand: a piece of one bar for each of them, and the same in words under it. */
import { computed } from 'vue';
import { formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ state: { value, label }, count }]` */
    results: { type: Array, required: true },
    /** On the black piece, where it is what is looked at first. */
    tall: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const LOOKS = { reached: 'is-good', on_track: 'is-done', behind: 'is-behind', missed: 'is-missed', not_known: 'is-unknown' };
const held = computed(() => props.results.filter(({ count }) => count > 0));
const pieces = computed(() => held.value.flatMap(({ state, count }) => Array.from({ length: count }, (_, index) => ({ key: `${state.value}${index}`, look: LOOKS[state.value] }))));
const says = computed(() => t('strategy.plans.list.results', { of: formatList(held.value.map(({ state, count }) => `${sentenceOf(state.label, locale.value)} ${formatNumber(count, { locale: locale.value })}`), locale.value) }));
</script>

<template>
  <div v-if="held.length > 0" class="results" :class="{ 'results--tall': tall }">
    <div class="results__bar" aria-hidden="true"><i v-for="piece in pieces" :key="piece.key" :class="piece.look" /></div>
    <p>{{ isolateFigures(says) }}</p>
  </div>
</template>

<style scoped>
.results { display: grid; gap: var(--space-2); inline-size: 100%; }
.results p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.results__bar { display: flex; gap: var(--space-1); inline-size: 100%; block-size: 14px; }
.results__bar i { flex: 1 1 0; border-radius: var(--corner-mark); }
.results__bar i:first-child { border-start-start-radius: var(--corner-pill); border-end-start-radius: var(--corner-pill); }
.results__bar i:last-child { border-start-end-radius: var(--corner-pill); border-end-end-radius: var(--corner-pill); }
.is-good { background: var(--good); }
.is-done { background: var(--text-3); }
.is-behind { background: var(--watch); }
.is-missed { background: var(--critical); }
.is-unknown { background: repeating-linear-gradient(135deg, var(--edge) 0 1.5px, transparent 1.5px 6px); }
.results--tall .results__bar { block-size: 44px; }
.results--tall p { font-size: var(--type-2); color: var(--text-2); }
.results--tall .is-done, .results--tall .is-good { background: var(--teal-hue); }
.results--tall .is-behind { background: var(--amber-hue); }
.results--tall .is-missed { background: var(--coral-hue); }
</style>
