<script setup>
/*
 * A list whose rows each say how one thing stands, and open on what that rests on.
 *
 * A row that needs somebody is given `open`, so that what there is to do is on the page and the rest
 * waits behind its name.
 */
import StatusChip from '../StatusChip.vue';
import ListNotes from './ListNotes.vue';
import { isolateFigures } from '../figureText.js';
import { useUsualState } from '../../composables/useUsualState.js';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    /**
     * `{ key, id?, name, about?, state?, tone?, aside?, open? }`: `state` is the word on the chip, and
     * `id` lets a link name the row (`useNamedRow`).
     */
    rows: { type: Array, required: true },
});
/** The row, each time it is opened: for one whose content is worth asking for only then. */
defineEmits(['opened']);

const { isSaid, usual } = useUsualState(() => props.rows);
</script>

<template>
  <ul v-bind="$attrs" class="opening">
    <!-- A record's own number is no name for a link: two lists on one page would both have a 1. -->
    <li v-for="row in rows" :id="typeof row.id === 'string' ? row.id : undefined" :key="row.key">
      <details :open="row.open || undefined" @toggle="$event.target.open && $emit('opened', row)">
        <summary>
          <span class="opening__what">
            <span class="opening__name"><bdi>{{ row.name }}</bdi></span>
            <span v-if="row.about" class="opening__about">{{ isolateFigures(row.about) }}</span>
          </span>
          <span v-if="row.aside" class="opening__aside">{{ isolateFigures(row.aside) }}</span>
          <StatusChip v-if="isSaid(row)" class="opening__state" :tone="row.tone" :label="row.state" />
          <span v-else-if="row.state" class="sr-only">{{ row.state }}</span>
        </summary>
        <div class="opening__within"><slot :row="row" /></div>
      </details>
    </li>
  </ul>
  <ListNotes v-if="usual.length > 0" :notes="usual" />
</template>

<style scoped>
.opening {
    --way: var(--space-5); /* From the edge of a row to its words, past the mark that opens it. */
    container-type: inline-size;
    margin: 0;
    padding: var(--space-2) 0;
    list-style: none;
    background: var(--table-ground, var(--tile));
    border-radius: var(--corner-tile);
}
@media (max-width: 640px) { .opening { --way: var(--space-4); } }
/* A long list of short rows, where a wide window has room for two of them beside each other. */
.opening--two { display: grid; align-items: start; column-gap: var(--space-6); }
@media (min-width: 1000px) { .opening--two { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
.opening > li[id] { scroll-margin-block: 80px; }
.opening summary {
    position: relative;
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: baseline;
    gap: var(--space-1) var(--space-4);
    min-height: 44px;
    padding: var(--space-3) var(--table-inset, var(--space-5));
    padding-inline-start: calc(var(--table-inset, var(--space-5)) + var(--way));
}
.opening summary::before { position: absolute; inset-inline-start: var(--table-inset, var(--space-5)); inset-block-start: 18px; }
.opening summary:hover .opening__name { text-decoration: underline; text-underline-offset: 0.3em; }
.opening summary:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: -2px; border-radius: var(--corner-inner); }
.opening__name { font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.opening__about { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.opening__aside { grid-column: 1; font-size: var(--type-1); color: var(--text-3); }
.opening__state { grid-column: 2; grid-row: 1; justify-self: end; }
.opening__within { padding: var(--space-1) var(--table-inset, var(--space-5)) var(--space-5); padding-inline-start: calc(var(--table-inset, var(--space-5)) + var(--way)); }
.opening__within > :slotted(*) { --table-inset: 0px; }
/* In the narrowest column the name keeps its line, and how it stands is said beneath. */
@container (max-width: 17rem) { .opening summary { grid-template-columns: minmax(0, 1fr); } .opening__state { grid-area: auto / 1; justify-self: start; } }
@container (min-width: 40rem) {
    .opening summary { grid-template-columns: minmax(0, 1fr) auto auto; }
    .opening__aside { grid-column: 2; }
    .opening__state { grid-column: 3; }
}
</style>
