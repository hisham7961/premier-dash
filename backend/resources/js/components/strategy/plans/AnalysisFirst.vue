<script setup>
/*
 * The analysis somebody could go on with now: how many suggestions of the figures wait in it for a yes or a no, or that nothing stands in it yet.
 * What is said beside that is only what tells it from the others.
 */
import { computed } from 'vue';
import KindShape from '../../marks/KindShape.vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { analysisAt } from '../../../lib/strategy/plans.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatFacts, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    analysis: { type: Object, required: true },
    mayPrepare: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.studies.${key}`, values);
const waits = computed(() => props.analysis.suggested > 0);
const act = computed(() => word(!props.mayPrepare ? 'read' : waits.value ? 'decide' : 'write'));
const about = computed(() => formatFacts([t(`strategy.plans.kinds.${props.analysis.kind.value}.short`), props.analysis.plan ? word('ofPlan', { name: asWritten(props.analysis.plan.name) }) : null].filter(Boolean), locale.value));
</script>

<template>
  <Tile v-bind="onSignal(mayPrepare)" class="wants" :title="word(waits ? 'toDecide' : 'toWrite')" :wide="12" :grips="grips">
    <p v-if="waits" class="wants__count"><strong>{{ formatNumber(analysis.suggested, { locale }) }}</strong> {{ tn('strategy.plans.studies.suggestions', analysis.suggested) }}</p>
    <p class="wants__name"><OpenableName :to="analysisAt(analysis.id)"><bdi>{{ analysis.name }}</bdi></OpenableName></p>
    <p>{{ isolateFigures(about) }}</p>
    <p v-if="analysis.points > 0">{{ isolateFigures(tn('strategy.plans.studies.kept', analysis.points)) }}</p>
    <p>{{ isolateFigures(word('begun', { name: asWritten(analysis.made_by), at: formatDate(analysis.made_at, locale) })) }}</p>
    <div class="wants__act"><UiButton variant="primary" :to="analysisAt(analysis.id)" :aria-label="`${act}: ${analysis.name}`">{{ act }}</UiButton><KindShape :kind="analysis.kind.value" :is-open="analysis.points === 0" /></div>
  </Tile>
</template>

<style scoped>
.wants p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.wants__count strong { display: block; font-size: var(--type-6); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.wants .wants__name { margin-block: var(--space-4) var(--space-1); font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
/* The shape of its kind fills what the words leave, and shrinks where they leave little. */
.wants__act { --shape: clamp(88px, 13vw, 184px); display: flex; flex-wrap: wrap; align-items: end; justify-content: space-between; gap: var(--space-4); margin-block-start: auto; padding-block-start: var(--space-5); }
</style>
