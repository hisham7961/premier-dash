<script setup>
/*
 * Where something goes: money from revenue to profit, work from hand to hand. Every band is as thick as what it carries,
 * all on one scale, and it runs the way the page is read. The chosen way stays and the others step back.
 *
 *     <Flow :nodes="[{ key: 'web', name: 'Online' }]" :links="[{ from: 'web', to: 'cost', value: '935303.300', tone: 'out' }]" currency="KWD" />
 */
import { computed, ref, useId } from 'vue';
import ChartFrame from './ChartFrame.vue';
import { fillOf, nameOf, toneOf } from './looks.js';
import { bandOutline, flowOf, wayOf } from './flow.js';
import { isolateFigures } from '../figureText.js';
import { useOpening } from './pointer.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { useWidth } from './width.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /** `[{ key, name, column?, tone?, address? }]`. `tone`: `in`, `out`, `end` for what is left over, or the name of a hue. */
    nodes: { type: Array, required: true },
    /** `[{ from, to, value, tone?, isUnsure?, address? }]`: from which node to which. */
    links: { type: Array, required: true },
    /** The hue of what has no tone of its own: what runs is teal. */
    hue: { type: String, default: 'teal' },
    height: { type: Number, default: 380 },
});
/** The key of a node or of a band, `from>to`. */
const at = defineModel('at', { type: String, default: null });
const say = useSay(props);
const { t, tn } = say;
const { opens } = useOpening();
const host = ref(null);
const width = useWidth(host, 900);
const near = ref(null);
const id = `flow-${useId()}`;
const isNarrow = computed(() => width.value < 620);
const POST = 14;
const flow = computed(() => flowOf(props.nodes, props.links, { height: props.height, pitch: isNarrow.value ? 50 : 44, gap: isNarrow.value ? 36 : 12 }));
/** Where there is width for it, the names of the last column stand behind their posts and not over the bands. */
const room = computed(() => (isNarrow.value ? 0 : Math.min(190, width.value * 0.17)));
const step = computed(() => (width.value - POST - room.value) / Math.max(1, flow.value.columns - 1));
/** In a narrow place a name stands over its node, in its column's share of the width, and in half of the next one's where nothing is named at that height. */
const places = computed(() => {
    const { nodes, columns } = flow.value;
    const cell = width.value / Math.max(1, columns);
    const isFree = (node, side) => !nodes.some((other) => other.column === node.column + side && Math.abs(other.y - node.y) < 34);

    return new Map(nodes.map((node) => {
        const at = node.column * step.value;
        const more = [-1, 1].map((side) => (isFree(node, side) ? cell / 2 - POST : 0));
        const [from, to] = [Math.max(0, node.column * cell - more[0]), Math.min(width.value, (node.column + 1) * cell + more[1])];
        const half = Math.min(at + POST / 2 - from, to - at - POST / 2);
        const [start, end] = node.column === 0 || node.column === columns - 1 ? [from, to] : half * 2 >= cell ? [at + POST / 2 - half, at + POST / 2 + half] : [node.column * cell, (node.column + 1) * cell];

        return [node.key, { '--from': `${start - at + 2}px`, '--wide': `${end - start - 4}px` }];
    }));
});
const name = computed(() => new Map(props.nodes.map((node) => [node.key, node.name])));
const bands = computed(() => flow.value.bands.map((band) => {
    const last = band.points.length - 1;
    const points = band.points.flatMap(([column, y], index) => {
        const x = column * step.value;

        return [...(index > 0 ? [[band.isBack ? x + POST : x, y]] : []), ...(index < last ? [[band.isBack ? x : x + POST, y]] : [])];
    });

    return { ...band, d: bandOutline(points, band.thick) };
}));
/** A band takes the light of where it comes from into where it goes to. */
const HUE = { in: 'violet', out: 'coral', end: 'lime' };
/** Where money comes in, what has no tone of its own is what is left of it. */
const hasTones = computed(() => props.links.some(({ tone }) => tone === 'in'));
const named = (tone) => (tone ? HUE[tone] ?? nameOf(tone) : null);
const hueOfNode = computed(() => new Map(props.nodes.map((node) => [node.key, named(node.tone) ?? named(props.links.find(({ from, to, tone }) => tone === 'in' && (from === node.key || to === node.key))?.tone) ?? (hasTones.value ? 'violet' : props.hue)])));
const hueOfBand = (band) => named(band.tone) ?? hueOfNode.value.get(band.to);
/** What is left is still the money that was sold: its band stays violet, and the post it ends in is what is left. */
const runsInto = (band) => (hueOfBand(band) === 'lime' ? hueOfNode.value.get(band.from) : hueOfBand(band));
const chosen = computed(() => near.value ?? at.value);
const way = computed(() => wayOf(flow.value.bands, chosen.value));
const choose = (key) => { at.value = at.value === key ? null : key; };
const between = ({ from, to }) => t('chart.kit.way', { from: name.value.get(from), to: name.value.get(to) });
const reading = computed(() => {
    const band = flow.value.bands.find(({ key }) => key === chosen.value);
    if (band) return { name: between(band), text: say.full(band.value), to: opens(band.address) };
    const node = flow.value.nodes.find(({ key }) => key === chosen.value);

    return node ? { name: node.name, text: say.full(node.value ?? round(node.amount)), to: opens(node.address) } : null;
});
/** The sum of what goes through, without the dust that adding leaves. */
const round = (value) => Number(value.toFixed(Math.max(props.decimals, 0)));
const said = computed(() => [...['unknown', 'none'].filter((kind) => flow.value[kind].length > 0).map((kind) => tn(`chart.kit.${kind === 'unknown' ? 'hatched' : kind}`, flow.value[kind].length, { n: flow.value[kind].length, names: say.names(flow.value[kind].map(between)) })), ...props.notes]);
const table = computed(() => props.table ?? { head: [t('chart.kit.from'), t('chart.kit.to'), t('chart.kit.carries')], rows: props.links.map((link) => ({ key: `${link.from}>${link.to}`, cells: [name.value.get(link.from) ?? '', name.value.get(link.to) ?? '', say.full(link.value)] })) });
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :notes="said" :table="table" :height="height" :state="state === 'ready' && flow.bands.length === 0 && flow.unknown.length === 0 ? 'empty' : state">
    <p class="flow__say"><template v-if="reading"><span>{{ isolateFigures(reading.name) }}</span> <strong>{{ reading.text }}</strong><router-link v-if="reading.to" :to="reading.to">{{ t('chart.kit.records') }}</router-link></template></p>
    <div ref="host" class="flow" :class="{ 'is-chosen': way !== null, 'is-narrow': isNarrow }" :style="{ blockSize: `${height}px`, '--step': `${step}px`, '--room': `${room}px` }">
      <svg :viewBox="`0 0 ${width} ${height}`" preserveAspectRatio="none" aria-hidden="true">
        <defs><linearGradient v-for="band in bands" :id="`${id}-${band.key}`" :key="band.key" x1="0" y1="0" x2="1" y2="0"><stop offset="0" :style="{ stopColor: `var(--${hueOfNode.get(band.from)}-hue)`, stopOpacity: 0.55 }" /><stop offset="0.5" :style="{ stopColor: `color-mix(in oklch, var(--${hueOfNode.get(band.from)}-hue), var(--${runsInto(band)}-hue))`, stopOpacity: 0.66 }" /><stop offset="1" :style="{ stopColor: `var(--${runsInto(band)}-hue)`, stopOpacity: 0.78 }" /></linearGradient></defs>
        <path v-for="band in bands" :key="band.key" :d="band.d" :fill="band.isUnsure || band.isBack ? fillOf('hatch', hueOfBand(band)) : `url(#${id}-${band.key})`" :class="[{ 'is-on': way?.bands.has(band.key), 'is-unsure': band.isUnsure || band.isBack }]" @pointerenter="near = band.key" @pointerleave="near = null" @click="choose(band.key)" />
      </svg>
      <button
        v-for="node in flow.nodes" :key="node.key" type="button" class="flow__node" :class="[{ 'is-on': way?.nodes.has(node.key), 'is-first': node.column === 0, 'is-last': node.column === flow.columns - 1 && flow.columns > 1 }]" :style="{ ...toneOf(hueOfNode.get(node.key)), '--column': node.column, insetBlockStart: `${node.y}px`, blockSize: `${Math.max(node.size, 24)}px`, '--size': `${node.size}px`, ...(isNarrow ? places.get(node.key) : {}) }" :aria-pressed="at === node.key"
        @pointerenter="near = node.key" @pointerleave="near = null" @focus="near = node.key" @blur="near = null" @click="choose(node.key)"
      ><i aria-hidden="true" /><span><b>{{ isolateFigures(node.name) }}</b><small>{{ say.short(node.value ?? round(node.amount)) }}</small></span></button>
    </div>
  </ChartFrame>
