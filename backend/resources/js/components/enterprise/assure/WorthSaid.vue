<script setup>
/*
 * What an improvement is worth, by the last word that was said of it, and under it every word so far on one scale from nought. What
 * somebody said is hatched up to the least of it and an outline up to the most; what the platform read is teal, and only what a person
 * confirmed is solid. A loss runs the other way. No two of them are ever added.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import ViewFigure from '../ViewFigure.vue';
import { formatDate } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isAvailable, isRange, rangeOf } from '../../../lib/metric.js';
import { useI18n } from '../../../i18n/index.js';
import { written } from '../../../lib/enterprise/figures.js';

const props = defineProps({ /** The five words in the order of their time. */ values: { type: Array, required: true }, /** What it costs is not asked about here. */ costless: Boolean });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.assure.${key}`, values);
const said = computed(() => props.values.filter((one) => one.version));
const last = computed(() => said.value.at(-1) ?? null);
const costOf = computed(() => (last.value.cost_said === null ? word('costNobody') : Number(last.value.cost_said) === 0 ? word('costNothing') : word('afterCost', { net: written(last.value.net, { t, tn, locale: locale.value }) })));

const ends = (metric) => {
    if (isRange(metric)) { const { low, high } = rangeOf(metric); return [Number(low), Number(high)]; }

    return isAvailable(metric) ? [Number(metric.value), Number(metric.value)] : null;
};
const scale = computed(() => {
    const all = said.value.flatMap((one) => ends(one.amount) ?? []);

    return [Math.min(0, ...all), Math.max(0, ...all)];
});
const place = (from, to) => {
    const [low, high] = scale.value;
    const wide = high - low || 1;

    return { insetInlineStart: `${((from - low) / wide) * 100}%`, inlineSize: `${((to - from) / wide) * 100}%` };
};
const LOOKS = { measured: ['full', 'teal'], verified: ['full', 'violet'] };
const lanes = computed(() => said.value.map((one) => {
    const [from, to] = ends(one.amount) ?? [0, 0];
    const [look, hue] = LOOKS[one.kind] ?? ['open', 'violet'];
    const bars = [];
    // What holds for the least and for the most alike stands next to nought, and what lies between them is open.
    if (from >= 0 && from > 0) bars.push([look, 0, from]);
    if (to < 0) bars.push([look, to, 0]);
    if (from < 0 && to < 0 && from !== to) bars.push(['empty', from, to]);
    if (from < 0 && to >= 0) bars.push(['empty', from, 0]);
    if (to > Math.max(0, from)) bars.push(['empty', Math.max(0, from), to]);

    return { one, name: word(`words.${one.kind}`), bars: bars.map(([its, a, b]) => ({ look: its, hue: b <= 0 ? 'coral' : hue, place: place(a, b) })) };
}));
const zero = computed(() => (scale.value[0] < 0 ? place(0, 0).insetInlineStart : null));
const moved = computed(() => said.value.filter((one) => one.moved).map((one) => ({ key: one.kind, text: `${word(`words.${one.kind}`)}: ${word('movedTo')}`, now: inOneLine([written(one.moved.amount, { t, tn, locale: locale.value }), formatDate(one.moved.at, locale.value)], locale.value) })));
</script>

<template>
  <div class="worth">
    <template v-if="last">
      <p class="worth__sum" :class="{ 'worth__sum--span': isRange(last.amount) }"><ViewFigure :metric="last.amount" /></p>
      <p class="worth__word"><b>{{ word(`words.${last.kind}`) }}</b> <span v-if="!costless">{{ costOf }}</span></p>
      <ul class="worth__lanes" :class="{ 'worth__lanes--one': lanes.length === 1 }" :aria-label="word('worthSays')">
        <li v-for="lane in lanes" :key="lane.one.kind">
          <span class="worth__name">{{ lane.name }}</span>
          <span class="worth__bar" aria-hidden="true">
            <i v-if="zero" class="worth__zero" :style="{ insetInlineStart: zero }" />
            <Stretch v-for="(bar, at) in lane.bars" :key="at" :look="bar.look" :hue="bar.hue" :round="7" :style="bar.place" class="worth__part" />
          </span>
          <span class="worth__figure" :class="{ 'sr-only': lane.one === last }"><ViewFigure :metric="lane.one.amount" /></span>
        </li>
      </ul>
      <p v-for="one in moved" :key="one.key" class="worth__moved"><b>{{ one.text }}</b> <span>{{ one.now }}</span></p>
    </template>
    <template v-else><p class="worth__none">{{ word('worthNobody') }}</p><span class="worth__blank" aria-hidden="true"><Stretch look="unknown" :round="14" /></span></template>
  </div>
</template>

<style scoped>
.worth { display: flex; flex: 1 1 auto; flex-direction: column; gap: var(--space-2); margin-block-start: var(--space-3); }
.worth p { margin: 0; }
.worth .worth__sum { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.worth .worth__sum--span { font-size: var(--type-5); line-height: var(--leading-head); text-wrap: balance; }
.worth__word { font-size: var(--type-2); color: var(--text-2); }
.worth__word b { margin-inline-end: var(--space-2); color: var(--text); font-weight: var(--weight-name); }
.worth__lanes { display: grid; gap: var(--space-2); margin: auto 0 0; padding: var(--space-5) 0 0; list-style: none; }
.worth__lanes { grid-template-columns: auto minmax(0, 1fr) auto; }
.worth__lanes li { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; align-items: center; gap: var(--space-3); }
.worth__lanes--one { grid-template-columns: minmax(0, 1fr); }
.worth__lanes--one .worth__name { display: none; }
.worth__lanes--one .worth__bar { block-size: 96px; }
.worth__name, .worth__figure { font-size: var(--type-1); }
.worth__name { font-weight: var(--weight-name); }
.worth__figure { color: var(--text-2); }
.worth__bar { position: relative; block-size: 24px; }
.worth__part { position: absolute; inset-block: 0; block-size: 100%; }
.worth__zero { position: absolute; inset-block: calc(var(--space-1) * -1); inline-size: 1px; background: var(--text-3); }
.worth .worth__moved { margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.worth__moved b { color: var(--amber-ink); font-weight: var(--weight-name); }
.worth__blank { display: block; block-size: 96px; margin-block-start: auto; }
.worth__blank :deep(svg) { block-size: 100%; }
.worth__none { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
@media (max-width: 640px) {
  .worth { margin-block-start: 0; }
  .worth .worth__sum { font-size: var(--type-5); }
  .worth .worth__sum--span { font-size: var(--type-4); }
  .worth__lanes--one .worth__bar, .worth__blank { block-size: 56px; }
  .worth__lanes { grid-template-columns: minmax(0, 1fr) auto; }
  .worth__lanes--one { grid-template-columns: minmax(0, 1fr); }
  .worth__lanes li { gap: var(--space-1) var(--space-3); }
  .worth__bar { grid-column: 1 / -1; grid-row: 2; }
}
</style>
