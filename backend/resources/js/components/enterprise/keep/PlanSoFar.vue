<script setup>
/*
 * How far a plan for a day something is gone has come: written, approved by a second person, tried. Each step is a piece of one band, whole where
 * it is done and a dashed outline where it is not. The sentence beside it says the same, so the band is for the eye alone. It takes the ink of
 * the block it stands on.
 */
import { computed } from 'vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ /** A plan as the list tells it. */ plan: { type: Object, required: true }, /** Whether the steps are called by name under the band: once for several. */ named: Boolean });
const { t } = useI18n();
const steps = computed(() => [
    { key: 'written', name: t('enterprise.keep.planSteps.written'), isDone: props.plan.version !== null || props.plan.waits || props.plan.has_draft },
    { key: 'agreed', name: t('enterprise.keep.planSteps.agreed'), isDone: props.plan.version !== null },
    { key: 'tried', name: t('enterprise.keep.planSteps.tried'), isDone: props.plan.is_tried === true },
]);
</script>

<template>
  <span class="far" aria-hidden="true"><span v-for="step in steps" :key="step.key" class="far__step" :class="{ 'is-done': step.isDone }"><i /><small v-if="named">{{ step.name }}</small></span></span>
</template>

<style scoped>
.far { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--space-1); margin-block: var(--space-2); }
.far__step { display: grid; gap: var(--space-1); align-content: start; }
.far i { display: block; block-size: 10px; border: 1.5px dashed currentcolor; border-radius: var(--corner-mark); }
.far .is-done i { border-style: solid; background: currentcolor; }
.far small { font-size: var(--type-0); line-height: var(--leading-head); }
</style>
