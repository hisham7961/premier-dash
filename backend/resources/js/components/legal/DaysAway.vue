<script setup>
/*
 * How far off a day is, in words. Coloured once it is close, and again once it has passed and what
 * was due on it is still open.
 */
import { computed } from 'vue';
import { isolateFigures } from '../figureText.js';
import { formatNumber } from '../../lib/format.js';
import { today } from '../../lib/legalRisk.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    on: { type: String, required: true },
    /** Days before it at which it wants attention. */
    soon: { type: Number, default: 14 },
});

const { t, tn, locale } = useI18n();

/** Whole days between two calendar days. Neither has a clock, so summer time cannot shift them. */
const left = computed(() => Math.round((Date.parse(`${props.on}T00:00:00Z`) - Date.parse(`${today()}T00:00:00Z`)) / 86_400_000));
const said = computed(() => {
    if (left.value === 0) return t('legal.frame.dueToday');
    const n = Math.abs(left.value);

    return isolateFigures(tn(left.value > 0 ? 'legal.frame.dueIn' : 'legal.frame.dueAgo', n, { n: formatNumber(n, { locale: locale.value }) }));
});
</script>

<template>
  <span class="away" :class="{ 'away--past': left < 0, 'away--soon': left >= 0 && left <= soon }">{{ said }}</span>
</template>

<style scoped>
.away { font-size: var(--type-1); color: var(--text-muted); }
.away--soon { font-weight: 500; color: var(--warning-text); }
.away--past { font-weight: 500; color: var(--danger-text); }
</style>
