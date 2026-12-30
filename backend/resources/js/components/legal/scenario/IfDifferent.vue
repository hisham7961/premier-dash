<script setup>
/* What moves with a figure that turns out lower or higher, and what does not move at all. */
import { computed } from 'vue';
import FigureTable from './FigureTable.vue';
import ListNotes from '../ListNotes.vue';
import SheetPart from '../../layout/SheetPart.vue';
import { ifDifferent } from '../../../lib/scenarioTables.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    answer: { type: Object, required: true },
    reader: { type: Object, required: true },
});

const { t } = useI18n();
const parts = computed(() => ifDifferent(props.answer, props.reader));
</script>

<template>
  <SheetPart v-if="parts.tables.length > 0 || parts.steady.length > 0 || parts.silent.length > 0" :title="t('legal.scenario.different.title')">
    <div v-if="parts.tables.length > 0" class="levers">
      <section v-for="table in parts.tables" :key="table.key" :class="{ 'is-wide': table.columns.length > 2 }">
        <h4>{{ table.title }}</h4>
        <FigureTable :table="table" bars />
      </section>
    </div>
    <ListNotes :notes="[...parts.steady, ...parts.silent, ...parts.fixed]" />
  </SheetPart>
</template>

<style scoped>
.levers { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); gap: var(--space-5) var(--space-7); }
.levers .is-wide { grid-column: 1 / -1; }
.levers h4 { margin: 0 0 var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); }
</style>
