<script setup>
/*
 * How a plan stands. What it is for leads on black with all its key results on one way, from where each began to what is wanted; the version that
 * waits for an answer stands beside it, and under that its days, who looks after it and what it costs. On the parts that tell of something else the
 * lead is left out, and what waits and the version on the screen stay.
 */
import { computed } from 'vue';
import Gripping from '../../layout/Gripping.vue';
import PlanAsks from './PlanAsks.vue';
import PlanFacts from './PlanFacts.vue';
import ResultsRun from './ResultsRun.vue';
import Tile from '../../layout/Tile.vue';
import TileGrid from '../../layout/TileGrid.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { usePlanAnswers } from '../../../composables/usePlanAnswers.js';

const props = defineProps({
    plan: { type: Object, required: true },
    /** What asks for how its goals stand, `useStrategyResource`. */
    scorecard: { type: Object, required: true },
    leads: { type: Boolean, default: true },
});
const emit = defineEmits(['done']);

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.top.${key}`, values);
const answers = usePlanAnswers(props, () => emit('done'));
const version = computed(() => props.plan.version);
const lines = computed(() => props.scorecard.data.value?.data.lines ?? []);
const waits = computed(() => ['draft', 'waiting'].includes(version.value.state.value) || Boolean(props.plan.waiting_version));
</script>

<template>
  <Gripping v-if="leads" form="step" :rows="waits ? [190, 200] : [300]">
    <template #lead="{ grips }">
      <Tile rank="lead" :title="word('planIs', { state: sentenceOf(plan.state.label, locale) })" :wide="8" :grips="grips">
        <p v-if="version.summary" class="top__for" :class="{ 'is-alone': lines.length === 0 }"><bdi>{{ version.summary }}</bdi></p>
        <ResultsRun v-if="lines.length > 0" class="top__run" :lines="lines" />
        <p v-else-if="version.objectives.length === 0 && !version.withheld" class="top__note top__last">{{ t('strategy.plans.goals.none') }}</p>
        <p v-if="version.decided_by" class="top__note top__last">{{ isolateFigures(word('decided', { name: asWritten(version.decided_by), at: formatDateTime(version.decided_at, locale) })) }}<template v-if="version.decision_note">: <bdi>{{ version.decision_note }}</bdi></template></p>
        <p v-if="plan.ended" class="top__note">{{ isolateFigures(word('endedBy', { name: asWritten(plan.ended.by), at: formatDateTime(plan.ended.at, locale) })) }}: <bdi>{{ plan.ended.because }}</bdi></p>
      </Tile>
    </template>
    <template #beside="{ grips }"><PlanAsks v-if="waits" :plan="plan" :answers="answers" :grips="grips" /><PlanFacts v-else :plan="plan" :answers="answers" :grips="grips" /></template>
    <PlanFacts v-if="waits" :plan="plan" :answers="answers" />
  </Gripping>
  <TileGrid v-else>
    <PlanAsks v-if="waits" :plan="plan" :answers="answers" :wide="6" />
    <PlanFacts :plan="plan" :answers="answers" :wide="waits ? 6 : 12" tells />
  </TileGrid>
</template>

<style scoped>
.top__for { margin: 0; max-width: 48ch; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-word); overflow-wrap: anywhere; }
/* With no goal to draw yet, what the plan is for has the piece. */
.top__for.is-alone { font-size: var(--type-5); }
.top__run { margin-block-start: var(--space-5); }
.top__note { margin: var(--space-4) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.top__last { margin-block-start: auto; padding-block-start: var(--space-4); }
@media (max-width: 640px) { .top__for { font-size: var(--type-3); } .top__for.is-alone { font-size: var(--type-4); } }
</style>
