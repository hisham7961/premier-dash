<script setup>
/* The figures of a brief over time. What is not known is a gap in the line and a sentence under its name, and no nought. */
import { computed } from 'vue';
import ChartFigure from '../ChartFigure.vue';
import TrendChart from '../../TrendChart.vue';
import SaidLines from '../SaidLines.vue';
import { daysOf, sentenceOf } from '../../../lib/strategy/words.js';
import { isolateFigures } from '../../figureText.js';
import { formatNumber } from '../../../lib/format.js';
import { lineOf } from '../../../lib/strategy/office.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ id, title, grain, from, to, lines: [{ name, points }] }]`. Accounts whose money cannot be added are lines of their own. */
    lines: { type: Array, required: true },
    height: { type: Number, default: 200 },
    /** Only the first of them, in the piece that leads the brief; without it only those that come after the first. */
    first: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.office.brief.${key}`, values);
const drawn = computed(() => props.lines.flatMap((line) => line.lines.map((one, at) => {
    const title = sentenceOf(line.title, locale.value);
    const read = lineOf(one.points, line.grain, t, locale.value);

    return {
        ...read, key: `${line.id}-${at}`, grain: line.grain, days: { start: line.from, end: line.to },
        hasGaps: read.gaps.length > 0,
        title: one.name ? word('lineOf', { name: title, book: one.name }) : title,
        says: read.gaps.length === 0
            ? [word('allKnown')]
            : read.gaps.map(({ count, days, why }) => tn('strategy.office.brief.gap', count, { n: formatNumber(count, { locale: locale.value }), days, why })),
    };
})).slice(...(props.first ? [0, 1] : [1])));
</script>

<template>
  <figure v-if="first && drawn[0]" class="course">
    <figcaption><strong>{{ drawn[0].title }}</strong> <span>{{ isolateFigures([daysOf(drawn[0].days, locale), drawn[0].currency].filter(Boolean).join(' ')) }}</span></figcaption>
    <TrendChart v-if="drawn[0].isKnown" :points="drawn[0].points" :currency="drawn[0].currency" :decimals="drawn[0].decimals" :label="drawn[0].title" :grain="drawn[0].grain" :height="height" />
    <p v-for="one in [...drawn[0].says, drawn[0].hasGaps ? word('linesNote') : null].filter(Boolean)" :key="one">{{ isolateFigures(one) }}</p>
  </figure>
  <div v-else-if="!first" class="lines">
    <ChartFigure v-for="one in drawn" :key="one.key" :title="one.title" :days="one.days" :unit="one.currency">
      <TrendChart v-if="one.isKnown" :points="one.points" :currency="one.currency" :decimals="one.decimals" :label="one.title" :grain="one.grain" :height="height" />
      <SaidLines :said="one.says" />
    </ChartFigure>
  </div>
</template>

<style scoped>
.lines { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 26rem), 1fr)); gap: var(--space-4) var(--space-5); }
.course { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
/* The last figure of the line stands on a plate over it, clear of the words before the drawing. */
.course > :not(figcaption, p) { margin-block-start: var(--space-4); }
.course strong { font-weight: var(--weight-name); }
.course span, .course p { margin: 0; color: var(--text-3); }
</style>
