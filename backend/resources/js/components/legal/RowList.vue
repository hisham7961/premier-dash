<script setup>
/*
 * Things a line apart: what each is, what is known of it in a sentence or two, how it stands, and
 * what may be done about it. For what is read and acted on one by one, where a table is for what is
 * compared.
 *
 * Room holds two rows apart and no line does. The state most of them share is said once, beneath.
 */
import OpenableName from '../OpenableName.vue';
import StatusChip from '../StatusChip.vue';
import UiIcon from '../UiIcon.vue';
import { directionOf } from '../../lib/bilingual.js';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';
import { useUsualState } from '../../composables/useUsualState.js';
import ListNotes from './ListNotes.vue';

defineOptions({ inheritAttrs: false });

/** So many letters of a state leave the name its room beside them on a phone. A longer one stands under the name there. */
const SHORT = 16;

const props = defineProps({
    /**
     * `{ key, id?, marked?, name?, to?, followed?, about?, quote?, state?, tone?, done? }`. `about` is a list of
     * sentences, or `{ text, tone }` for one that wants attention; `quote` is what a person wrote;
     * `done` gives the row a mark, ticked or not. `followed()` runs as the link in `to` is followed.
     * `id` lets a link name the row, and `marked` shows which one it named (`useNamedRow`).
     */
    rows: { type: Array, required: true },
    /** Without a frame of its own, inside a region that has one. */
    bare: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const { isSaid, usual } = useUsualState(() => props.rows);
const lines = (row) => (row.about ?? []).filter(Boolean).map((line) => (typeof line === 'string' ? { text: line } : line));
</script>

<template>
  <ul v-bind="$attrs" class="rows" :class="{ 'rows--bare': bare }">
    <li v-for="row in rows" :id="row.id" :key="row.key" class="rows__row" :class="{ 'rows__row--marked': row.marked }">
      <span v-if="row.done !== undefined" class="rows__mark" :class="{ 'rows__mark--done': row.done }">
        <UiIcon v-if="row.done" name="check" :size="13" />
        <span class="sr-only">{{ t(row.done ? 'legal.frame.done' : 'legal.frame.notDone') }}</span>
      </span>
      <div class="rows__text">
        <p v-if="row.name" class="rows__name">
          <OpenableName v-if="row.to" :to="row.to" @click="row.followed?.()"><bdi :dir="directionOf(row.name, locale)">{{ isolateFigures(row.name) }}</bdi></OpenableName>
          <bdi v-else :dir="directionOf(row.name, locale)">{{ isolateFigures(row.name) }}</bdi>
        </p>
        <p v-for="line in lines(row)" :key="line.text" class="rows__about" :class="{ 'rows__about--late': line.tone === 'danger' }">{{ isolateFigures(line.text) }}</p>
        <p v-if="row.quote" class="rows__quote"><bdi dir="auto">{{ row.quote }}</bdi></p>
        <slot name="within" :row="row" />
        <!-- Of what the row is about, and so beside its name: on a phone too, where the buttons drop beneath. -->
        <StatusChip v-if="isSaid(row)" class="rows__state" :class="{ 'rows__state--long': row.state.length > SHORT }" :tone="row.tone" :label="row.state" />
        <span v-else-if="row.state" class="sr-only">{{ row.state }}</span>
      </div>
      <slot name="aside" :row="row" />
      <div v-if="$slots.acts" class="rows__acts"><slot name="acts" :row="row" /></div>
    </li>
  </ul>
  <ListNotes v-if="usual.length > 0" :notes="usual" />
</template>

<style scoped>
.rows {
    container-type: inline-size;
    margin: 0;
    padding: var(--space-2) 0;
    list-style: none;
    background: var(--table-ground, var(--tile));
    border-radius: var(--corner-tile);
}
.rows--bare { padding: 0; background: none; border-radius: 0; }
.rows--bare > .rows__row { padding-inline: 0; }
.rows__row { display: flex; flex-wrap: wrap; align-items: flex-start; gap: var(--space-2) var(--space-4); padding: var(--space-3) var(--table-inset, var(--space-5)); }
.rows__row[id] { scroll-margin-block: 80px; }
.rows__row--marked { background: var(--up); }
/* Without a frame around it the ground of the marked row reaches past the words, so that they keep their line with the others. */
.rows--bare > .rows__row--marked { margin-inline: calc(-1 * var(--space-3)); padding-inline: var(--space-3); border-radius: var(--corner-small); }
.rows__mark {
    flex: none;
    display: grid;
    place-items: center;
    width: 20px;
    height: 20px;
    margin-block-start: var(--space-1);
    color: var(--tile);
    border: 1.5px solid var(--edge);
    border-radius: var(--corner-pill);
}
.rows__mark--done { background: var(--bone); border-color: var(--bone); color: var(--on-bone); }
.rows__text { flex: 1 1 16rem; display: grid; grid-template-columns: minmax(0, 1fr) auto; align-content: start; min-width: 0; overflow-wrap: anywhere; }
.rows__text > :deep(*) { grid-column: 1 / -1; min-width: 0; }
.rows__text > :first-child:not(.rows__state) { grid-column: 1; }
.rows__text > .rows__state { grid-area: 1 / 2; align-self: start; margin-inline-start: var(--space-3); }
/* On the narrowest phones a name keeps the whole line, and its mark stands beneath. */
@media (max-width: 350px) {
    .rows__text > .rows__state { grid-area: auto / 1 / auto / -1; justify-self: start; margin: var(--space-1) 0 0; }
}
@container (max-width: 420px) {
    .rows__text > .rows__state--long { grid-area: auto / 1 / auto / -1; justify-self: start; margin: var(--space-1) 0 0; }
}
/* Beside its mark, on a phone too. */
.rows__mark + .rows__text { flex-basis: 11rem; }
.rows__text p { margin: 0; line-height: var(--leading-body); }
.rows__name { font-size: var(--type-2); font-weight: 500; color: var(--text); }
.rows__name a { color: inherit; }
.rows__about { max-width: 46rem; font-size: var(--type-1); color: var(--text-2); }
.rows__name + .rows__about { margin-block-start: var(--space-1); }
.rows__about:only-child,
.rows__about:first-child:has(+ .rows__state) { color: var(--text); }
.rows__about--late { font-weight: 500; color: var(--critical); }
.rows__text .rows__quote { max-width: 46rem; margin-block-start: var(--space-2); font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); }
/* The marks belong to the words they hold: in a line of the other direction that turns over, they stay on their own sides. */
.rows__quote bdi::before { content: open-quote; }
.rows__quote bdi::after { content: close-quote; }
.rows__quote bdi:dir(ltr) { quotes: '“' '”'; }
.rows__quote bdi:dir(rtl) { quotes: '«' '»'; }
@media (max-width: 640px) { .rows__row { padding-inline: var(--table-inset, var(--space-4)); } }
/* A button is taller than the chip and the name beside it, and is read on the same line as they are. */
.rows__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block: calc(-1 * var(--space-1)); }
.rows__acts:empty { display: none; }
/* In a hand the acts stand under the words, and one without a ground begins where they begin. */
@container (max-width: 330px) { .rows__acts > :deep(.btn--ghost:first-child) { margin-inline-start: calc(var(--space-4) * -1); } }
</style>
