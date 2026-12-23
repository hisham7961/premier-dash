<script setup>
/* A quantity of a product with the unit it is counted in, and marked where it is an estimate. */
import EstimateMark from '../../EstimateMark.vue';
import { quantityText } from '../../../lib/productTrade.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** The figure as the reports give it. */
    metric: { type: Object, required: true },
});

const { t, locale } = useI18n();
</script>

<template>
  <span class="quantity"><bdi class="figures">{{ quantityText(metric, { t, locale }) }}</bdi> <EstimateMark :metric="metric" /></span>
</template>

<style scoped>
.quantity { white-space: nowrap; }
</style>
