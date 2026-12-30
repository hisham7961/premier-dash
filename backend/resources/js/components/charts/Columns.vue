<script setup>
/*
 * How much, period by period or thing by thing: columns as thick as a finger with a bead in the cap, in the hue of the matter. The one that
 * stands now is lime with water in it and says its figure over it; the one somebody points at says its own and the others step back. Where a matter has two sides
 * (`under`) the second hangs beneath the same line. What was planned stands behind it hatched, what is forecast or
 * estimated is hatched itself, and a period with no figure has a hatched ground and no column, which nobody can take for a nought.
 *
 *     <Columns :items="[{ key: '2026-11', name: 'November 2026', short: 'Nov', value: '231940.250' }]" :currency="currency" :decimals="decimals" />
 */
import { computed, nextTick, ref, watch } from 'vue';
import ChartFrame from './ChartFrame.vue';
import Plot from './Plot.vue';
import RangeStrip from './RangeStrip.vue';
import { toneOf } from './looks.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { down, known, percent, reach, roundness, stretch, thickness, wideAs } from './scale.js';
import { useSpan, within } from './span.js';
import { goesFrom } from '../../lib/motion.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /**
     * `[{ key, name, short?, value, under?, plan?, before?, kind?, colour?, to? }]`. `under`: what stands against it, as an amount of its own. `kind`: `forecast`, `plan` or `estimate` for what has not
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
    /** The two sides in a word each, where there are two. */
    name: { type: String, default: null },
    underName: { type: String, default: null },
    /** The hue of the matter, and of its other side. */
    hue: { type: String, default: null },
    underHue: { type: String, default: 'coral' },
    /** `[{ value, name }]`: a line across, a goal or a limit. */
    goals: { type: Array, default: () => [] },
    /** Each figure in the foot of its column, where there is room for it. */
    feet: { type: Boolean, default: true },
    /** In a small tile: no axis, no frame, the figure on one line over the columns. */
    quiet: { type: Boolean, default: false },
    /** The key of the one whose figure is written while nobody points. Without it the last one that happened. */
    lit: { type: String, default: null },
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
const rest = computed(() => { const found = props.lit === null ? -1 : props.items.findIndex(({ key }) => key === props.lit); return found >= 0 ? found : last.value >= 0 ? last.value : null; });
const chosen = computed({ get: () => at.value ?? rest.value, set: (index) => { at.value = index; } });
const here = within(chosen, from, () => drawn.value.length);
const hasBefore = computed(() => props.items.some((one) => known(one.before) !== null));
const hasUnder = computed(() => props.items.some((one) => known(one.under) !== null));
const below = (one) => (known(one.under) === null ? null : -Math.abs(known(one.under)));
const hasPlan = computed(() => props.items.some((one) => known(one.plan) !== null));
const scale = computed(() => reach(drawn.value.flatMap((one) => [one.value, one.plan, below(one), ...(compare.value ? [one.before] : [])]).concat(props.goals.map(({ value }) => value)), { round: !props.quiet }));

const least = computed(() => 3 / Math.max(1, props.height - 70));
const marks = computed(() => drawn.value.map((one) => {
    const value = known(one.value);

    return {
        ...one,
        amount: value,
        isBelow: value !== null && value < 0,
        mark: value === null ? null : stretch(0, value, scale.value, least.value),
        under: below(one) === null ? null : stretch(0, below(one), scale.value, least.value),
        plan: known(one.plan) === null ? null : stretch(0, one.plan, scale.value, least.value),
        isPassed: value !== null && known(one.plan) !== null && value > known(one.plan) && known(one.plan) > 0,
        before: compare.value ? down(one.before, scale.value) : null,
        isHatched: HATCHED.includes(one.kind),
        nought: down(0, scale.value),
    };
}));
/** A figure stands in the foot of all of them or of none: where the widest has room at both sides. */
const widest = computed(() => Math.max(0, ...marks.value.filter(({ amount, isHatched }) => amount !== null && !isHatched).map(({ value }) => wideAs(say.short(value)))));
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

    return { name: one.name, brief: known(one.value) === null ? null : say.short(one.value), stays: Boolean(one.kind), note: [kindOf(one), ...more].filter(Boolean).join(' '), lines: [{ key: 'value', name: props.name, text: say.full(one.value) }, ...(hasUnder.value ? [{ key: 'under', name: props.underName, text: say.full(one.under), colour: props.underHue }] : [])] };
}

