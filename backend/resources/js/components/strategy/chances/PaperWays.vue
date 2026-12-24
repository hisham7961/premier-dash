<script setup>
/* Every way beside the others, doing nothing among them. None is put before another: which was chosen is said, and by which figures. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import CompareTable from '../CompareTable.vue';
import FigureValue from '../../FigureValue.vue';
import { isolateFigures } from '../../figureText.js';
import { formatNumber, formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const FIGURES = [['net_cash', 'money'], ['lowest_cash', 'money'], ['payback_months', 'decimal'], ['npv', 'money'], ['irr', 'percent'], ['roi', 'percent'], ['profit', 'money']];
const props = defineProps({ shown: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.paper.${key}`, values);
const things = computed(() => props.shown.content.alternatives.map((way) => ({ key: way.key, name: way.title, note: way.is_chosen ? word('chosen') : null, what: way.what })));
const figureOf = (way, line) => props.shown.figures.alternatives?.[way]?.cases.base?.figures[line] ?? null;
/** Over which months and in which currency a way is told: two that differ in them are not laid beside each other. */
const termsOf = (way) => {
    const its = props.shown.figures.alternatives?.[way];

    return its ? tn('strategy.chances.paper.overMonths', its.months, { n: formatNumber(its.months, { locale: locale.value }), from: formatDate(its.starts_on, locale.value), currency: its.currency }) : null;
};
const hasFigures = computed(() => things.value.some(({ key }) => figureOf(key, 'net_cash') !== null));
const lines = computed(() => [
    { key: 'what', label: word('what') },
    ...(hasFigures.value ? [{ key: 'terms', label: word('terms') }] : []),
    ...(hasFigures.value ? FIGURES.map(([key, kind]) => ({ key, kind, label: t(`strategy.parts.project.figures.${key}`) })) : []),
]);
</script>

<template>
  <CenterRegion :title="word('ways')" :subtitle="hasFigures ? word('waysNote') : word('waysNoFigures')">
    <CompareTable :things="things" :lines="lines" :caption="word('ways')">
      <template #cell-what="{ thing }"><bdi>{{ thing.what }}</bdi></template>
      <template #cell-terms="{ thing }"><span :class="{ none: !termsOf(thing.key) }">{{ isolateFigures(termsOf(thing.key) ?? word('noFigures')) }}</span></template>
      <template v-for="line in lines.slice(2)" :key="line.key" #[`cell-${line.key}`]="{ thing }">
        <FigureValue v-if="figureOf(thing.key, line.key)" :metric="figureOf(thing.key, line.key)" :kind="line.kind" />
        <span v-else class="none">{{ word('noFigures') }}</span>
      </template>
    </CompareTable>
  </CenterRegion>
</template>

<style scoped>
.none { color: var(--text-muted); }
</style>
