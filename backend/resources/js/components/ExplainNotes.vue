<script setup>
/*
 * How a page's figures are worked out, closed until somebody asks.
 *
 * These sentences are the same on every visit. Open above the figures they are what a reader scrolls
 * past every day to reach the thing that changed. What explains a figure that is missing today does
 * not belong here: `FigureStrip` and `LeadFigure` say that beside the figure.
 */
import { computed } from 'vue';
import NoteMark from './ui/NoteMark.vue';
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
  <NoteMark v-if="said.length > 0 || $slots.default" :title="title ?? t('hint.workedOut')">
    <p v-for="note in said" :key="note">{{ isolateFigures(note) }}</p>
    <slot />
  </NoteMark>
</template>
