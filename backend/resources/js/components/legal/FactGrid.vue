<script setup>
/*
 * What is known about one thing, its label over it, as many beside each other as there is room for: for the lead of a record, where
 * a list down the page would leave half of it empty. A narrow place says with `--fact` how little room one of them may have. It takes the facts of `FactList`.
 */
import OpenableName from '../OpenableName.vue';
import { isolateFigures } from '../figureText.js';

defineProps({ facts: { type: Array, required: true } });
const isThere = ({ value }) => value !== null && value !== undefined && value !== '';
</script>

<template>
  <dl class="grid">
    <div v-for="fact in facts.filter(isThere)" :key="fact.key" :class="{ long: fact.sentence || String(fact.value).length > 44 }">
      <dt>{{ fact.label }}</dt>
      <dd>
        <template v-if="fact.sentence">{{ isolateFigures(String(fact.value)) }}</template>
        <OpenableName v-else :to="fact.to"><bdi>{{ isolateFigures(String(fact.value)) }}</bdi></OpenableName>
        <span v-if="fact.note" class="note">{{ isolateFigures(String(fact.note)) }}</span>
      </dd>
    </div>
  </dl>
</template>

<style scoped>
.grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, var(--fact, 11rem)), 1fr)); gap: var(--space-4) var(--space-5); margin: 0; font-size: var(--type-2); line-height: var(--leading-head); }
.grid > div { min-width: 0; }
.grid .long { grid-column: span 2; }
.grid dt { margin-block-end: var(--space-1); font-size: var(--type-1); color: var(--text-3); }
.grid dd { margin: 0; font-weight: var(--weight-name); overflow-wrap: anywhere; }
.note { display: block; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
@media (max-width: 480px) { .grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-4) var(--space-3); } }
</style>
