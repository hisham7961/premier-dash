<script setup>
/*
 * The companies that have none of what a table counts, named together in one line under it: a row of noughts for each would
 * hide the row that has something. Each still opens its own list, by its address or by `pick` where the page changes in place.
 *
 *     <NoneIn :label="t('legal.frame.noneIn')" :rows="[{ key, name, note?, to? }]" @pick="open($event.key)" />
 */
import OpenableName from '../OpenableName.vue';

defineProps({
    label: { type: String, required: true },
    rows: { type: Array, required: true },
});
defineEmits(['pick']);
</script>

<template>
  <p v-if="rows.length > 0" class="none">
    <span>{{ label }}</span>
    <span v-for="row in rows" :key="row.key">
      <OpenableName v-if="row.to" :to="row.to"><bdi>{{ row.name }}</bdi></OpenableName>
      <button v-else-if="row.picks" type="button" class="none__pick" @click="$emit('pick', row)"><bdi>{{ row.name }}</bdi></button>
      <bdi v-else>{{ row.name }}</bdi>
      <template v-if="row.note"> (<bdi>{{ row.note }}</bdi>)</template>
    </span>
  </p>
</template>

<style scoped>
.none {
    display: flex;
    flex-wrap: wrap;
    gap: var(--space-1) var(--space-4);
    margin: 0;
    padding: var(--space-3) var(--table-inset, var(--space-5)) var(--space-4);
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-3);
}
.none a, .none__pick { color: var(--text-2); }
.none__pick { padding: 0; font: inherit; text-decoration: underline; text-decoration-color: var(--control); text-underline-offset: 4px; background: none; border: 0; cursor: pointer; }
</style>
