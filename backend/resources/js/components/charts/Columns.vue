<script setup>
/*
 * How much, period by period or thing by thing: thick columns with a cap. The chosen one is bone with grooves and has
 * its figure over it. What was planned stands behind it hatched, what is forecast or estimated is hatched itself, and a
 * period with no figure has a hatched ground and no column, which nobody can take for a nought.
 *
 *     <Columns :items="[{ key: '2026-11', name: 'November 2026', short: 'Nov', value: '231940.250' }]" :currency="currency" :decimals="decimals" />
 */
import { computed, nextTick, ref, watch } from 'vue';
import ChartFrame from './ChartFrame.vue';
import Plot from './Plot.vue';
import RangeStrip from './RangeStrip.vue';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { down, known, percent, reach, roundness, stretch } from './scale.js';
import { useSpan, within } from './span.js';
import { goesFrom } from '../../lib/motion.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /**
     * `[{ key, name, short?, value, plan?, before?, kind?, to? }]`. `kind`: `forecast`, `plan` or `estimate` for what has not
     * happened or is not measured, `part` for a period that is still running. `to` leads to its records.
     */
    items: { type: Array, required: true },
    height: { type: Number, default: 260 },
    /** Steps at the side. Without them only nought is drawn, and the figure of the chosen one says the size. */
    axis: { type: Boolean, default: true },
    /** Things that are no time follow the reading direction. */
    isTime: { type: Boolean, default: true },
    /** Falling below nought is no worse than standing above it, a temperature for instance. */
    plain: { type: Boolean, default: false },
    zoom: { type: Boolean, default: true },
});
const at = defineModel('at', { type: Number, default: null });
const compare = defineModel('compare', { type: Boolean, default: false });

const say = useSay(props);
const { t } = say;
/** More columns than this do not move one by one. */
const LONGEST = 120;
const HATCHED = ['forecast', 'plan', 'estimate'];
const { span, isLong, cut, from } = useSpan(() => props.items.length, { canZoom: () => props.zoom });
const drawn = computed(() => cut(props.items));
const last = computed(() => props.items.findLastIndex((one) => known(one.value) !== null && !HATCHED.includes(one.kind)));
const chosen = computed({ get: () => at.value ?? (last.value >= 0 ? last.value : null), set: (index) => { at.value = index; } });
const here = within(chosen, from, () => drawn.value.length);
const hasBefore = computed(() => props.items.some((one) => known(one.before) !== null));
const hasPlan = computed(() => props.items.some((one) => known(one.plan) !== null));
const scale = computed(() => reach(drawn.value.flatMap((one) => [one.value, one.plan, ...(compare.value ? [one.before] : [])])));

const least = computed(() => 3 / Math.max(1, props.height - 70));
const marks = computed(() => drawn.value.map((one) => {
    const value = known(one.value);

    return {
        ...one,
        amount: value,
        isBelow: value !== null && value < 0,
        mark: value === null ? null : stretch(0, value, scale.value, least.value),
        plan: known(one.plan) === null ? null : stretch(0, one.plan, scale.value, least.value),
        isPassed: value !== null && known(one.plan) !== null && value > known(one.plan) && known(one.plan) > 0,
        before: compare.value ? down(one.before, scale.value) : null,
        isHatched: HATCHED.includes(one.kind),
        nought: down(0, scale.value),
    };
}));
const top = (index) => {
    const one = marks.value[index];
    // Over the ground of a period with no figure, not at its foot where a nought would be.
    if (!one?.mark) return 0;
    const over = [Math.min(one.mark.at, one.nought), ...(one.plan && !one.isPassed ? [one.plan.at] : [])];

    return Math.min(...over) - (one.kind === 'part' && !one.plan ? 20 / props.height : 0);
};

const kindOf = (one) => (one.kind === 'part' ? t('chart.kit.running') : one.kind === 'estimate' ? t('metric.estimate') : one.kind ? t(`chart.kit.${one.kind}`) : null);
function read(index) {
    const one = drawn.value[index];
    if (!one) return { name: '', lines: [] };
    const more = [known(one.plan) !== null ? `${t('chart.kit.plan')} ${say.short(one.plan)}` : null, compare.value && known(one.before) !== null ? `${t('chart.kit.before')} ${say.short(one.before)}` : null];

    return { name: one.name, note: [kindOf(one), ...more].filter(Boolean).join(' '), lines: [{ key: 'value', text: say.full(one.value) }] };
}

const legend = computed(() => [
    ...(hasPlan.value ? [{ key: 'plan', name: t('chart.kit.plan'), look: 'hatched' }] : []),
    ...['forecast', 'estimate'].filter((kind) => props.items.some((one) => one.kind === kind)).map((kind) => ({ key: kind, name: t(kind === 'estimate' ? 'metric.estimate' : 'chart.kit.forecast'), look: 'hatched' })),
    ...(compare.value ? [{ key: 'before', name: t('chart.kit.before'), look: 'line', colour: 'var(--third)' }] : []),
]);
const table = computed(() => props.table ?? {
    head: [t('chart.table.period'), t('chart.table.value'), ...(hasPlan.value ? [t('chart.kit.plan')] : []), ...(hasBefore.value ? [t('chart.kit.before')] : [])],
    rows: props.items.map((one) => ({ key: one.key, cells: [kindOf(one) ? `${one.name} (${kindOf(one)})` : one.name, say.full(one.value), ...(hasPlan.value ? [say.full(one.plan)] : []), ...(hasBefore.value ? [say.full(one.before)] : [])] })),
});

