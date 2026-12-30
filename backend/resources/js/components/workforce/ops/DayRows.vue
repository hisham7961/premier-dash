<script setup>
/* The work of one part of a day, and how much more there is. What is closed to the reader is said to be, without its name. */
import LineRows from '../shared/LineRows.vue';
import MoreOf from './MoreOf.vue';
import OneLine from '../shared/OneLine.vue';
import { hereOf } from '../../../lib/workforce/gov.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `[{ order, title, to, who }]` with whatever its slot draws beside it. */
    rows: { type: Array, required: true },
    /** Of all, where the rows are cut. */
    count: { type: Number, required: true },
    /** The list of all of them, where there is one. */
    all: { type: String, default: null },
});
const { t, locale } = useI18n();
</script>

<template>
  <LineRows>
    <OneLine v-for="row in rows" :key="row.order" :who="row.who ?? null" :name="row.title ?? t('workforce.ops.list.closed')" :to="row.title ? hereOf(row.to) : null">
      <template v-if="row.who || $slots.under" #under><bdi v-if="row.who">{{ inLocale(row.who, 'name', locale) }}</bdi><slot name="under" :row="row" /></template>
      <template #end><slot :row="row" /></template>
    </OneLine>
  </LineRows>
  <MoreOf :rows="rows" :count="count" :all="all" />
</template>
