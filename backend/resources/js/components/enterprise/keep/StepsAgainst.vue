<script setup>
/* Steps held against those of the version in force (`stepsAgainst`): a word only on what is new or changed, and at the end, struck, what is left out. */
import { directionOf } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ /** Of `stepsAgainst`. */ rows: { type: Array, required: true }, /** What stands under the words of a step. */ lineOf: { type: Function, required: true }, /** What the cases say of a step, in a hue of its own. */ toldOf: { type: Function, default: () => null }, /** For a narrow piece: the word stands under the step. */ tight: Boolean });
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
const WORDS = { new: 'stepNew', other: 'stepOther', gone: 'stepGone' };
const HUES = { new: 'hue-teal', other: 'hue-amber', gone: 'hue-coral' };
</script>

<template>
  <ol class="steps" :class="{ 'is-tight': tight }">
    <li v-for="{ key, at, step, how, before } in rows" :key="key" :class="[HUES[how], { 'is-gone': how === 'gone' }]">
      <b aria-hidden="true">{{ at === null ? '' : formatNumber(at + 1, { locale }) }}</b>
      <div>
        <p class="steps__text"><component :is="how === 'gone' ? 's' : 'bdi'" :dir="directionOf(step.text, locale)">{{ step.text }}</component></p>
        <p v-if="lineOf(step)">{{ lineOf(step) }}</p>
        <p v-if="how !== 'gone' && toldOf(step)" class="steps__told hue-coral">{{ toldOf(step) }}</p>
        <p v-if="before && lineOf(before)">{{ word('heldBefore', { span: lineOf(before) }) }}</p>
      </div>
      <span v-if="how" class="steps__mark">{{ word(WORDS[how]) }}</span>
    </li>
  </ol>
</template>

<style scoped>
.steps { margin: 0; padding: 0; list-style: none; }
.steps li { display: grid; grid-template-columns: var(--space-5) minmax(0, 1fr) auto; gap: var(--space-3); align-items: start; padding-block: var(--space-3); border-block-start: 1px solid var(--border); }
.steps li:first-child { border-block-start: 0; }
.steps b { font-size: var(--type-2); font-variant-numeric: tabular-nums; color: var(--text-2); }
.steps p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.steps .steps__text { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.steps .steps__told { font-weight: var(--weight-name); color: var(--hue-ink); }
.steps .is-gone .steps__text { font-weight: 400; color: var(--text-2); }
.steps__mark { font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-body); color: var(--hue-ink); }
.is-tight li { grid-template-columns: var(--space-4) minmax(0, 1fr); gap: 0 var(--space-3); padding-block: var(--space-2); border: 0; }
.is-tight .steps__mark { grid-column: 2; }
</style>
