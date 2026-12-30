<script setup>
/*
 * Lines that each say what the rules answered: a name, whose or where it is under it, the bar of its answers and what stands at its
 * end. A line of which nothing is known has no counts and no bar: a nought there would say that nothing is owed.
 */
import { computed } from 'vue';
import AnswerBar from './AnswerBar.vue';

const props = defineProps({
    /** `{ key, name, to?, counts, isKnown }` */
    rows: { type: Array, required: true },
    /** The most of all lines on the page these are read against, where there are others. */
    most: { type: Number, default: null },
});
const longest = computed(() => props.most ?? Math.max(1, ...props.rows.filter(({ isKnown }) => isKnown).map(({ counts }) => counts.in_all ?? counts.yes + counts.unknown + counts.exempt + counts.no)));
</script>

<template>
  <ul class="rows">
    <li v-for="row in rows" :key="row.key">
      <div class="rows__what">
        <router-link :to="row.to" class="rows__name"><bdi>{{ row.name }}</bdi></router-link>
        <div class="rows__under"><slot name="under" :row="row" /></div>
      </div>
      <AnswerBar v-if="row.isKnown" :counts="row.counts" :most="longest" />
      <span v-else class="rows__none"><slot name="unknown" :row="row" /></span>
      <div v-if="$slots.end" class="rows__end"><slot name="end" :row="row" /></div>
    </li>
  </ul>
</template>

<style scoped>
.rows { container-type: inline-size; margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.rows li { display: grid; grid-template-columns: minmax(0, 15rem) minmax(0, 1fr) minmax(0, 8rem); align-items: center; gap: var(--space-2) var(--space-5); min-block-size: 56px; padding-block: var(--space-2); }
.rows li:not(:has(> .rows__end)) { grid-template-columns: minmax(0, 20rem) minmax(0, 1fr); }
.rows__name { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); text-decoration: none; }
.rows__name:hover { text-decoration: underline; text-underline-offset: 4px; }
.rows__under { color: var(--text-2); }
.rows__under :deep(a) { color: inherit; text-decoration: none; }
.rows__under :deep(a:hover) { text-decoration: underline; text-underline-offset: 4px; }
.rows__end { color: var(--text-2); }
@container (max-width: 600px) {
    .rows li, .rows li:not(:has(> .rows__end)) { grid-template-columns: minmax(0, 1fr); padding-block: var(--space-3); }
}
</style>
