<script setup>
/*
 * The records of one kind: what stands now, what may be done to each, and, closed until somebody
 * asks, what no longer stands.
 */
import FactList from '../FactList.vue';
import OpeningRows from '../OpeningRows.vue';
import Paper from '../Paper.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
    /** Rows from `lib/entityWords.js`. */
    rows: { type: Array, required: true },
    earlier: { type: Array, default: () => [] },
    /** What to say where nothing is on record. */
    empty: { type: String, required: true },
});

const { tn } = useI18n();
</script>

<template>
  <Paper :title="title" :subtitle="subtitle" :slim="rows.length === 0 && earlier.length === 0 && !$slots.default">
    <template #actions><slot name="actions" /></template>
    <OpeningRows v-if="rows.length > 0" v-slot="{ row }" :rows="rows">
      <slot name="said" :row="row" />
      <FactList :facts="row.facts" />
      <div v-if="$slots.acts" class="records__acts"><slot name="acts" :row="row" /></div>
    </OpeningRows>
    <p v-else class="records__none">{{ empty }}</p>
    <slot />
    <details v-if="earlier.length > 0" class="records__earlier">
      <summary>{{ tn('legal.record.earlier', earlier.length) }}</summary>
      <OpeningRows v-slot="{ row }" :rows="earlier"><FactList :facts="row.facts" /></OpeningRows>
    </details>
  </Paper>
</template>

<style scoped>
.records__none { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-3); }
.records__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-3); }
.records__acts:empty { display: none; }
.records__earlier { margin-block-start: var(--space-4); font-size: var(--type-1); }
.records__earlier summary { min-height: var(--space-8); align-content: center; color: var(--text-3); cursor: pointer; }
.records__earlier summary:hover { color: var(--text); }
</style>
