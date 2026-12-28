<script setup>
/* What moves with a figure that turns out lower or higher, and what does not move at all. */
import { computed } from 'vue';
import FigureTable from './FigureTable.vue';
import ListNotes from '../ListNotes.vue';
import PageSection from '../../PageSection.vue';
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
  <PageSection v-if="parts.tables.length > 0 || parts.steady.length > 0 || parts.silent.length > 0" :title="t('legal.scenario.different.title')">
    <template v-for="table in parts.tables" :key="table.key">
      <h3 class="under">{{ table.title }}</h3>
      <FigureTable :table="table" />
    </template>
    <ListNotes :notes="[...parts.steady, ...parts.silent, ...parts.fixed]" />
  </PageSection>
</template>

<style scoped>
.under:not(:first-child) { margin-block-start: var(--space-4); }
.under { margin: var(--space-1) var(--space-1) var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
</style>
