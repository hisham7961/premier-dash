<script setup>
/* The parts of a plan with what waits for what, side by side where there is room and under one another where not. */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StepCard from './StepCard.vue';
import StepGraph from '../../StepGraph.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { graphOf } from '../../../lib/workforce/plans.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A plan as the server sends one. */
    plan: { type: Object, required: true },
    /** The way to the joined result, where there is one that is open to this reader. */
    result: { type: String, default: null },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.chief.plan.${key}`, values);
const graph = computed(() => graphOf(props.plan.steps));
const columns = computed(() => graph.value.columns.map((one, at) => ({ ...one, title: word(at === 0 ? 'now' : 'then') })));
const chief = computed(() => inLocale(props.plan.chief, 'name', locale.value));
const decides = computed(() => props.plan.understood.decides);
</script>

<template>
  <p v-if="plan.steps.length === 0" class="none">{{ word('noSteps') }}</p>
  <div v-else class="parts">
    <StepGraph v-if="columns.length > 0" v-slot="{ node }" :columns="columns" :edges="graph.edges" :label="word('graph')"><StepCard :step="node" :steps="plan.steps" /></StepGraph>
    <section v-if="graph.alone.length > 0">
      <p class="parts__title">{{ word(columns.length > 0 ? 'alone' : 'now') }}</p>
      <ul class="parts__alone"><li v-for="one in graph.alone" :key="one.key"><StepCard :step="one" :steps="plan.steps" /></li></ul>
    </section>
    <section>
      <p class="parts__title">{{ word('last') }}</p>
      <article class="joined">
        <h3>{{ word('joined') }}</h3>
        <p>{{ isolateFigures(chief ? word('joinedBy', { name: asWritten(chief) }) : word('joinedByNobody')) }} {{ inLocale(decides, 'text', locale) }}.</p>
        <OpenableLink v-if="result" class="joined__way" :to="result">{{ word('result') }}</OpenableLink>
      </article>
    </section>
  </div>
</template>

<style scoped>
.none { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.parts__title { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text-muted); }
.parts__alone { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(232px, 100%), 1fr)); gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.parts__alone > li { display: grid; min-width: 0; }
.joined { display: grid; justify-items: start; gap: var(--space-2); padding: var(--space-3) var(--space-4); background: var(--surface-sunken); border: 1px solid var(--border-strong); border-radius: var(--radius-md); }
.joined h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.joined p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.joined__way { display: inline-flex; align-items: center; min-height: 32px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
