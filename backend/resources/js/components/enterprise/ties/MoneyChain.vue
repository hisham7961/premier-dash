<script setup>
/*
 * The money on its way from the shop to the bank: a stage for each kind of record, a line for each currency, and in each the length that is
 * tied to what comes before or after it. Where a line has no record at a stage, its thread runs through broken.
 */
import { computed } from 'vue';
import TiedCell from './TiedCell.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ stages: { type: Array, required: true } });
const { t } = useI18n();
const currencies = computed(() => [...new Set(props.stages.flatMap(({ rows }) => rows.map(({ currency }) => currency)))]);
const at = (stage, currency) => stage.rows.find((one) => one.currency === currency) ?? null;
</script>

<template>
  <ol class="chain" :class="{ 'chain--one': currencies.length === 1 }" :style="{ '--stages': stages.length, '--lines': currencies.length + 1 }">
    <li v-for="stage in stages" :key="stage.key" class="chain__stage" :class="`hue-${stage.hue}`">
      <h3 class="chain__name">{{ stage.name }}</h3>
      <template v-for="currency in currencies" :key="currency">
        <TiedCell v-if="at(stage, currency)" :one="at(stage, currency)" :hue="stage.hue" />
        <div v-else class="chain__none"><span aria-hidden="true" /><p>{{ t('enterprise.ties.noneIn', { currency }) }}</p></div>
      </template>
    </li>
  </ol>
</template>

<style scoped>
.chain { display: grid; grid-template-columns: repeat(var(--stages), minmax(0, 1fr)); gap: var(--space-5) var(--space-1); margin: var(--space-5) 0 0; padding: 0; list-style: none; }
.chain__stage { display: grid; grid-template-rows: subgrid; grid-row: span var(--lines); align-content: start; min-width: 0; }
.chain__name { display: flex; align-items: center; gap: var(--space-2); margin: 0 0 calc(var(--space-3) * -1); font-size: var(--type-2); font-weight: var(--weight-name); }
.chain__none span { display: block; block-size: var(--space-5); margin-block-end: calc(var(--space-5) + var(--space-1)); border-block-end: 2px dashed var(--hatch); }
.chain__none p { margin: 0; font-size: var(--type-1); color: var(--text-2); }
/* The way in one currency is one line, and has the height of two. */
@media (min-width: 901px) { .chain--one { --band: calc(var(--space-7) * 4); } }
@media (max-width: 900px) {
    .chain { grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
    .chain__stage { grid-template-rows: none; grid-row: auto; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: var(--space-3) var(--space-4); }
    .chain__name { grid-column: 1 / -1; margin: 0; }
    .chain__none { display: none; }
}
</style>
