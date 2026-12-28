<script setup>
/*
 * The bad, the likely and the good case of several things on one scale: a hatched pill from the lowest to the highest and a
 * mark at the likely one. Whatever nobody worked out is no row here; the figures in full stand in the table under it.
 *
 *     <CasesRange :cases="[{ key: 'north', name: 'Open in the north', worst: '400', base: '1200', best: '2100', isChosen: true }]" currency="KWD" :label="…" />
 */
import { computed } from 'vue';
import Range from '../charts/Range.vue';
import { isolateFigures } from '../figureText.js';
import { known } from '../charts/scale.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** `[{ key, name, worst, base, best, isChosen?, to? }]`, plain amounts in the one currency, or in points. */
    cases: { type: Array, required: true },
    currency: { type: String, default: null },
    label: { type: String, required: true },
    /** `[{ value, name }]`: a goal or a floor through all of them. */
    goals: { type: Array, default: () => [] },
    write: { type: Function, default: null },
});
const { t } = useI18n();

const rows = computed(() => props.cases.map(({ key, name, worst, base, best, isChosen, to }) => {
    const ends = [worst, base, best].filter((one) => known(one) !== null).sort((a, b) => Number(a) - Number(b));

    return { key, name, to, isChosen, middle: base, low: ends[0] ?? null, high: ends.at(-1) ?? null, count: new Set(ends.map(Number)).size };
}));
/** One case of one thing is a figure and no drawing. */
const drawn = computed(() => rows.value.filter(({ low }) => low !== null));
const isWorth = computed(() => drawn.value.some(({ count }) => count > 1) || drawn.value.length > 1);
const table = computed(() => ({
    head: [t('chart.kit.name'), t('chart.kit.low'), t('chart.kit.middle'), t('chart.kit.high')],
    rows: drawn.value.map(({ key, name, low, middle, high }) => ({ key, cells: [name, low, middle, high].map((cell, index) => (index === 0 ? isolateFigures(cell) : cell ?? t('strategy.parts.notKnown'))) })),
}));
</script>

<template>
  <Range v-if="isWorth" :rows="drawn" :goals="goals" :currency="currency" :label="label" :write="write" :table="write ? table : null" :height="0" />
</template>
