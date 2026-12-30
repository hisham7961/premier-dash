<script setup>
/* What an order of uses is weighed by: each of the five with its weight, as long as it weighs, and what can be done with the order. */
import { computed } from 'vue';
import { CRITERIA } from '../../../lib/strategy/group.js';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ worth: '30', … }` */
    weights: { type: Object, default: null },
});
const { t, locale } = useI18n();
const most = computed(() => Math.max(1, ...CRITERIA.map((key) => Number(props.weights?.[key] ?? 0))));
const rows = computed(() => (props.weights ? CRITERIA.map((key) => ({ key, label: t(`strategy.group.weights.${key}`), says: formatNumber(props.weights[key] ?? 0, { locale: locale.value }), wide: (Number(props.weights[key] ?? 0) / most.value) * 100 })) : []));
</script>

<template>
  <div class="weighed">
    <p>{{ t('strategy.group.capital.weighedNote') }}</p>
    <dl v-if="rows.length > 0"><div v-for="one in rows" :key="one.key"><dt>{{ one.label }}</dt><dd>{{ one.says }}</dd><dd class="weighed__bar" aria-hidden="true"><i :style="{ inlineSize: `${one.wide}%` }" /></dd></div></dl>
    <div class="weighed__acts"><slot /></div>
  </div>
</template>

<style scoped>
.weighed { display: flex; flex-direction: column; justify-content: space-between; gap: var(--space-5); block-size: 100%; font-size: var(--type-1); line-height: var(--leading-body); }
.weighed p { margin: 0; font-size: var(--type-2); }
.weighed dl { display: grid; gap: var(--space-3); margin: 0; }
.weighed dl div { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-1) var(--space-3); }
.weighed dt { font-size: var(--type-2); }
.weighed dd { margin: 0; font-size: var(--type-3); font-weight: var(--weight-figure); }
.weighed__bar { grid-column: 1 / -1; block-size: 8px; border-radius: var(--corner-pill); background: color-mix(in srgb, currentColor 14%, transparent); overflow: hidden; }
.weighed__bar i { display: block; block-size: 100%; border-radius: var(--corner-pill); background: currentColor; }
.weighed__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
