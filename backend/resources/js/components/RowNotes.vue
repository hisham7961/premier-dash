<script setup>
/*
 * Beneath a table, a ranking, a chart or a handful of figures: which of them are estimates and what they
 * rest on, and which are missing where nothing above says so.
 *
 * The mark beside a figure gives its reason on hover, which a finger cannot do, and a chart has no cells.
 */
import { computed } from 'vue';
import EstimateMark from './EstimateMark.vue';
import { isolateFigures } from './figureText.js';
import { figuresAreSupposed } from '../composables/useEstimates.js';
import { rowNotes } from '../lib/figureNotes.js';
import { formatList } from '../lib/format.js';
import { isEstimate } from '../lib/metric.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /** `{ label, total?, of }`: a figure's name, what it comes to over all rows, and where a row keeps it. */
    figures: { type: Array, required: true },
    /** Left out where the figures stand on their own and in no rows. */
    rows: { type: Array, default: () => [{}] },
    nameOf: { type: Function, default: () => '' },
    missing: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
const saidAlready = figuresAreSupposed();

const notes = computed(() =>
    rowNotes(props.figures, props.rows, { t, locale: locale.value, nameOf: props.nameOf, missing: props.missing })
        .filter((note) => !saidAlready || !isEstimate(note.metric))
        .map((note) => ({
            ...note,
            about: formatList(note.figures, locale.value),
            where: formatList([
                ...note.rows,
                ...(note.more && note.rows.length ? [t('metric.andMore', { n: note.more })] : []),
                ...(note.more && !note.rows.length ? [tn('metric.moreRows', note.more)] : []),
            ], locale.value),
        })),
);
</script>

<template>
  <ul v-if="notes.length" class="notes">
    <li v-for="(note, at) in notes" :key="at">
      <strong class="notes__about"><bdi>{{ note.about }}</bdi></strong>
      <template v-if="note.where"> (<bdi>{{ note.where }}</bdi>)</template>
      {{ ' ' }}<EstimateMark :metric="note.metric" />
      {{ note.text === null ? '' : isolateFigures(note.text) }}
    </li>
  </ul>
</template>

<style scoped>
.notes {
    display: grid;
    gap: var(--space-2);
    margin: 0;
    padding: 0;
    list-style: none;
    font-size: var(--type-0);
    line-height: var(--leading-body);
    color: var(--text-muted);
}
.notes__about {
    font-weight: 500;
    color: var(--text);
}
</style>
