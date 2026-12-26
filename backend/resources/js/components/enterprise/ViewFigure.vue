<script setup>
/* One figure of a view in the unit it is counted in. Why there is none is for the block around it to say. */
import { computed } from 'vue';
import EstimateMark from '../EstimateMark.vue';
import FigureValue from '../FigureValue.vue';
import { isAvailable, isRange } from '../../lib/metric.js';
import { isInWords, unitOf, written } from '../../lib/enterprise/figures.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    metric: { type: Object, default: null },
    signed: { type: Boolean, default: false },
});
const { t, tn, locale } = useI18n();

/** What the figures of the rest of the product write by themselves. The other units are the center's own. */
const kind = computed(() => (['money', 'count', 'quantity'].includes(unitOf(props.metric)) ? unitOf(props.metric) : null));
const isOwn = computed(() => kind.value === null && (isAvailable(props.metric) || isRange(props.metric)));
</script>

<template>
  <span v-if="isOwn" class="own" :class="isInWords(metric) || isRange(metric) ? 'figures' : 'num'">{{ written(metric, { t, tn, locale }, { signed }) }}{{ ' ' }}<EstimateMark :metric="metric" /></span>
  <FigureValue v-else :metric="metric" :kind="kind ?? 'count'" :signed="signed" />
</template>
