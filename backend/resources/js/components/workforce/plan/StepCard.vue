<script setup>
/*
 * One part of a plan: what it is, who does it, what it waits for, and, once the plan is under way, where it stands
 * by its piece of work. Without a piece of work it has done nothing, and nothing is said to be done.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import WhoLine from '../shared/WhoLine.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime, formatList } from '../../../lib/format.js';
import { standsAt, waitsFor } from '../../../lib/workforce/plans.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    step: { type: Object, required: true },
    /** Every step of the plan, for the names of those it waits for. */
    steps: { type: Array, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.chief.plan.${key}`, values);
const when = (at) => formatDateTime(at, locale.value);

const stands = computed(() => standsAt(props.step));
const became = computed(() => props.step.became ?? null);
const isOut = computed(() => Boolean(became.value?.left_out));
const names = computed(() => waitsFor(props.step, props.steps, locale.value).map(asWritten));
const notes = computed(() => [
    names.value.length > 0 ? word('after', { names: formatList(names.value, locale.value) }) : null,
    props.step.reviewer ? word('reviewer', { name: asWritten(inLocale(props.step.reviewer, 'name', locale.value)) }) : null,
    became.value?.kept_from ? word('kept') : null,
    became.value?.ended_at ? word('ended', { when: when(became.value.ended_at) }) : became.value?.began_at ? word('began', { when: when(became.value.began_at) }) : null,
    became.value?.attempts > 1 ? tn('workforce.chief.plan.tries', became.value.attempts) : null,
].filter(Boolean));
</script>

<template>
  <article class="step" :class="{ 'step--out': isOut }">
    <h3><OpenableName :to="became?.to ?? null"><bdi>{{ inLocale(step, 'title', locale) }}</bdi></OpenableName></h3>
    <StateMark v-if="stands" :of="stands.of" :state="stands.state" :why="stands.why" />
    <WhoLine v-if="step.who" :who="step.who" :size="28" plain />
    <p v-else-if="!isOut" class="step__nobody">{{ word('nobody', { role: asWritten(inLocale(step.role, 'name', locale)) }) }}<span v-if="step.may_be_missing">{{ word('mayMiss') }}</span></p>
    <p v-if="['moderate', 'sensitive'].includes(step.risk)" class="step__risk">{{ word(`risk.${step.risk}`) }}</p>
    <p v-for="note in notes" :key="note" class="step__note">{{ isolateFigures(note) }}</p>
    <OpenableLink v-if="became?.result" class="step__result" :to="became.result.to">{{ word('result') }}</OpenableLink>
  </article>
</template>

<style scoped>
.step { display: grid; grid-template-columns: minmax(0, 1fr); justify-items: start; align-content: start; gap: var(--space-2); padding: var(--space-3) var(--space-4); background: var(--surface); border-radius: var(--radius-md); }
.step--out { background: transparent; border-style: dashed; box-shadow: inset 0 0 0 1px var(--edge); }
.step h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.step p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.step .step__nobody { color: var(--warning-text); }
.step__nobody span { display: block; color: var(--text-muted); }
.step .step__risk { font-weight: 500; color: var(--text); }
.step__result { display: inline-flex; align-items: center; min-height: 32px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
@media (pointer: coarse) { .step__result { min-height: 44px; } }
</style>
