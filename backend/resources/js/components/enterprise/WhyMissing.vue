<script setup>
/* Beneath a block: why some of its figures are missing, and what the estimated ones rest on. Each reason once, with what it is about. */
import { computed } from 'vue';
import { isolateFigures } from '../figureText.js';
import { figureNotes } from '../../lib/figureNotes.js';
import { formatList, formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

/** Beyond these the others are counted: a reason that is true of forty rows is not a list of forty names. */
const NAMED = 3;

const props = defineProps({
    /** `[{ label, metric }]`, those that are there among them. */
    figures: { type: Array, required: true },
});
const { t, tn, locale } = useI18n();
const notes = computed(() => figureNotes(props.figures, { t, locale: locale.value, basis: true }));

function about({ labels }) {
    const names = [...new Set(labels)];
    const rest = names.length - NAMED;

    return rest > 0 ? tn('enterprise.ground.andMore', rest, { names: formatList(names.slice(0, NAMED), locale.value), count: formatNumber(rest, { locale: locale.value }) }) : formatList(names, locale.value);
}
</script>

<template>
  <ul v-if="notes.length > 0" class="why">
    <li v-for="note in notes" :key="note.text"><strong v-if="!note.all" class="why__about">{{ isolateFigures(about(note)) }}</strong>{{ ' ' }}{{ isolateFigures(note.text) }}</li>
  </ul>
</template>

<style scoped>
.why {
    display: grid;
    gap: 4px;
    margin: 0;
    padding: 0;
    list-style: none;
    font-size: 0.8125rem;
    line-height: 1.7;
    color: var(--text-muted);
}
.why__about { font-weight: 600; color: var(--text); }
.why__about::after { content: ':'; }
</style>
