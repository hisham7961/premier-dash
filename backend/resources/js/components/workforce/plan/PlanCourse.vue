<script setup>
/*
 * Who does a plan, drawn the way the page is read, as `PlanSteps` under it: what begins at once, what comes after that, and at the end whoever joins it. A face a part;
 * a part nobody has is an open ring. The parts themselves, with what waits for what, are read in `PlanSteps`.
 */
import { computed } from 'vue';
import WhoFace from '../shared/WhoFace.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ plan: { type: Object, required: true }, label: { type: String, required: true } });

const { t } = useI18n();
const word = (key) => t(`workforce.chief.plan.${key}`);
const waves = computed(() => [...new Set(props.plan.steps.map(({ at }) => at))].sort((one, other) => one - other).map((at, place) => ({
    at, name: word(place === 0 ? 'now' : 'then'), steps: props.plan.steps.filter((step) => step.at === at),
})));
</script>

<template>
  <div class="course" role="img" :aria-label="label">
    <div v-for="wave in waves" :key="wave.at" class="course__wave">
      <span v-for="step in wave.steps" :key="step.key" class="course__one" :class="{ 'course__one--open': !step.who }"><WhoFace v-if="step.who" :who="step.who" :size="36" /></span>
    </div>
    <div v-if="plan.chief" class="course__wave"><span class="course__one"><WhoFace :who="plan.chief" :size="44" /></span></div>
  </div>
</template>

<style scoped>
.course { display: flex; align-items: center; justify-self: start; gap: var(--space-5); min-width: 0; }
.course__wave { position: relative; display: flex; flex-wrap: wrap; align-content: center; justify-content: center; gap: var(--space-1); min-width: 0; }
.course__wave + .course__wave::before { content: ''; position: absolute; inset-inline-end: calc(100% + var(--space-1)); inset-block-start: 50%; inline-size: calc(var(--space-5) - var(--space-2)); border-block-start: 2px solid currentcolor; }
.course__one { display: grid; place-items: center; flex: none; min-inline-size: 36px; min-block-size: 36px; }
.course__one--open { inline-size: 36px; block-size: 36px; border: 2px dashed currentcolor; border-radius: var(--corner-pill); }
</style>
