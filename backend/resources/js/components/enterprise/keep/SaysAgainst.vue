<script setup>
/*
 * A version of a procedure that does not hold yet, held against the one that does: its name, its short form and its paper where they are others, the
 * lines of its words that come and go, and its steps with a word only on what is new, changed or left out. Beside a form its steps stand there from the
 * start, with how often each was left out.
 */
import { computed } from 'vue';
import StepsAgainst from './StepsAgainst.vue';
import { besideItsSteps, linesAgainst, mustBeDone, stepsAgainst } from '../../../lib/enterprise/written.js';
import { directionOf, inOneLine } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** As the server sends a version, or as somebody is writing it. */
    version: { type: Object, required: true },
    now: { type: Object, required: true },
    /** How the version in force was followed: said at the step it is about. */
    toldOf: { type: Function, default: () => null },
    tight: Boolean,
});
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
const clean = (text) => (text ?? '').trim();
const paperOf = ({ paper }) => (paper ? paper.title ?? word('paperClosed') : null);
const others = computed(() => [
    ['title', word('title'), clean(props.version.title), clean(props.now.title)], ['summary', word('summary'), clean(props.version.summary), clean(props.now.summary)], ['paper', word('paper'), paperOf(props.version), paperOf(props.now)],
].filter(([, , is, was]) => (is || null) !== (was || null)).map(([key, label, is, was]) => ({ key, label, is: is || null, was: was || null })));
const steps = computed(() => stepsAgainst(props.version.steps, props.now.steps, ['activity', 'is_must']));
const lineOf = (step) => inOneLine([mustBeDone(step) ? null : word('maySkip'), step.activity ? `${word('activity')}: ${step.activity}` : null], locale.value);
const isAsBefore = computed(() => steps.value.every(({ how }) => how === null));
/** Of its words only the lines that differ: a text may be long, and its steps are told above. */
const lines = computed(() => {
    const [is, was] = [besideItsSteps(props.version).text, besideItsSteps(props.now).text];
    const { come, gone } = linesAgainst(is, was);

    return [...come.map((text) => ({ text, how: 'come' })), ...gone.map((text) => ({ text, how: 'gone' }))];
});
const isNothing = computed(() => isAsBefore.value && lines.value.length === 0 && others.value.length === 0);
</script>

<template>
  <div class="other" :class="{ 'is-tight': tight, 'has-words': !tight && others.length + lines.length > 0 }">
    <p v-if="isNothing" class="other__same">{{ word('allAsBefore') }}</p>
    <dl v-if="others.length > 0" class="other__words">
      <div v-for="one in others" :key="one.key"><dt>{{ one.label }}</dt><dd><bdi>{{ one.is ?? word('leftEmpty') }}</bdi></dd><dd v-if="one.was" class="other__was">{{ word('heldBefore', { span: '' }) }}<s :dir="directionOf(one.was, locale)">{{ one.was }}</s></dd></div>
    </dl>
    <div v-if="!isNothing || tight" class="other__steps">
      <p v-if="isAsBefore && steps.length > 0 && !tight">{{ word('stepsOptional') }}: {{ word('asBefore') }}</p>
      <StepsAgainst v-else-if="steps.length > 0" :rows="steps" :line-of="lineOf" :told-of="toldOf" :tight="tight" />
      <ul v-if="lines.length > 0" class="other__lines">
        <li v-for="line in lines" :key="`${line.how}-${line.text}`" :class="line.how === 'come' ? 'hue-teal' : 'hue-coral'">
          <component :is="line.how === 'gone' ? 's' : 'bdi'" :dir="directionOf(line.text, locale)">{{ line.text }}</component><span>{{ word(line.how === 'come' ? 'lineNew' : 'lineGone') }}</span>
        </li>
      </ul>
    </div>
  </div>
</template>

<style scoped>
.other { display: grid; gap: var(--space-4) var(--space-6); align-items: start; }
.other p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.other__words { display: grid; gap: var(--space-4); margin: 0; }
.other__words dt { font-size: var(--type-1); color: var(--text-2); }
.other__words dd { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); overflow-wrap: anywhere; }
.other__words .other__was { font-size: var(--type-1); font-weight: 400; color: var(--text-2); }
.other__lines { display: grid; gap: var(--space-2); margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); }
.other__lines li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); overflow-wrap: anywhere; }
.other__lines s { color: var(--text-2); }
.other__lines span { font-size: var(--type-1); font-weight: var(--weight-name); color: var(--hue-ink); }
.is-tight .other__lines li { grid-template-columns: minmax(0, 1fr); }
@media (min-width: 901px) { .has-words { grid-template-columns: minmax(0, 4fr) minmax(0, 8fr); } }
</style>
