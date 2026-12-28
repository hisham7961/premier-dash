<script setup>
/* How something went over time: the picture, whose each line is, what happened meanwhile, and every figure as a table. */
import { computed } from 'vue';
import AsTable from '../AsTable.vue';
import AxisUnit from '../AxisUnit.vue';
import CourseChart from '../CourseChart.vue';
import OpenableName from '../../OpenableName.vue';
import WhyMissing from '../WhyMissing.vue';
import { hueOf } from '../../charts/looks.js';
import { isolateFigures } from '../../figureText.js';
import { formatBucket, formatDate } from '../../../lib/format.js';
import { stepOf } from '../../../lib/enterprise/steps.js';
import { isEstimate } from '../../../lib/metric.js';
import { placeOf, written } from '../../../lib/enterprise/figures.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ block: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
/** As the drawing has them: a line alone in the colour of the text, and what was expected hatched. */
const colourOf = (at) => (lines.value.length > 1 ? hueOf(at) : 'var(--text)');
const HATCHED = 'repeating-linear-gradient(135deg, var(--edge) 0 1.5px, transparent 1.5px 4.5px)';

const lines = computed(() => props.block.lines.map((line) => ({ ...line, name: sentenceOf(line.title, locale.value) })));
/** With one value there is nothing to draw: the table under it is the answer. */
const isDrawn = computed(() => props.block.steps.length > 1 && lines.value.some(({ values }) => values.some((value) => placeOf(value) !== null)));
const marks = computed(() => props.block.marks.map((mark, index) => ({ ...mark, number: index + 1, at: stepOf(mark.day, props.block.steps, props.block.every) })));
const hasBand = computed(() => props.block.band?.some(({ low, high }) => low !== null && high !== null) ?? false);
const bucket = (step) => formatBucket(step, props.block.every, locale.value, { long: true });
/** An estimate is one in the table too. */
const cellOf = (metric) => written(metric, { t, tn, locale: locale.value }) + (isEstimate(metric) ? ` (${t('metric.estimate')})` : '');
const columns = computed(() => [{ key: 'step', label: t(`enterprise.ground.every.${props.block.every}`) }, ...lines.value.map(({ key, name }) => ({ key, label: name }))]);
const rows = computed(() => props.block.steps.map((step, at) => ({
    id: step, step: bucket(step), ...Object.fromEntries(lines.value.map(({ key, values }) => [key, cellOf(values[at])])),
})));
const figures = computed(() => lines.value.flatMap(({ values }) => values.map((metric, at) => ({ label: bucket(props.block.steps[at]), metric }))));
</script>

<template>
  <div class="over">
    <ul v-if="isDrawn && (lines.length > 1 || hasBand)" class="over__keys">
      <li v-for="(line, at) in lines" :key="line.key"><span class="over__key" :class="`over__key--${at}`" :style="{ '--colour': colourOf(at) }" aria-hidden="true" />{{ line.name }}</li>
      <li v-if="hasBand"><span class="over__key over__key--band" :style="{ background: HATCHED }" aria-hidden="true" />{{ t('enterprise.ground.expected') }}</li>
    </ul>
    <AxisUnit v-if="isDrawn" :of="figures.find(({ metric }) => placeOf(metric) !== null).metric" />
    <CourseChart v-if="isDrawn" :steps="block.steps" :every="block.every" :lines="lines" :marks="marks.filter(({ at }) => at !== null)" :band="hasBand ? block.band : null" :label="t('enterprise.ground.pictureOf', { title: sentenceOf(block.title, locale) })" />
    <ol v-if="marks.length > 0" class="over__marks">
      <li v-for="mark in marks" :key="mark.number"><span class="over__number num">{{ mark.number }}</span>{{ ' ' }}<span class="figures">{{ formatDate(mark.day, locale) }}</span>{{ ' ' }}<OpenableName :to="mark.link">{{ isolateFigures(sentenceOf(mark.said, locale)) }}</OpenableName></li>
    </ol>
    <WhyMissing :figures="figures" />
    <AsTable :columns="columns" :rows="rows" />
  </div>
</template>

<style scoped>
.over { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); padding: var(--space-4) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.over__keys { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); color: var(--text); }
.over__keys li { display: inline-flex; align-items: center; gap: var(--space-2); }
.over__key { width: 18px; border-block-start: 2px solid var(--colour); }
.over__key--1 { border-block-start-style: dashed; }
.over__key--2 { border-block-start-style: dotted; }
.over__key--band { height: 10px; border: 0; border-radius: var(--corner-mark); background: color-mix(in srgb, var(--colour) 24%, transparent); }
.over__marks { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.over__number { display: inline-block; min-width: 1.5em; margin-inline-end: var(--space-1); font-weight: 500; color: var(--chart-marker-text); }
</style>
