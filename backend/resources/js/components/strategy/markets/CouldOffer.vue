<script setup>
/* What we could do about what is missing, each said once with how many gaps it would answer: `ways` is `[{ text, count }]`. */
import Tile from '../../layout/Tile.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ ways: { type: Array, required: true }, grips: { type: Object, default: undefined } });
const { t, locale } = useI18n();
</script>

<template>
  <Tile :title="t('strategy.markets.gap.could')" hue="violet" :wide="12" :grips="grips">
    <ul v-if="ways.length > 0" class="could"><li v-for="one in ways" :key="one.text"><b class="num">{{ formatNumber(one.count, { locale }) }}</b><span>{{ isolateFigures(one.text) }}</span></li></ul>
    <p v-else class="could__none">{{ t('strategy.markets.gap.couldUnknown') }}</p>
  </Tile>
</template>

<style scoped>
.could { display: grid; gap: var(--space-3); margin: auto 0 0; padding: 0; list-style: none; }
.could li { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: center; gap: var(--space-3); font-size: var(--type-1); line-height: var(--leading-head); }
.could b { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.could__none { margin: 0; font-size: var(--type-1); }
</style>
