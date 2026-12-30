<script setup>
/* A figure over some days with what it was over those before: the change, and the former figure. */
import ChangeBadge from '../../ChangeBadge.vue';
import FigureValue from '../../FigureValue.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `{ metric, before, change }` of `booksOf`. */
    of: { type: Object, default: null },
});
const { t } = useI18n();
</script>

<template>
  <span class="then"><FigureValue class="then__now" :metric="of?.metric ?? null" /><span v-if="of?.before" class="then__was"><ChangeBadge :percent="of.change.percent" :direction="of.change.direction" :favourable="of.change.favourable" /> <small>{{ t('strategy.group.compare.was') }} <FigureValue :metric="of.before" /></small></span></span>
</template>

<style scoped>
.then { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; }
.then__now { font-size: var(--then-size, var(--type-3)); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.then__was { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.then small { font-size: var(--type-1); color: var(--text-3); }
</style>
