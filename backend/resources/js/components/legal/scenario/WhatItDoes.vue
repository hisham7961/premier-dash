<script setup>
/*
 * What the scenario does to sales, to profit and to what is left after tax: for the company it is
 * about, and for the companies seen together. A table that waits for something nobody has stated says so once.
 */
import FigureTable from './FigureTable.vue';
import ListNotes from '../ListNotes.vue';
import SheetPart from '../../layout/SheetPart.vue';

defineProps({
    /** The answer of `whatItDoes()`. */
    does: { type: Object, required: true },
});
</script>

<template>
  <SheetPart v-for="table in does.tables" :key="table.key" :title="table.title" :flush="table.columns.length > 2" :beside="table.columns.length < 3"><FigureTable :table="table" /></SheetPart>
  <SheetPart v-if="does.notes.length > 0"><ListNotes :notes="does.notes" /></SheetPart>
</template>
