<script setup>
/*
 * A few sums on one scale from nought, each with what is said of it. What is supposed or asked for is hatched. Where a ceiling stands on the scale, what
 * goes beyond it is coral. A row that `opens` is read under its own bar (`#opened`). One sum alone has nothing to be measured with and no bar. Where they are weighed against one of them (`against`), its line runs through the others and what they fall short of it is coral. All of them are in one currency: whoever draws two currencies draws two of these.
 */
import { computed, ref, useId } from 'vue';
import FigureValue from '../../FigureValue.vue';
import OpensUnder from '../../motion/OpensUnder.vue';
import Stretch from '../../marks/Stretch.vue';
import UiIcon from '../../UiIcon.vue';
import { isolateFigures } from '../../figureText.js';

const props = defineProps({
    /** `[{ key, name, metric, look, hue, change?, notes, opens? }]`; `metric` with a `value`, or null where it is not known. */
    rows: { type: Array, required: true },
    /** `{ value, name }` in the same currency. */
    ceiling: { type: Object, default: null },
    /** The key of the row the others are weighed against. */
    against: { type: String, default: null },
});
const id = useId();
const opened = ref(null);
const numberOf = (metric) => (metric?.value === null || metric?.value === undefined ? null : Number(metric.value));
const ends = computed(() => {
    const all = [0, props.ceiling ? Number(props.ceiling.value) : 0, ...props.rows.map(({ metric }) => numberOf(metric) ?? 0)];

    return { low: Math.min(...all), wide: Math.max(...all) - Math.min(...all) || 1 };
});
const basis = computed(() => numberOf(props.rows.find(({ key }) => key === props.against)?.metric));
const at = (value) => ((value - ends.value.low) / ends.value.wide) * 100;
/** What is said of every one of them stands once under them all. */
const shared = computed(() => (props.rows.length > 1 ? (props.rows[0].notes ?? []).filter((note) => props.rows.every(({ notes }) => notes?.includes(note))) : []));
const pieces = computed(() => props.rows.map((row) => {
    const value = numberOf(row.metric), most = props.ceiling ? Number(props.ceiling.value) : Infinity;
    if (value === null || value === 0) return { ...row, bars: [] };
    const [from, to] = [Math.min(0, value), Math.max(0, value)];

    const short = basis.value > 0 && value > 0 && value < basis.value ? [{ hue: 'coral', from: value, to: basis.value }] : [];

    return { ...row, bars: [{ hue: value < 0 ? 'coral' : row.hue, from, to: Math.min(to, most) }, ...(to > most ? [{ hue: 'coral', from: most, to }] : []), ...short] };
}));
</script>

<template>
  <div class="laid">
    <ul>
      <li v-for="row in pieces" :key="row.key">
        <div class="laid__name"><strong><button v-if="row.opens" type="button" :aria-expanded="String(opened === row.key)" :aria-controls="`${id}-${row.key}`" @click="opened = opened === row.key ? null : row.key"><bdi>{{ row.name }}</bdi><UiIcon :name="opened === row.key ? 'up' : 'down'" :size="16" /></button><bdi v-else>{{ row.name }}</bdi></strong><span class="laid__sum"><FigureValue v-if="row.metric" :metric="row.metric" /><small v-if="row.change"><FigureValue :metric="row.change" signed /></small></span></div>
        <span v-if="rows.length > 1 || ceiling" class="laid__bar" aria-hidden="true">
          <span v-for="bar in row.bars" :key="bar.from" :style="{ insetInlineStart: `${at(bar.from)}%`, inlineSize: `max(4px, ${at(bar.to) - at(bar.from)}%)` }"><Stretch :look="row.look" :hue="bar.hue" :round="8" /></span>
          <i v-if="basis !== null && row.key !== against" :style="{ insetInlineStart: `${at(basis)}%` }" />
          <i v-if="ceiling" :style="{ insetInlineStart: `${at(Number(ceiling.value))}%` }" />
        </span>
        <p v-for="note in (row.notes ?? []).filter((one) => !shared.includes(one))" :key="note">{{ isolateFigures(note) }}</p>
        <slot :row="row" />
        <OpensUnder v-if="row.opens" :id="`${id}-${row.key}`" :open="opened === row.key"><slot name="opened" :row="row" /></OpensUnder>
      </li>
    </ul>
    <p v-if="ceiling" class="laid__ceiling"><i aria-hidden="true" />{{ isolateFigures(ceiling.name) }}</p>
    <p v-for="note in shared" :key="note" class="laid__shared">{{ isolateFigures(note) }}</p>
  </div>
</template>

<style scoped>
.laid { container-type: inline-size; }
.laid ul { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.laid__name { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-5); }
.laid strong { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.laid button[aria-expanded] { display: inline-flex; align-items: center; gap: var(--space-2); min-block-size: 40px; padding: 0; border: 0; background: none; font: inherit; line-height: inherit; text-align: start; color: inherit; cursor: pointer; }
.laid button[aria-expanded] > svg { flex: none; color: var(--text-3); }
.laid button[aria-expanded]:hover > svg { color: var(--text); }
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
/* Where there is room the name, its bar and its sum stand in one row, so that no figure lies far from what draws it. */
@container (min-width: 56rem) {
    .laid li { display: grid; grid-template-columns: minmax(0, 19rem) minmax(0, 1fr) 15rem; column-gap: var(--space-5); align-items: center; }
    .laid__name { display: contents; }
    .laid__name strong { grid-area: 1 / 1; }
    .laid__bar { grid-area: 1 / 2; margin-block: 0; }
    .laid__sum { grid-area: 1 / 3; flex-direction: column; }
    .laid li > :not(.laid__name, .laid__bar) { grid-column: 1 / -1; }
}
</style>
