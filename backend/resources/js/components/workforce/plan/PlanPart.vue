<script setup>
/*
 * A plan before it begins: who does what and what waits for what, drawn large on the piece that leads; beside it what the page says of it in `says`, and what
 * is missing with whoever could do it, or that nothing is, at the foot of the drawing; under them what was understood, its limits and what it will not do.
 */
import { computed } from 'vue';
import Gripping from '../../layout/Gripping.vue';
import MissingPart from './MissingPart.vue';
import PlanSteps from './PlanSteps.vue';
import SaidLines from '../../strategy/SaidLines.vue';
import TermsPart from './TermsPart.vue';
import Tile from '../../layout/Tile.vue';
import UnderstoodPart from './UnderstoodPart.vue';
import { isolateFigures } from '../../figureText.js';
import { formatFacts } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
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
const inShort = computed(() => formatFacts([
    tn('workforce.chief.plan.parts', props.plan.steps.length), people.value > 0 ? tn('workforce.chief.plan.people', people.value) : null,
].filter(Boolean), locale.value));
const hasSteps = computed(() => props.plan.steps.length > 0);
const hasGaps = computed(() => props.plan.missing.length > 0);
const isUnderstood = computed(() => Boolean(props.plan.understood.purpose) || props.plan.understood.outside.length > 0);
</script>

<template>
  <div class="plan">
    <SaidLines v-if="plan.problems.length > 0" tone="danger" :title="word('plan.cannot')" :said="plan.problems" />
    <Gripping v-if="hasSteps" form="step" stacked>
      <template #lead="{ grips }">
        <Tile rank="lead" :title="title ?? word('plan.title')" :grips="grips">
          <div class="plan__course"><p class="plan__short">{{ isolateFigures(inShort) }}</p><PlanSteps :plan="plan" /><p v-if="!hasGaps" class="plan__whole">{{ word('missing.none') }}</p></div>
        </Tile>
      </template>
      <template #beside="{ grips }">
        <slot name="says" :grips="grips"><Tile hue="graphite" :title="word('terms.cost')" :grips="grips"><p class="plan__cost">{{ isolateFigures(inLocale(plan.cost, 'text', locale)) }}</p></Tile></slot>
      </template>
      <Tile v-if="hasGaps" :title="word('missing.title')"><MissingPart :plan="plan" :may="may" :busy="busy" @settle="$emit('settle', $event)" /></Tile>
    </Gripping>
    <div class="plan__under">
      <Tile v-if="isUnderstood" :title="word('understood.title')"><UnderstoodPart :plan="plan" :rest="hasSteps" /><slot name="correct" /></Tile>
      <Tile v-if="hasSteps" :title="word('terms.limits')"><TermsPart :plan="plan" rest /></Tile>
    </div>
  </div>
</template>

<style scoped>
.plan { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); align-content: start; }
.plan__course { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); grid-template-rows: auto 1fr auto; flex: 1 1 auto; }
.plan__short, .plan__cost { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.plan__whole { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.plan__short { max-inline-size: 24ch; }
.plan__under { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr)); gap: var(--space-2); }
.plan__under > * { grid-column: auto; }
</style>
