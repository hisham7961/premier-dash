<script setup>
/*
 * What a report of a group comes to, figure by figure on one scale. Where something between the companies was taken out, or adjusted, what the
 * companies had before it and what was taken stand under the figure; where nothing was, the figure is theirs as it is, and nothing is said.
 */
import { computed } from 'vue';
import FigureValue from '../../FigureValue.vue';
import { isAvailable } from '../../../lib/metric.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ what, all, companies, eliminations, adjustments }]` */
    totals: { type: Array, required: true },
    /** `[{ what, outside }]`: what of it belongs to owners outside the group. */
    outside: { type: Array, default: () => [] },
});
const { t, locale } = useI18n();
const word = (key) => t(`strategy.group.reports.${key}`);
/** The hue of what a figure is about. */
const HUES = { assets: 'azure', liabilities: 'coral', equity: 'teal', net_worth: 'teal', expenses: 'coral' };
const numberOf = (metric) => (isAvailable(metric) ? Number(metric.value) : null);
const most = computed(() => Math.max(0, ...props.totals.map((row) => Math.abs(numberOf(row.all) ?? 0))));
const rows = computed(() => props.totals.map((row) => {
    const isTouched = ['eliminations', 'adjustments'].some((key) => row[key] && numberOf(row[key]) !== 0);

    return {
        key: row.what.code, name: saidIn(row.what, locale.value), all: row.all, hue: HUES[row.what.code] ?? 'violet',
        wide: most.value > 0 && numberOf(row.all) !== null ? (Math.abs(numberOf(row.all)) / most.value) * 100 : null,
        parts: isTouched ? ['companies', 'eliminations', 'adjustments'].filter((key) => key === 'companies' || (row[key] && numberOf(row[key]) !== 0)).map((key) => ({ key, metric: row[key] })) : [],
    };
}));
</script>

<template>
  <dl class="totals">
    <div v-for="row in rows" :key="row.key">
      <dt>{{ row.name }}</dt>
      <dd class="totals__all"><FigureValue :metric="row.all" /></dd>
      <dd v-if="row.wide" class="totals__bar" :class="`hue-${row.hue}`" aria-hidden="true"><i :style="{ inlineSize: `${row.wide}%` }" /></dd>
      <dd v-if="row.parts.length > 0" class="totals__parts"><span v-for="part in row.parts" :key="part.key">{{ word(part.key) }} <FigureValue :metric="part.metric" /></span></dd>
    </div>
    <div v-for="share in outside" :key="share.what"><dt>{{ word(`outside.${share.what}`) }}</dt><dd class="totals__all"><FigureValue :metric="share.outside" /></dd></div>
  </dl>
</template>

<style scoped>
.totals { display: grid; gap: var(--space-3); min-width: 0; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.totals > div { display: grid; grid-template-columns: minmax(0, 11rem) 11rem minmax(0, 1fr); align-items: center; gap: 0 var(--space-4); }
.totals dt { font-size: var(--type-2); color: var(--text-2); }
.totals dd { margin: 0; }
.totals__all { font-size: var(--type-3); font-weight: var(--weight-figure); }
.totals__bar { block-size: 18px; }
.totals__bar i { display: block; min-inline-size: 4px; block-size: 100%; border-radius: var(--corner-mark); background: linear-gradient(to right, var(--hue-deep), var(--hue)); }
[dir='rtl'] .totals__bar i { background: linear-gradient(to left, var(--hue-deep), var(--hue)); }
.totals__parts { grid-column: 2 / -1; display: flex; flex-wrap: wrap; gap: 0 var(--space-4); color: var(--text-3); }
@media (max-width: 719px) { .totals > div { grid-template-columns: minmax(0, 1fr) auto; } .totals__bar, .totals__parts { grid-column: 1 / -1; } }
</style>
