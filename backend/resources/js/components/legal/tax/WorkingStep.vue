<script setup>
/* A step of a working: its name, what it was charged on and at which rate, what it comes to, and its size among the others. Behind a press, the amounts that were converted. */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import { isolateFigures } from '../../figureText.js';
import { percentText } from '../../../lib/agreements.js';
import { useI18n } from '../../../i18n/index.js';
import Stretch from '../../marks/Stretch.vue';

const props = defineProps({
    /** A line of the server with `name`, `where`, `says`, `converted` and `share`. */
    step: { type: Object, required: true },
    /** It stands beside the figures and is no part of them. */
    memo: Boolean,
});

const { t } = useI18n();
const word = (key) => t(`legal.taxWork.working.${key}`);
const isKnown = computed(() => props.step.amount?.value != null);
</script>

<template>
  <li class="step" :class="{ 'step--memo': memo, 'step--off': step.is_taken_off }">
    <div class="step__says">
      <p class="step__name">{{ isolateFigures(step.name) }} <span v-if="step.where">{{ step.where }}</span></p>
      <p v-for="line in step.says" :key="line" class="step__how">{{ isolateFigures(line) }}</p>
    </div>
    <dl class="step__of">
      <div v-if="step.base"><dt>{{ word('base') }}</dt><dd><FigureText :metric="step.base" /></dd></div>
      <div v-if="step.rate !== null"><dt>{{ word('rate') }}</dt><dd class="step__rate num">{{ percentText(step.rate) }}</dd></div>
    </dl>
    <p class="step__amount" :class="{ 'step__amount--none': !isKnown }"><span class="sr-only">{{ word('amount') }}</span> <FigureText :metric="step.amount" /></p>
    <span v-if="!memo" class="step__bar" aria-hidden="true"><Stretch :look="isKnown ? 'full' : 'unknown'" :hue="step.is_taken_off ? 'chalk' : 'sky'" :round="5" :style="{ inlineSize: isKnown ? `max(6px, ${step.share}%)` : '64px' }" /></span>
    <details v-if="step.converted.length > 0" class="step__more">
      <summary>{{ word('conversions') }}</summary>
      <p v-for="(said, at) in step.converted" :key="at">{{ isolateFigures(said) }}</p>
    </details>
  </li>
</template>

<style scoped>
.step { display: grid; grid-template-columns: minmax(0, 6fr) minmax(0, 5fr) minmax(13.5rem, auto); gap: var(--space-1) var(--space-5); align-items: start; min-width: 0; }
.step p { margin: 0; }
.step__name { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
.step__name span { font-weight: var(--weight-text); color: var(--text-2); }
.step__how { max-width: 44rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.step__of { display: grid; grid-template-columns: minmax(0, 1fr) 4rem; gap: 0 var(--space-4); margin: 0; font-size: var(--type-1); text-align: end; }
.step__of > div:only-child { grid-column: 1; }
.step__of dt { color: var(--text-3); }
.step__of dd { margin: 0; color: var(--text); }
.step__of .step__rate { font-weight: var(--weight-name); }
.step__amount { justify-self: end; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); color: var(--text); }
.step__amount--none { font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-3); }
.step__bar { grid-column: 1 / -1; block-size: 10px; margin-block-start: var(--space-1); }
.step__bar .stretch { block-size: 100%; }
.step--memo .step__name { font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.step--memo .step__amount { font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text-2); }
.step__more { grid-column: 1 / -1; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.step__more summary { display: inline-flex; align-items: center; gap: var(--space-2); min-block-size: 44px; font-weight: var(--weight-word); color: var(--text); }
@container (max-width: 720px) {
    /* The name and what it comes to share the line, and what is said of it has the whole width under them. */
    .step { grid-template-columns: minmax(0, 1fr) auto; }
    .step__says { display: contents; }
    .step__name { grid-area: 1 / 1; }
    .step__amount { grid-area: 1 / 2; }
    .step__how, .step__of { grid-column: 1 / -1; }
    .step__of { display: flex; flex-wrap: wrap; gap: 0 var(--space-5); text-align: start; }
    .step__of > div { display: flex; gap: var(--space-2); }
}
@container (max-width: 440px) {
    /* A name of three parts wants the whole line, and what it comes to stands under it. */
    .step__name, .step__amount { grid-area: auto / 1 / auto / -1; }
    .step__amount { justify-self: start; }
}
</style>
