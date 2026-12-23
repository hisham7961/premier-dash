<script setup>
/*
 * The word beside a figure that is an estimate, with what it was worked out from.
 *
 * One mark for an amount, a quantity, a percentage and a change. While each component drew its own,
 * the ones that drew none showed an estimated quantity exactly like a counted one.
 */
import { computed } from 'vue';
import { basisText, isEstimate } from '../lib/metric.js';
import { figuresAreSupposed } from '../composables/useEstimates.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    metric: { type: Object, default: null },
});

const { t, locale } = useI18n();
const saidAlready = figuresAreSupposed();
const shown = computed(() => !saidAlready && isEstimate(props.metric));
</script>

<template>
  <abbr v-if="shown" class="estimate" :title="basisText(metric, t, locale)">{{ t('metric.estimate') }}</abbr>
</template>

<style scoped>
.estimate {
    /* A label beside the figure and never part of it, however large the figure is set. */
    font-size: clamp(11px, 0.68em, 13px);
    font-weight: 600;
    text-transform: none;
    text-decoration: none;
    letter-spacing: 0.02em;
    white-space: nowrap;
    color: var(--text-muted);
    border: 1px solid var(--border);
    border-radius: 999px;
    padding: 1px 6px;
    cursor: help;
}
</style>
