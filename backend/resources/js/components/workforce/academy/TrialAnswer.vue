<script setup>
/*
 * One answer of a trial: what was asked, what had to come beside what came, and how the right answer was worked out. One that was
 * right is a line that opens, because nobody has to do anything about it.
 */
import { computed } from 'vue';
import AnswerPoints from './AnswerPoints.vue';
import UiIcon from '../../UiIcon.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ answer: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key) => t(`workforce.academy.trial.${key}`);
const state = computed(() => props.answer.state.key);
const about = computed(() => [props.answer.skill?.name[locale.value], props.answer.kind[locale.value]].filter(Boolean).join(t('workforce.academy.list.sep')));
const ICONS = { right: 'check', wrong: 'close', not_run: 'unknown' };
</script>

<template>
  <component :is="state === 'right' ? 'details' : 'article'" :id="`an-${answer.exercise}`" class="ans" :class="`ans--${state}`" tabindex="-1">
    <component :is="state === 'right' ? 'summary' : 'header'" class="ans__head">
      <span class="ans__mark"><UiIcon :name="ICONS[state]" :size="12" /><span class="sr-only">{{ answer.state[locale] }}</span></span>
      <span class="ans__is"><component :is="state === 'right' ? 'span' : 'h3'" class="ans__title" dir="auto">{{ isolateFigures(answer.title[locale]) }}</component><span class="ans__about">{{ about }}</span></span>
      <UiIcon v-if="state === 'right'" name="down" :size="16" class="ans__open" />
    </component>
    <div class="ans__in">
      <p v-if="answer.why" class="ans__why">{{ answer.why[locale] }}</p>
      <AnswerPoints v-if="answer.points.length > 0" :points="answer.points" />
      <p v-else-if="state !== 'not_run'" class="ans__why">{{ word('noPoints') }}</p>
      <p v-if="answer.reckoning[locale]" class="ans__how"><span>{{ word('reckoning') }}</span> <span dir="auto">{{ isolateFigures(answer.reckoning[locale]) }}</span></p>
    </div>
  </component>
</template>

<style scoped>
.ans { min-width: 0; outline: 0; }
.ans p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.ans__head { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: start; gap: var(--space-3); min-block-size: 44px; padding-block: var(--space-2); }
summary.ans__head { cursor: pointer; list-style: none; }
summary.ans__head::before, summary.ans__head::-webkit-details-marker { display: none; }
summary.ans__head:hover .ans__title { text-decoration: underline; }
.ans__mark { display: grid; place-items: center; inline-size: 26px; block-size: 16px; margin-block-start: 4px; border-radius: 5px; box-shadow: inset 0 0 0 1.5px var(--rest-lit); }
.ans--right .ans__mark { background: var(--teal); box-shadow: none; color: var(--on-signal); }
.ans--wrong .ans__mark { background: var(--coral); box-shadow: none; color: var(--on-signal); }
.ans__is { display: grid; min-width: 0; line-height: var(--leading-body); }
.ans__title { margin: 0; font-size: var(--type-2); font-weight: var(--weight-text); line-height: var(--leading-body); }
.ans--wrong .ans__title { font-size: var(--type-3); font-weight: var(--weight-name); }
.ans__about { font-size: var(--type-0); color: var(--text-3); }
.ans__open { margin-block-start: 4px; color: var(--text-3); transition: rotate var(--time-quick) var(--spring); }
.ans[open] .ans__open { rotate: 180deg; }
.ans__in { display: grid; gap: var(--space-3); padding: 0 0 var(--space-4) calc(26px + var(--space-3)); }
html[dir='rtl'] .ans__in { padding: 0 calc(26px + var(--space-3)) var(--space-4) 0; }
.ans .ans__how { max-inline-size: 76ch; color: var(--text-2); }
.ans__how > span:first-child { display: block; font-size: var(--type-0); color: var(--text-3); }
.ans:focus-visible { box-shadow: 0 0 0 2px var(--text); border-radius: var(--corner-small); }
@media (max-width: 640px) { .ans__in, html[dir='rtl'] .ans__in { padding-inline: 0; } }
</style>
