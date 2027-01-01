<script setup>
/* The days of a version, who looks after it and what it costs, which version it is, the ways to the others, and what can be done with it where nothing of it waits. */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import FactList from '../../legal/FactList.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime, formatFacts, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { lastsFrom, planAt, sumsOf } from '../../../lib/strategy/plans.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    plan: { type: Object, required: true },
    /** What `usePlanAnswers` gave. */
    answers: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
    /** Where no lead stands above it: what the plan is now, who decided and who ended it are said here. */
    tells: { type: Boolean, default: false },
    wide: { type: Number, default: 4 },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.top.${key}`, values);
const { version, acts, act, done } = props.answers;
const about = computed(() => formatFacts([
    word('version', { n: version.value.version }), version.value.origin.value === 'person' ? null : sentenceOf(version.value.origin.label, locale.value),
    version.value.made_by ? word('madeBy', { name: asWritten(version.value.made_by), at: formatDateTime(version.value.made_at, locale.value) }) : formatDateTime(version.value.made_at, locale.value),
], locale.value));
const framed = (key) => t(`strategy.plans.frame.${key}`);
const facts = computed(() => [
    { key: 'days', label: framed('days'), value: lastsFrom(version.value.starts_on, version.value.ends_on, (key, values) => t(`strategy.plans.${key}`, values), locale.value) ?? framed('noDays'), sentence: true },
    { key: 'owner', label: framed('owner'), value: version.value.owner?.name ?? framed('nobody'), sentence: !version.value.owner },
    {
        key: 'budget', label: framed('budget'), sentence: true,
        value: version.value.budget === null ? framed('budgetWithheld') : version.value.budget.length > 0 ? formatList(sumsOf(version.value.budget, locale.value), locale.value) : framed('noBudget'),
        note: version.value.budget?.length > 1 ? framed('notAdded') : null,
    },
]);
const isAsked = computed(() => ['draft', 'waiting'].includes(version.value.state.value));
const others = computed(() => [
    props.plan.version_in_force !== null && props.plan.version_in_force !== version.value.version ? { key: 'force', version: props.plan.version_in_force, label: word('toForce') } : null,
    // The one that waits is told beside this, unless another that is written or waits is on the screen.
    isAsked.value && props.plan.waiting_version && props.plan.waiting_version !== version.value.version ? { key: 'waiting', version: props.plan.waiting_version, label: word('toWaiting') } : null,
    ...props.plan.versions.filter((one) => one.state.value === 'draft' && one.version !== version.value.version).slice(0, 1).map((one) => ({ key: 'draft', version: one.version, label: word('toDraft') })),
].filter(Boolean));
</script>

<template>
  <Tile :title="word('versionIs', { state: sentenceOf(version.state.label, locale) })" :wide="wide" :grips="grips">
    <FactList :facts="facts" />
    <p v-if="version.withheld && !isAsked">{{ word('withheld') }}</p>
    <template v-if="tells">
      <p v-if="plan.state.value !== version.state.value">{{ word('planIs', { state: sentenceOf(plan.state.label, locale) }) }}</p>
      <p v-if="version.decided_by">{{ isolateFigures(word('decided', { name: asWritten(version.decided_by), at: formatDateTime(version.decided_at, locale) })) }}<template v-if="version.decision_note">: <bdi>{{ version.decision_note }}</bdi></template></p>
      <p v-if="plan.ended">{{ isolateFigures(word('endedBy', { name: asWritten(plan.ended.by), at: formatDateTime(plan.ended.at, locale) })) }}: <bdi>{{ plan.ended.because }}</bdi></p>
    </template>
    <p>{{ isolateFigures(about) }}</p>
    <div v-if="others.length > 0" class="ways"><OpenableLink v-for="one in others" :key="one.key" :to="planAt(plan.id, { version: one.version })">{{ one.label }}</OpenableLink></div>
    <DecisionBar v-if="!isAsked" class="acts" :acts="acts" :act="act" :about="version.name" @done="done" />
  </Tile>
</template>

<style scoped>
p { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.ways { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); }
.ways a { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); text-decoration: underline; text-underline-offset: 0.3em; }
.acts { margin-block-start: auto; padding-block-start: var(--space-3); }
</style>
