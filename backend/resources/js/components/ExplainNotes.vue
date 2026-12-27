<script setup>
/*
 * How a page's figures are worked out, closed until somebody asks.
 *
 * These sentences are the same on every visit. Open above the figures they are what a reader scrolls
 * past every day to reach the thing that changed. What explains a figure that is missing today does
 * not belong here: `FigureStrip` and `LeadFigure` say that beside the figure.
 */
import { computed } from 'vue';
import { isolateFigures } from './figureText.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /** Sentences; the ones a payload did not send are skipped. */
    notes: { type: Array, default: () => [] },
    title: { type: String, default: null },
});

const { t } = useI18n();
const said = computed(() => [...new Set(props.notes.filter(Boolean))]);
</script>

<template>
  <details v-if="said.length > 0 || $slots.default" class="explain">
    <summary class="explain__title">{{ title ?? t('hint.workedOut') }}</summary>
    <div class="explain__body">
      <p v-for="note in said" :key="note">{{ isolateFigures(note) }}</p>
      <slot />
    </div>
  </details>
</template>

<style scoped>
.explain {
    border-block: 1px solid var(--border);
    font-size: var(--type-1);
}
.explain__title {
    padding: var(--space-3) var(--space-1);
    font-weight: 500;
    color: var(--text-muted);
    cursor: pointer;
}
.explain__title:hover { color: var(--text); }
.explain__body {
    max-width: 46rem;
    padding: 0 var(--space-1) var(--space-4);
    line-height: var(--leading-read);
    color: var(--text-muted);
}
.explain__body p { margin: 0 0 var(--space-2); }
.explain__body p:last-child { margin-block-end: 0; }
</style>
