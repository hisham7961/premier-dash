<script setup>
/* One day of the adviser: how much it did, under which mandate, and each piece of work, what asks for an answer first. */
import { computed, ref } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import StatusChip from '../../StatusChip.vue';
import WorkLines from './WorkLines.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { FOLDED, inGroups, RUN_TONES } from '../../../lib/strategy/officer.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    /** A run with its `steps`. */
    run: { type: Object, required: true },
    mayAnswer: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const center = useStrategyApi();
const { refusals, run: act } = useAct();
const word = (key, values) => t(`strategy.cso.officer.day.${key}`, values);
const n = (value) => formatNumber(value, { locale: locale.value });

const groups = computed(() => inGroups(props.run.steps));
const about = computed(() => [
    word('used', { steps: n(props.run.used.steps), minutes: n(props.run.used.minutes) }),
    props.run.mandate_version ? word('under', { n: n(props.run.mandate_version) }) : word('underUsual'),
    props.run.stopped_by ? word('stoppedBy', { who: asWritten(props.run.stopped_by) }) : null,
].filter(Boolean).join(' '));

/** Whether all under one heading stand the same way, which the heading says. */
const isOne = (steps) => steps.length > 1 && new Set(steps.map(({ state }) => state.key)).size === 1;

const answering = ref(null);
async function answer(step, yes) {
    answering.value = step.id;
    const done = await act(() => center.post(`/officer/steps/${step.id}/answer`, { yes }));
    answering.value = null;
    if (!done) return;

    useUiStore().toast(word(yes ? 'yesSaid' : 'noSaid'), 'success');
    emit('changed');
}
</script>

<template>
  <CenterRegion :title="word('title', { day: formatDate(run.on_day, locale) })">
    <template #actions><slot name="actions" /></template>
    <div class="day">
      <p class="day__about"><StatusChip :tone="RUN_TONES[run.state]" :label="t(`strategy.cso.officer.days.states.${run.state}`)" /><span>{{ isolateFigures(about) }}</span></p>
      <RefusalNote :reasons="refusals" />
      <template v-for="group in groups" :key="group.key">
        <FoldedPart v-if="FOLDED.includes(group.key)" :label="`${word(`groups.${group.key}`)} (${n(group.steps.length)})`"><WorkLines :steps="group.steps" /></FoldedPart>
        <section v-else class="day__group">
          <h3 class="day__name">{{ word(`groups.${group.key}`) }}</h3>
          <WorkLines :steps="group.steps" :is-said="isOne(group.steps)" :may-answer="mayAnswer" :busy="answering" @answer="answer" />
        </section>
      </template>
    </div>
  </CenterRegion>
</template>

<style scoped>
.day { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.day__about { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.day__group { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.day__name { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: 500; }
</style>
