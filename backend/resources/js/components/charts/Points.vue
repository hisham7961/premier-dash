<script setup>
/*
 * How one measure stands against another, a mark for each thing. Groups differ by shape as well as by colour, and no
 * more than three can be told apart. Something with only one of its two figures is not in the picture and is named under it.
 *
 *     <Points :items="[{ key: 1, name: 'Sidra', across: 42, up: '18.2', group: 'a' }]" :across="{ name: 'Orders' }" :up="{ name: 'Margin', kind: 'percent' }" />
 */
import { computed, ref } from 'vue';
import ChartFrame from './ChartFrame.vue';
import { isolateFigures } from '../figureText.js';
import { hueOf } from './looks.js';
import { usePointer } from './pointer.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { down, known, percent, reach, thinned } from './scale.js';
import { useWidth } from './width.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /** `[{ key, name, across, up, group?, number?, to? }]` */
    items: { type: Array, required: true },
    /** `{ name, kind?, currency?, decimals?, low?, high?, line?, lineName?, write?, tick? }` */
    across: { type: Object, required: true },
    up: { type: Object, required: true },
    /** `[{ key, name }]`, three at the most, in a lasting order. */
    groups: { type: Array, default: () => [] },
    height: { type: Number, default: 340 },
    /** The page has a list of its own with every figure. */
    bare: { type: Boolean, default: false },
});
const at = defineModel('at', { type: Number, default: null });
const say = useSay(props);
const { t, tn } = say;
const [saysAcross, saysUp] = ['across', 'up'].map((side) => useSay(new Proxy({}, { get: (_, key) => props[side][key] ?? ({ decimals: 2, kind: null, currency: null, write: null })[key] })));
const field = ref(null);
const width = useWidth(field, 640);
const placed = computed(() => props.items.filter((one) => known(one.across) !== null && known(one.up) !== null));
const left = computed(() => props.items.filter((one) => !placed.value.includes(one)));
const scaleOf = (side) => { const axis = props[side]; const isShare = axis.kind === 'percent'; return reach([...placed.value.map((one) => one[side]), axis.line], { zero: isShare, low: axis.low ?? (isShare ? null : null), high: axis.high ?? null, most: side === 'up' ? 4 : width.value < 420 ? 3 : 6 }); };
const [wide, tall] = [computed(() => scaleOf('across')), computed(() => scaleOf('up'))];
const orderOf = (group) => Math.max(0, props.groups.findIndex(({ key }) => key === group));
const SHAPES = ['round', 'square', 'corner'];
const marks = computed(() => placed.value.map((one, index) => ({ one, index, x: 1 - down(one.across, wide.value), y: down(one.up, tall.value), look: SHAPES[orderOf(one.group) % 3], colour: props.groups.length > 1 ? hueOf(orderOf(one.group)) : 'var(--text)' })));
const lines = computed(() => [known(props.across.line) === null ? null : { key: 'x', x: 1 - down(props.across.line, wide.value), name: props.across.lineName }, known(props.up.line) === null ? null : { key: 'y', y: down(props.up.line, tall.value), name: props.up.lineName }].filter(Boolean));
const tickOf = (side, value) => (props[side].tick ?? (side === 'up' ? saysUp : saysAcross).tick)(value);
const written = computed(() => thinned(wide.value.ticks.map((tick) => tickOf('across', tick)), width.value));
const { at: found, on } = usePointer({
    count: () => marks.value.length, chosen: at, to: (index) => marks.value[index]?.one.to ?? null,
    find: (event, box) => {
        const reachOf = marks.value.map(({ x, y, index }) => ({ index, far: Math.hypot(event.clientX - box.left - x * box.width, event.clientY - box.top - y * box.height) })).sort((a, b) => a.far - b.far)[0];

        return reachOf && reachOf.far < 44 ? reachOf.index : null;
    },
});
const reading = computed(() => marks.value[found.value] ?? null);
const spoken = computed(() => (reading.value ? `${reading.value.one.name}. ${props.across.name}: ${saysAcross.full(reading.value.one.across)}. ${props.up.name}: ${saysUp.full(reading.value.one.up)}` : undefined));
const legend = computed(() => (props.groups.length > 1 ? props.groups.slice(0, 3).map((group, index) => ({ key: group.key, name: group.name, look: SHAPES[index] === 'round' ? 'dot' : SHAPES[index], colour: hueOf(index) })) : []));
const said = computed(() => [...(!props.bare && left.value.length > 0 ? [tn('chart.kit.unknown', left.value.length, { n: left.value.length, names: say.names(left.value.map(({ name }) => name)) })] : []), ...props.notes]);
const table = computed(() => (props.bare ? null : props.table ?? { head: [t('chart.kit.name'), props.across.name, props.up.name], rows: props.items.map((one) => ({ key: one.key, cells: [one.name, saysAcross.full(one.across), saysUp.full(one.up)] })) }));
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :bare="bare" :legend="legend" :notes="said" :table="table" :height="height" :state="state === 'ready' && marks.length === 0 ? 'empty' : state">
    <!-- The axes of a picture run the same way in every language, and so does it. -->
    <div class="cloud" dir="ltr" :style="{ blockSize: `${height}px` }">
      <p class="cloud__up" aria-hidden="true">{{ isolateFigures(up.name) }}</p>
      <div class="cloud__axis" aria-hidden="true"><span v-for="tick in tall.ticks" :key="tick"><b :style="{ insetBlockStart: percent(down(tick, tall)) }">{{ tickOf('up', tick) }}</b><i>{{ tickOf('up', tick) }}</i></span></div>
      <div ref="field" class="cloud__field">
        <div aria-hidden="true">
          <i v-for="tick in tall.ticks" :key="`y${tick}`" class="cloud__rule" :style="{ insetBlockStart: percent(down(tick, tall)) }" />
          <i v-for="line in lines" :key="line.key" :class="`cloud__line is-${line.key}`" :style="line.key === 'x' ? { insetInlineStart: percent(line.x) } : { insetBlockStart: percent(line.y) }"><b v-if="line.name" :class="{ 'is-back': line.key === 'x' && line.x > 0.7 }">{{ isolateFigures(line.name) }}</b></i>
          <i v-for="mark in marks" :key="mark.one.key" class="cloud__mark" :class="[`is-${mark.look}`, { 'is-at': mark.index === found, 'is-numbered': mark.one.number }]" :style="{ insetInlineStart: percent(mark.x), insetBlockStart: percent(mark.y), '--of': mark.colour }"><b v-if="mark.one.number">{{ mark.one.number }}</b></i>
        </div>
        <div v-if="reading" class="cloud__reading drawn__float" :class="{ 'is-back': reading.x > 0.5, 'is-low': reading.y > 0.5 }" :style="{ '--x': reading.x, '--y': reading.y }" aria-hidden="true">
          <p><bdi>{{ reading.one.name }}</bdi></p>
          <dl><div><dt>{{ isolateFigures(across.name) }}</dt><dd>{{ saysAcross.full(reading.one.across) }}</dd></div><div><dt>{{ isolateFigures(up.name) }}</dt><dd>{{ saysUp.full(reading.one.up) }}</dd></div></dl>
        </div>
        <div class="cloud__hold" tabindex="0" role="slider" :aria-label="label || title || ''" aria-valuemin="1" :aria-valuemax="marks.length" :aria-valuenow="found === null ? undefined : found + 1" :aria-valuetext="spoken" @pointermove="on.pointermove" @pointerleave="on.pointerleave" @pointerdown="on.pointerdown" @click="on.click" @keydown="on.keydown" />
      </div>
      <p class="cloud__ticks" aria-hidden="true"><template v-for="(tick, index) in wide.ticks" :key="tick"><span v-if="written.has(index)" :style="{ '--x': 1 - down(tick, wide) }">{{ tickOf('across', tick) }}</span></template></p>
      <p class="cloud__across" aria-hidden="true">{{ isolateFigures(across.name) }}</p>
    </div>
  </ChartFrame>
