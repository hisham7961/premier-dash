<script setup>
/*
 * Pieces of work of the adviser, a line each: how it ended, what came of it, what could not be done and why.
 * One that asks first is answered here by whoever may.
 */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { WORK_TONES } from '../../../lib/strategy/officer.js';

const props = defineProps({
    steps: { type: Array, required: true },
    mayAnswer: { type: Boolean, default: false },
    /** The heading over them says how they stand, so a row says it only for whoever hears it. */
    isSaid: { type: Boolean, default: false },
    /** The step an answer is on its way for. */
    busy: { type: Number, default: null },
});
defineEmits(['answer']);

/** So many sentences are read at once; the others are opened. */
const FIRST = 4;
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.cso.officer.day.${key}`, values);

function line(step) {
    const came = [
        ...sentencesOf(step.came_to?.did ?? [], locale.value),
        ...sentencesOf(step.came_to?.could_not ?? [], locale.value).map((what) => word('couldNot', { what })),
    ];

    return {
        key: step.id, step, more: came.slice(FIRST),
        name: sentenceOf(step.work, locale.value), state: props.isSaid ? null : sentenceOf(step.state, locale.value), tone: WORK_TONES[step.state.key],
        about: [
            sentenceOf(step.why, locale.value), ...came.slice(0, FIRST), step.withheld ? word('withheld') : null,
            step.answered_by ? word('answered', { who: asWritten(step.answered_by) }) : null,
            step.takes > 1 ? tn('strategy.cso.officer.day.tries', step.takes, { n: formatNumber(step.takes, { locale: locale.value }) }) : null,
            step.ended_at ? word('ended', { when: formatDateTime(step.ended_at, locale.value) }) : word('due', { day: formatDate(step.due_on, locale.value) }),
        ],
    };
}
const rows = computed(() => props.steps.map(line));
const asks = (step) => props.mayAnswer && step.state.key === 'waits_for_a_yes';
</script>

<template>
  <div class="work" :class="{ 'work--many': rows.length > 3 }">
    <RowList :rows="rows">
      <template #within="{ row }">
        <span v-if="isSaid" class="sr-only">{{ sentenceOf(row.step.state, locale) }}</span>
        <FoldedPart v-if="row.more.length > 0" :label="word('more')">
          <ul class="more"><li v-for="one in row.more" :key="one">{{ isolateFigures(one) }}</li></ul>
        </FoldedPart>
      </template>
      <template #acts="{ row }">
        <template v-if="asks(row.step)">
          <UiButton size="sm" :loading="busy === row.key" :disabled="busy !== null" @click="$emit('answer', row.step, true)">{{ word('yes') }}</UiButton>
          <UiButton size="sm" :disabled="busy !== null" @click="$emit('answer', row.step, false)">{{ word('no') }}</UiButton>
        </template>
      </template>
    </RowList>
  </div>
</template>

<style scoped>
/* Many pieces of work of one day are read beside each other. */
@media (min-width: 1000px) { .work--many > :deep(ul) { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); column-gap: var(--space-7); } }
.more { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
