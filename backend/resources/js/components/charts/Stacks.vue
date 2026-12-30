<script setup>
/*
 * What a period was made of: columns of parts. One over the other where the parts add up to a whole that exists, side
 * by side where they do not, because the height of a pile is read as its sum.
 *
 *     <Stacks :steps="months" :parts="[{ key: 'skin', name: 'Skin care', values: ['120.000', null] }]" add currency="KWD" />
 */
import { computed, nextTick, ref, watch } from 'vue';
import ChartFrame from './ChartFrame.vue';
import Plot from './Plot.vue';
import { REST, hueOf, toneOf } from './looks.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { down, known, percent, reach, roundness, stretch, thickness } from './scale.js';
import { goesFrom } from '../../lib/motion.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /** `[{ key, name, short?, kind?, to? }]`. `kind`: `part` for a period that is still running. */
    steps: { type: Array, required: true },
    /** `[{ key, name, values, unsure?, isRest?, colour? }]`, in a lasting order. `unsure`: the places that are estimates. */
    parts: { type: Array, required: true },
    /** The parts make up a whole. */
    add: { type: Boolean, default: false },
    /** `(index) => string|null`: the sum of a period, where the page may say one. */
    sum: { type: Function, default: null },
    /** `(part, index) => string|null`: one figure in words, where the page says more than its size. Null leaves it out. */
    tell: { type: Function, default: null },
    height: { type: Number, default: 260 },
    isTime: { type: Boolean, default: true },
});
const at = defineModel('at', { type: Number, default: null });

const say = useSay(props);
const { t } = say;
const colourOf = (part, index) => (part.colour ?? (part.isRest ? REST : hueOf(index)));
/** Rises stand on rises and falls hang under falls, so that a pile with a refund in it still begins at nought. */
const piles = computed(() => props.steps.map((_, index) => {
    let [up, under] = [0, 0];

    return props.parts.map((part, order) => {
        const value = known(part.values[index]);
        if (value === null) return { key: part.key, value, order };
        const from = !props.add ? 0 : value >= 0 ? up : under;
        if (value >= 0) up += value; else under += value;

        return { key: part.key, value, order, from, to: from + value, isUnsure: part.unsure?.includes(index) ?? false };
    });
}));
/** The outermost of a pile has the round cap, above nought and below it. */
const caps = computed(() => piles.value.map((pile) => ['value', 'under'].map((side) => pile.findLast(({ value }) => (side === 'value' ? value > 0 : value < 0))?.order ?? null)));
const scale = computed(() => reach(piles.value.flatMap((pile) => pile.flatMap(({ value, to }) => (value === null ? [] : [to])))));
const marks = computed(() => piles.value.map((pile) => pile.map((one) => ({ ...one, colour: colourOf(props.parts[one.order], one.order), mark: one.value === null || one.value === 0 && props.add ? null : stretch(one.from, one.to, scale.value, 2 / props.height) }))));

/** Many parts beside each other over many periods would be threads: there each is a stroke at its height, as wide as its period. */
const isTight = (width) => !props.add && width > 0 && width / Math.max(1, props.steps.length * props.parts.length) < 6;
/** Where a pile ends upwards: over it stands what nobody has a figure for, without a height of its own. */
const topOf = (index) => down(Math.max(0, ...piles.value[index].map(({ to }) => to ?? 0)), scale.value);

function read(index) {
    const step = props.steps[index];
    if (!step) return { name: '', lines: [] };
    const lines = props.parts.map((part, order) => ({ key: part.key, name: part.name, text: props.tell ? props.tell(part, index) : say.full(part.values[index]), look: 'solid', colour: colourOf(part, order) })).filter(({ text }) => text !== null);
    const sum = props.sum?.(index);

    return { name: step.name, note: step.kind === 'part' ? t('chart.kit.running') : null, lines: [...lines, ...(sum ? [{ key: 'sum', name: t('explorer.total'), text: sum }] : [])] };
}
const legend = computed(() => props.parts.map((part, order) => ({ key: part.key, name: part.name, look: 'solid', colour: colourOf(part, order) })));
const table = computed(() => props.table ?? { head: [t('chart.table.period'), ...props.parts.map(({ name }) => name)], rows: props.steps.map((step, index) => ({ key: step.key, cells: [step.name, ...props.parts.map((part) => (props.tell ? props.tell(part, index) ?? '' : say.full(part.values[index])))] })) });