const legend = computed(() => [
    ...(hasUnder.value && props.name ? [{ key: 'over', name: props.name, colour: props.hue }, { key: 'under', name: props.underName, colour: props.underHue }] : []),
    ...(hasPlan.value ? [{ key: 'plan', name: t('chart.kit.plan'), look: 'hatched' }] : []),
    ...['forecast', 'estimate'].filter((kind) => props.items.some((one) => one.kind === kind)).map((kind) => ({ key: kind, name: t(kind === 'estimate' ? 'metric.estimate' : 'chart.kit.forecast'), look: 'hatched' })),
    ...(compare.value ? [{ key: 'before', name: t('chart.kit.before'), look: 'line', colour: 'var(--text)' }] : []),
]);
const table = computed(() => props.table ?? {
    head: [t('chart.table.period'), props.name ?? t('chart.table.value'), ...(hasUnder.value ? [props.underName ?? t('chart.table.value')] : []), ...(hasPlan.value ? [t('chart.kit.plan')] : []), ...(hasBefore.value ? [t('chart.kit.before')] : [])],
    rows: props.items.map((one) => ({ key: one.key, cells: [kindOf(one) ? `${one.name} (${kindOf(one)})` : one.name, say.full(one.value), ...(hasUnder.value ? [say.full(one.under)] : []), ...(hasPlan.value ? [say.full(one.plan)] : []), ...(hasBefore.value ? [say.full(one.before)] : [])] })),
});

/* A column goes from the height it had to the height it has. Another number of columns is another picture. */
const host = ref(null);
watch(() => marks.value.map(({ mark }) => mark), (now, was) => {
    if (now.length !== was.length || now.length > LONGEST) return;
    nextTick(() => host.value?.querySelectorAll('.col__bar').forEach((el) => { const index = Number(el.dataset.at); goesFrom(el, was[index], now[index]); }));
});
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" v-model:compare="compare" :quiet="quiet" :legend="legend" :notes="notes" :table="table" :can-compare="hasBefore" :height="height" :state="state === 'ready' && items.length === 0 ? 'empty' : state">
    <div ref="host" :style="toneOf(hue)">
      <Plot v-model:at="here" :count="drawn.length" :height="height" :scale="scale" :tick="axis && !quiet ? (value) => say.tick(hasUnder ? Math.abs(value) : value) : null" :names="drawn.map((one) => one.short ?? one.name)" :read="read" :to="(index) => drawn[index]?.to ?? null" :label="label || title || ''" :is-time="isTime" :rests="at === null" :head="quiet ? 34 : 44" :top="quiet ? () => 0 : top" stays>
        <template #default="{ found, width, asked }">
          <div class="cols" :class="{ 'is-asked': asked }" :style="{ '--round': `${roundness(drawn.length, width)}px`, '--thick': `${thickness(drawn.length, width)}px` }">
            <span v-for="(one, index) in marks" :key="index" class="col" :class="{ 'is-at': index === found, 'is-found': index === found && asked }" :style="{ '--n': drawn.length > 40 ? index / 6 : index, ...(one.colour ? toneOf(one.colour) : {}) }">
              <i v-if="one.plan" class="col__plan" :class="{ 'is-passed': one.isPassed }" :style="{ insetBlockStart: percent(one.plan.at), blockSize: one.isPassed ? undefined : percent(one.plan.length) }" />
              <i v-if="one.mark" class="col__bar mk" :data-at="index" :class="[one.isBelow ? 'mk--down is-foot' : 'mk--up', { 'is-worse': one.isBelow && !plain, 'is-ahead': one.isHatched, 'is-now': isTime && from + index === rest && !one.isHatched, 'has-bead': !one.isHatched && !one.isPassed && thickness(drawn.length, width) >= 24 && one.mark.length * height > 40 }]" :style="{ insetBlockStart: percent(one.mark.at), blockSize: percent(one.mark.length) }">
                <b v-if="feet && !quiet && !one.isHatched && index !== found && thickness(drawn.length, width) >= widest + 12 && one.mark.length * height > 78" class="col__foot">{{ say.short(one.value) }}</b>
              </i>
              <i v-if="one.under" class="col__bar col__under mk mk--down is-foot" :class="{ 'is-ahead': one.isHatched, 'has-bead': !one.isHatched && !one.isPassed && thickness(drawn.length, width) >= 24 && one.under.length * height > 40 }" :style="{ insetBlockStart: percent(one.under.at), blockSize: percent(one.under.length), ...toneOf(underHue) }" />
              <i v-if="one.mark && one.kind === 'part' && !one.plan" class="col__rest mk is-ahead" :style="{ insetBlockEnd: percent(1 - one.mark.at), '--over': `${one.isBelow ? 0 : (one.mark.length * height).toFixed(1)}px` }" />
              <i v-if="one.before !== null" class="col__before" :style="{ insetBlockStart: percent(one.before) }" />
              <i v-if="one.mark === null" class="col__none mk is-none" />
            </span>
            <b v-for="goal in goals" :key="goal.name" class="cols__goal" :style="{ insetBlockStart: percent(down(goal.value, scale)) }"><span>{{ goal.name }}</span></b>
          </div>
        </template>
      </Plot>
      <RangeStrip v-if="isLong" v-model="span" :values="items.map((one) => one.value)" :names="items.map((one) => one.name)" />
    </div>
  </ChartFrame>
