<script setup>
/* Beneath a block: why some of its figures are missing, and what the estimated ones rest on. Each reason once, with what it is about. */
import { computed } from 'vue';
import NoteLine from '../ui/NoteLine.vue';
import { isolateFigures } from '../figureText.js';
import { aboutWhom, figureNotes } from '../../lib/figureNotes.js';
import { formatList, formatNumber } from '../../lib/format.js';
import { sentencesIn } from '../../lib/sentences.js';
import { useI18n } from '../../i18n/index.js';

/** Beyond these the others are counted, or the few named that it is not true of: a reason that is true of forty rows is not a list of forty names. */
const NAMED = 3;

const props = defineProps({
    /** `[{ label, metric }]`, those that are there among them. */
    figures: { type: Array, required: true },
    /** Where none of them is drawn there is nothing to look them up in: each is called by its name, and none is told by the others. */
    named: Boolean,
});
const { t, tn, locale } = useI18n();
/** A reason that names every day it is true of is taken sentence by sentence, so that the first of it is read and the rest is a press away. */
const notes = computed(() => figureNotes(props.figures, { t, locale: locale.value, basis: true })
    .flatMap((note) => sentencesIn(note.text).map((text, at) => ({ ...note, text, goesOn: at > 0 }))));

function about({ labels }) {
    const { but, names, rest } = props.named ? { names: [...new Set(labels)], rest: 0 } : aboutWhom(labels, props.figures.map(({ label }) => label), NAMED);
    const list = formatList(names, locale.value);

    if (but) return t('enterprise.ground.allBut', { names: list });

    return rest > 0 ? tn('enterprise.ground.andMore', rest, { names: list, count: formatNumber(rest, { locale: locale.value }) }) : list;
}
</script>

<template>
  <NoteLine :notes="notes" marked :most="2">
    <template #default="{ note }"><strong v-if="!note.all && !note.goesOn" class="why__about">{{ isolateFigures(about(note)) }}</strong>{{ ' ' }}{{ isolateFigures(note.text) }}</template>
  </NoteLine>
</template>

<style scoped>
.why__about { font-weight: 500; color: var(--text); }
.why__about::after { content: ':'; }
</style>
