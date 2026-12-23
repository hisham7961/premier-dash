<script setup>
/*
 * The records of one kind: what stands now, what may be done to each, and, closed until somebody
 * asks, what no longer stands.
 */
import FactList from '../FactList.vue';
import OpeningRows from '../OpeningRows.vue';
import PageSection from '../../PageSection.vue';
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
  <PageSection :title="title" :subtitle="subtitle">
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
  </PageSection>
</template>

<style scoped>
.records__none {
    margin: 0;
    padding: 12px 16px;
    border: 1px dashed var(--border-control);
    border-radius: var(--radius-lg);
    font-size: 13.5px;
    line-height: 1.7;
    color: var(--text-muted);
}
.records__acts { display: flex; flex-wrap: wrap; gap: 8px; margin-block-start: 12px; }
.records__acts:empty { display: none; }
.records__earlier { margin-block-start: 8px; font-size: 13.5px; }
.records__earlier summary { padding-block: 6px; color: var(--text-muted); cursor: pointer; }
.records__earlier summary:hover { color: var(--text); }
</style>
