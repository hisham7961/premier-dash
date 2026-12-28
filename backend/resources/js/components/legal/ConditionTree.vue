<script setup>
/*
 * The conditions of a rule, one inside another as the rule has them, with what each came to in a
 * word beside it. A condition is only "met" where something on record or an answer says so.
 */
import { isolateFigures } from '../figureText.js';
import { inLanguage } from '../../lib/legalRisk.js';
import { useI18n } from '../../i18n/index.js';

defineProps({
    /** Lines of `{ text, state, because, children }`, each sentence as `{ en, ar }`. */
    lines: { type: Array, required: true },
});

const { t, locale } = useI18n();
const said = (sentence) => isolateFigures(inLanguage(locale.value, sentence.en, sentence.ar));
</script>

<template>
  <ul class="conditions">
    <li v-for="(line, at) in lines" :key="at" class="condition">
      <div class="condition__line">
        <span class="condition__asks">{{ said(line.text) }}</span>
        <strong class="condition__state" :class="`condition__state--${line.state}`">{{ t(`legal.risk.rule.state.${line.state}`) }}</strong>
      </div>
      <p v-if="line.because" class="condition__because">{{ said(line.because) }}</p>
      <ConditionTree v-if="line.children.length > 0" :lines="line.children" />
    </li>
  </ul>
</template>

<style scoped>
.conditions { margin: 0; padding: 0; list-style: none; }
.conditions .conditions { margin-block-start: var(--space-2); padding-inline-start: var(--space-4); border-inline-start: 1px solid var(--border); }
.condition { padding-block: var(--space-2); }
.condition__line { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: var(--space-1) var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); }
.condition__asks { flex: 1 1 18rem; min-width: 0; color: var(--text); overflow-wrap: anywhere; }
.condition__state { font-weight: 500; color: var(--text-muted); }
.condition__state--matched { color: var(--text); }
.condition__state--unknown { color: var(--warning-text); }
.condition__because { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
