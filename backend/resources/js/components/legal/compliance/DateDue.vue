<script setup>
/* A date and how far away it is: the days in words, and a colour only when they are gone or few. */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { daysUntil } from '../../../lib/compliance.js';
import { formatDate, formatNumber } from '../../../lib/format.js';

const props = defineProps({
    on: { type: String, required: true },
    /** Whole days from today in the zone of the duty, where the server counted them. */
    days: { type: Number, default: null },
    /** Nothing waits for this date any more, so how far away it is says nothing. */
    settled: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();

const left = computed(() => props.days ?? daysUntil(props.on));
const far = computed(() => {
    if (props.settled) return null;
    if (left.value === 0) return t('legal.compliance.due.today');

    const n = Math.abs(left.value);

    return isolateFigures(tn(left.value < 0 ? 'legal.compliance.due.daysAgo' : 'legal.compliance.due.inDays', n, { n: formatNumber(n, { locale: locale.value }) }));
});
</script>

<template>
  <span class="due">
    <span class="due__on">{{ formatDate(on, locale) }}</span>
    <span v-if="far" class="due__far" :class="{ 'due__far--past': left < 0, 'due__far--soon': left >= 0 && left <= 30 }">{{ far }}</span>
  </span>
</template>

<style scoped>
.due { display: inline-flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); }
.due__on { white-space: nowrap; }
.due__far { font-size: var(--type-1); color: var(--text-muted); white-space: nowrap; }
.due__far--past { font-weight: 500; color: var(--danger-text); }
.due__far--soon { font-weight: 500; color: var(--warning-text); }
</style>
