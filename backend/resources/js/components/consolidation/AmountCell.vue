<script setup>
/* An amount in a table: the figure, or two words where there is none. Why stands once, beside the table. */
import MoneyText from '../MoneyText.vue';
import { isAvailable } from '../../lib/metric.js';
import { useI18n } from '../../i18n/index.js';

defineProps({
    metric: { type: Object, default: null },
    signed: { type: Boolean, default: false },
    showCurrency: { type: Boolean, default: true },
});

const { t } = useI18n();
</script>

<template>
  <MoneyText v-if="isAvailable(metric)" :metric="metric" :signed="signed" :show-currency="showCurrency" />
  <span v-else class="none">{{ t('metric.unavailable') }}</span>
</template>

<style scoped>
.none { color: var(--text-muted); }
</style>
