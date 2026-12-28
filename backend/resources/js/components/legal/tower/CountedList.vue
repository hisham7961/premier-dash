<script setup>
/* What a count was made of, a line each, and how many more there are than the answer lists. */
import RowList from '../RowList.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    title: { type: String, default: null },
    /** As `RowList` takes them. */
    rows: { type: Array, required: true },
    total: { type: Number, required: true },
});

const { tn } = useI18n();
</script>

<template>
  <div>
    <h4 v-if="title" class="title">{{ title }}</h4>
    <RowList :rows="rows" bare>
      <template v-if="$slots.within" #within="{ row }"><slot name="within" :row="row" /></template>
      <template v-if="$slots.aside" #aside="{ row }"><slot name="aside" :row="row" /></template>
    </RowList>
    <p v-if="total > rows.length" class="more">{{ isolateFigures(tn('legal.tower.more', total - rows.length)) }}</p>
  </div>
</template>

<style scoped>
.title { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text-2); }
.more { margin: var(--space-1) 0 0; font-size: var(--type-1); color: var(--text-3); }
</style>