</template>

<style scoped>
.cloud { display: grid; grid-template: auto minmax(0, 1fr) auto auto / auto minmax(0, 1fr); font-size: var(--type-0); color: var(--text-3); }
.cloud p { margin: 0; }
.cloud__up { grid-area: 1 / 1 / 2 / 3; padding-block-end: 18px; color: var(--text-2); }
.cloud__axis { grid-area: 2 / 1; position: relative; padding-inline-end: 22px; }
.cloud__axis span { display: block; block-size: 0; }
.cloud__axis b { position: absolute; inset-inline-start: 0; font-weight: 400; line-height: var(--leading-tight); transform: translateY(-50%); white-space: nowrap; }
.cloud__axis i { display: block; block-size: 0; overflow: hidden; white-space: nowrap; visibility: hidden; font-style: normal; }
.cloud__field { grid-area: 2 / 2; position: relative; container-type: size; margin-inline-end: 14px; }
.cloud__rule { position: absolute; inset-inline: -14px; block-size: 1px; background: color-mix(in srgb, var(--line) 70%, transparent); }
.cloud__line { position: absolute; font-style: normal; }
.cloud__line.is-x { inset-block: -14px 0; border-inline-start: 1.5px dashed var(--text-3); }
.cloud__line.is-y { inset-inline: -14px; border-block-start: 1.5px dashed var(--text-3); }
.cloud__line b { position: absolute; font-weight: 500; color: var(--text-2); white-space: nowrap; }
.cloud__line.is-x b { inset-block-start: -4px; inset-inline-start: 6px; }
.cloud__line.is-x b.is-back { inset-inline: auto 6px; }
.cloud__line.is-y b { inset-block-end: 3px; inset-inline-end: 0; }
.cloud__mark { position: absolute; inline-size: 14px; block-size: 14px; margin: -7px 0 0 -7px; border-radius: 50%; display: grid; place-items: center; background: color-mix(in oklab, var(--of) 26%, var(--behind)); box-shadow: inset 0 0 0 2px var(--of); font-style: normal; color: var(--text); }
.cloud__mark.is-numbered { inline-size: 26px; block-size: 26px; margin: -13px 0 0 -13px; }
.cloud__mark.is-square { border-radius: 6px; }
.cloud__mark.is-corner { border-radius: 6px; rotate: 45deg; }
.cloud__mark.is-corner b { rotate: -45deg; }
.cloud__mark b { font-weight: 500; line-height: var(--leading-tight); }
.cloud__mark.is-at { z-index: 1; background: var(--bone); color: var(--on-bone); box-shadow: 0 0 0 3px var(--behind); }
.cloud__reading { --side: 18px; position: absolute; z-index: 2; inset-block-start: 0; inset-inline-start: 0; inline-size: max-content; max-inline-size: min(280px, 80cqw); padding: 10px 14px; pointer-events: none; transform: translate(clamp(0px, calc(var(--x) * 100cqw + var(--side)), calc(100cqw - 100%)), calc(var(--y) * 100cqh + 8px)); }
.cloud__reading.is-back { transform: translate(clamp(0px, calc(var(--x) * 100cqw - 100% - var(--side)), calc(100cqw - 100%)), calc(var(--y) * 100cqh + 8px)); }
.cloud__reading.is-low { transform: translate(clamp(0px, calc(var(--x) * 100cqw + var(--side)), calc(100cqw - 100%)), calc(var(--y) * 100cqh - 100% - 8px)); }
.cloud__reading.is-back.is-low { transform: translate(clamp(0px, calc(var(--x) * 100cqw - 100% - var(--side)), calc(100cqw - 100%)), calc(var(--y) * 100cqh - 100% - 8px)); }
.cloud__reading p { margin: 0 0 4px; color: var(--text); font-weight: 500; }
.cloud__reading dl { display: grid; grid-template-columns: auto auto; gap: 2px var(--space-4); margin: 0; }
.cloud__reading dl > div { display: contents; }
.cloud__reading dt { color: var(--text-2); }
.cloud__reading dd { margin: 0; text-align: end; font-weight: 500; color: var(--text); white-space: nowrap; }
.cloud__hold { position: absolute; inset: -14px; cursor: crosshair; touch-action: pan-y; }
.cloud__hold:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; border-radius: 12px; }
.cloud__ticks { grid-area: 3 / 2; position: relative; block-size: 30px; margin-inline-end: 14px; container-type: inline-size; }
.cloud .cloud__ticks { margin-inline-end: 14px; }
.cloud__ticks span { position: absolute; inset-block-start: 16px; inset-inline-start: 0; white-space: nowrap; line-height: var(--leading-tight); transform: translateX(clamp(0px, calc(var(--x) * 100cqw - 50%), calc(100cqw - 100%))); }
.cloud__across { grid-area: 4 / 2; padding-block-start: 6px; text-align: center; color: var(--text-2); }
</style>
