<script setup>
/* What was decided about a question before it was asked again: by whom, when and why. It covers today's question no more. */
import { isolateFigures } from '../figureText.js';
import { asWritten } from '../../lib/bilingual.js';
import { formatDate } from '../../lib/format.js';
import { sentenceOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';

defineProps({ answers: { type: Array, default: () => [] } });

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.parts.former.${key}`, values);
const line = (one) => word(one.by ? 'by' : 'byNobodyNamed', { state: sentenceOf(one.state.label, locale.value), name: asWritten(one.by ?? ''), day: formatDate(one.at, locale.value) });
</script>

<template>
  <section v-if="answers.length > 0" class="former" :aria-label="word('title')">
    <h3>{{ word('title') }}</h3>
    <p>{{ word('note') }}</p>
    <ul>
      <li v-for="(one, at) in answers" :key="at">
        {{ isolateFigures(line(one)) }}
        <bdi v-if="one.because">{{ one.because }}</bdi>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.former { max-width: 70ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.former h3 { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text); }
.former p { margin: 0; }
.former ul { margin: var(--space-1) 0 0; padding: 0; list-style: none; display: grid; gap: var(--space-2); }
.former bdi { display: block; overflow-wrap: anywhere; }
</style>
