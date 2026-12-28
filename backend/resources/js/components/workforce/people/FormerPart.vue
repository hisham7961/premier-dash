<script setup>
/* Who worked in the office before: they are read here and in every history, and are given nothing any more. */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import WhoLine from '../shared/WhoLine.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ former: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.people.organisation.${key}`, values);
const rows = computed(() => [...props.former.people, ...props.former.employees].sort((a, b) => String(b.until_on ?? '').localeCompare(String(a.until_on ?? ''))));
const day = (value) => formatDate(value, locale.value);
const days = ({ from_on: from, until_on: until }) => (from ? word('formerDays', { from: day(from), until: day(until) }) : until ? word('formerUntil', { until: day(until) }) : null);
</script>

<template>
  <FoldedPart v-if="former.total > 0" :label="word('former')" :says="formatNumber(former.total)">
    <ul class="former"><li v-for="one in rows" :key="one.id"><WhoLine :who="one" :size="32" /><span>{{ isolateFigures(days(one) ?? '') }}</span></li></ul>
    <p v-if="rows.length < former.total" class="former__more">{{ isolateFigures(word('formerMore', { n: formatNumber(rows.length), of: formatNumber(former.total) })) }}</p>
  </FoldedPart>
</template>

<style scoped>
.former { margin: 0; padding: 0; list-style: none; }
.former li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-1) var(--space-4); padding: var(--space-3) 0; }
.former li + li { border-block-start: 1px solid var(--border); }
.former span:last-child, .former__more { font-size: var(--type-1); color: var(--text-muted); }
.former__more { margin: var(--space-2) 0 0; }
</style>
