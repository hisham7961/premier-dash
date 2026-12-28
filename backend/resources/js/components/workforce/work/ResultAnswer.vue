<script setup>
/* What a result says: the answer in a few lines, what differs and what stands out, what is advised, and the words of a model beside it. */
import { computed } from 'vue';
import ModelWords from '../../strategy/ModelWords.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ result: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.work.result.${key}`, values);
const TONES = { urgent: 'danger', notable: 'warning' };
const isADispute = ({ key }) => String(key).startsWith('disagree');
const groups = computed(() => [
    ['disagree', props.result.findings.filter(isADispute)], ['findings', props.result.findings.filter((one) => !isADispute(one))],
].filter(([, rows]) => rows.length > 0));
</script>

<template>
  <div class="says">
    <section v-if="result.answer.length > 0">
      <h3>{{ word('answer') }}</h3>
      <p v-for="(line, at) in result.answer" :key="at" class="says__line">{{ isolateFigures(inLocale(line, 'text', locale)) }}</p>
    </section>
    <section v-for="[name, rows] in groups" :key="name" :class="{ 'says--dispute': name === 'disagree' }">
      <h3>{{ word(name) }}</h3>
      <ul>
        <li v-for="(one, at) in rows" :key="`${one.key}-${at}`">
          <StatusChip :tone="TONES[one.severity] ?? 'neutral'" :label="t(`workforce.work.result.severity.${one.severity}`, {}, '') || word('severity.other')" />
          <span dir="auto">{{ isolateFigures(saidIn(one.words, locale)) }}</span>
        </li>
      </ul>
    </section>
    <section v-if="result.advice.length > 0">
      <h3>{{ word('advice') }}</h3>
      <p class="says__note">{{ word('adviceSays') }}</p>
      <ul><li v-for="(one, at) in result.advice" :key="at"><span dir="auto">{{ isolateFigures(saidIn(one.words, locale)) }}</span></li></ul>
    </section>
    <section v-if="result.words">
      <h3>{{ word('words') }}</h3>
      <ModelWords :words="result.words" :by="word('wordsBy', { model: result.words.model, when: formatDateTime(result.words.at, locale) })" />
    </section>
  </div>
</template>

<style scoped>
.says { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); padding: var(--space-4) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.says h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.says p, .says ul { margin: 0; padding: 0; }
.says ul { list-style: none; display: grid; gap: var(--space-2); }
.says li { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.says__line { max-width: 72ch; font-size: var(--type-3); line-height: var(--leading-read); color: var(--text); overflow-wrap: anywhere; }
.says__note { margin-block-end: var(--space-2) !important; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.says--dispute { padding: var(--space-3) var(--space-4); background: var(--warning-tint); border-radius: var(--radius-md); }
</style>
