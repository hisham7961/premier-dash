<script setup>
/* What waits between the business and its advisers, by the engagement it waits under: a name that opens it, and how much. */
import OpenableName from '../../OpenableName.vue';
import { isolateFigures } from '../../figureText.js';

/** `{ what, rows: [{ key, name, to, says }] }` */
defineProps({ groups: { type: Array, required: true } });
</script>

<template>
  <div class="under">
    <ul v-for="group in groups" :key="group.what">
      <li v-for="row in group.rows" :key="row.key">
        <b>{{ isolateFigures(row.says) }}</b>
        <OpenableName :to="row.to" class="under__to"><bdi>{{ row.name }}</bdi></OpenableName>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.under { display: grid; gap: var(--space-4); }
.under ul { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.under li { display: grid; justify-items: start; line-height: var(--leading-head); }
.under b { font-size: var(--type-4); font-weight: var(--weight-lead); }
.under__to { font-size: var(--type-1); color: inherit; text-underline-offset: 3px; overflow-wrap: anywhere; }
</style>