/* A column goes from the height it had to the height it has. Another number of columns is another picture. */
const host = ref(null);
watch(() => marks.value.map(({ mark }) => mark), (now, was) => {
    if (now.length !== was.length || now.length > LONGEST) return;
    nextTick(() => host.value?.querySelectorAll('.col__bar').forEach((el) => { const index = Number(el.dataset.at); goesFrom(el, was[index], now[index]); }));
});
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" v-model:compare="compare" :legend="legend" :notes="notes" :table="table" :can-compare="hasBefore" :height="height" :state="state === 'ready' && items.length === 0 ? 'empty' : state">
    <div ref="host">
      <Plot v-model:at="here" :count="drawn.length" :height="height" :scale="scale" :tick="axis ? say.tick : null" :names="drawn.map((one) => one.short ?? one.name)" :read="read" :to="(index) => drawn[index]?.to ?? null" :label="label || title || ''" :is-time="isTime" :head="42" :top="top" stays>
        <template #default="{ found, width }">
          <div class="cols" :style="{ '--round': `${roundness(drawn.length, width)}px` }">
            <span v-for="(one, index) in marks" :key="index" class="col" :class="[`col--${one.kind ?? 'real'}`, { 'is-at': index === found, 'is-below': one.isBelow, 'is-worse': one.isBelow && !plain, 'is-hatched': one.isHatched, 'is-unknown': one.mark === null, 'is-thin': width / drawn.length < 9 }]">
              <i v-if="one.plan" class="col__plan" :class="{ 'is-passed': one.isPassed }" :style="{ insetBlockStart: percent(one.plan.at), blockSize: one.isPassed ? undefined : percent(one.plan.length) }" />
              <i v-if="one.mark" class="col__bar" :data-at="index" :style="{ insetBlockStart: percent(one.mark.at), blockSize: percent(one.mark.length) }" />
              <i v-if="one.mark && one.kind === 'part' && !one.plan" class="col__rest" :style="{ insetBlockEnd: percent(1 - one.mark.at) }" />
              <i v-if="one.before !== null" class="col__before" :style="{ insetBlockStart: percent(one.before) }" />
            </span>
          </div>
        </template>
      </Plot>
      <RangeStrip v-if="isLong" v-model="span" :values="items.map((one) => one.value)" :names="items.map((one) => one.name)" />
    </div>
  </ChartFrame>
</template>

<style scoped>
.cols { position: absolute; inset: 0; display: grid; grid-template-columns: repeat(var(--count), minmax(0, 1fr)); }
.col { position: relative; min-inline-size: 0; }
.col i { position: absolute; inset-inline: 12%; }
.col.is-thin i { inset-inline: 6%; }
/* The middle of a few columns: no column is wider than a thumb. */
.col .col__bar, .col .col__plan, .col .col__rest, .col .col__before { inset-inline: max(12%, calc(50% - 42px)); }
.col__bar { border-radius: var(--round) var(--round) min(5px, var(--round)) min(5px, var(--round)); background: var(--body); border-block-start: 2px solid var(--text-3); will-change: auto; }
.is-thin .col__bar { border-block-start-width: 1px; background: color-mix(in srgb, var(--text-3) 60%, var(--body)); }
.is-below .col__bar { border-radius: min(5px, var(--round)) min(5px, var(--round)) var(--round) var(--round); border-block-start: 0; border-block-end: 2px solid var(--text-3); }
.is-worse .col__bar { border-color: var(--out); background: color-mix(in srgb, var(--out) 34%, var(--body)); }
.is-at .col__bar { background: var(--grooves), var(--bone); border-color: var(--bone); }
.is-at.is-worse .col__bar { background: var(--grooves), var(--out); border-color: var(--out); }
.is-hatched .col__bar { background: var(--hatching); border: 1px solid var(--edge); }
.is-hatched.is-at .col__bar { color: var(--text); background: var(--hatching-own); border-color: var(--text); }
/* No column: a ground that says there is no figure. */
.is-unknown::before { content: ''; position: absolute; inset-block: 0; inset-inline: max(12%, calc(50% - 42px)); border-radius: var(--round); background: var(--hatching); opacity: 0.32; }
.is-unknown.is-at::before { opacity: 0.6; }
.col__plan { border-radius: calc(var(--round) + 2px) calc(var(--round) + 2px) 5px 5px; background: var(--hatching); box-shadow: inset 0 0 0 1px var(--edge); }
.col .col__plan { inset-inline: max(5%, calc(50% - 47px)); }
.col__plan.is-passed { z-index: 1; block-size: 3px; border-radius: 2px; background: var(--text); box-shadow: 0 0 0 2px var(--behind); }
/* The rest of a period that still runs: how much it will be nobody knows, so it is as tall for every one. */
.col__rest { block-size: 26px; margin-block-end: calc(-1 * var(--round) + 2px); border-radius: var(--round) var(--round) 0 0; background: var(--hatching); box-shadow: inset 0 0 0 1px var(--edge); z-index: -1; }
.cols { isolation: isolate; }
.col .col__before { block-size: 0; border-block-start: 2px solid var(--third); inset-inline: max(3%, calc(50% - 50px)); }
</style>
