<script setup>
/*
 * The colleagues of an office as they work for each other: whoever leads, and joined to them by one line the people who work for them, each
 * with their letters large, what they are and their part here. The line says who the manager is; it is written only where nobody of the office
 * is. Who has left stands without lines, with the day they worked until.
 */
import { computed } from 'vue';
import ColleagueBranch from './ColleagueBranch.vue';
import { branchesOf } from '../../../lib/workforce/colleagues.js';

const props = defineProps({
    /** `people` of `GET people`, each with `who`. */
    people: { type: Array, required: true },
    past: { type: Boolean, default: false },
});
const branches = computed(() => (props.past ? props.people.map((one) => ({ one, team: [] })) : branchesOf(props.people)));
</script>

<template>
  <ul class="wall">
    <ColleagueBranch v-for="branch in branches" :key="branch.one.id" :branch="branch" :past="past" begins />
  </ul>
</template>

<style scoped>
.wall { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 230px), 1fr)); gap: var(--space-6) var(--space-5); margin: 0; padding: 0; list-style: none; }
@media (max-width: 640px) { .wall { gap: var(--space-5); } }
</style>
