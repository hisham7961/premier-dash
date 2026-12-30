<script setup>
/*
 * Things that are asked for, one to a row: what it is, how it stands, and what was found.
 *
 * A list and not a table, because the third part is a sentence: on a phone it goes under the other
 * two, and nothing needs a label to be understood.
 */
import StatusChip from '../StatusChip.vue';
import ListNotes from './ListNotes.vue';
import { isolateFigures } from '../figureText.js';
import { useUsualState } from '../../composables/useUsualState.js';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    /** `{ key, name, about?, state, tone, says?, to? }`: `state` is the word on the chip. */
    rows: { type: Array, required: true },
});

/** So many letters of a state leave the name its room beside them on a phone. A longer one stands under the name there. */
const SHORT = 16;
const { isSaid, usual } = useUsualState(() => props.rows);
</script>

<template>
  <ul v-bind="$attrs" class="findings" :class="{ 'findings--told': rows.some((row) => row.says) }">
    <li v-for="row in rows" :key="row.key">
      <div class="findings__what">
        <router-link v-if="row.to" :to="row.to" class="findings__name"><bdi>{{ row.name }}</bdi></router-link>
        <span v-else class="findings__name"><bdi>{{ row.name }}</bdi></span>
        <span v-if="row.about" class="findings__about">{{ isolateFigures(row.about) }}</span>
      </div>
      <StatusChip v-if="isSaid(row)" class="findings__state" :class="{ 'findings__state--long': row.state.length > SHORT }" :tone="row.tone" :label="row.state" />
      <span v-else class="sr-only">{{ row.state }}</span>
      <p v-if="row.says" class="findings__says"><bdi>{{ isolateFigures(row.says) }}</bdi></p>
      <div v-if="$slots.act" class="findings__act"><slot name="act" :row="row" /></div>
    </li>
  </ul>
  <ListNotes v-if="usual.length > 0" :notes="usual" />
</template>

<style scoped>
.findings {
    container-type: inline-size;
    margin: 0;
    padding: var(--space-2) 0;
    list-style: none;
    background: var(--table-ground, var(--tile));
    border-radius: var(--corner-tile);
}
.findings > li {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: baseline;
    gap: var(--space-1) var(--space-4);
    padding: var(--space-3) var(--table-inset, var(--space-5));
}
.findings__name { font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); text-decoration: none; }
a.findings__name:hover { text-decoration: underline; }
.findings__about { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.findings__says { grid-column: 1 / -1; margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.findings__act { grid-column: 1 / -1; margin-inline-start: calc(-1 * var(--space-3)); }
.findings__act:empty { display: none; }
@container (max-width: 420px) { .findings__state--long { grid-column: 1 / -1; justify-self: start; } }
@container (min-width: 44rem) {
    .findings > li { grid-template-columns: minmax(0, 1fr) auto auto; }
    .findings--told > li { grid-template-columns: minmax(0, 5fr) minmax(0, 6fr) auto auto; }
    .findings__says { grid-column: 2; grid-row: 1; }
    .findings__state { grid-column: -3; grid-row: 1; }
    .findings__act { grid-column: -2; grid-row: 1; margin: 0; }
}
</style>
