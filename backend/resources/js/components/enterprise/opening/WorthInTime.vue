<script setup>
/*
 * The same money under the five names it takes in time: estimated, approved, carried out, measured, verified. Each has its lane on one
 * scale from nought, so that what shrinks on the way is seen, and no two are ever added. What somebody only said is hatched to the
 * least of it and an outline to the most; what was measured and confirmed is solid. Under it what it costs is taken away. A name
 * nobody has used yet keeps its place, empty.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import ViewFigure from '../ViewFigure.vue';
import { isAvailable, isRange, rangeOf } from '../../../lib/metric.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ key, word, title, amount, cost, net, count, says }` in the order of their time. */
    rows: { type: Array, required: true },
    /** What the columns are called. */
    names: { type: Object, required: true },
    /** The one that leads: its amount stands large over the drawing already. */
    lead: { type: String, default: null },
    label: { type: String, required: true },
});
const { locale } = useI18n();
const LOOKS = { measured: ['full', 'teal'], verified: ['full', 'violet'] };
const ends = (metric) => {
    if (isRange(metric)) { const { low, high } = rangeOf(metric); return [Number(low), Number(high)]; }

    return isAvailable(metric) ? [Number(metric.value), Number(metric.value)] : null;
};
const scale = computed(() => {
    const all = props.rows.flatMap(({ amount, net }) => [...(ends(amount) ?? []), ...(ends(net) ?? [])]);

    return [Math.min(0, ...all), Math.max(0, ...all)];
});
const place = (from, to) => { const [low, high] = scale.value, wide = high - low || 1; return { insetInlineStart: `${((from - low) / wide) * 100}%`, inlineSize: `${((to - from) / wide) * 100}%` }; };
/** What holds for the least and for the most alike lies next to nought, and what lies between them is open. */
function barsOf(metric, [look, hue]) {
    const both = ends(metric);
    if (both === null) return [];
    const [from, to] = both, bars = [];
    if (from > 0) bars.push([look, 0, from]);
    if (to < 0) bars.push([look, to, 0]);
    if (from < 0 && from !== to) bars.push(['empty', from, Math.min(to, 0)]);
    if (to > Math.max(0, from)) bars.push(['empty', Math.max(0, from), to]);

    return bars.map(([its, a, b]) => ({ look: its, hue: b <= 0 ? 'coral' : hue, place: place(a, b) }));
}
const lanes = computed(() => props.rows.map((row) => {
    const looks = LOOKS[row.word] ?? ['open', 'violet'], cost = ends(row.cost);

    return { ...row, name: sentenceOf(row.title, locale.value), isKnown: ends(row.amount) !== null, bars: barsOf(row.amount, looks), after: ends(row.net) === null ? [] : barsOf(row.net, looks), cost: cost === null ? null : { place: place(0, Math.abs(cost[1])) } };
}));
</script>

<template>
  <ol class="in-time" :aria-label="label">
    <li v-for="lane in lanes" :key="lane.key" :class="{ 'is-none': !lane.isKnown }">
      <div class="in-time__name"><b>{{ lane.name }}</b><small v-if="lane.says && lane.word !== lead">{{ isolateFigures(sentenceOf(lane.says, locale)) }}</small></div>
      <span v-if="!lane.isKnown" class="in-time__bar" aria-hidden="true"><Stretch look="unknown" :round="7" class="in-time__part" /></span>
      <dl v-else class="in-time__sums">
        <div>
          <dt :class="{ 'sr-only': lane.word === lead }">{{ names.amount }}</dt><dd :class="{ 'sr-only': lane.word === lead }"><ViewFigure :metric="lane.amount" /></dd>
          <dd class="in-time__bar in-time__bar--whole" aria-hidden="true"><Stretch v-for="(bar, at) in lane.bars" :key="at" :look="bar.look" :hue="bar.hue" :round="7" :style="bar.place" class="in-time__part" /></dd>
        </div>
        <div v-if="lane.cost">
          <dt>{{ names.cost }}</dt><dd><ViewFigure :metric="lane.cost && rows.find(({ key }) => key === lane.key).cost" /></dd>
          <dd class="in-time__bar" aria-hidden="true"><Stretch look="full" hue="coral" :round="7" :style="lane.cost.place" class="in-time__part" /></dd>
        </div>
        <div v-if="lane.after.length > 0">
          <dt>{{ names.net }}</dt><dd><ViewFigure :metric="lane.net" /></dd>
          <dd class="in-time__bar" aria-hidden="true"><Stretch v-for="(bar, at) in lane.after" :key="at" :look="bar.look" :hue="bar.hue" :round="7" :style="bar.place" class="in-time__part" /></dd>
        </div>
      </dl>
    </li>
  </ol>
</template>

<style scoped>
.in-time { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.in-time > li { display: grid; grid-template-columns: minmax(7rem, 1fr) minmax(0, 6fr); align-items: start; gap: var(--space-2) var(--space-5); }
.in-time > li.is-none { align-items: center; }
.in-time__name { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-head); }
.in-time__name b { font-weight: var(--weight-name); }
.in-time__name small { color: var(--text-3); font-size: var(--type-0); }
.in-time__sums { display: grid; gap: var(--space-3); margin: 0 0 var(--space-3); }
.in-time__sums > div { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: var(--space-1) var(--space-4); }
.in-time__sums dt { color: var(--text-2); font-size: var(--type-1); }
.in-time__sums dd { margin: 0; font-size: var(--type-3); font-weight: var(--weight-figure); }
.in-time__bar { position: relative; flex: 1 0 100%; block-size: 22px; }
.in-time__sums .in-time__bar--whole { block-size: 64px; }
.in-time__part { position: absolute; inset-block: 0; block-size: 100%; }
@media (max-width: 640px) {
    .in-time > li { grid-template-columns: minmax(0, 1fr); }
    .in-time > li.is-none { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
    .in-time__sums dd { font-size: var(--type-2); }
    .in-time__sums .in-time__bar--whole { block-size: 48px; }
}
</style>
