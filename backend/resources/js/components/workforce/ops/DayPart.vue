<script setup>
/* One part of a day: its number, the first of its work, and how many more there are. What is closed to the reader is said to be, without its name. */
import OpenableLink from '../../legal/OpenableLink.vue';
import LineRows from '../shared/LineRows.vue';
import OneLine from '../shared/OneLine.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import FigureText from '../../ui/FigureText.vue';
import { hereOf } from '../../../lib/workforce/gov.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
    /** `[{ order, title, to, who }]` with whatever its slot draws beside it. */
    rows: { type: Array, required: true },
    /** Of all, where the rows are cut. */
    count: { type: Number, required: true },
    empty: { type: String, required: true },
    /** The list of all of them, where there is one. */
    all: { type: String, default: null },
});

const { t, tn, locale } = useI18n();
</script>

<template>
  <WorkforceRegion :title="title" :subtitle="subtitle" :is-empty="() => rows.length === 0" :empty="empty">
    <template v-if="count > 0" #actions><strong class="many"><FigureText :value="count" kind="count" /></strong></template>
    <LineRows :label="title">
      <OneLine v-for="row in rows" :key="row.order" :who="row.who ?? null" :name="row.title ?? t('workforce.ops.list.closed')" :to="row.title ? hereOf(row.to) : null">
        <template v-if="row.who" #under><bdi>{{ inLocale(row.who, 'name', locale) }}</bdi></template>
        <template #end><slot :row="row" /></template>
      </OneLine>
    </LineRows>
    <p v-if="count > rows.length" class="rest"><span>{{ isolateFigures(tn('workforce.ops.list.more', count - rows.length)) }}</span>{{ ' ' }}<OpenableLink v-if="all" :to="all">{{ t('workforce.ops.list.all') }}</OpenableLink></p>
  </WorkforceRegion>
</template>

<style scoped>
.many { font-size: var(--type-5); line-height: var(--leading-tight); font-weight: 300; }
.rest { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-3); }
.rest a { color: var(--text-2); }
</style>
