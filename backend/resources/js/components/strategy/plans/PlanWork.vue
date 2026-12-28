<script setup>
/* The work of a plan on its months and in its order, with what can be written on a draft and what is noted once it is in force. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import RoadmapBars from './RoadmapBars.vue';
import UiButton from '../../UiButton.vue';
import WorkLines from './WorkLines.vue';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({
    plan: { type: Object, required: true },
    forms: { type: Object, required: true },
    writes: { type: Boolean, default: false },
    notes: { type: Boolean, default: false },
    /** Whether a task can be given for a piece of work. */
    gives: { type: Boolean, default: false },
    turn: { type: Number, default: 0 },
});

const { t } = useI18n();
const word = (key, values) => t(`strategy.plans.work.${key}`, values);
const version = computed(() => props.plan.version);
const read = useStrategyResource((ask) => ask(`/plans/${props.plan.id}/roadmap`, { version: version.value.version }), { also: () => [props.plan.id, version.value.version, version.value.revision, props.turn] });
const opening = (name) => props.forms.dialog.opening.value === name;
/** The form changes what the version says. The roadmap adds what became of it since. */
const written = (line) => version.value.initiatives.find(({ key }) => key === line.key);
/** The version holds the whole of a calculation, with what each lever would change. The roadmap has its cases alone. */
const lines = computed(() => (read.data.value?.data.lines ?? []).map((one) => ({ ...one, figures: written(one)?.figures ?? one.figures })));
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('subtitle')" :resource="read" :is-empty="() => lines.length === 0" :empty="word('none')" :withheld="(answer) => answer.data.withheld">
    <template v-if="writes" #actions><UiButton size="sm" :loading="opening('initiative')" @click="forms.initiative()">{{ t('strategy.plans.form.workAdd') }}</UiButton></template>
    <div class="plan-work">
      <RoadmapBars :lines="lines" :today="read.data.value.data.today" />
      <WorkLines :lines="lines" :themes="version.themes" :objectives="version.objectives" :note="notes ? forms.step : null">
        <template v-if="writes || notes || gives" #acts="{ line }">
          <UiButton v-if="notes" size="sm" variant="ghost" :aria-label="`${word('noteStep')}: ${line.name}`" @click="forms.step(line)">{{ word('noteStep') }}</UiButton>
          <UiButton v-if="gives" size="sm" variant="ghost" :aria-label="`${word('giveTask')}: ${line.name}`" @click="forms.task(line)">{{ word('giveTask') }}</UiButton>
          <template v-if="writes">
            <UiButton size="sm" variant="ghost" :aria-label="`${word('change')}: ${line.name}`" @click="forms.initiative(written(line))">{{ word('change') }}</UiButton>
            <UiButton v-if="!line.money_is_withheld" size="sm" variant="ghost" :aria-label="`${word('calculate')}: ${line.name}`" @click="forms.project(written(line))">{{ word('calculate') }}</UiButton>
            <UiButton size="sm" variant="ghost" :aria-label="`${word('drop')}: ${line.name}`" @click="forms.dropInitiative(line)">{{ word('drop') }}</UiButton>
          </template>
        </template>
      </WorkLines>
    </div>
  </CenterRegion>
</template>

<style scoped>
.plan-work { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
</style>
