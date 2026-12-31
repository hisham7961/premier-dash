<script setup>
/* How often it was told, and the last who were told of it: the employee, for whom, and when. The log of this one thing is a page on. */
import FigureText from '../../ui/FigureText.vue';
import Tile from '../../layout/Tile.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ item: { type: Object, required: true }, grips: { type: Object, default: () => ({}) } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.memory.item.${key}`, values);
const toldTo = (one) => (one.through ? word('through', { name: asWritten(inLocale(one.through, 'name', locale.value)), person: asWritten(one.by.name ?? word('nobody')) }) : asWritten(one.by.name ?? word('nobody')));
</script>

<template>
  <Tile hue="orchid" :title="word('use')" :grips="grips" :to="{ path: '/workforce/memory', query: { part: 'reads', 'log.knowledge_id': item.id } }">
    <div class="told">
      <p class="told__n"><FigureText :value="item.use.times" kind="count" aria-hidden="true" /><span class="sr-only">{{ isolateFigures(tn('workforce.memory.item.times', item.use.times, { n: formatNumber(item.use.times, { locale }) })) }}</span></p>
      <ul><li v-for="(one, index) in item.use.last" :key="index"><b>{{ isolateFigures(toldTo(one)) }}</b><span>{{ isolateFigures(formatDateTime(one.at, locale)) }}</span></li></ul>
    </div>
  </Tile>
</template>

<style scoped>
.told { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: start; gap: var(--space-5); }
.told__n { margin: 0; font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-figure); }
.told ul { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.told li { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.told b { font-weight: var(--weight-name); overflow-wrap: anywhere; }
</style>
