<script setup>
/*
 * One activity as one line of two halves: the licence that allows it, and that it is carried on. A half is whole once somebody
 * has confirmed its record, hatched while the record only claims it, and a bare groove where nothing is recorded. The two are
 * joined by a knot only where both are there. It is a picture: the word beside it says the same.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';

const props = defineProps({
    /** The dated records of each, as the server gives them. */
    licensed: { type: Array, required: true },
    actual: { type: Array, required: true },
});

const lookOf = (records) => (records.some((one) => one.is_confirmed) ? 'full' : records.length > 0 ? 'open' : 'empty');
const halves = computed(() => [lookOf(props.licensed), lookOf(props.actual)]);
</script>

<template>
  <span class="halves" aria-hidden="true">
    <span v-for="(look, at) in halves" :key="at" class="halves__one" :class="`halves__one--${look}`"><Stretch v-if="look !== 'empty'" :look="look" hue="teal" :round="5" /></span>
    <i v-if="!halves.includes('empty')" class="halves__knot" />
  </span>
</template>

<style scoped>
.halves { position: relative; display: grid; grid-template-columns: 1fr 1fr; align-items: center; column-gap: var(--space-3); block-size: 22px; }
.halves__one { position: relative; block-size: 10px; }
.halves__one--empty { border-radius: var(--corner-pill); box-shadow: inset 0 0 0 1px var(--line); }
.halves__one > * { position: absolute; inset: 0; inline-size: 100%; block-size: 100%; }
.halves__knot { position: absolute; inset-block-start: 4px; inset-inline-start: calc(50% - 7px); inline-size: 14px; block-size: 14px; border-radius: 50%; background: var(--text); }
</style>
