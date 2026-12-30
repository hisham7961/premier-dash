<script setup>
/* What happened to a case, one step after another: what, why, when and by whom, with the two sums as they stood then. */
import ViewFigure from '../ViewFigure.vue';
import { formatDateTime } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ steps: { type: Array, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.ties.${key}`, values);
const say = (said) => sentenceOf(said, locale.value);
</script>

<template>
  <ol class="steps">
    <li v-for="step in steps" :key="step.id">
      <div><strong>{{ say(step.what.title) }}</strong><span v-if="step.reason">{{ say(step.reason.title) }}</span></div>
      <p><time :datetime="step.at">{{ formatDateTime(step.at, locale) }}</time><span v-if="step.by">{{ word('by', { name: step.by }) }}</span></p>
      <p v-if="step.why" class="steps__why"><span><bdi><q>{{ step.why }}</q></bdi></span></p>
      <p v-if="step.expected || step.observed" class="steps__sums"><span v-if="step.expected">{{ word('expected') }} <ViewFigure :metric="step.expected" /></span><span v-if="step.observed">{{ word('observed') }} <ViewFigure :metric="step.observed" /></span></p>
    </li>
  </ol>
</template>

<style scoped>
.steps { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.steps li { padding-inline-start: var(--space-4); border-inline-start: 3px solid var(--line); overflow-wrap: anywhere; }
.steps li:first-child { border-color: var(--teal-hue); }
.steps div, .steps p { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; color: var(--text-2); }
.steps strong { color: var(--text); font-weight: var(--weight-name); }
.steps .steps__why { color: var(--text); }
</style>
