<script setup>
/*
 * How one measure stands against another, a body for each thing. With a third measure the AREA of the body is that one. The names
 * stand beside the largest, as many as have the room, and what is pointed at says all it has. When the figures change the bodies
 * move to their new places. Groups differ by shape as well as by hue, and no more than three can be told apart. Something with only one of its two figures is not in the picture and is named under it.
 *
 *     <Points :items="[{ key: 1, name: 'Sidra', across: 42, up: '18.2', group: 'a' }]" :across="{ name: 'Orders' }" :up="{ name: 'Margin', kind: 'percent' }" />
 */
import { computed, nextTick, ref, watch } from 'vue';
import ChartFrame from './ChartFrame.vue';
import { isolateFigures } from '../figureText.js';
import { runs } from '../../lib/bilingual.js';
import { hueOf, toneOf } from './looks.js';
import { TIME, move } from '../../lib/motion.js';
import { usePointer } from './pointer.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { down, known, percent, reach, thinned, wideAs } from './scale.js';
import { useWidth } from './width.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /** `[{ key, name, across, up, size?, group?, number?, colour?, wide?, to? }]`. `wide` is the width of a body where no figure gives it. */
    items: { type: Array, required: true },
    /** `{ name, kind?, currency?, decimals?, low?, high?, line?, lineName?, write?, tick? }` */
    across: { type: Object, required: true },
    up: { type: Object, required: true },
    /** `{ name, kind?, currency?, decimals? }`: what the area of a body says, where the things bring a `size`. */
    size: { type: Object, default: null },
    /** The hue of the matter, where there are no groups. */
    hue: { type: String, default: null },
    /** `[{ key, name }]`, three at the most, in a lasting order. */
    groups: { type: Array, default: () => [] },
    height: { type: Number, default: 340 },
    /** The page has a list of its own with every figure. */
    bare: { type: Boolean, default: false },
});
const at = defineModel('at', { type: Number, default: null });
const say = useSay(props);
const { t, tn, locale } = say;
const [saysAcross, saysUp, saysSize] = ['across', 'up', 'size'].map((side) => useSay(new Proxy({}, { get: (_, key) => props[side]?.[key] ?? ({ decimals: 2, kind: null, currency: null, write: null })[key] })));
const field = ref(null);
const width = useWidth(field, 640);
const placed = computed(() => props.items.filter((one) => known(one.across) !== null && known(one.up) !== null));
const left = computed(() => props.items.filter((one) => !placed.value.includes(one)));
const scaleOf = (side) => { const axis = props[side]; const isShare = axis.kind === 'percent'; return reach([...placed.value.map((one) => one[side]), axis.line], { zero: isShare, low: axis.low ?? (isShare ? null : null), high: axis.high ?? null, most: side === 'up' ? 4 : width.value < 420 ? 3 : 6 }); };
const [wide, tall] = [computed(() => scaleOf('across')), computed(() => scaleOf('up'))];
const orderOf = (group) => Math.max(0, props.groups.findIndex(({ key }) => key === group));
const SHAPES = ['round', 'square', 'corner'];
const marks = computed(() => placed.value.map((one, index) => ({ one, index, x: 1 - down(one.across, wide.value), y: down(one.up, tall.value), look: SHAPES[orderOf(one.group) % 3], colour: one.colour ?? (props.groups.length > 1 ? hueOf(orderOf(one.group)) : null), wide: reachOf(one) })));
const largest = computed(() => Math.max(0, ...props.items.map((one) => known(one.size) ?? 0)));
/** How wide a body is: its area is its figure, and none is too small to be found. */
const reachOf = (one) => (one.wide ?? (one.number ? 26 : !props.size ? 16 : Math.max(9, Math.sqrt((known(one.size) ?? 0) / (largest.value || 1)) * Math.min(76, width.value / 8, props.height / 4))));
/** Names beside the bodies, the largest first, each only where it covers no other name and no other body. */
const named = computed(() => {
    /* A line across the field runs through no name. */
    const [px, py] = [known(props.across.line), known(props.up.line)].map((v, n) => (v === null ? null : n === 0 ? (1 - down(v, wide.value)) * width.value : down(v, tall.value) * field2.value));
    const crossed = (box) => (px !== null && box.x < px + 3 && box.x + box.w > px - 3) || (py !== null && box.y < py + 2 && box.y + box.h > py - 2);
    const taken = marks.value.map((mark) => ({ index: mark.index, x: mark.x * width.value - mark.wide / 2, y: mark.y * field2.value - mark.wide / 2, w: mark.wide, h: mark.wide }));
    // What the two lines are called has its place first.
    const calls = [[px, props.across.lineName], [py, props.up.lineName]].map(([v, words], n) => (v === null || !words ? null : ((w) => (n === 0 ? { x: v > width.value * 0.7 ? v - 6 - w : v + 6, y: -6, w, h: 20 } : { x: width.value - w, y: v - 22, w, h: 20 }))(wideAs(words, 6.9) + 6)));
    calls.forEach((box, n) => { if (box) taken.push({ ...box, index: `l${n}` }); });
    const clear = (box, own) => !crossed(box) && box.x >= -4 && box.x + box.w <= width.value + 10 && !taken.some((other) => other.index !== own && box.x < other.x + other.w && box.x + box.w > other.x && box.y < other.y + other.h && box.y + box.h > other.y);
    const out = new Map();
    [...marks.value].filter(({ one }) => !one.number).sort((a, b) => b.wide - a.wide).slice(0, 24).forEach((mark) => {
        const wide = wideAs(mark.one.name, 6.9) + 6;
        if (wide > 190) return;
        const [x, y] = [mark.x * width.value, mark.y * field2.value];
        const sides = [{ side: 'end', x: x + mark.wide / 2 + 6, y: y - 9 }, { side: 'start', x: x - mark.wide / 2 - 6 - wide, y: y - 9 }, { side: 'over', x: x - wide / 2, y: y - mark.wide / 2 - 20 }, { side: 'under', x: x - wide / 2, y: y + mark.wide / 2 + 2 }];
        const found = sides.map((place) => ({ ...place, w: wide, h: 18 })).find((box) => clear(box, mark.index));
        if (!found) return;
        taken.push({ ...found, index: `n${mark.index}` });
        out.set(mark.index, found.side);
    });

    return out;
});
/** The height the field has, without the axes around it. */
const field2 = computed(() => Math.max(60, props.height - 92));
/** The name of the upright line stands at its head, and at its foot where a body lies on it there. */
const isCovered = (from, words) => { const wide = wideAs(words ?? '', 6.9) + 12, start = from > 0.7 ? from * width.value - wide : from * width.value; return marks.value.some((mark) => mark.y * field2.value < 24 + mark.wide / 2 && mark.x * width.value + mark.wide / 2 > start && mark.x * width.value - mark.wide / 2 < start + wide); };
const lines = computed(() => [known(props.across.line) === null ? null : { key: 'x', x: 1 - down(props.across.line, wide.value), name: props.across.lineName, isLow: isCovered(1 - down(props.across.line, wide.value), props.across.lineName) }, known(props.up.line) === null ? null : { key: 'y', y: down(props.up.line, tall.value), name: props.up.lineName }].filter(Boolean));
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
const spoken = computed(() => (reading.value ? `${reading.value.one.name}. ${props.across.name}: ${saysAcross.full(reading.value.one.across)}. ${props.up.name}: ${saysUp.full(reading.value.one.up)}${props.size ? `. ${props.size.name}: ${saysSize.full(reading.value.one.size)}` : ''}` : undefined));
const legend = computed(() => (props.groups.length > 1 ? props.groups.slice(0, 3).map((group, index) => ({ key: group.key, name: group.name, look: SHAPES[index] === 'round' ? 'dot' : SHAPES[index], colour: hueOf(index) })) : []));
const said = computed(() => [...(!props.bare && left.value.length > 0 ? [tn('chart.kit.unknown', left.value.length, { n: left.value.length, names: say.names(left.value.map(({ name }) => name)) })] : []), ...props.notes]);
/* When the figures change each body goes from where it stood to where it stands. */
const placesOf = () => new Map(marks.value.map((mark) => [String(mark.one.key), [mark.x * width.value, mark.y * field2.value]]));
let was = new Map();
let placesNow = new Map();
watch(marks, () => { was = placesNow; placesNow = placesOf(); nextTick(() => field.value?.querySelectorAll('[data-body]').forEach((el) => { const [before, now] = [was.get(el.dataset.body), placesNow.get(el.dataset.body)]; if (before && now && Math.hypot(before[0] - now[0], before[1] - now[1]) > 1) move(el, [{ transform: `translate(${(before[0] - now[0]).toFixed(1)}px, ${(before[1] - now[1]).toFixed(1)}px)` }, { transform: 'none' }], { time: TIME.slow }); })); });
const table = computed(() => (props.bare ? null : props.table ?? { head: [t('chart.kit.name'), props.across.name, props.up.name, ...(props.size ? [props.size.name] : [])], rows: props.items.map((one) => ({ key: one.key, cells: [one.name, saysAcross.full(one.across), saysUp.full(one.up), ...(props.size ? [saysSize.full(one.size)] : [])] })) }));
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :bare="bare" :legend="legend" :notes="said" :table="table" :height="height" :state="state === 'ready' && marks.length === 0 ? 'empty' : state">
    <!-- The axes of a picture run the same way in every language, and so does it. -->
    <div class="cloud" dir="ltr" :style="{ blockSize: `${height}px`, ...toneOf(hue) }">
      <p class="cloud__up" aria-hidden="true"><bdi :dir="runs(up.name, locale)">{{ isolateFigures(up.name) }}</bdi></p>
      <div class="cloud__axis" aria-hidden="true"><span v-for="tick in tall.ticks" :key="tick"><b :style="{ insetBlockStart: percent(down(tick, tall)) }">{{ tickOf('up', tick) }}</b><i>{{ tickOf('up', tick) }}</i></span></div>
      <div ref="field" class="cloud__field">
        <div aria-hidden="true">
          <i v-for="tick in tall.ticks" :key="`y${tick}`" class="cloud__rule" :style="{ insetBlockStart: percent(down(tick, tall)) }" />
          <i v-for="line in lines" :key="line.key" :class="`cloud__line is-${line.key}`" :style="line.key === 'x' ? { insetInlineStart: percent(line.x), '--room': line.x > 0.7 ? line.x : 1 - line.x } : { insetBlockStart: percent(line.y) }"><b v-if="line.name" :class="{ 'is-back': line.key === 'x' && line.x > 0.7, 'is-foot': line.isLow }">{{ isolateFigures(line.name) }}</b></i>
          <i v-for="mark in marks" :key="mark.one.key" class="cloud__mark mk--grow" :data-body="mark.one.key" :class="[`is-${mark.look}`, { 'is-at': mark.index === found, 'is-away': found !== null && mark.index !== found, 'is-plain': !size && !mark.one.number }]" :style="{ '--n': mark.index / 3, insetInlineStart: percent(mark.x), insetBlockStart: percent(mark.y), '--wide': `${mark.wide}px`, ...toneOf(mark.colour) }"><b v-if="mark.one.number">{{ mark.one.number }}</b><span v-else-if="named.has(mark.index)" class="cloud__name" :class="`is-${named.get(mark.index)}`"><bdi>{{ mark.one.name }}</bdi></span></i>
        </div>
        <div v-if="reading" class="cloud__reading mk-says" :class="{ 'is-back': reading.x > 0.5, 'is-low': reading.y > 0.5 }" :style="{ '--x': reading.x, '--y': reading.y }" aria-hidden="true">
          <p><bdi>{{ reading.one.name }}</bdi></p>
          <dl><div><dt>{{ isolateFigures(across.name) }}</dt><dd>{{ saysAcross.full(reading.one.across) }}</dd></div><div><dt>{{ isolateFigures(up.name) }}</dt><dd>{{ saysUp.full(reading.one.up) }}</dd></div><div v-if="size"><dt>{{ isolateFigures(size.name) }}</dt><dd>{{ saysSize.full(reading.one.size) }}</dd></div></dl>
        </div>
        <div class="cloud__hold" tabindex="0" role="slider" :aria-label="label || title || ''" aria-valuemin="0" :aria-valuemax="marks.length" :aria-valuenow="found === null ? 0 : found + 1" :aria-valuetext="spoken" @pointermove="on.pointermove" @pointerleave="on.pointerleave" @pointerdown="on.pointerdown" @click="on.click" @keydown="on.keydown" />
      </div>
      <p class="cloud__ticks" aria-hidden="true"><template v-for="(tick, index) in wide.ticks" :key="tick"><span v-if="written.has(index)" :style="{ '--x': 1 - down(tick, wide) }">{{ tickOf('across', tick) }}</span></template></p>
      <p class="cloud__across" aria-hidden="true"><bdi :dir="runs(across.name, locale)">{{ isolateFigures(across.name) }}</bdi></p>
    </div>
  </ChartFrame>
