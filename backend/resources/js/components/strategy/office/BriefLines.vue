<script setup>
/* The figures of a brief over time. What is not known is a gap in the line and a sentence under its name, and no nought. */
import { computed } from 'vue';
import ChartFigure from '../ChartFigure.vue';
import TrendChart from '../../TrendChart.vue';
import { formatNumber } from '../../../lib/format.js';
import { lineOf } from '../../../lib/strategy/office.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ id, title, grain, from, to, lines: [{ name, points }] }]`. Accounts whose money cannot be added are lines of their own. */
    lines: { type: Array, required: true },
    height: { type: Number, default: 200 },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.office.brief.${key}`, values);
const drawn = computed(() => props.lines.flatMap((line) => line.lines.map((one, at) => {
    const title = sentenceOf(line.title, locale.value);
    const read = lineOf(one.points, line.grain, t, locale.value);

    return {
        ...read, key: `${line.id}-${at}`, grain: line.grain, days: { start: line.from, end: line.to },
        title: one.name ? word('lineOf', { name: title, book: one.name }) : title,
        says: read.gaps.length === 0
            ? [word('allKnown')]
            : read.gaps.map(({ count, days, why }) => tn('strategy.office.brief.gap', count, { n: formatNumber(count, { locale: locale.value }), days, why })),
    };
})));
</script>

<template>
  <div class="lines">
    <ChartFigure v-for="one in drawn" :key="one.key" :title="one.title" :says="one.says" :days="one.days" :unit="one.currency">
      <TrendChart v-if="one.isKnown" :points="one.points" :currency="one.currency" :decimals="one.decimals" :label="one.title" :grain="one.grain" :height="height" />
    </ChartFigure>
  </div>
</template>

<style scoped>
.lines { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 26rem), 1fr)); gap: var(--space-4) var(--space-5); }
</style>
