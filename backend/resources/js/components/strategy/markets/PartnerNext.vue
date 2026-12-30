<script setup>
/*
 * What a possible partner waits for, beside what is settled of it. One that was only suggested waits for a word: is it what it was taken for.
 * One that is kept waits for the next point nobody has answered. One that was left out, or was somebody else, says why.
 */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import SaidLines from '../SaidLines.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatDateTime, formatFacts } from '../../../lib/format.js';
import { asWritten, inLocale, runs } from '../../../lib/bilingual.js';
import { decisionsOn, isStillMeant, rolesOf } from '../../../lib/strategy/partners.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf } from '../../../lib/strategy/markets.js';
import { onSignal } from '../../../lib/signal.js';
import { sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    partner: { type: Object, required: true },
    /** The point that is asked next, or null where all are settled. */
    point: { type: Object, default: null },
    act: { type: Function, required: true },
    mayJudge: { type: Boolean, default: false },
    isReady: { type: Boolean, default: true },
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['answer', 'done']);

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.partner.${key}`, values);
const isSuggested = computed(() => props.partner.state.value === 'suggested');
const isAside = computed(() => !isStillMeant(props.partner));
const title = computed(() => (isSuggested.value ? word('isItThem') : isAside.value ? labelOf(props.partner.state, locale.value) : word('next')));
/** What was left out can be taken up again, and that is offered quietly: nothing waits for it. */
const acts = computed(() => (props.mayJudge ? decisionsOn(props.partner, { t, locale: locale.value }).filter(({ key }) => isSuggested.value || key === 'confirm').map((one) => ({ ...one, main: isSuggested.value && one.main })) : []));
const decided = computed(() => (props.partner.decided_by ? formatFacts([asWritten(props.partner.decided_by), formatDateTime(props.partner.decided_at, locale.value)], locale.value) : null));
const why = computed(() => sentencesOf(rolesOf(props.partner).flatMap((role) => role.why ?? []), locale.value));
</script>

<template>
  <Tile v-bind="onSignal(mayJudge && !isAside)" class="next" :title="title" :wide="12" :grips="grips">
    <template v-if="isSuggested">
      <p class="next__says">{{ word('takenFor', { what: rolesOf(partner).map((role) => labelOf(role, locale)).join(locale === 'ar' ? '، ' : ', ') }) }}</p>
      <SaidLines v-if="why.length > 0" class="next__why" :said="why" />
      <DecisionBar class="next__acts" :acts="acts" :act="act" @done="$emit('done')" />
    </template>
    <template v-else-if="isAside">
      <p v-if="partner.decided_because" class="next__says"><bdi :dir="runs(partner.decided_because, locale)">{{ partner.decided_because }}</bdi></p>
      <p v-if="decided" class="next__by">{{ isolateFigures(decided) }}</p>
      <DecisionBar class="next__acts" :acts="acts" :act="act" :about="inLocale(partner, 'name', locale)" @done="$emit('done')" />
    </template>
    <template v-else>
      <p class="next__says">{{ labelOf(point, locale) }}</p>
      <p v-if="point.has_run_out" class="next__by">{{ word('ranOut') }}</p>
      <p v-if="point.needs_a_paper" class="next__by">{{ word('takesPaper') }}</p>
      <UiButton v-if="mayJudge" class="next__acts" variant="primary" size="sm" :disabled="!isReady" :aria-label="`${word('settle')}: ${word('next')}, ${labelOf(point, locale)}`" @click="$emit('answer', point)">{{ word('settle') }}</UiButton>
    </template>
  </Tile>
</template>

<style scoped>
.next p { margin: 0; line-height: var(--leading-body); }
.next .next__says { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.next .next__by, .next__why { margin-block-start: var(--space-2); font-size: var(--type-1); }
.next__acts { align-self: start; margin-block-start: var(--space-4); }
</style>
