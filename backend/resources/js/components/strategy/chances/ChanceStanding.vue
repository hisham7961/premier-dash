<script setup>
/*
 * Where an opportunity stands and what the next step asks. A step is offered once everything it asks is there;
 * until then what is still missing is listed. Done outside is marked by a person, with what shows it.
 */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import FactList from '../../legal/FactList.vue';
import RowList from '../../legal/RowList.vue';
import SaidLines from '../SaidLines.vue';
import StageBar from '../StageBar.vue';
import UiButton from '../../UiButton.vue';
import { ENDED, JOURNEY, journeyOf, labelOf, written } from '../../../lib/strategy/chances.js';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({ one: { type: Object, required: true }, choices: { type: Object, required: true } });
const emit = defineEmits(['ask', 'done']);
const { t, locale } = useI18n();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.chances.standing.${key}`, values);
const day = (value) => (value ? formatDate(value, locale.value) : null);

const journey = computed(() => journeyOf(props.one, props.one.stages, locale.value));
const isJoined = computed(() => props.one.joined_to !== null);
const lacks = ({ conditions }) => conditions.filter(({ is_met: isMet }) => isMet === false);
/** On from here: a step that needs no excuse. */
const onward = computed(() => props.one.next.filter((step) => !step.takes_a_reason && !step.takes_a_day));
/** Only of the nearest one: what those behind it ask is said when it is their turn. */
const asked = computed(() => (props.one.waits_for ? [] : onward.value.slice(0, 1)));
const conditionsOf = (step) => step.conditions.map((its) => ({ key: its.key, name: sentenceOf(its.said, locale.value), done: its.is_met === true, about: its.withheld ? [word('notShown')] : [] }));

const place = (stage) => JOURNEY.indexOf(stage);
const isBack = ({ to }) => place(to.value) >= 0 && place(to.value) < place(props.one.stage.value);
const back = computed(() => props.one.next.filter(isBack));

const because = (isNeeded) => ({ key: 'because', type: 'long', label: t(isNeeded ? 'strategy.parts.decision.reason' : 'strategy.chances.form.note'), required: isNeeded });
const fieldsOf = (step) => [
    ...(step.takes_a_day ? [{ key: 'deferred_until', type: 'date', label: word('until'), required: true }] : []),
    ...(step.takes_evidence ? [{ key: 'evidence', type: 'long', label: word('evidence'), hint: word('evidenceHint'), required: true }] : []),
    ...(step.to.value === 'in_progress' ? [{ key: 'person_id', type: 'choice', label: t('strategy.chances.form.person'), options: props.choices.people.value, required: true }, { key: 'due_on', type: 'date', label: word('due') }] : []),
    because(step.takes_a_reason),
];
const actOf = (step, index) => {
    const label = ENDED.includes(step.to.value) ? word(`end.${step.to.value}`) : ENDED.includes(props.one.stage.value) && step.to.value === 'qualify' ? word('again') : word('to', { stage: labelOf(step.to, locale.value) });

    return {
        key: step.to.value, label: step.takes_a_yes ? word('askForAYes') : label, main: index === 0 && !step.takes_a_reason && !step.takes_a_day, danger: ['rejected', 'abandoned'].includes(step.to.value),
        body: step.takes_a_yes ? word('yesNote') : step.takes_evidence ? word('doneNote') : null, fields: fieldsOf(step), said: step.takes_a_yes ? word('isAsked') : null,
    };
};
/** Money or a step outside, without going on to another stage. */
const mandate = computed(() => ({
    key: 'mandate', label: word('mandate'), body: word('mandateNote'), said: word('isAsked'),
    fields: [
        { key: 'budget', type: 'money', currency: 'currency', label: word('budget') },
        { key: 'is_outside', type: 'yes_no', label: word('outside'), hint: word('outsideHint') },
        { key: 'person_id', type: 'choice', label: t('strategy.chances.form.person'), options: props.choices.people.value, required: true },
        because(true),
    ],
}));
/** Every earlier stage is one act with a choice, and not a button each. */
const goBack = computed(() => ({
    key: 'back', label: word('back'), body: word('backNote'),
    fields: [{ key: 'to', type: 'choice', label: word('backTo'), required: true, options: back.value.map(({ to }) => ({ value: to.value, label: labelOf(to, locale.value) })) }, because(true)],
}));
const acts = computed(() => {
    if (!props.one.may.prepare) return [];
    const open = props.one.next.filter((step) => lacks(step).length === 0 && !isBack(step));

    return [...open.map(actOf), ...(back.value.length > 0 ? [goBack.value] : []), ...(props.one.may.see_money && !props.one.is_settled && props.one.stage.value !== 'outcome_review' ? [mandate.value] : [])];
});
const act = (key, { budget, currency, to = key, ...body }) => center.post(`/opportunities/${props.one.id}/moves`, {
    ...body, ...(budget ? { budget: { amount: budget, currency } } : {}), to: key === 'mandate' ? props.one.stage.value : to, revision: props.one.revision,
});

const facts = computed(() => [
    { key: 'owner', label: word('owner'), value: written(props.one.owner?.name) ?? word('nobody'), sentence: true },
    { key: 'next', label: word('nextStep'), value: written(props.one.next_step) ?? sentenceOf(props.one.first_step, locale.value) ?? word('noStep'), note: props.one.next_step ? day(props.one.next_step_on) : props.one.first_step ? word('suggested') : null, sentence: true },
    { key: 'review', label: word('review'), value: day(props.one.next_review_on), sentence: true },
    { key: 'deferred', label: word('deferred'), value: day(props.one.deferred_until), sentence: true },
    { key: 'found', label: word('found'), value: word(`foundBy.${props.one.found_by}`, { day: day(props.one.found_on) }), sentence: true },
]);
</script>

<template>
  <section class="stands">
    <StageBar :steps="journey.steps" :at="journey.at" :stopped="journey.stopped" />
    <p v-if="journey.stopped" class="stands__end">{{ labelOf(one.stage, locale) }}</p>
    <p v-if="one.reopened" class="stands__note">{{ word('reopened') }}</p>
    <p v-if="isJoined" class="stands__note">{{ word('joinedTo') }} <router-link :to="`/strategy/pipeline/${one.joined_to}`">{{ word('toTheOther') }}</router-link></p>
    <p v-for="other in one.twins ?? []" :key="other.id" class="stands__note">
      {{ word('twin', { stage: labelOf(other.stage, locale) }) }} <router-link :to="`/strategy/pipeline/${other.id}`">{{ word('toTheOther') }}</router-link>
    </p>
    <SaidLines :said="one.blockers" :title="t('strategy.parts.score.blockers')" tone="danger" />
    <FactList :facts="facts" />
    <div v-for="step in asked" :key="step.to.value">
      <template v-if="step.conditions.length > 0"><h3>{{ word('asks', { stage: labelOf(step.to, locale) }) }}</h3><RowList bare :rows="conditionsOf(step)" /></template>
    </div>
    <div class="stands__acts">
      <DecisionBar :acts="acts" :act="act" @done="emit('done')" />
      <template v-if="one.may.prepare">
        <UiButton size="sm" @click="emit('ask', 'plan')">{{ t('strategy.chances.form.plan') }}</UiButton>
        <UiButton v-if="!one.is_settled || (one.twins ?? []).length > 0" size="sm" variant="ghost" @click="emit('ask', 'join')">{{ t('strategy.chances.form.join') }}</UiButton>
      </template>
    </div>
  </section>
</template>

<style scoped>
.stands { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.stands h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; }
.stands p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.stands__end { font-weight: 500; }
.stands__note { color: var(--text-muted); }
.stands__note a { color: var(--brand-ink); text-decoration-line: underline; font-weight: 500; }
.stands__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
@media (pointer: coarse) { .stands__acts > .btn { min-height: 44px; } }
</style>
