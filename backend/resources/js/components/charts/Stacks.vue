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
import { REST, hueOf } from './looks.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { known, percent, reach, stretch } from './scale.js';
import { goesFrom } from '../../lib/motion.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /** `[{ key, name, short?, kind?, to? }]`. `kind`: `part` for a period that is still running. */
    steps: { type: Array, required: true },
    /** `[{ key, name, values, unsure?, isRest? }]`, in a lasting order. `unsure`: the places that are estimates. */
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
const colourOf = (part, index) => (part.isRest ? REST : hueOf(index));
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
const scale = computed(() => reach(piles.value.flatMap((pile) => pile.flatMap(({ value, to }) => (value === null ? [] : [to])))));
const marks = computed(() => piles.value.map((pile) => pile.map((one) => ({ ...one, colour: colourOf(props.parts[one.order], one.order), mark: one.value === null || one.value === 0 && props.add ? null : stretch(one.from, one.to, scale.value, 2 / props.height) }))));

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
        <template #default>
          <div class="piles" :class="add ? 'is-added' : 'is-beside'">
            <span v-for="(pile, index) in marks" :key="index" class="pile" :class="{ 'is-part': steps[index].kind === 'part' }">
              <span v-for="one in pile" :key="one.key" class="pile__place"><i v-if="one.mark" :data-at="`${index} ${one.order}`" :class="{ 'is-unsure': one.isUnsure, 'is-below': one.value < 0 }" :style="{ insetBlockStart: percent(one.mark.at), blockSize: percent(one.mark.length), '--of': one.colour }" /></span>
            </span>
          </div>
        </template>
      </Plot>
    </div>
  </ChartFrame>
</template>

<style scoped>
.piles { position: absolute; inset: 0; display: grid; grid-template-columns: repeat(var(--count), minmax(0, 1fr)); }
.pile { position: relative; display: flex; min-inline-size: 0; margin-inline: max(12%, calc(50% - 44px)); }
.is-beside .pile { gap: 2px; margin-inline: max(8%, calc(50% - 72px)); }
.pile__place { position: relative; flex: 1; min-inline-size: 0; }
.is-added .pile__place { position: static; flex: none; }
.pile i { position: absolute; inset-inline: 0; border-radius: 4px; background: var(--of); }
/* A line of the ground between two parts of a pile, so that neighbours of one hue are two. */
.is-added i { box-shadow: 0 0 0 1px var(--behind); }
.pile i.is-unsure { color: var(--of); background: var(--hatching-own); box-shadow: inset 0 0 0 1.5px var(--of); }
.pile.is-part i:not(.is-unsure) { background: repeating-linear-gradient(135deg, var(--of) 0 4px, color-mix(in srgb, var(--of) 45%, transparent) 4px 7px); }
</style>
