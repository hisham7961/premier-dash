<script setup>
/* What is done about a decision and what came of it: work, the plan it hangs on, the outcome against what was agreed, and what was learned. */
import { computed } from 'vue';
import WorkBehind from '../../workforce/shared/WorkBehind.vue';
import CenterRegion from '../CenterRegion.vue';
import LessonRows from './LessonRows.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import OutcomeFacts from './OutcomeFacts.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import WorkRows from './WorkRows.vue';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true }, mayPrepare: { type: Boolean, default: false } });
const emit = defineEmits(['ask', 'done']);
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.board.work.${key}`, values);

const isOver = computed(() => ['closed', 'outcome_measured'].includes(props.one.state));
const mayTell = computed(() => props.mayPrepare && props.one.state === 'closed' && props.one.may_become.includes('outcome_measured') && props.one.began_on && props.one.version?.measure);
const nameOf = (value) => (typeof value === 'string' ? value : value ? saidIn(value, locale.value) ?? sentenceOf(value, locale.value) : null);
const plans = computed(() => props.one.plans.map((plan, index) => ({ key: `${plan.plan_id}/${index}`, name: nameOf(plan.plan), to: plan.link, about: [nameOf(plan.name), plan.role ? word(`roles.${plan.role}`) : null] })));
</script>

<template>
  <CenterRegion :title="word('tasks')" :subtitle="word('tasksNote')">
    <template v-if="mayPrepare && !isOver" #actions><UiButton size="sm" @click="emit('ask', 'task')">{{ t('strategy.board.form.task') }}</UiButton></template>
    <WorkRows :tasks="one.tasks ?? []" :empty="word('noTasks')" />
    <WorkBehind :tasks="one.tasks ?? []" />
  </CenterRegion>
  <CenterRegion v-if="plans.length > 0" :title="word('plans')"><RowList :rows="plans" /></CenterRegion>
  <CenterRegion :title="word('outcome')" :subtitle="word('outcomeNote')" :withheld="one.outcomes_withheld > 0">
    <template v-if="mayTell" #actions><UiButton size="sm" @click="emit('ask', 'outcome')">{{ t('strategy.board.form.outcome') }}</UiButton></template>
    <OutcomeFacts v-for="(outcome, index) in one.outcomes" :key="index" class="each" :outcome="outcome" />
    <NothingYet v-if="one.outcomes.length === 0 && !(one.outcomes_withheld > 0)" :text="sentenceOf(one.waits_for, locale) ?? word(isOver ? 'notMeasured' : 'notOver')" />
  </CenterRegion>
  <CenterRegion :title="word('lessons')" :subtitle="word('lessonsNote')">
    <template v-if="mayPrepare && isOver" #actions><UiButton size="sm" @click="emit('ask', 'lesson')">{{ t('strategy.board.form.lesson') }}</UiButton></template>
    <LessonRows :lessons="one.lessons" :empty="word('noLessons')" @done="emit('done')" />
    <OpenableLink v-if="isOver" class="keep" :to="`/workforce/lessons?decision=${one.id}`">{{ t('workforce.academy.lessons.fromDecision') }}</OpenableLink>
  </CenterRegion>
</template>

<style scoped>
.keep { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.each + .each { margin-block-start: var(--space-4); padding-block-start: var(--space-5); border-block-start: 1px solid var(--border); }
</style>
