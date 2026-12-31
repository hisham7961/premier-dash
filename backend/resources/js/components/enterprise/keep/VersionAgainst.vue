<script setup>
/*
 * A version that does not hold yet, held against the one that does: the two times it promises with what they are now, and its steps with a word
 * only on those that are new or changed. What it leaves out stands at the end, struck. Without a version in force it stands for itself.
 */
import { computed } from 'vue';
import PapersOf from './PapersOf.vue';
import { directionOf, inOneLine } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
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
const same = (one, other) => one.text.trim() === other.text.trim();
const steps = computed(() => {
    const held = props.now?.steps ?? null;
    const written = props.version.steps.map((step, at) => {
        const before = held?.find((one) => same(one, step)) ?? null;
        const how = held === null ? null : before === null ? 'new' : (before.who ?? '') !== (step.who ?? '') || (before.within_minutes ?? null) !== (step.within_minutes ?? null) ? 'other' : null;

        return { key: `at-${at}`, n: formatNumber(at + 1, { locale: locale.value }), text: step.text, line: lineOf(step), how, was: how === 'other' ? word('heldBefore', { span: lineOf(before) }) : null };
    });
    const left = (held ?? []).filter((one) => !props.version.steps.some((step) => same(one, step))).map((step, at) => ({ key: `gone-${at}`, n: '', text: step.text, line: lineOf(step), how: 'gone', was: null }));

    return [...written, ...left];
});
const WORDS = { new: 'stepNew', other: 'stepOther', gone: 'stepGone' };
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
      <ol>
        <li v-for="step in steps" :key="step.key" :class="[`is-${step.how ?? 'same'}`, { 'hue-teal': step.how === 'new', 'hue-amber': step.how === 'other', 'hue-coral': step.how === 'gone' }]">
          <b aria-hidden="true">{{ step.n }}</b>
          <div>
            <p class="against__text"><component :is="step.how === 'gone' ? 's' : 'bdi'" :dir="directionOf(step.text, locale)">{{ step.text }}</component></p>
            <p v-if="step.line">{{ step.line }}</p>
            <p v-if="step.was">{{ step.was }}</p>
          </div>
          <span v-if="step.how" class="against__mark">{{ word(WORDS[step.how]) }}</span>
        </li>
      </ol>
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
.against__papers, .against ol { margin-block: var(--space-3) 0; }
.against ol { padding: 0; list-style: none; }
.against li { display: grid; grid-template-columns: var(--space-5) minmax(0, 1fr) auto; gap: var(--space-3); align-items: start; padding-block: var(--space-3); border-block-start: 1px solid var(--border); }
.against li:first-child { border-block-start: 0; }
.against li b { font-size: var(--type-2); font-variant-numeric: tabular-nums; color: var(--text-2); }
.against .against__text { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.against .is-gone .against__text { font-weight: 400; color: var(--text-2); }
.against__mark { font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-body); color: var(--hue-ink); }
@media (max-width: 900px) {
    .against { grid-template-columns: minmax(0, 1fr); }
    .against__aims { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
</style>
