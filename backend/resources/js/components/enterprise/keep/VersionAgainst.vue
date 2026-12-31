<script setup>
/*
 * A version that does not hold yet, held against the one that does: the two times it promises with what they are now, and its steps with a word
 * only on those that are new or changed. What it leaves out stands at the end, struck. Without a version in force it stands for itself.
 */
import { computed } from 'vue';
import PapersOf from './PapersOf.vue';
import StepsAgainst from './StepsAgainst.vue';
import { inOneLine } from '../../../lib/bilingual.js';
import { stepsAgainst } from '../../../lib/enterprise/written.js';
import { useI18n } from '../../../i18n/index.js';
import { useSpans } from './useSpans.js';

const props = defineProps({ version: { type: Object, required: true }, /** The one in force, or null. */ now: { type: Object, default: null } });
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
const { span } = useSpans();
const aims = computed(() => [['back_within_minutes', 'backWithinIs'], ['loses_at_most_minutes', 'losesIs']].map(([key, label]) => ({
    key, label: word(label), said: span(props.version[key]), held: props.now && props.now[key] !== props.version[key] ? word('heldBefore', { span: span(props.now[key]) }) : null,
})));
const lineOf = (step) => inOneLine([step.who, step.within_minutes ? word('within', { span: span(step.within_minutes) }) : null], locale.value);
const steps = computed(() => stepsAgainst(props.version.steps, props.now?.steps ?? null, ['who', 'within_minutes']));
const isAsBefore = computed(() => props.now !== null && steps.value.every(({ how }) => how === null));
</script>

<template>
  <div class="against">
    <dl class="against__aims">
      <div v-for="one in aims" :key="one.key"><dt>{{ one.label }}</dt><dd>{{ one.said }}</dd><dd v-if="one.held" class="against__held">{{ one.held }}</dd></div>
    </dl>
    <div>
      <p v-if="version.says" class="against__says" dir="auto">{{ version.says }}</p>
      <PapersOf v-if="version.papers.length > 0" class="against__papers" :papers="version.papers" />
      <p v-if="isAsBefore" class="against__same">{{ word('steps') }}: {{ word('asBefore') }}</p>
      <StepsAgainst class="against__steps" :rows="steps" :line-of="lineOf" />
    </div>
  </div>
</template>

<style scoped>
.against { display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 9fr); gap: var(--space-5) var(--space-6); align-items: start; }
.against__aims { display: grid; gap: var(--space-4); margin: 0; }
.against__aims dt { font-size: var(--type-1); color: var(--text-2); }
.against__aims dd { margin: 0; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.against__aims .against__held { margin-block-start: var(--space-1); font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-2); }
.against p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.against .against__says { max-inline-size: 72ch; font-size: var(--type-2); white-space: pre-wrap; color: var(--text); }
.against .against__papers, .against .against__steps { margin-block: var(--space-3) 0; }
@media (max-width: 900px) {
    .against { grid-template-columns: minmax(0, 1fr); }
    .against__aims { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
</style>
