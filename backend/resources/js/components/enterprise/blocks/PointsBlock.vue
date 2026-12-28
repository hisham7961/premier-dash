<script setup>
/* Two measures of the same things against each other, and beneath it whose each point is with both of its figures. */
import { computed } from 'vue';
import ScatterPlot from '../../strategy/ScatterPlot.vue';
import WhyMissing from '../WhyMissing.vue';
import { nameOfUnit, placeOf, valueIn, written } from '../../../lib/enterprise/figures.js';
import { isAvailable } from '../../../lib/metric.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ block: { type: Object, required: true } });
const { t, tn, locale } = useI18n();

/** Three kinds of point can be told apart. One nobody judged stands with those that are all right to look at later. */
const GROUPS = ['good', 'watch', 'act'];
const points = computed(() => props.block.points.map((point) => ({
    key: point.key, name: sentenceOf(point.title, locale.value), to: point.link, group: point.tone,
    across: placeOf(point.across) === null ? null : point.across.value, up: placeOf(point.up) === null ? null : point.up.value,
    extra: props.block.size ? written(point.size, { t, tn, locale: locale.value }) : null,
})));
const groups = computed(() => {
    const used = new Set(props.block.points.map(({ tone }) => tone));

    return props.block.points.filter(({ across, up }) => isAvailable(across) && isAvailable(up)).every(({ tone }) => GROUPS.includes(tone))
        ? GROUPS.filter((tone) => used.has(tone)).map((tone) => ({ key: tone, label: t(`enterprise.ground.tone.${tone}`) })) : [];
});
function axisOf(measure, side) {
    const unit = props.block.points.map((point) => point[side]).find(isAvailable) ?? null;

    return { label: [sentenceOf(measure, locale.value), unit && nameOfUnit(unit, t)].filter(Boolean).join(t('enterprise.ground.apart')), kind: unit?.meta?.unit === 'percent' ? 'percent' : 'number', write: unit && ((value) => valueIn(value, unit, { t, tn, locale: locale.value })) };
}
const figures = computed(() => props.block.points.flatMap((point) => [point.across, point.up, ...(props.block.size && point.size ? [point.size] : [])].map((metric) => ({ label: sentenceOf(point.title, locale.value), metric }))));
</script>

<template>
  <div class="points">
    <ScatterPlot :points="points" :across="axisOf(block.across, 'across')" :up="axisOf(block.up, 'up')" :groups="groups" :extra="sentenceOf(block.size, locale)" :height="320" />
    <WhyMissing :figures="figures" />
  </div>
</template>

<style scoped>
.points { display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; padding: 14px 16px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
</style>
