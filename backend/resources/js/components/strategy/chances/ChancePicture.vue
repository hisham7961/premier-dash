<script setup>
/*
 * The picture of one opportunity: how far it is and how high it stands in the order, by what that is made of; what it asks for now; what it may
 * bring against what it costs. Under them what is known of every side and why it could be ours. Before anybody judged it, the sign that was
 * found leads, and its place in the order stands beside it with what is missing for it.
 */
import { computed } from 'vue';
import ChanceNext from './ChanceNext.vue';
import ChanceSides from './ChanceSides.vue';
import ChanceSign from './ChanceSign.vue';
import ChanceWaits from './ChanceWaits.vue';
import ChanceWhy from './ChanceWhy.vue';
import ChanceWorth from './ChanceWorth.vue';
import Gripping from '../../layout/Gripping.vue';
import ConfidenceNote from '../ConfidenceNote.vue';
import CoverageNote from '../CoverageNote.vue';
import ScoreBar from '../ScoreBar.vue';
import ScoreCard from '../ScoreCard.vue';
import ScoreRose from '../ScoreRose.vue';
import StageBar from '../StageBar.vue';
import Tile from '../../layout/Tile.vue';
import { formatDate } from '../../../lib/format.js';
import { IN_SUMS, journeyOf, sidesOf } from '../../../lib/strategy/chances.js';
import { isolateFigures } from '../../figureText.js';
import { pointsOf, sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    /** As `useChanceSteps` answers it. */
    steps: { type: Object, required: true },
});
const emit = defineEmits(['ask', 'done']);
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.says.${key}`, values);
const journey = computed(() => journeyOf(props.one, props.one.stages, locale.value));
const nameOf = (key) => sentenceOf(props.one.score_parts[key], locale.value) ?? key;

/** Where it stood before, once two days can be compared, and otherwise why they cannot. */
const before = computed(() => {
    const { points = [], why_not_compared: why } = props.one.trend ?? {};
    const last = points.at(-2);
    if (!last) return null;

    return last.value !== null && !why ? word('before', { value: pointsOf(last.value, locale.value), day: formatDate(last.on, locale.value) }) : sentenceOf(why, locale.value);
});
const notes = computed(() => [sentenceOf(props.one.score_about, locale.value), before.value].filter(Boolean));

const read = computed(() => sidesOf(props.one, { t, tn, locale: locale.value }));
/** Money stands beside the lead as soon as somebody named a sum; until then its sides are asked for among the others. */
const inMoney = computed(() => (read.value.sides.some(({ key, isOpen }) => ['value', 'cost'].includes(key) && !isOpen) ? read.value.sides.filter(({ key, isOpen }) => IN_SUMS.includes(key) && !isOpen) : []));
/** Why somebody thinks it fits stands with what the profile says for it. */
const fit = computed(() => read.value.sides.find(({ key, isOpen }) => key === 'fit' && !isOpen) ?? null);
const sides = computed(() => read.value.sides.filter((side) => !inMoney.value.includes(side) && side !== fit.value));
const isJudged = computed(() => read.value.sides.some((side) => side.isJudged));
const sign = computed(() => (isJudged.value ? null : [...props.one.signs].sort((one, other) => other.seen_on.localeCompare(one.seen_on))[0] ?? null));
/** Where nothing else stands under the next step, why it could be ours does: the lime is as high as its words. */
const standsAlone = computed(() => !sign.value && inMoney.value.length === 0);
/** Sides nobody has judged are a few words, and stand there with it. */
const noneJudged = computed(() => sides.value.every(({ isOpen }) => isOpen));
const judge = ({ its, name }) => emit('ask', 'say', its, name);
</script>

<template>
  <Gripping form="step" stacked beside-first :wide="8" :rows="[230, 200]">
    <template #lead="{ grips }">
      <ChanceSign v-if="sign" :sign="sign" :journey="journey" :grips="grips" />
      <ScoreRose v-else class="priority" :size="340" :title="t('strategy.chances.priority.title')" :score="one.score" :name-of="nameOf" :confidence="one.confidence" :notes="notes" :grips="grips"><template #before><StageBar class="way" :steps="journey.steps" :at="journey.at" :stopped="journey.stopped" /></template></ScoreRose>
    </template>
    <template #beside="{ grips }">
      <ChanceWaits v-if="one.waits_for" :one="one" :steps="steps" :grips="grips" @done="emit('done')" />
      <ChanceNext v-else :one="one" :steps="steps" :grips="grips" @ask="(...about) => emit('ask', ...about)" @done="emit('done')" />
    </template>
    <Tile v-if="sign" class="order" :title="t('strategy.chances.priority.title')" :wide="12">
      <p v-if="one.score.value !== null" class="order__value">{{ isolateFigures(t('strategy.parts.score.of', { value: pointsOf(one.score.value, locale) })) }}</p>
      <p v-else class="order__none">{{ isolateFigures(sentenceOf(one.score.why_none, locale) ?? t('strategy.parts.score.none')) }}</p>
      <ScoreBar :parts="one.score.parts ?? []" hue="teal" />
      <CoverageNote v-if="one.score.value !== null || !one.score.why_none" :percent="one.score.coverage" plain />
      <p v-for="note in notes" :key="note" class="note">{{ isolateFigures(note) }}</p>
      <ConfidenceNote v-if="one.confidence" :confidence="one.confidence" />
      <ScoreCard class="order__parts" parts-only :title="t('strategy.chances.priority.now')" :score="one.score" :name-of="nameOf" />
    </Tile>
    <ChanceWorth v-if="inMoney.length > 0" :sides="inMoney" :may-judge="one.may.prepare" @judge="judge" />
    <ChanceWhy v-if="standsAlone" :one="one" :fit="fit" @judge="judge" />
    <ChanceSides v-if="standsAlone && noneJudged" :sides="sides" :usual="read.usual" :may-judge="one.may.prepare" @judge="judge" />
  </Gripping>

  <div v-if="!standsAlone || !noneJudged" class="two" :class="{ 'two--one': standsAlone }">
    <ChanceSides :sides="sides" :usual="read.usual" :may-judge="one.may.prepare" @judge="judge" />
    <ChanceWhy v-if="!standsAlone" :one="one" :fit="fit" @judge="judge" />
  </div>
</template>

<style scoped>
.way { margin-block-end: var(--space-5); }
/* A request beside it can be tall: the drawing is large and its parts take the height there is, so that no ground lies bare between the steps and the score. */
@media (min-width: 1100px) { .priority :deep(.score) { flex: 1; align-items: stretch; } .priority :deep(.score > :first-child) { align-self: center; } .priority :deep(.score__parts) { align-content: space-evenly; } }
.note { margin: var(--space-2) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
/* :deep: the body of the tile holds what stands in it. */
.order > :deep(.tile__body) { gap: var(--space-2); }
.order p { margin: 0; }
.order .order__value { font-size: var(--type-6); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.order .order__none { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-body); }
.order__parts { --box-inset: 0; --box-ground: transparent; }
.two { display: grid; grid-template-columns: minmax(0, 1fr); align-items: start; gap: var(--space-2); }
@media (min-width: 1100px) { .two { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); } .two--one { grid-template-columns: minmax(0, 1fr); } }
</style>