const host = ref(null);
watch(() => marks.value.map((pile) => pile.map(({ mark }) => mark)), (now, was) => {
    if (now.length !== was.length || now.length * props.parts.length > 160 || now[0]?.length !== was[0]?.length) return;
    nextTick(() => host.value?.querySelectorAll('[data-at]').forEach((el) => { const [index, order] = el.dataset.at.split(' ').map(Number); goesFrom(el, was[index][order], now[index][order]); }));
});
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :legend="legend" :notes="notes" :table="table" :height="height" :state="state === 'ready' && steps.length === 0 ? 'empty' : state">
    <div ref="host">
      <Plot v-model:at="at" :count="steps.length" :height="height" :scale="scale" :tick="say.tick" :names="steps.map((one) => one.short ?? one.name)" :read="read" :to="(index) => steps[index]?.to ?? null" :label="label || title || ''" :is-time="isTime" band>
        <template #default="{ found, width, asked }">
          <div class="piles" :class="[add ? 'is-added' : 'is-beside', { 'is-tight': isTight(width) }, { 'is-asked': asked }]" :style="{ '--round': `${roundness(steps.length * (add ? 1 : parts.length), width)}px`, '--thick': `${add ? thickness(steps.length, width) : Math.min(120, thickness(steps.length, width))}px` }">
            <span v-for="(pile, index) in marks" :key="index" class="pile" :class="{ 'is-part': steps[index].kind === 'part', 'is-found': index === found && asked }" :style="{ '--n': index }">
              <span v-for="one in pile" :key="one.key" class="pile__place"><i v-if="one.mark" :data-at="`${index} ${one.order}`" class="mk" :class="[one.value < 0 ? 'mk--down is-foot' : 'mk--up', { 'is-ahead': one.isUnsure || steps[index].kind === 'part', 'is-cap': !add || caps[index].includes(one.order) }]" :style="{ ...(isTight(width) ? { insetBlockStart: percent(down(one.to, scale)) } : { insetBlockStart: percent(one.mark.at), blockSize: percent(one.mark.length) }), ...toneOf(one.colour) }" /><i v-else-if="!add && one.value === null" class="mk is-none is-cap pile__gap" /></span>
              <i v-if="add && pile.some(({ value }) => value === null)" class="mk is-none pile__open" :style="{ insetBlockEnd: percent(1 - topOf(index)) }" />
            </span>
          </div>
        </template>
      </Plot>
    </div>
  </ChartFrame>
</template>

<style scoped>
.piles { position: absolute; inset: 0; display: grid; grid-template-columns: repeat(var(--count), minmax(0, 1fr)); }
.pile { position: relative; display: flex; min-inline-size: 0; inline-size: var(--thick); justify-self: center; transition: opacity var(--time-base) var(--spring); }
.is-asked .pile:not(.is-found) { opacity: 0.5; }
.is-beside .pile { gap: var(--space-1); }
.pile__place { position: relative; flex: 1; min-inline-size: 0; }
.is-added .pile__place { position: static; flex: none; }
.pile i { position: absolute; inset-inline: 0; border-radius: min(6px, var(--round)); }
/* A part without a figure: its place is hatched where parts stand beside each other, and where they stand on each other a hatched edge lies over the pile. */
.pile i.pile__gap { inset-block: 0; }
.pile i.pile__open { block-size: 12px; }
.is-tight .pile__place { position: static; flex: none; }
.is-tight .pile i { block-size: 5px; margin-block-start: -2.5px; border-radius: var(--corner-mark); background: var(--b); box-shadow: 0 0 0 1.5px var(--behind); }
.is-tight .pile i.is-ahead { background: var(--behind); box-shadow: inset 0 0 0 1.5px var(--b); }
.is-tight .pile i.pile__gap { display: none; }
.pile i.is-cap { border-radius: var(--round) var(--round) min(6px, var(--round)) min(6px, var(--round)); }
.pile i.is-foot.is-cap { border-radius: min(6px, var(--round)) min(6px, var(--round)) var(--round) var(--round); }
/* A line of the ground between two parts of a pile. */
.is-added i { border-block: 1.5px solid transparent; background-clip: padding-box; }
/* In a pile every part keeps the hue it has in the key: the steps of light would make two hues of one. */
.is-added i:not(.is-ahead, .is-cap, .is-none) { background-image: linear-gradient(180deg, var(--b), var(--b)); }
.is-added i.is-cap:not(.is-ahead, .is-foot, .is-none) { background-image: linear-gradient(180deg, var(--a), var(--b) min(60%, 26px)); }
</style>
