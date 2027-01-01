<script setup>
/* The rules a site is read by: those of its own in full, and behind a press those it shares with every other. */
import FactList from '../../legal/FactList.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    site: { type: Object, required: true },
    own: { type: Array, required: true },
    usual: { type: Array, required: true },
});
const { t, locale } = useI18n();
</script>

<template>
  <FactList :facts="own" />
  <a v-if="site.terms_address" class="terms" :href="site.terms_address" target="_blank" rel="noopener noreferrer">{{ t('strategy.fetch.site.terms') }}</a>
  <FoldedPart v-if="usual.length > 0" :label="t('strategy.fetch.site.usualRules', { n: formatNumber(usual.length, { locale }) })"><FactList :facts="usual" /></FoldedPart>
</template>

<style scoped>
.terms { display: inline-flex; align-items: center; min-height: 44px; font-size: var(--type-2); font-weight: var(--weight-name); }
</style>