</template>

<style scoped>
.cloud { display: grid; grid-template: auto minmax(0, 1fr) auto auto / auto minmax(0, 1fr); font-size: var(--type-0); color: var(--text-3); }
.cloud p { margin: 0; }
.cloud__up { grid-area: 1 / 1 / 2 / 3; padding-block-end: var(--space-4); color: var(--text-2); }
.cloud__axis { grid-area: 2 / 1; position: relative; padding-inline-end: var(--space-5); }
.cloud__axis span { display: block; block-size: 0; }
.cloud__axis b { position: absolute; inset-inline-start: 0; font-weight: 400; line-height: var(--leading-tight); transform: translateY(-50%); white-space: nowrap; }
.cloud__axis i { display: block; block-size: 0; overflow: hidden; white-space: nowrap; visibility: hidden; font-style: normal; }
.cloud__field { grid-area: 2 / 2; position: relative; container-type: size; margin-inline-end: var(--space-3); }
.cloud__rule { position: absolute; inset-inline: -14px; block-size: 1px; background: repeating-linear-gradient(90deg, color-mix(in srgb, var(--edge) 42%, transparent) 0 2px, transparent 2px 7px); }
.cloud__line { position: absolute; font-style: normal; }
.cloud__line.is-x { inset-block: -14px 0; border-inline-start: 1.5px dashed var(--text-3); }
.cloud__line.is-y { inset-inline: -14px; border-block-start: 1.5px dashed var(--text-3); }
.cloud__line b { position: absolute; font-weight: var(--weight-word); color: var(--text-2); white-space: nowrap; }
/* Where the field is narrow the name breaks inside it. */
.cloud__line.is-x b { inset-block-start: -4px; inset-inline-start: 6px; inline-size: max-content; max-inline-size: calc(var(--room) * 100cqw - 6px); line-height: var(--leading-tight); white-space: normal; }
.cloud__line.is-x b.is-back { inset-inline: auto 6px; }
.cloud__line.is-x b.is-foot { inset-block: auto 6px; }
.cloud__line.is-y b { inset-block-end: 3px; inset-inline-end: 0; }
.cloud__mark { position: absolute; inline-size: var(--wide); block-size: var(--wide); margin: calc(var(--wide) / -2) 0 0 calc(var(--wide) / -2); border-radius: 50%; display: grid; place-items: center; background: radial-gradient(circle at 34% 26%, var(--a), var(--b) 62%, var(--c)); box-shadow: 0 0 0 2px var(--behind); font-style: normal; color: var(--ink-b); transition: opacity var(--time-base) var(--spring); }
.cloud__mark.is-plain { background: var(--b); }
.cloud__mark.is-square { border-radius: 28%; }
.cloud__mark.is-corner { border-radius: 28%; rotate: 45deg; }
.cloud__mark.is-corner :is(b, .cloud__name) { rotate: -45deg; }
.cloud__mark b { font-size: var(--type-0); font-weight: var(--weight-name); line-height: var(--leading-tight); }
.cloud__mark.is-away { opacity: 0.35; }
.cloud__mark.is-at { z-index: 1; box-shadow: 0 0 0 3px var(--behind), 0 0 0 5.5px var(--now); }
.cloud__name { position: absolute; white-space: nowrap; color: var(--text-2); line-height: var(--leading-body); }
.cloud__name.is-end { inset-inline-start: calc(100% + 6px); }
.cloud__name.is-start { inset-inline-end: calc(100% + 6px); }
.cloud__name.is-over { inset-block-end: calc(100% + 2px); }
.cloud__name.is-under { inset-block-start: calc(100% + 2px); }
.cloud__reading { --side: 22px; z-index: 3; inset-block-start: 0; inset-inline-start: 0; inline-size: max-content; max-inline-size: min(280px, 80cqw); transform: translate(clamp(0px, calc(var(--x) * 100cqw + var(--side)), calc(100cqw - 100%)), calc(var(--y) * 100cqh + 8px)); }
.cloud__reading.is-back { transform: translate(clamp(0px, calc(var(--x) * 100cqw - 100% - var(--side)), calc(100cqw - 100%)), calc(var(--y) * 100cqh + 8px)); }
.cloud__reading.is-low { transform: translate(clamp(0px, calc(var(--x) * 100cqw + var(--side)), calc(100cqw - 100%)), calc(var(--y) * 100cqh - 100% - 8px)); }
.cloud__reading.is-back.is-low { transform: translate(clamp(0px, calc(var(--x) * 100cqw - 100% - var(--side)), calc(100cqw - 100%)), calc(var(--y) * 100cqh - 100% - 8px)); }
.cloud .cloud__reading p { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: var(--weight-name); }
.cloud__hold { position: absolute; inset: -14px; cursor: crosshair; touch-action: pan-y; }
.cloud__hold:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; border-radius: var(--corner-small); }
.cloud__ticks { grid-area: 3 / 2; position: relative; block-size: 30px; margin-inline-end: var(--space-3); container-type: inline-size; }
.cloud .cloud__ticks { margin-inline-end: var(--space-3); }
.cloud__ticks span { position: absolute; inset-block-start: 16px; inset-inline-start: 0; white-space: nowrap; line-height: var(--leading-tight); transform: translateX(clamp(0px, calc(var(--x) * 100cqw - 50%), calc(100cqw - 100%))); }
.cloud__across { grid-area: 4 / 2; padding-block-start: var(--space-2); text-align: center; color: var(--text-2); }
</style>
