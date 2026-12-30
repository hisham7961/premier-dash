<script setup>
/* What was finished on a day, on the hue of what is in order: each with the way to its result, or that a person closed it without one. */
import DayRows from './DayRows.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({ rows: { type: Array, required: true }, count: { type: Number, required: true }, all: { type: String, default: null }, grips: { type: Object, default: () => ({}) } });
const { t } = useI18n();
const word = (key) => t(`workforce.ops.day.${key}`);
</script>

<template>
  <Tile :title="word('finished')" hue="teal" :grips="grips">
    <DayRows :rows="rows" :count="count" :all="all">
      <template #default="{ row }"><OpenableLink v-if="row.result" :to="`/workforce/results/${row.result}`">{{ word('result') }}</OpenableLink><span v-else>{{ word('noResult') }}</span></template>
    </DayRows>
  </Tile>
</template>
