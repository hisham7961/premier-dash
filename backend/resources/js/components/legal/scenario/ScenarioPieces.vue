<script setup>
/*
 * The pieces that stand round the answer of a scenario, in the order the page takes them (`names`): what the rules still ask,
 * whether it is the plan, what was supposed, and what nobody has stated yet.
 */
import { computed } from 'vue';
import NoteLine from '../../ui/NoteLine.vue';
import PlanStanding from './PlanStanding.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { formatList } from '../../../lib/format.js';
import { inLanguage, nameIn } from '../../../lib/legalRisk.js';
import { questionInWords } from '../../../lib/legalScenario.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Of `questions`, `plan`, `supposed`, `unknown`. */
    names: { type: Array, required: true },
    /** The one of them that stands on the signal. */
    signal: { type: String, default: null },
    scenario: { type: Object, required: true },
    questions: { type: Array, default: () => [] },
    facts: { type: Array, default: () => [] },
    taken: { type: Array, default: () => [] },
    unknown: { type: Array, default: () => [] },
    mayEdit: { type: Boolean, default: false },
    /** What may be done with the question: `change`, `copy`, `instead`. */
    acts: { type: Object, default: () => ({}) },
    wide: { type: Object, default: () => ({}) },
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['do', 'changed', 'removed']);

const { t, locale } = useI18n();
const words = (row, key) => inLanguage(locale.value, row[key], row[`${key}_ar`]);
const rulesOf = (one) => formatList(one.asked_by.map((rule) => nameIn(words(rule, 'title') ?? rule.rule_key)), locale.value);
const groundOf = (name, hue) => (props.signal === name ? { rank: 'signal' } : { hue });
const width = computed(() => (name) => props.wide[name] ?? 4);
</script>

<template>
  <template v-for="name in names" :key="name">
    <Tile v-if="name === 'questions'" v-bind="groundOf(name, 'graphite')" :title="t('legal.scenario.openQuestions')" :wide="width(name)" :grips="grips">
      <p class="note">{{ t('legal.scenario.openQuestionsNote') }}</p>
      <ul class="asked">
        <li v-for="one in questions" :key="one.input"><b>{{ questionInWords(one, { t, locale }) }}</b><span>{{ isolateFigures(t('legal.scenario.askedBy', { rules: rulesOf(one) })) }}</span></li>
      </ul>
      <div v-if="signal === name" class="acts"><UiButton variant="primary" @click="$emit('do', 'answer')">{{ t('legal.scenario.answer.title') }}</UiButton></div>
    </Tile>

    <PlanStanding v-else-if="name === 'plan'" :scenario="scenario" :may-write="mayEdit" :on-signal="signal === name" :wide="width(name)" :grips="grips" @changed="$emit('changed')" @removed="$emit('removed')" />

    <Tile v-else-if="name === 'supposed'" hue="sky" :title="t('legal.scenario.different.asSupposed')" :wide="width(name)" :grips="grips">
      <dl class="facts">
        <div v-for="fact in facts.filter(({ value }) => value)" :key="fact.key"><dt>{{ isolateFigures(fact.label) }}</dt><dd>{{ isolateFigures(fact.value) }}</dd></div>
      </dl>
      <NoteLine v-if="taken.length > 0" class="taken" :notes="taken" />
      <div v-if="acts.change || acts.copy || acts.instead" class="acts">
        <UiButton v-if="acts.change" variant="secondary" @click="$emit('do', 'change')">{{ t('legal.scenario.form.change') }}</UiButton>
        <UiButton v-if="acts.copy" :variant="acts.change ? 'ghost' : 'secondary'" @click="$emit('do', 'copy')">{{ acts.copy }}</UiButton>
        <UiButton v-if="acts.instead" variant="ghost" @click="$emit('do', 'answer')">{{ t('legal.scenario.answer.instead') }}</UiButton>
      </div>
    </Tile>

    <Tile v-else-if="name === 'unknown'" hue="amber" :title="t('legal.scenario.effect.unknown')" :wide="width(name)" :grips="grips">
      <ul class="missing"><li v-for="one in unknown" :key="one.key">{{ isolateFigures(one.about.join(' ')) }}</li></ul>
      <p class="note">{{ t('legal.scenario.effect.unknownNote') }}</p>
    </Tile>
  </template>
</template>

<style scoped>
.note { max-width: 52ch; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.asked { display: grid; gap: var(--space-3); margin: var(--space-4) 0 0; padding: 0; list-style: none; }
.asked li { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.asked b { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
.facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr)); gap: var(--space-4) var(--space-5); margin: 0; }
.facts dt { font-size: var(--type-1); line-height: var(--leading-body); }
.facts dd { margin: var(--space-1) 0 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.taken { margin-block-start: var(--space-4); color: inherit; }
.missing { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); gap: var(--space-2) var(--space-6); margin: 0 0 var(--space-4); padding: 0; list-style: none; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
</style>
