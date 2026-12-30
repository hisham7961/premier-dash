<script setup>
/* A choice or a change as its two sides: the duties that differ or may, and behind them those that apply either way. */
import ClosedList from './ClosedList.vue';
import FigureTable from './FigureTable.vue';
import SheetPart from '../../layout/SheetPart.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** One entry of `differences()`. */
    difference: { type: Object, required: true },
});

const { t, tn } = useI18n();
</script>

<template>
  <SheetPart :title="difference.title" :flush="difference.rows.length > 0">
    <FigureTable v-if="difference.rows.length > 0" :table="difference" />
    <p v-else class="none">{{ t('legal.scenario.differs.nothing') }}</p>
    <ClosedList class="same" :title="tn('legal.scenario.differs.same', difference.same.length)" :items="difference.same" />
  </SheetPart>
</template>

<style scoped>
.same { padding-inline: var(--table-inset, 0px); }
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
</style>
