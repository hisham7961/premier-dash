<script setup>
/*
 * What of a plan waits for an answer. A version that is written or waits, and is the one on the screen, is answered here, with what it does to
 * the targets before the yes. Where another one waits, it says why that was written and leads to it. It stands on lime for whoever can answer
 * it, and on amber for whoever only sees that somebody has to.
 */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { planAt } from '../../../lib/strategy/plans.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    plan: { type: Object, required: true },
    /** What `usePlanAnswers` gave. */
    answers: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
    wide: { type: Number, default: 4 },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.top.${key}`, values);
const { version, acts, act, done, easier, otherwise, goalOf, isMine, isAmongWriters, mayApprove } = props.answers;
const isShown = computed(() => ['draft', 'waiting'].includes(version.value.state.value));
const told = computed(() => (isShown.value ? props.plan.versions.find((one) => one.version === version.value.version) : props.plan.versions.find((one) => one.version === props.plan.waiting_version)) ?? null);
const isAnswered = computed(() => (isShown.value ? isMine.value : mayApprove.value));
const title = computed(() => (isShown.value && version.value.state.value === 'draft' ? word('draftOne', { n: version.value.version }) : t('strategy.plans.list.waits', { n: told.value?.version ?? props.plan.waiting_version })));
</script>

<template>
  <Tile :rank="isAnswered ? 'signal' : null" :hue="isAnswered ? null : 'amber'" :title="title" :wide="wide" :grips="grips">
    <p v-if="told?.origin?.value === 'review' && !told.made_by" class="asks__why">{{ word('fromReview') }}</p>
    <p v-else-if="told?.because" class="asks__why"><bdi>{{ told.because }}</bdi></p>
    <p v-if="told?.made_by">{{ isolateFigures(word('madeBy', { name: asWritten(told.made_by), at: formatDateTime(told.made_at, locale) })) }}</p>
    <template v-if="isShown">
      <p v-if="version.withheld">{{ word('withheld') }}</p>
      <div v-if="easier.length > 0" class="asks__does"><strong>{{ word('easier') }}</strong><p v-for="{ key, name, was, now } in easier" :key="key">{{ word('easierOne', { name: asWritten(name), was: goalOf(key, was), now: goalOf(key, now) }) }}</p></div>
      <div v-if="otherwise.length > 0" class="asks__does"><strong>{{ word('otherwise') }}</strong><p v-for="{ key, name, fields } in otherwise" :key="key">{{ word('otherwiseOne', { name: asWritten(name), what: formatList(fields.map((field) => t(`strategy.plans.difference.fields.${field}`)), locale) }) }}</p></div>
      <p v-if="isAmongWriters">{{ word('oneOfTheWriters') }}</p>
      <DecisionBar class="asks__acts" :acts="acts" :act="act" :about="version.name" @done="done" />
    </template>
    <OpenableLink v-else class="asks__way" :to="planAt(plan.id, { version: plan.waiting_version })">{{ word('toWaiting') }}</OpenableLink>
  </Tile>
</template>

<style scoped>
p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.asks__why { margin-block-end: var(--space-2); font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-word); overflow-wrap: anywhere; }
.asks__does { margin-block-start: var(--space-3); font-size: var(--type-1); }
.asks__acts { margin-block-start: auto; padding-block-start: var(--space-4); }
.asks__way { display: inline-flex; align-items: center; min-block-size: 44px; margin-block-start: auto; font-size: var(--type-2); font-weight: var(--weight-lead); color: inherit; text-decoration: underline; text-underline-offset: 0.3em; }
</style>
