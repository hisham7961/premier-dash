<script setup>
/*
 * A table with a single row, read as what it says: the row by its name, and each of its figures under the name of its column, side by
 * side. What the opening of the view has told already, with the same name and the same figure, is not told again.
 */
import OpenableName from '../../OpenableName.vue';

defineProps({
    name: { type: String, required: true },
    link: { type: String, default: null },
    /** `{ key, label }` of every column that is left to tell; its cell is the slot `cell`. */
    columns: { type: Array, required: true },
});
</script>

<template>
  <div class="one">
    <p class="one__name"><OpenableName :to="link"><bdi>{{ name }}</bdi></OpenableName></p>
    <dl v-if="columns.length > 0" class="one__facts">
      <div v-for="column in columns" :key="column.key" :class="{ 'is-long': column.isLong }"><dt>{{ column.label }}</dt><dd><slot name="cell" :column="column" /></dd></div>
    </dl>
  </div>
</template>

<style scoped>
.one { container-type: inline-size; display: grid; gap: var(--space-4); }
.one__name { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.one__facts { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 136px), 1fr)); gap: var(--space-4) var(--space-5); margin: 0; }
/* A sentence stands beside the figures where it finds the room, and under them where it does not. */
.one__facts .is-long { grid-column: 1 / -1; }
@container (min-width: 900px) { .one__facts .is-long { grid-column: span 4; } }
/* A state in words of its own is wider than a figure, and its mark does not run over the next one. */
@media (min-width: 380px) { .one__facts > div:has(.chip) { grid-column: span 2; } }
.one__facts dt { color: var(--text-3); font-size: var(--type-0); line-height: var(--leading-head); }
.one__facts dd { min-inline-size: 0; margin: var(--space-1) 0 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.one__facts .is-long dd { font-size: var(--type-1); font-weight: var(--weight-text); line-height: var(--leading-body); }
</style>
