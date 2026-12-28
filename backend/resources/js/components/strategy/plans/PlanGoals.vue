<script setup>
/* The objectives of a plan and how they stand, with the forms of a draft and the count somebody notes for what no book tells. */
import CenterRegion from '../CenterRegion.vue';
import GoalLines from './GoalLines.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { computed } from 'vue';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({
    plan: { type: Object, required: true },
    forms: { type: Object, required: true },
    writes: { type: Boolean, default: false },
    /** Whether a count can be noted: the version in force, by who prepares plans. */
    notes: { type: Boolean, default: false },
    turn: { type: Number, default: 0 },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.goals.${key}`, values);
const version = computed(() => props.plan.version);
const read = useStrategyResource((ask) => ask(`/plans/${props.plan.id}/scorecard`, { version: version.value.version }), { also: () => [props.plan.id, version.value.version, version.value.revision, props.turn] });
const themes = computed(() => version.value.themes.map((one) => ({ key: one.key, name: one.name, quote: one.why, state: one.priority ? t(`strategy.plans.form.priorities.${one.priority}`) : null, tone: one.priority <= 2 ? 'info' : 'neutral' })));
const opening = (name) => props.forms.dialog.opening.value === name;
</script>

<template>
  <div class="plan-goals">
    <CenterRegion :title="word('themes')" :is-empty="() => themes.length === 0" :empty="word('noThemes')">
      <template v-if="writes" #actions><UiButton size="sm" @click="forms.themes()">{{ word('changeThemes') }}</UiButton></template>
      <RowList :rows="themes" />
    </CenterRegion>
    <CenterRegion :title="word('title')" :subtitle="sentenceOf(read.data.value?.data.note, locale)" :resource="read" :is-empty="() => version.objectives.length === 0" :empty="word('none')" :withheld="(answer) => answer.data.withheld">
      <template v-if="writes" #actions><UiButton size="sm" :loading="opening('objective')" @click="forms.objective()">{{ t('strategy.plans.form.objectiveAdd') }}</UiButton></template>
      <GoalLines :objectives="version.objectives" :themes="version.themes" :scorecard="read.data.value.data" :evidence-at="(line) => `/plans/${plan.id}/evidence?key=${line.key}&version=${version.version}`">
        <template v-if="writes" #acts="{ objective }">
          <UiButton size="sm" :loading="opening('result')" :aria-label="`${t('strategy.plans.form.resultAdd')}: ${objective.name}`" @click="forms.keyResult(objective)">{{ t('strategy.plans.form.resultAdd') }}</UiButton>
          <UiButton size="sm" variant="ghost" :aria-label="`${word('change')}: ${objective.name}`" @click="forms.objective(objective)">{{ word('change') }}</UiButton>
          <UiButton size="sm" variant="ghost" :aria-label="`${word('drop')}: ${objective.name}`" @click="forms.dropObjective(objective)">{{ word('drop') }}</UiButton>
        </template>
        <template v-if="writes || notes" #line="{ line, objective }">
          <UiButton v-if="notes && line.measure === 'counted'" size="sm" variant="ghost" :aria-label="`${word('count')}: ${line.name}`" @click="forms.count(line)">{{ word('count') }}</UiButton>
          <template v-if="writes">
            <UiButton size="sm" variant="ghost" :aria-label="`${word('change')}: ${line.name}`" @click="forms.keyResult(objective, objective.key_results.find((one) => one.key === line.key))">{{ word('change') }}</UiButton>
            <UiButton size="sm" variant="ghost" :aria-label="`${word('drop')}: ${line.name}`" @click="forms.dropResult(objective, line)">{{ word('drop') }}</UiButton>
          </template>
        </template>
      </GoalLines>
    </CenterRegion>
  </div>
</template>

<style scoped>
.plan-goals { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
</style>
