<script setup>
/* What a result says: the answer in a few lines, what differs and what stands out, what is advised, and the words of a model beside it. */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import ModelWords from '../../strategy/ModelWords.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ result: { type: Object, required: true }, /** Two where it stands right under the name of the page. */ level: { type: Number, default: 3 }, /** Behind a line that has its name already: no ground and no heading of its own. */ bare: { type: Boolean, default: false } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.work.result.${key}`, values);
const TONES = { urgent: 'danger', notable: 'warning' };
const isADispute = ({ key }) => String(key).startsWith('disagree');
const groups = computed(() => [
    ['disagree', props.result.findings.filter(isADispute)], ['findings', props.result.findings.filter((one) => !isADispute(one))],
].filter(([, rows]) => rows.length > 0));
/** How much a thing matters is said once over all that matter as much, the gravest first. Whoever opened the line they stand behind sees all of them, and what is urgent is never cut. */
const bySeverity = (rows) => ['urgent', 'notable', ...new Set(rows.map((one) => one.severity))].filter((one, at, all) => all.indexOf(one) === at)
    .map((severity) => ({ severity, told: rows.filter((one) => one.severity === severity) })).filter(({ told }) => told.length > 0);
</script>

<template>
  <div class="says" :class="{ 'says--bare': bare }">
    <section v-if="result.answer.length > 0">
      <component :is="`h${level}`">{{ word('answer') }}</component>
      <p v-for="(line, at) in result.answer" :key="at" class="says__line">{{ isolateFigures(inLocale(line, 'text', locale)) }}</p>
    </section>
    <section v-for="[name, rows] in groups" :key="name" :class="{ 'says--dispute': name === 'disagree' }">
      <component :is="`h${level}`" v-if="!bare">{{ word(name) }}</component>
      <div v-for="{ severity, told } in bySeverity(rows)" :key="severity" class="says__group">
        <StatusChip :tone="TONES[severity] ?? 'neutral'" :label="t(`workforce.work.result.severity.${severity}`, {}, '') || word('severity.other')" />
        <FirstFew v-slot="{ rows: some }" :rows="told" :most="bare || severity === 'urgent' ? told.length : 5"><ul><li v-for="(one, at) in some" :key="`${one.key}-${at}`" dir="auto">{{ isolateFigures(saidIn(one.words, locale)) }}</li></ul></FirstFew>
      </div>
    </section>
    <section v-if="result.advice.length > 0">
      <component :is="`h${level}`">{{ word('advice') }}</component>
      <p class="says__note">{{ word('adviceSays') }}</p>
      <ul><li v-for="(one, at) in result.advice" :key="at"><span dir="auto">{{ isolateFigures(saidIn(one.words, locale)) }}</span></li></ul>
    </section>
    <section v-if="result.words">
      <component :is="`h${level}`">{{ word('words') }}</component>
      <ModelWords :words="result.words" :by="word('wordsBy', { model: result.words.model, when: formatDateTime(result.words.at, locale) })" />
    </section>
  </div>
</template>

<style scoped>
.says { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); padding: var(--space-5); background: var(--tile); border-radius: var(--corner-tile); }
.says--bare { padding: 0; background: none; }
.says__group { display: grid; gap: var(--space-2); justify-items: start; }
.says__group + .says__group { margin-block-start: var(--space-4); }
.says :is(h2, h3) { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.says p, .says ul { margin: 0; padding: 0; }
.says ul { list-style: none; display: grid; gap: var(--space-2); }
.says li { max-width: 72ch; font-size: var(--type-2); line-height: var(--leading-read); text-align: -webkit-match-parent; text-align: match-parent; color: var(--text); overflow-wrap: anywhere; }
.says__line { max-width: 72ch; font-size: var(--type-3); line-height: var(--leading-read); color: var(--text); overflow-wrap: anywhere; }
.says__note { margin-block-end: var(--space-2) !important; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.says--dispute { padding: var(--space-3) var(--space-4); background: var(--warning-tint); border-radius: var(--radius-md); }
</style>
