<script setup>
/*
 * The figures behind a picture, to the last digit, for everybody: whoever cannot see the picture, whoever
 * copies a number out of it, and whoever wants to check it.
 */
import DataTable from '../DataTable.vue';
import FoldedPart from '../legal/FoldedPart.vue';
import { useI18n } from '../../i18n/index.js';

defineProps({
    /** `[{ key, label }]`, the first of them what a row is called by. */
    columns: { type: Array, required: true },
    /** `[{ id, [key]: text }]`, written already. */
    rows: { type: Array, required: true },
});
const { t } = useI18n();
</script>

<template>
  <FoldedPart :label="t('enterprise.ground.asTable')">
    <DataTable :columns="columns.map((column, at) => ({ ...column, primary: at === 0, numeric: at > 0, sentence: at > 0 }))" :rows="rows" :most="12" />
  </FoldedPart>
</template>
