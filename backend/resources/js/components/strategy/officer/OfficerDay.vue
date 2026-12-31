<script setup>
/* One day of the adviser: how much it did, under which mandate, and each piece of work, what asks for an answer first. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import StatusChip from '../../StatusChip.vue';
import WorkLines from './WorkLines.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { FOLDED, inGroups, RUN_TONES } from '../../../lib/strategy/officer.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useStepAnswers } from '../../../composables/useStepAnswers.js';

const props = defineProps({
    /** A run with its `steps`. */
    run: { type: Object, required: true },
    mayAnswer: { type: Boolean, default: false },
    /** What asks for a yes stands above already, where it is answered. */
    asksAbove: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const { answering, refusals, answer } = useStepAnswers(() => emit('changed'));
const word = (key, values) => t(`strategy.cso.officer.day.${key}`, values);
const n = (value) => formatNumber(value, { locale: locale.value });

const groups = computed(() => inGroups(props.run.steps).filter(({ key }) => !(props.asksAbove && key === 'asks')));
const about = computed(() => [
    word('used', { steps: n(props.run.used.steps), minutes: n(props.run.used.minutes) }),
    props.run.mandate_version ? word('under', { n: n(props.run.mandate_version) }) : word('underUsual'),
    props.run.stopped_by ? word('stoppedBy', { who: asWritten(props.run.stopped_by) }) : null,
].filter(Boolean).join(' '));

/** Whether all under one heading stand the same way, which the heading says. */
const isOne = (steps) => new Set(steps.map(({ state }) => state.key)).size === 1;
</script>

<template>
  <CenterRegion :title="word('title', { day: formatDate(run.on_day, locale) })">
    <template #actions><slot name="actions" /></template>
    <div class="day">
      <p class="day__about"><StatusChip :tone="RUN_TONES[run.state]" :label="t(`strategy.cso.officer.days.states.${run.state}`)" /><span>{{ isolateFigures(about) }}</span></p>
      <RefusalNote :reasons="refusals" />
      <div class="day__groups"><template v-for="group in groups" :key="group.key">
        <FoldedPart v-if="FOLDED.includes(group.key)" :label="`${word(`groups.${group.key}`)} (${n(group.steps.length)})`"><WorkLines :steps="group.steps" /></FoldedPart>
        <section v-else class="day__group" :class="{ 'day__group--many': group.steps.length > 3 }">
          <h3 class="day__name">{{ word(`groups.${group.key}`) }}</h3>
          <WorkLines :steps="group.steps" :is-said="isOne(group.steps)" :may-answer="mayAnswer" :busy="answering" @answer="answer" />
        </section>
      </template></div>
    </div>
  </CenterRegion>
</template>

<style scoped>
.day { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.day__about { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
/* What was done and what was left stand beside each other where there is room for two. */
.day__groups { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); align-items: start; gap: var(--space-4) var(--space-6); }
.day__group { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
/* Many pieces of work have the whole row, and what is folded stands under them. */
.day__group--many { grid-column: 1 / -1; }
.day__name { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: 500; }
</style>
