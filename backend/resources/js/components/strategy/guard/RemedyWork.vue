<script setup>
/* The ways that were chosen against an incident: the step each is at, who does it, what can be done now, and what came of it. */
import { computed } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import CenterRegion from '../CenterRegion.vue';
import DecisionBar from '../DecisionBar.vue';
import FactList from '../../legal/FactList.vue';
import RemedyResult from './RemedyResult.vue';
import StageBar from '../StageBar.vue';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { stepsOf, stoppedAt } from '../../../lib/strategy/guard.js';
import { useGuardAct } from '../../../composables/useGuardAct.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ remedies: { type: Array, required: true } });
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const { center, mayPrepare } = useGuardAct();
const word = (key, values) => t(`strategy.guard.work.${key}`, values);
const day = (value) => (value ? formatDate(value, locale.value) : null);

function actsOf({ state }) {
    if (!mayPrepare.value) return [];
    const note = (label) => ({ key: 'note', type: 'long', label: word(label), required: true });

    return [
        state === 'approved' && { key: 'start', label: word('start'), main: true, said: word('started') },
        state === 'underway' && { key: 'done', label: word('done'), main: true, said: word('doneSaid'), fields: [{ key: 'on', type: 'date', label: word('doneOn'), required: true }, note('doneNote')] },
        ['waiting', 'approved', 'underway'].includes(state) && { key: 'drop', label: word('drop'), danger: true, said: word('dropped'), fields: [note('dropNote')] },
    ].filter(Boolean);
}
const listed = computed(() => props.remedies.map((one) => ({
    ...one, at: stoppedAt(one) ?? one.state, isStopped: stoppedAt(one) !== null,
    steps: stepsOf(one).map((key) => ({ key, label: word(`steps.${key}`) })), acts: actsOf(one),
    approval: one.state === 'waiting' ? { id: one.approval_id, status: 'pending', may_decide: false } : null,
    facts: [
        { key: 'because', label: word('because'), value: one.because },
        { key: 'holder', label: word('holder'), value: one.holder?.name },
        { key: 'due', label: word('due'), value: one.done_on ? null : day(one.due_on), sentence: true },
        { key: 'done', label: word('doneAt'), value: day(one.done_on), sentence: true, note: one.done_note },
        { key: 'measure', label: word('measureOn'), value: one.measure === null && one.done_on ? word('notMeasured') : one.result ? null : day(one.measure_on), sentence: true, note: sentenceOf(one.waits_for, locale.value) },
    ],
})));
</script>

<template>
  <CenterRegion :title="word('title')">
    <article v-for="one in listed" :key="one.id" class="work">
      <h3>{{ sentenceOf(one.name, locale) }}</h3>
      <AlertBanner v-if="one.is_late" :body="t('strategy.guard.remedies.lateSince', { day: day(one.due_on) })" />
      <StageBar :steps="one.steps" :at="one.at" :stopped="one.isStopped" />
      <FactList :facts="one.facts" />
      <RemedyResult v-if="one.result" :result="one.result" :measure="one.measure" />
      <DecisionBar :acts="one.acts" :act="(key, body) => center.post(`/guard/remedies/${one.id}/${key}`, body)" :approval="one.approval" @done="emit('done')" />
    </article>
  </CenterRegion>
</template>

<style scoped>
.work { display: grid; gap: var(--space-3); padding: var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.work + .work { margin-block-start: var(--space-3); }
.work h3 { margin: 0; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); }
</style>
