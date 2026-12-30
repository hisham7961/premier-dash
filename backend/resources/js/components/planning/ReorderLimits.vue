<script setup>
/*
 * What the list of suggestions does not do, and which of three quantities "on hand" is: the same for every suggestion, folded under them, and
 * under the answer where nothing is asked for. `meta` is that of the endpoint; the first sentence is the server's own.
 */
import MetricNotes from '../MetricNotes.vue';
import NoteMark from '../ui/NoteMark.vue';
import { useI18n } from '../../i18n/index.js';

defineProps({ meta: { type: Object, required: true } });
const { t, locale } = useI18n();
</script>

<template>
  <NoteMark :title="t('reorder.limits')">
    <p v-if="meta.budgets_are_not_enforced" class="limit">{{ locale === 'ar' ? meta.budgets_are_not_enforced_ar : meta.budgets_are_not_enforced }}</p>
    <p class="limit">{{ t('reorder.neverOrders') }}</p>
    <MetricNotes :metrics="['stock_quantity', 'reserved_quantity', 'available_quantity']" :summary="t('stock.whatTheseMean')" />
  </NoteMark>
</template>

<style scoped>
.limit { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