</template>

<style scoped>
.cols { position: absolute; inset: 0; display: grid; grid-template-columns: repeat(var(--count), minmax(0, 1fr)); isolation: isolate; }
.col { position: relative; min-inline-size: 0; transition: opacity var(--time-base) var(--spring); }
.is-asked .col:not(.is-found) { opacity: 0.5; }
.col > i { position: absolute; inset-inline: calc(50% - var(--thick) / 2); font-style: normal; }
.col__bar { border-radius: var(--round) var(--round) min(6px, var(--round)) min(6px, var(--round)); }
.col__bar.is-foot { border-radius: min(6px, var(--round)) min(6px, var(--round)) var(--round) var(--round); }
.col__bar.is-worse:not(.is-now) { --a: var(--coral-lit); --b: var(--coral-hue); --c: var(--coral-deep); --foot: white; }
.col__under { margin-block-start: var(--space-1); }
.col__foot { position: absolute; inset-inline: 0; inset-block-end: 8px; text-align: center; font-size: var(--type-0); font-weight: var(--weight-word); line-height: var(--leading-head); color: var(--foot); direction: ltr; white-space: nowrap; }
.is-foot > .col__foot { inset-block: 8px auto; }
.is-now > .col__foot { z-index: 1; inset-inline: 5px; border-radius: var(--corner-mark); background: var(--now); color: var(--on-now); font-weight: var(--weight-name); }
.col > .col__none { inset-block: 0; border-radius: var(--round); opacity: 0.42; }
.col > .col__plan { inset-inline: calc(50% - var(--thick) / 2 - 4px); border-radius: var(--corner-small) var(--corner-small) var(--corner-mark) var(--corner-mark); background: var(--hatching); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--hatch) 60%, transparent); opacity: 0.75; }
.col > .col__plan.is-passed { z-index: 2; block-size: 3px; border-radius: 2px; background: var(--text); box-shadow: 0 0 0 2px var(--behind); opacity: 1; }
/* The rest of a period that still runs: how much it will be nobody knows, so it is as tall for every one, and never reaches past the foot of a small one. */
.col__rest { block-size: 30px; margin-block-end: calc(-1 * min(var(--round), var(--over)) + 1px); border-radius: var(--round) var(--round) 0 0; z-index: -1; opacity: 0.8; }
.col > .col__before { z-index: 2; inset-inline: calc(50% - var(--thick) / 2 - 3px); block-size: 3px; border-radius: 2px; background: var(--text); box-shadow: 0 0 0 2px var(--behind); }
.cols__goal { position: absolute; z-index: 1; inset-inline: 0; border-block-start: 1.5px dashed var(--text-2); font-size: var(--type-0); font-weight: var(--weight-word); color: var(--text-2); }
.cols__goal span { position: absolute; inset-block-end: 3px; inset-inline-start: 0; padding: 0 6px 0 2px; border-radius: var(--corner-mark); background: var(--behind); }
</style>
