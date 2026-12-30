<script setup>
/*
 * One point read in full: its words, what it says beside them, what it rests on and who put it there, and what can be done with it. It stands in a
 * piece of its own beside the drawing, or under its row (`isUnder`), which has said its words already.
 */
import { computed, ref } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import EvidenceDialog from '../EvidenceDialog.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import ProjectFigures from '../ProjectFigures.vue';
import StandingChip from '../StandingChip.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { saysOf, textOf } from '../../../lib/strategy/analyses.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({
    analysis: { type: Object, required: true },
    point: { type: Object, required: true },
    /** `(point) => void` opens the form that replaces it. Without it nothing here can be changed. */
    change: { type: Function, default: null },
    /** It was found in the figures and waits for somebody to keep it or to leave it out. */
    waits: Boolean,
    isUnder: Boolean,
    /** What it says beside its words stands right over it. */
    readAlready: Boolean,
    /** The place it is written under is not said around it. */
    placed: Boolean,
});
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.plans.points.${key}`, values);
const looksUp = ref(false);
const name = computed(() => textOf(props.point, locale.value));
const at = computed(() => `/analyses/${props.analysis.id}/items/${props.point.id}`);
const says = computed(() => saysOf(props.point, { t, locale: locale.value }));
const facts = computed(() => [
    props.placed ? { key: 'place', said: sentenceOf(props.point.place.label, locale.value) } : null,
    props.point.weight ? { key: 'weight', said: t(`strategy.parts.severity.${props.point.weight}`) } : null,
    props.point.on ? { key: 'on', said: formatDate(props.point.on, locale.value) } : null,
].filter(Boolean));
const decided = computed(() => [
    props.point.found_by === 'engine' ? word('fromFigures') : null,
    props.point.decided_by ? word(`decided.${props.point.state.value}`, { name: asWritten(props.point.decided_by), at: formatDateTime(props.point.decided_at, locale.value) }) : null,
    props.point.decided_because ? word('because', { why: asWritten(props.point.decided_because) }) : null,
].filter(Boolean));

const mayDecide = computed(() => auth.can('strategy.prepare') && (props.waits || props.change !== null));
const acts = computed(() => (props.waits
    ? [{ key: 'keep', label: word('keep'), main: true, body: word('keepBody'), said: word('kept') }, { key: 'leave_out', label: word('leaveOut'), reason: true, said: word('leftOut') }]
    : [{ key: 'leave_out', label: word('leaveOut'), body: word('leaveOutBody'), reason: true, said: word('leftOut') }]));
const decide = (decision, { reason } = {}) => center.post(`${at.value}/decision`, { decision, ...(reason ? { because: reason } : {}) });
</script>

<template>
  <div class="point">
    <p v-if="!isUnder" class="point__words"><bdi>{{ isolateFigures(name) }}</bdi></p>
    <p v-for="line in readAlready ? [] : says" :key="line.text ?? line" :class="{ 'is-warned': line.tone }">{{ isolateFigures(line.text ?? line) }}</p>
    <dl>
      <div v-for="fact in facts" :key="fact.key"><dt>{{ word(`read.${fact.key}`) }}</dt><dd>{{ isolateFigures(fact.said) }}</dd></div>
      <div v-if="point.standing"><dt>{{ word('read.rests') }}</dt><dd><StandingChip :standing="point.standing" /></dd></div>
    </dl>
    <p v-for="line in decided" :key="line" class="point__by">{{ isolateFigures(line) }}</p>
    <FoldedPart v-if="point.figures" :label="t('strategy.plans.work.calculation')"><ProjectFigures :figures="point.figures" :name="name" /></FoldedPart>
    <div class="point__acts">
      <DecisionBar v-if="mayDecide && waits" :acts="acts" :act="decide" :about="name" @done="emit('done')" />
      <UiButton size="sm" variant="ghost" :aria-label="t('strategy.parts.evidence.openOf', { what: name })" @click="looksUp = true">{{ t('strategy.parts.evidence.open') }}</UiButton>
      <UiButton v-if="change && !waits" size="sm" variant="ghost" :aria-label="`${word('change')}: ${name}`" @click="change(point)">{{ word('change') }}</UiButton>
      <DecisionBar v-if="mayDecide && !waits" :acts="acts" :act="decide" :about="name" @done="emit('done')" />
    </div>
    <EvidenceDialog :path="looksUp ? `${at}/evidence` : null" :what="looksUp ? name : null" @close="looksUp = false" />
  </div>
</template>

<style scoped>
.point { display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; gap: var(--space-2); min-width: 0; }
.point p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.point .point__words { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; text-wrap: pretty; }
.point .is-warned { font-weight: var(--weight-name); }
.point .point__by { color: var(--text-3); }
.point dl { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin: var(--space-2) 0; }
.point dl:not(:has(*)) { display: none; }
.point dt { font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); }
.point dd { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
.point dd :deep(.stand) { font-size: inherit; color: inherit; }
.point__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
</style>
