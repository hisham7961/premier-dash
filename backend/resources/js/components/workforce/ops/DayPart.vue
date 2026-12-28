<script setup>
/* One part of a day: its number, the first of its work, and how many more there are. What is closed to the reader is said to be, without its name. */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import OpenableName from '../../OpenableName.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { formatNumber } from '../../../lib/format.js';
import { hereOf } from '../../../lib/workforce/gov.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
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
const heading = computed(() => (props.count > 0 ? `${props.title} (${formatNumber(props.count, { locale: locale.value })})` : props.title));
</script>

<template>
  <WorkforceRegion :title="heading" :subtitle="subtitle" :is-empty="() => rows.length === 0" :empty="empty">
    <ul class="day">
      <li v-for="row in rows" :key="row.order">
        <span class="day__what"><OpenableName v-if="row.title" :to="hereOf(row.to)"><bdi>{{ row.title }}</bdi></OpenableName><span v-else class="day__closed">{{ t('workforce.ops.list.closed') }}</span> <small v-if="row.who"><bdi>{{ inLocale(row.who, 'name', locale) }}</bdi></small></span>
        <span class="day__more"><slot :row="row" /></span>
      </li>
    </ul>
    <p v-if="count > rows.length" class="day__rest"><span>{{ isolateFigures(tn('workforce.ops.list.more', count - rows.length)) }}</span>{{ ' ' }}<OpenableLink v-if="all" :to="all">{{ t('workforce.ops.list.all') }}</OpenableLink></p>
  </WorkforceRegion>
</template>

<style scoped>
.day { margin: 0; padding: 0; list-style: none; }
.day li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-1) var(--space-4); padding: var(--space-3) 0; border-block-end: 1px solid var(--border); font-size: var(--type-2); line-height: var(--leading-body); }
.day li:last-child { border-block-end: 0; }
.day__what { flex: 1 1 260px; min-width: 0; overflow-wrap: anywhere; }
.day small { font-size: var(--type-1); color: var(--text-muted); }
.day__rest a, .day__more :deep(a) { color: var(--brand-ink); }
.day__closed, .day__rest { color: var(--text-muted); }
.day__rest { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-read); }
</style>
