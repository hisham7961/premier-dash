<script setup>
/* One cell of a table that `lib/scenarioTables.js` describes: a name with its terms, an answer, a figure or words. */
import FigureValue from '../../FigureValue.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { nameIn } from '../../../lib/legalRisk.js';
import { decimalSign } from '../../../lib/money.js';

defineProps({
    row: { type: Object, required: true },
    column: { type: Object, required: true },
});
</script>

<template>
  <template v-if="column.primary">
    <OpenableName v-if="row.to" :to="row.to" class="open">{{ isolateFigures(nameIn(row[column.key])) }}</OpenableName>
    <component :is="row.supposed ? 'strong' : 'span'" v-else>{{ isolateFigures(nameIn(row[column.key])) }}</component>
    <span v-for="line in [row.under ?? []].flat()" :key="line" class="under">{{ isolateFigures(line) }}</span>
  </template>
  <StatusChip v-else-if="column.kind === 'answer'" :tone="row[column.key].tone" :label="row[column.key].label" />
  <template v-else-if="column.numeric && column.kind">
    <FigureValue v-if="row[column.key]" :metric="row[column.key]" :kind="row.kind ?? column.kind" :signed="column.signed === true && decimalSign(row[column.key].value) !== 0" />
    <span v-else class="none">{{ column.none }}</span>
  </template>
  <template v-else-if="row[column.key]">{{ isolateFigures(row[column.key]) }}</template>
  <span v-else-if="row[column.key] !== ''" class="none">{{ column.none }}</span>
</template>

<style scoped>
.open { color: var(--brand-ink); text-underline-offset: 3px; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); line-height: var(--leading-body); font-weight: 400; color: var(--text-muted); }
.none { font-size: var(--type-1); color: var(--text-muted); }
</style>
