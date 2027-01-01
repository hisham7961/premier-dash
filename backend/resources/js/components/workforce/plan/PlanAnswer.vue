<script setup>
/*
 * What the Chief of Staff answers to a request, beside it: the one thing it still has to know, or the plan in short with whoever does it and
 * the way to ask for it, or why it cannot begin like this. It stands on the signal where the next word is the reader's.
 */
import { computed } from 'vue';
import KeepPart from './KeepPart.vue';
import PlanCourse from './PlanCourse.vue';
import QuestionPart from './QuestionPart.vue';
import SaidLines from '../../strategy/SaidLines.vue';
import Tile from '../../layout/Tile.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { formatFacts } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    plan: { type: Object, required: true },
    /** The words it was made of and what was settled beside them. */
    request: { type: String, required: true },
    known: { type: Object, required: true },
    /** The request is another one by now, or a new plan is on its way. */
    held: { type: Boolean, default: false },
    /** Those words are the reader's to send now, and nothing of this piece is. */
    past: { type: Boolean, default: false },
    answer: { type: Function, required: true },
    grips: { type: Object, default: () => ({}) },
});

const { t, tn, locale } = useI18n();
const word = (key) => t(`workforce.chief.${key}`);
const say = (one) => isolateFigures(inLocale(one, 'text', locale.value));
const title = computed(() => word(props.plan.question ? 'question.title' : props.plan.can_begin ? 'keep.title' : 'plan.cannot'));
const look = computed(() => (!props.past && (props.plan.question || props.plan.can_begin) ? { rank: 'signal' } : {}));
const people = computed(() => new Set(props.plan.steps.map(({ who }) => who?.id).filter(Boolean)).size);
const inShort = computed(() => formatFacts([
    tn('workforce.chief.plan.parts', props.plan.steps.length), people.value > 0 ? tn('workforce.chief.plan.people', people.value) : null,
].filter(Boolean), locale.value));
const gaps = computed(() => props.plan.missing.length);
</script>

<template>
  <Tile v-bind="look" :wide="12" :title="title" :grips="grips">
    <SaidLines v-if="plan.question && plan.problems.length > 0" tone="danger" :said="plan.problems" />
    <QuestionPart v-if="plan.question" :question="plan.question" may :send="answer" />
    <div v-else class="answers">
      <SaidLines v-if="plan.problems.length > 0" tone="danger" :said="plan.problems" />
      <template v-if="plan.steps.length > 0">
        <p class="answers__short">{{ isolateFigures(inShort) }}</p>
        <PlanCourse :plan="plan" :label="inShort" />
        <p><strong>{{ word('terms.cost') }}</strong> {{ say(plan.cost) }}</p>
        <p v-if="gaps > 0">{{ isolateFigures(tn('workforce.chief.missing.parts', gaps)) }}</p>
      </template>
      <KeepPart v-if="plan.can_begin" class="answers__keep" :request="request" :known="known" :held="held" />
    </div>
  </Tile>
</template>

<style scoped>
.answers { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); align-content: start; flex: 1 1 auto; }
.answers p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.answers .answers__short { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.answers strong { display: block; font-weight: var(--weight-name); }
.answers__keep { margin-block-start: var(--space-2); }
</style>
