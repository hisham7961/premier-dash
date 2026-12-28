<script setup>
/* A plan before it begins, whole: what was understood, what it may cost and will not do, who does what and what waits for what, and what is missing. */
import { computed } from 'vue';
import MissingPart from './MissingPart.vue';
import PlanSteps from './PlanSteps.vue';
import SaidLines from '../../strategy/SaidLines.vue';
import TermsPart from './TermsPart.vue';
import UnderstoodPart from './UnderstoodPart.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { isolateFigures } from '../../figureText.js';
import { formatFacts } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    plan: { type: Object, required: true },
    title: { type: String, default: null },
    /** Whether its reader may settle what is missing here. */
    may: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
});
defineEmits(['settle']);

const { t, tn, locale } = useI18n();
const word = (key) => t(`workforce.chief.${key}`);
const people = computed(() => new Set(props.plan.steps.map(({ who }) => who?.id).filter(Boolean)).size);
const inShort = computed(() => (props.plan.steps.length === 0 ? null : formatFacts([
    tn('workforce.chief.plan.parts', props.plan.steps.length), people.value > 0 ? tn('workforce.chief.plan.people', people.value) : null,
].filter(Boolean), locale.value)));
</script>

<template>
  <div class="plan">
    <SaidLines v-if="plan.problems.length > 0" tone="danger" :title="word('plan.cannot')" :said="plan.problems" />
    <div class="plan__beside">
      <WorkforceRegion v-if="plan.understood.purpose || plan.understood.outside.length > 0" :title="word('understood.title')">
        <UnderstoodPart :plan="plan" />
        <slot name="correct" />
      </WorkforceRegion>
      <WorkforceRegion v-if="plan.steps.length > 0" :title="word('terms.title')"><TermsPart :plan="plan" /></WorkforceRegion>
    </div>
    <WorkforceRegion v-if="plan.steps.length > 0" :title="title ?? word('plan.title')" :subtitle="inShort ? isolateFigures(inShort) : null"><PlanSteps :plan="plan" /></WorkforceRegion>
    <WorkforceRegion v-if="plan.steps.length > 0" :title="word('missing.title')"><MissingPart :plan="plan" :may="may" :busy="busy" @settle="$emit('settle', $event)" /></WorkforceRegion>
  </div>
</template>

<style scoped>
.plan, .plan__beside { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); align-content: start; }
@media (min-width: 1000px) { .plan__beside { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-6); } }
</style>
