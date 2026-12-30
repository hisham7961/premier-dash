<script setup>
/* The ways that were chosen against an incident: the step each is at, who does it, what can be done now, and what came of it. */
import { computed } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import CenterRegion from '../CenterRegion.vue';
import DecisionBar from '../DecisionBar.vue';
import RemedyResult from './RemedyResult.vue';
import StageBar from '../StageBar.vue';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { stepsOf, stoppedAt } from '../../../lib/strategy/guard.js';
import { workActs } from '../../../lib/strategy/remedyActs.js';
import { useGuardAct } from '../../../composables/useGuardAct.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    remedies: { type: Array, required: true },
    /** The number of the one whose next step stands on lime above. */
    told: { type: Number, default: null },
});
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const { center, mayPrepare } = useGuardAct();
const word = (key, values) => t(`strategy.guard.work.${key}`, values);
const day = (value) => (value ? formatDate(value, locale.value) : null);

const listed = computed(() => props.remedies.map((one) => ({
    ...one, at: stoppedAt(one) ?? one.state, isStopped: stoppedAt(one) !== null,
    steps: stepsOf(one).map((key) => ({ key, label: word(`steps.${key}`) })), acts: workActs(one, t, mayPrepare.value).filter(({ main }) => !main || one.id !== props.told),
    approval: one.state === 'waiting' ? { id: one.approval_id, status: 'pending', may_decide: false } : null,
    facts: [
        { key: 'because', label: word('because'), value: one.because },
        { key: 'holder', label: word('holder'), value: one.holder?.name },
        { key: 'due', label: word('due'), value: one.done_on ? null : day(one.due_on) },
        { key: 'done', label: word('doneAt'), value: day(one.done_on), note: one.done_note },
        { key: 'measure', label: word('measureOn'), value: one.measure === null && one.done_on ? word('notMeasured') : one.result ? null : day(one.measure_on), note: sentenceOf(one.waits_for, locale.value) },
    ].filter(({ value, note }) => value || note),
})));
</script>

<template>
  <CenterRegion :title="word('title')">
    <article v-for="one in listed" :key="one.id" class="work">
      <div class="work__what">
        <h3>{{ sentenceOf(one.name, locale) }}</h3>
        <dl><div v-for="fact in one.facts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi v-if="fact.value">{{ fact.value }}</bdi><small v-if="fact.note">{{ isolateFigures(fact.note) }}</small></dd></div></dl>
        <DecisionBar :acts="one.acts" :act="(key, body) => center.post(`/guard/remedies/${one.id}/${key}`, body)" :about="sentenceOf(one.name, locale)" :approval="one.approval" @done="emit('done')" />
      </div>
      <div class="work__way">
        <AlertBanner v-if="one.is_late" :body="t('strategy.guard.remedies.lateSince', { day: day(one.due_on) })" />
        <StageBar :steps="one.steps" :at="one.at" :stopped="one.isStopped" />
        <RemedyResult v-if="one.result" :result="one.result" :measure="one.measure" />
      </div>
    </article>
  </CenterRegion>
</template>

<style scoped>
.work { display: grid; gap: var(--space-4) var(--space-6); padding-block: var(--space-4); }
.work + .work { border-block-start: 1px solid var(--line); }
.work h3 { margin: 0 0 var(--space-2); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.work dl { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin: 0 0 var(--space-3); }
.work dt, .work small { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.work dd { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.work small { display: block; }
.work__way { display: grid; align-content: start; gap: var(--space-3); min-width: 0; }
@media (min-width: 900px) { .work { grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); } }
</style>
