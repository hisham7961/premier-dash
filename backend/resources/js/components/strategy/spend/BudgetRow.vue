<script setup>
/* One budget in full: how much, and how much of it is left, for which work and why, its terms, who asked and who decided. */
import { computed } from 'vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { useBudgetWords } from '../../../composables/useBudgetWords.js';

const props = defineProps({
    budget: { type: Object, required: true },
    /** Every source there is, for their names. */
    sources: { type: Array, default: () => [] },
    mayManage: { type: Boolean, default: false },
    /** Drawn inside the question about it, where nothing is pressed. */
    plain: { type: Boolean, default: false },
});
const emit = defineEmits(['act']);

const { say, written, nameOf, amountIs, linesOf, historyOf, actsOf } = useBudgetWords();
const tones = { waiting: 'warning', in_force: 'positive' };
const lines = computed(() => [...linesOf(props.budget, props.sources), ...historyOf(props.budget)].join(' · '));
const acts = computed(() => (props.plain ? [] : actsOf(props.budget, props.mayManage)));
const left = computed(() => (props.budget.left && props.budget.fraction !== null ? `${Math.max(0, Math.min(100, (1 - props.budget.fraction) * 100))}%` : null));
</script>

<template>
  <component :is="plain ? 'div' : 'li'" class="budget">
    <div class="budget__money">
      <strong>{{ isolateFigures(amountIs(budget)) }}</strong>
      <span v-if="left" class="budget__room" aria-hidden="true"><i :style="{ inlineSize: left }" /></span>
      <small v-if="budget.left">{{ isolateFigures(say('left', { amount: written(budget.left.value, 'USD') })) }}</small>
    </div>
    <div class="budget__says">
      <p class="budget__name"><b>{{ nameOf(budget) }}</b><StatusChip :tone="tones[budget.state] ?? 'neutral'" :label="say(`states.${budget.state}`)" /></p>
      <p class="budget__why"><bdi>{{ budget.because }}</bdi></p>
      <p>{{ isolateFigures(lines) }}</p>
    </div>
    <div v-if="acts.length > 0" class="budget__acts">
      <UiButton v-for="[what, words, variant] in acts" :key="what" size="sm" :variant="variant" @click="emit('act', what)">{{ say(words) }}</UiButton>
    </div>
  </component>
</template>

<style scoped>
.budget { display: grid; gap: var(--space-3) var(--space-5); padding: var(--space-3) 0; }
.budget p { margin: 0; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.budget__money { display: grid; align-content: start; gap: var(--space-2); }
.budget__money strong { font-size: var(--type-3); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.budget__money small { font-size: var(--type-1); color: var(--text-2); }
.budget__room { display: block; block-size: 14px; border-radius: var(--corner-inner); background: var(--ring-rest); }
.budget__room i { display: block; block-size: 100%; border-radius: var(--corner-inner); background: var(--azure-hue); }
.budget__says { display: grid; align-content: start; gap: var(--space-1); min-width: 0; }
.budget .budget__name { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); font-size: var(--type-2); color: var(--text); }
.budget__name b { font-weight: var(--weight-name); }
.budget .budget__why { color: var(--text); }
.budget__acts { display: flex; flex-wrap: wrap; align-items: start; gap: var(--space-2); }
@media (min-width: 900px) { li.budget { grid-template-columns: 14rem minmax(0, 1fr) auto; } }
</style>
