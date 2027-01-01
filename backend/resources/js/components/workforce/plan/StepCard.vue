<script setup>
/*
 * One part of a plan at its place in the drawing: the face of whoever does it, or an open ring where nobody does, what it is, and, once the plan is
 * under way, where it stands by its piece of work. Without a piece of work it has done nothing, and nothing is said to be done.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import WhoFace from '../shared/WhoFace.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale, inOneLine } from '../../../lib/bilingual.js';
import { formatDateTime, formatList } from '../../../lib/format.js';
import { standsAt, waitsFor } from '../../../lib/workforce/plans.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    step: { type: Object, required: true },
    /** Every step of the plan, for the names of those it waits for. */
    steps: { type: Array, required: true },
    /** What it waits for is seen by the lines and only told to whoever hears the page. */
    drawn: { type: Boolean, default: false },
    /** The reason that is said once for several parts. */
    usual: { type: String, default: null },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.chief.plan.${key}`, values);
const when = (at) => formatDateTime(at, locale.value);
const own = (one, key) => inLocale(one, key, locale.value);

const stands = computed(() => standsAt(props.step));
const why = computed(() => (own(stands.value?.why, 'text') === props.usual ? null : stands.value?.why));
const became = computed(() => props.step.became ?? null);
const isOut = computed(() => Boolean(became.value?.left_out));
const names = computed(() => waitsFor(props.step, props.steps, locale.value).map(asWritten));
const does = computed(() => (props.step.who ? inOneLine([own(props.step.who, 'title'), own(props.step.who, 'department')].filter(Boolean), locale.value) : null));
const notes = computed(() => [
    props.step.reviewer ? word('reviewer', { name: asWritten(own(props.step.reviewer, 'name')) }) : null,
    became.value?.kept_from ? word('kept') : null,
    became.value?.ended_at ? word('ended', { when: when(became.value.ended_at) }) : became.value?.began_at ? word('began', { when: when(became.value.began_at) }) : null,
    became.value?.attempts > 1 ? tn('workforce.chief.plan.tries', became.value.attempts) : null,
].filter(Boolean));
</script>

<template>
  <article class="step" :class="{ 'step--out': isOut }">
    <span class="step__face" data-mark><WhoFace v-if="step.who" :who="step.who" :size="40" /><span v-else class="step__open" /></span>
    <div class="step__words">
      <h4><OpenableName :to="became?.to ?? null"><bdi>{{ own(step, 'title') }}</bdi></OpenableName></h4>
      <StateMark v-if="stands" :of="stands.of" :state="stands.state" :why="why" />
      <p v-if="step.who"><bdi class="step__who">{{ own(step.who, 'name') }}</bdi>{{ ' ' }}<bdi>{{ does }}</bdi></p>
      <p v-else-if="!isOut">{{ word('nobody', { role: asWritten(own(step.role, 'name')) }) }}</p>
      <p v-if="!step.who && !isOut && step.may_be_missing">{{ word('mayMiss') }}</p>
      <p v-if="['moderate', 'sensitive'].includes(step.risk)" class="step__risk">{{ word(`risk.${step.risk}`) }}</p>
      <p v-if="names.length > 0" :class="{ 'sr-only': drawn }">{{ isolateFigures(word('after', { names: formatList(names, locale) })) }}</p>
      <p v-for="note in notes" :key="note">{{ isolateFigures(note) }}</p>
      <OpenableLink v-if="became?.result" class="step__result" :to="became.result.to">{{ word('result') }}</OpenableLink>
    </div>
  </article>
</template>

<style scoped>
.step { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: start; gap: var(--space-3); }
.step__face { display: grid; flex: none; }
.step__open { inline-size: 40px; block-size: 40px; border: 2px dashed var(--text-3); border-radius: var(--corner-pill); }
.step__words { display: grid; justify-items: start; gap: 0; min-width: 0; }
.step h4 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--text); overflow-wrap: anywhere; }
.step p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.step .step__who { font-weight: var(--weight-name); }
.step .step__risk { font-weight: var(--weight-name); color: var(--text); }
.step--out { color: var(--text-2); }
.step--out .step__face { opacity: 0.55; }
.step__result { display: inline-flex; align-items: center; min-height: 32px; font-size: var(--type-1); font-weight: var(--weight-name); color: inherit; }
@media (pointer: coarse) { .step__result { min-height: 44px; } }
</style>
