<script setup>
/*
 * What an opportunity asks for now, beside what it is worth: the next step with its day and who sees to it, what the stage behind it wants to
 * have, and the one act that leads there. Where somebody has to answer for it first, that is the act. One that ended says how, and can be taken up.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import DecisionBar from '../DecisionBar.vue';
import SaidLines from '../SaidLines.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { ENDED, labelOf } from '../../../lib/strategy/chances.js';
import { asWritten, runs } from '../../../lib/bilingual.js';
import { formatDate, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    /** As `useChanceSteps` answers it. */
    steps: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
    /** While an answer is awaited it stands under what is asked for: what is planned, without an act of its own. */
    follows: { type: Boolean, default: false },
});
defineEmits(['ask', 'done']);
const { t, locale } = useI18n();
const route = useRoute();
const word = (key, values) => t(`strategy.chances.standing.${key}`, values);
const day = (value) => formatDate(value, locale.value);
const mayAct = computed(() => props.one.may.prepare === true);
const piece = computed(() => (props.follows ? {} : { ...onSignal(mayAct.value && !isEnded.value), title: isEnded.value ? labelOf(props.one.stage, locale.value) : word('nextStep'), wide: 12, grips: props.grips }));
const isEnded = computed(() => ENDED.includes(props.one.stage.value));
const onward = computed(() => (isEnded.value ? null : props.steps.onward.value));
const main = computed(() => (mayAct.value ? props.steps.main.value : []));
/** What the first thing that is missing is settled by: a side to judge, a piece of evidence, a paper. The rest is a matter of who and when. */
const SIDE = { fit: 'fit', demand: 'demand', competition: 'competition', capability: 'capability', money: 'value', risks: 'risks', alternatives: 'alternatives' };
const lack = computed(() => {
    const key = main.value.length > 0 ? null : onward.value?.conditions.find(({ done, about }) => !done && about.length === 0)?.key;
    const side = SIDE[key] && props.one.says.find(({ field, state }) => field === SIDE[key] && state !== 'withheld');
    if (side) { const name = sentenceOf(side.label, locale.value); return { label: t('strategy.chances.says.judgeOf', { what: name }), ask: ['say', side, name] }; }
    if (key === 'evidence') return { label: t('strategy.chances.form.evidence'), ask: ['evidence'] };

    return ['paper', 'paper_in_time', 'no_gaps', 'paper_budget', 'written_of_today'].includes(key) && props.one.may.see_money ? { label: t('strategy.chances.one.tabs.money'), to: { query: { ...route.query, tab: 'money' } } } : null;
});
const step = computed(() => props.one.next_step ?? sentenceOf(props.one.first_step, locale.value));
const isSuggested = computed(() => !props.one.next_step && props.one.first_step);
const when = computed(() => formatFacts([props.one.next_step ? props.one.next_step_on && day(props.one.next_step_on) : isSuggested.value ? word('suggested') : null, props.one.owner ? asWritten(props.one.owner.name) : null].filter(Boolean), locale.value));
const later = computed(() => [['review', props.one.next_review_on], ['deferred', props.one.deferred_until]].filter(([, on]) => on).map(([key, on]) => ({ key, label: word(key), on: day(on) })));
const others = computed(() => [...(props.one.joined_to ? [{ id: props.one.joined_to, says: word('joinedTo') }] : []), ...(props.one.twins ?? []).map((twin) => ({ id: twin.id, says: word('twin', { stage: labelOf(twin.stage, locale.value) }) }))]);
</script>

<template>
  <component :is="follows ? 'div' : Tile" v-bind="piece" class="next" :class="{ 'next--follows': follows }">
    <p v-if="follows" class="next__later">{{ word('nextStep') }}</p>
    <p v-if="step" class="next__says"><bdi :dir="runs(step, locale)">{{ step }}</bdi></p>
    <p v-else-if="!isEnded" class="next__says">{{ word('noStep') }}</p>
    <p v-if="when" class="next__when">{{ isolateFigures(when) }}</p>
    <p v-if="!one.owner" class="next__when">{{ word('owner') }}: {{ word('nobody') }}</p>
    <p v-for="each in later" :key="each.key" class="next__later">{{ each.label }}: {{ each.on }}</p>
    <p v-if="one.reopened" class="next__later">{{ word('reopened') }}</p>
    <p v-for="other in others" :key="other.id" class="next__later">{{ other.says }} <router-link :to="`/strategy/pipeline/${other.id}`">{{ word('toTheOther') }}</router-link></p>
    <SaidLines v-if="one.blockers.length > 0" class="next__stops" :said="one.blockers" :title="t('strategy.parts.score.blockers')" />
    <div v-if="!follows && onward?.conditions.length > 0" class="next__asks">
      <h3>{{ word('asks', { stage: labelOf(onward.to, locale) }) }}</h3>
      <ul><li v-for="each in onward.conditions" :key="each.key" :class="{ 'is-met': each.done }"><i aria-hidden="true" /><span>{{ isolateFigures(each.name) }}<span class="sr-only">{{ ` ${t(`strategy.chances.paper.${each.done ? 'isMet' : each.about.length > 0 ? 'metUnknown' : 'isNotMet'}`)}` }}</span><small v-for="line in each.about" :key="line">{{ line }}</small></span></li></ul>
    </div>
    <div v-if="mayAct && !follows" class="next__acts">
      <DecisionBar :acts="main" :act="steps.act" @done="$emit('done')" />
      <UiButton v-if="lack" size="sm" variant="primary" :to="lack.to" @click="lack.ask && $emit('ask', ...lack.ask)">{{ lack.label }}</UiButton>
      <UiButton size="sm" :variant="main.length === 0 && !lack && !isEnded ? 'primary' : 'secondary'" @click="$emit('ask', 'plan')">{{ t('strategy.chances.form.plan') }}</UiButton>
    </div>
  </component>
</template>

<style scoped>
.next p { margin: 0; line-height: var(--leading-body); }
.next .next__says { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.next--follows { margin-block-start: var(--space-4); padding-block-start: var(--space-3); border-block-start: 1px solid color-mix(in srgb, currentcolor 28%, transparent); }
.next--follows .next__says { font-size: var(--type-3); }
.next .next__when { margin-block-start: var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
.next .next__later, .next__stops { margin-block-start: var(--space-1); font-size: var(--type-1); }
.next p a { color: inherit; font-weight: var(--weight-name); text-decoration: underline; }
.next__asks { margin-block-start: var(--space-4); }
.next__asks h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-name); }
.next__asks ul { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.next__asks li { display: grid; grid-template-columns: 16px minmax(0, 1fr); align-items: start; gap: var(--space-2); font-weight: var(--weight-name); }
.next__asks i { box-sizing: border-box; inline-size: 16px; block-size: 16px; margin-block-start: var(--space-1); border: 2px dashed currentColor; border-radius: var(--corner-pill); }
.next__asks .is-met { font-weight: var(--weight-text); }
.next__asks .is-met i { border: 0; background: currentColor; }
.next__asks small { display: block; font-size: var(--type-1); }
.next__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
@media (pointer: coarse) { .next__acts > .btn { min-height: 44px; } }
</style>
