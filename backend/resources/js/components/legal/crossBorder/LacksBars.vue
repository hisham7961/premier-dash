<script setup>
/*
 * Which papers a set of agreements lacks, and how many of them lack each: a band as long as its share of them all, the longest
 * first, with the count at its end. It counts what the rows themselves say.
 *
 *     <LacksBars :rows="agreements" />
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ rows: { type: Array, required: true } });
const { t, locale } = useI18n();

const lacks = computed(() => {
    const counted = new Map();
    for (const purpose of props.rows.flatMap(({ missing }) => missing)) counted.set(purpose, (counted.get(purpose) ?? 0) + 1);

    return [...counted].sort(([, a], [, b]) => b - a).map(([key, count]) => ({ key, count, name: t(`legal.crossBorder.agreement.purpose.${key}`), part: (count / props.rows.length) * 100 }));
});
</script>

<template>
  <dl v-if="lacks.length > 0" class="lacks">
    <div v-for="one in lacks" :key="one.key">
      <dt>{{ one.name }}</dt>
      <dd><span class="lacks__way" aria-hidden="true"><Stretch hue="amber" :style="{ inlineSize: `${one.part}%` }" /></span> <b>{{ formatNumber(one.count, { locale }) }}</b></dd>
    </div>
  </dl>
</template>

<style scoped>
.lacks { display: grid; gap: var(--space-3); margin: 0; }
.lacks dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.lacks dd { display: flex; align-items: center; gap: var(--space-3); margin: 0; }
.lacks__way { flex: 1; block-size: 28px; }
.lacks__way > :deep(*) { block-size: 100%; }
.lacks b { min-inline-size: 2ch; font-size: var(--figure-small); font-weight: var(--weight-lead); line-height: var(--leading-tight); text-align: end; }
</style>
