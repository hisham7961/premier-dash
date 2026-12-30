<script setup>
/*
 * A few sums on one scale from nought, each with what is said of it. What is supposed or asked for is hatched. Where a ceiling stands on the scale, what
 * goes beyond it is coral. All of them are in one currency: whoever draws two currencies draws two of these.
 */
import { computed } from 'vue';
import FigureValue from '../../FigureValue.vue';
import Stretch from '../../marks/Stretch.vue';
import { isolateFigures } from '../../figureText.js';

const props = defineProps({
    /** `[{ key, name, metric, look, hue, change?, notes }]`; `metric` with a `value`, or null where it is not known. */
    rows: { type: Array, required: true },
    /** `{ value, name }` in the same currency. */
    ceiling: { type: Object, default: null },
});
const numberOf = (metric) => (metric?.value === null || metric?.value === undefined ? null : Number(metric.value));
const ends = computed(() => {
    const all = [0, props.ceiling ? Number(props.ceiling.value) : 0, ...props.rows.map(({ metric }) => numberOf(metric) ?? 0)];

    return { low: Math.min(...all), wide: Math.max(...all) - Math.min(...all) || 1 };
});
const at = (value) => ((value - ends.value.low) / ends.value.wide) * 100;
/** What is said of every one of them stands once under them all. */
const shared = computed(() => (props.rows.length > 1 ? (props.rows[0].notes ?? []).filter((note) => props.rows.every(({ notes }) => notes?.includes(note))) : []));
const pieces = computed(() => props.rows.map((row) => {
    const value = numberOf(row.metric), most = props.ceiling ? Number(props.ceiling.value) : Infinity;
    if (value === null || value === 0) return { ...row, bars: [] };
    const [from, to] = [Math.min(0, value), Math.max(0, value)];

    return { ...row, bars: [{ hue: value < 0 ? 'coral' : row.hue, from, to: Math.min(to, most) }, ...(to > most ? [{ hue: 'coral', from: most, to }] : [])] };
}));
</script>

<template>
  <div class="laid">
    <ul>
      <li v-for="row in pieces" :key="row.key">
        <div class="laid__name"><strong><bdi>{{ row.name }}</bdi></strong><span class="laid__sum"><FigureValue v-if="row.metric" :metric="row.metric" /><small v-if="row.change"><FigureValue :metric="row.change" signed /></small></span></div>
        <span class="laid__bar" aria-hidden="true">
          <span v-for="bar in row.bars" :key="bar.from" :style="{ insetInlineStart: `${at(bar.from)}%`, inlineSize: `max(4px, ${at(bar.to) - at(bar.from)}%)` }"><Stretch :look="row.look" :hue="bar.hue" :round="8" /></span>
          <i v-if="ceiling" :style="{ insetInlineStart: `${at(Number(ceiling.value))}%` }" />
        </span>
        <p v-for="note in (row.notes ?? []).filter((one) => !shared.includes(one))" :key="note">{{ isolateFigures(note) }}</p>
        <slot :row="row" />
      </li>
    </ul>
    <p v-if="ceiling" class="laid__ceiling"><i aria-hidden="true" />{{ isolateFigures(ceiling.name) }}</p>
    <p v-for="note in shared" :key="note" class="laid__shared">{{ isolateFigures(note) }}</p>
  </div>
</template>

<style scoped>
.laid ul { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.laid__name { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-5); }
.laid strong { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.laid__sum { display: inline-flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); font-size: var(--type-4); font-weight: var(--weight-figure); }
.laid__sum small { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.laid__bar { position: relative; display: block; block-size: 32px; margin-block: var(--space-2); }
.laid__bar > span { position: absolute; inset-block: 0; }
.laid__bar :deep(svg) { inline-size: 100%; block-size: 100%; }
.laid__bar > i { position: absolute; inset-block: calc(-1 * var(--space-2)); inline-size: 2px; background: var(--text); }
.laid p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.laid .laid__ceiling { display: flex; align-items: center; gap: var(--space-2); margin-block-start: var(--space-5); color: var(--text-2); }
.laid .laid__shared { font-size: var(--type-2); color: var(--text-2); }
.laid__ceiling + .laid__shared, ul + .laid__shared { margin-block-start: var(--space-4); }
.laid__ceiling i { inline-size: 2px; block-size: 16px; background: var(--text); }
</style>
