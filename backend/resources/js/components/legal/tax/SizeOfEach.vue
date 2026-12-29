<script setup>
/*
 * Entries of a register by their size, on one scale and the largest first: solid where an entry counts, hatched where it still waits
 * and counts for nothing. `rows`: `{ key, name, metric, open }`, all in one currency.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';

const props = defineProps({ rows: { type: Array, required: true }, hue: { type: String, default: 'sky' } });

const sizeOf = ({ metric }) => Math.abs(Number(metric.value));
const most = computed(() => Math.max(...props.rows.map(sizeOf)) || 1);
const drawn = computed(() => props.rows.toSorted((a, b) => sizeOf(b) - sizeOf(a)).map((row) => ({ ...row, share: (sizeOf(row) / most.value) * 100 })));
</script>

<template>
  <ul class="sizes" :class="`hue-${hue}`">
    <li v-for="row in drawn" :key="row.key">
      <svg aria-hidden="true" :style="{ inlineSize: `max(10px, ${row.share}%)` }"><rect width="100%" height="100%" rx="12" :fill="row.open ? `url(#hatch-${hue})` : 'var(--hue)'" /></svg>
      <span>{{ row.name }}</span> <b><FigureText :metric="row.metric" /></b>
    </li>
  </ul>
</template>

<style scoped>
.sizes { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); color: var(--text-2); }
.sizes li { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: var(--space-1) var(--space-4); }
.sizes svg { flex: none; block-size: 44px; margin-inline-end: 100%; transition: inline-size var(--time-base) var(--spring); }
.sizes b { font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
</style>
