<script setup>
/* A figure of a view in display size: its digits lead, and the currency or the unit stands small beside them. */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import ViewFigure from '../ViewFigure.vue';
import { isAvailable } from '../../../lib/metric.js';
import { unitOf } from '../../../lib/enterprise/figures.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ metric: { type: Object, default: null } });
const { t } = useI18n();
const kind = computed(() => (isAvailable(props.metric) && ['money', 'count', 'quantity', 'percent'].includes(unitOf(props.metric)) ? unitOf(props.metric) : null));
const isNone = computed(() => !isAvailable(props.metric) && props.metric?.state !== 'range');
</script>

<template>
  <span v-if="isNone" class="none">{{ t('metric.unavailable') }}</span>
  <FigureText v-else-if="kind" :metric="metric" :kind="kind" />
  <ViewFigure v-else :metric="metric" />
</template>

<style scoped>
.none { color: var(--text-3); font-size: var(--type-2); font-weight: var(--weight-word); }
</style>
