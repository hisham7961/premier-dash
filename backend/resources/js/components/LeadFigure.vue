<script setup>
/*
 * The figure a page is about, set large, with what it covers beside it.
 *
 * It keeps its place when there is no figure and says why: an answer that disappears leaves a gap a
 * reader fills with nought. The default slot is the figure's scope: the period, whose books, how much
 * of it was covered.
 */
import { computed } from 'vue';
import FigureValue from './FigureValue.vue';
import { isolateFigures } from './figureText.js';
import { figureNotes } from '../lib/figureNotes.js';
import { isAvailable, isRange } from '../lib/metric.js';
import { figuresAreSupposed } from '../composables/useEstimates.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    label: { type: String, required: true },
    metric: { type: Object, default: null },
    /** money | count | percent */
    kind: { type: String, default: 'money' },
    /** Words where the answer is not a figure: a date to confirm, or that nothing is waiting. */
    statement: { type: String, default: null },
});

const { t, locale } = useI18n();

const saidAlready = figuresAreSupposed();
const known = computed(() => props.statement === null && (isAvailable(props.metric) || isRange(props.metric)));
const notes = computed(() => (props.statement !== null ? [] : figureNotes(
    [{ label: props.label, metric: props.metric }],
    { t, locale: locale.value, basis: !saidAlready },
)));
</script>

<template>
  <section class="lead">
    <div class="lead__answer">
      <h2 class="lead__label">{{ label }}</h2>
      <p class="lead__value" :class="{ 'lead__value--none': !known }">
        <template v-if="statement !== null">{{ statement }}</template>
        <FigureValue v-else :metric="metric" :kind="kind" />
      </p>
      <p v-for="note in notes" :key="note.text" class="lead__note">{{ isolateFigures(note.text) }}</p>
      <slot name="answer" />
    </div>
    <div v-if="$slots.default" class="lead__scope"><slot /></div>
  </section>
</template>

<style scoped>
.lead {
    display: grid;
    gap: var(--space-4);
    padding: var(--space-5);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.lead__label {
    margin: 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    font-weight: 500;
    color: var(--text-muted);
}
.lead__value {
    margin: var(--space-1) 0 0;
    font-size: clamp(1.75rem, 1.2rem + 2.4vw, 2.5rem);
    font-weight: 500;
    line-height: var(--leading-tight);
    color: var(--text);
    font-variant-numeric: tabular-nums;
}
/* Words are not set in the type of the figure they stand in for. */
.lead__value--none { font-size: var(--type-4); font-weight: 500; }
.lead__note {
    margin: var(--space-2) 0 0;
    max-width: 34rem;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
}
.lead__scope {
    min-width: 0;
    padding-block-start: var(--space-4);
    border-block-start: 1px solid var(--border);
    font-size: var(--type-1);
    line-height: var(--leading-read);
    color: var(--text-muted);
}
@media (min-width: 820px) {
    .lead { grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr); }
    .lead__scope {
        padding-block-start: 0;
        padding-inline-start: var(--space-5);
        border-block-start: 0;
        border-inline-start: 1px solid var(--border);
    }
}
</style>
