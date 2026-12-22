<script setup>
/* What is known about one thing, a line each: a label, and what stands beside it. */
import { isolateFigures } from '../figureText.js';

defineProps({
    /**
     * `{ key, label, value, note?, name?, mono? }`. `name` is a name or a number from the record,
     * which keeps its own direction; anything else is words of this page. A fact with no value is
     * not drawn.
     */
    facts: { type: Array, required: true },
});
</script>

<template>
  <dl class="facts">
    <template v-for="fact in facts" :key="fact.key">
      <div v-if="fact.value !== null && fact.value !== undefined && fact.value !== ''" class="facts__row">
        <dt>{{ fact.label }}</dt>
        <dd>
          <bdi v-if="fact.name || fact.mono" :class="{ mono: fact.mono }">{{ fact.value }}</bdi>
          <template v-else>{{ isolateFigures(String(fact.value)) }}</template>
          <div v-if="fact.note" class="facts__note">{{ fact.note }}</div>
        </dd>
      </div>
    </template>
  </dl>
</template>

<style scoped>
.facts { display: grid; gap: 0; margin: 0; font-size: 14px; line-height: 1.7; }
.facts__row {
    display: grid;
    grid-template-columns: minmax(0, 2fr) minmax(0, 3fr);
    gap: 2px 14px;
    padding-block: 7px;
    border-block-end: 1px solid var(--border);
}
.facts__row:last-child { border-block-end: 0; }
.facts dt { color: var(--text-muted); }
.facts dd { margin: 0; min-width: 0; color: var(--text); overflow-wrap: anywhere; }
.facts .mono { font-size: 12px; }
.facts__note { font-size: 13px; color: var(--text-muted); }
</style>
