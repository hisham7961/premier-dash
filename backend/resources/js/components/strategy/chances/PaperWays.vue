<script setup>
/*
 * Every way beside the others, doing nothing among them: which was chosen, and what each is. Two or more that were worked out lie in a grid by
 * the same figures; where only one was, its figures stand with its money and the ways are read as words.
 */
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
const worked = computed(() => things.value.filter(({ key }) => figureOf(key, 'net_cash') !== null).length);
const hasFigures = computed(() => worked.value > 0);
const lines = computed(() => [
    { key: 'what', label: word('what') },
    ...(hasFigures.value ? [{ key: 'terms', label: word('terms') }] : []),
    ...(hasFigures.value ? FIGURES.map(([key, kind]) => ({ key, kind, label: t(`strategy.parts.project.figures.${key}`) })) : []),
]);
</script>

<template>
  <CenterRegion :title="word('ways')" :subtitle="hasFigures ? word('waysNote') : word('waysNoFigures')">
    <ul v-if="worked < 2" class="ways">
      <li v-for="thing in things" :key="thing.key" :class="{ 'is-chosen': thing.note }">
        <h3><bdi>{{ thing.name }}</bdi><span v-if="thing.note">{{ thing.note }}</span></h3>
        <p><bdi>{{ thing.what }}</bdi></p>
        <p class="none">{{ isolateFigures(termsOf(thing.key) ?? word('noFigures')) }}</p>
      </li>
    </ul>
    <CompareTable v-else :things="things" :lines="lines" :caption="word('ways')">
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
.none { color: var(--text-3); }
.ways { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); gap: var(--space-4) var(--space-6); margin: 0; padding: 0; list-style: none; }
.ways li { padding-inline-start: var(--space-4); border-inline-start: 4px solid var(--ring-rest); }
.ways li.is-chosen { order: -1; border-color: var(--violet-hue); }
.ways h3 { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.ways h3 span { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--violet-ink); }
.ways p { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.ways p.none { font-size: var(--type-1); }
</style>