</template>

<style scoped>
.flow { position: relative; margin-block-start: var(--space-3); }
.flow svg { position: absolute; inset: 0; inline-size: 100%; block-size: 100%; overflow: visible; }
.flow svg:dir(rtl) { transform: scaleX(-1); }
.flow path { cursor: pointer; transition: opacity var(--time-base) var(--spring); }
.is-chosen path:not(.is-on) { opacity: 0.16; }
.flow__node { position: absolute; inset-inline-start: calc(var(--column) * var(--step)); display: flex; align-items: center; max-inline-size: calc(var(--step) * 0.8); padding: 0; border: 0; background: none; color: var(--text); font: inherit; font-size: var(--type-1); line-height: var(--leading-head); text-align: start; cursor: pointer; transition: opacity var(--time-quick); }
.flow__node i { flex: none; align-self: flex-start; inline-size: 14px; block-size: max(4px, var(--size)); border-radius: var(--corner-mark); background: linear-gradient(180deg, var(--a), var(--b) 42%, var(--c)); }
.flow__node span { min-inline-size: min-content; margin-inline-start: 5px; padding: 2px var(--space-2); border-radius: var(--corner-mark); }
/* Between two columns a name lies over the bands and their seams: it has a plate of its own there. */
.flow:not(.is-narrow) .flow__node:not(.is-last) span { background: color-mix(in srgb, var(--behind) 84%, transparent); }
.flow__node b { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 4; font-weight: var(--weight-name); overflow-wrap: break-word; }
.flow__node small { font-size: var(--type-0); color: var(--text); opacity: 0.85; }
/* Behind the last column there is room of its own for the names. */
.flow__node.is-last { max-inline-size: calc(var(--room) + 14px); }
.is-narrow .flow__node.is-last { inset-inline: auto 0; max-inline-size: none; }
/* The posts of the other ways step back; their names stay to be read. */
.is-chosen .flow__node:not(.is-on) i { opacity: 0.34; }
.is-chosen .flow__node:not(.is-on) :is(b, small) { color: var(--text-2); opacity: 1; }
.flow__node:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 3px; border-radius: var(--corner-mark); }
.is-narrow .flow__node { display: block; inline-size: 14px; }
.is-narrow .flow__node i { position: absolute; inset-block-start: 0; inset-inline-start: 0; }
.is-narrow .flow__node span { position: absolute; inset-block-end: calc(100% + 1px); inset-inline-start: var(--from); inline-size: var(--wide); margin: 0; padding: 0; text-align: center; }
.is-narrow .flow__node.is-first span { text-align: start; }
/* The last name grows inwards, over its own band, and never beyond the drawing. */
.is-narrow .flow__node.is-last span { inset-inline: auto 0; inline-size: max-content; min-inline-size: 0; max-inline-size: calc(var(--wide) + var(--space-2)); text-align: end; }
/* What a finger finds is wider than what is drawn. */
.is-narrow .flow__node::after { content: ''; position: absolute; inset: -4px -12px; }
.is-narrow .flow__node b { -webkit-line-clamp: 2; font-size: var(--type-0); font-weight: 400; }
.is-narrow .flow__node small { display: none; }
.is-narrow { margin-block-start: var(--space-7); }
.flow__say { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); min-block-size: 24px; margin: 0; color: var(--text-2); }
.flow__say strong { font-weight: var(--weight-name); color: var(--text); }
.flow__say a { color: var(--text); font-size: var(--type-0); text-underline-offset: 4px; }
</style>
