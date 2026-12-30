<script setup>
/*
 * A whole in tiles as large as their parts: for many parts, where a list would be long and the few that matter should
 * be seen at once. The names stand where there is room; the finger and the table have all of them.
 *
 *     <Treemap :items="[{ key: 1, name: 'Sidra', value: '288110.500', to: '/customers/1' }]" currency="KWD" />
 */
import { computed, ref } from 'vue';
import ChartFrame from './ChartFrame.vue';
import { hueAt, toneOf } from './looks.js';
import { isolateFigures } from '../figureText.js';
import { usePointer } from './pointer.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { known, percent, wideAs } from './scale.js';
import { squaresOf } from './squares.js';
import { useWidth } from './width.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /** `[{ key, name, value, isRest?, colour?, to? }]` */
    items: { type: Array, required: true },
    /** The hue of the matter: the larger a part the fuller it is. Without it up to seven parts have a hue each, in the lasting order. */
    hue: { type: String, default: null },
    /** What each tile is of them all. Off where these are not all: a share of some of them reads as one of the whole. */
    shares: { type: Boolean, default: true },
    height: { type: Number, default: 320 },
});
const at = defineModel('at', { type: Number, default: null });
const say = useSay(props);
const { t, tn } = say;
const field = ref(null);
const width = useWidth(field, 640);
const map = computed(() => squaresOf(props.items, width.value / props.height));
/** A name stands where all of it has the room, over as many lines as there are; the figure under it where both have. */
function roomOf(tile, wide, tall) {
    const needs = Math.max(1, Math.ceil((wideAs(tile.item.name, 7.3) * 1.15) / Math.max(1, wide - 30)));
    const isFull = wide > 104 && tall > 44 + needs * 19;
    const longest = Math.max(...String(tile.item.name).split(/\s+/).map((word) => wideAs(word, 7.3)));

    return { isNamed: wide - 30 > longest && tall > 14 + needs * 19, lines: needs, isFull };
}
const tiles = computed(() => map.value.tiles.map((tile) => {
    const [wide, tall] = [tile.wide * width.value, tile.tall * props.height];

    return { ...tile, ...roomOf(tile, wide, tall), isLarge: wide > 190 && tall > 130, step: Math.round(24 + 76 * Math.sqrt(tile.share / (map.value.tiles[0]?.share || 1))), tone: tile.item.isRest ? null : tile.item.colour ?? (props.hue || props.items.length > 7 ? null : hueAt(props.items.indexOf(tile.item))) };
}));
const left = (test) => map.value.left.filter(test).map(({ name }) => name);
const said = computed(() => {
    const [unknown, none] = [left(({ value }) => known(value) === null), left(({ value }) => known(value) !== null)];

    return [...(unknown.length > 0 ? [tn('chart.kit.unknown', unknown.length, { n: unknown.length, names: say.names(unknown) })] : []), ...(none.length > 0 ? [tn('chart.kit.none', none.length, { n: none.length, names: say.names(none) })] : []), ...props.notes];
});
const { at: found, on } = usePointer({
    count: () => tiles.value.length, chosen: at, to: (index) => tiles.value[index]?.item.to ?? null, mirrored: () => field.value !== null && globalThis.getComputedStyle(field.value).direction === 'rtl',
    find: (event, box) => {
        const isMirrored = globalThis.getComputedStyle(field.value).direction === 'rtl';
        const across = (event.clientX - box.left) / box.width;
        const [x, y] = [isMirrored ? 1 - across : across, (event.clientY - box.top) / box.height];
        const index = tiles.value.findIndex((tile) => x >= tile.x && x <= tile.x + tile.wide && y >= tile.y && y <= tile.y + tile.tall);

        return index < 0 ? null : index;
    },
});
const spoken = computed(() => { const tile = tiles.value[found.value]; return tile ? `${tile.item.name}: ${say.full(tile.item.value)}${props.shares ? ` (${say.share(tile.share)})` : ''}` : undefined; });
const table = computed(() => props.table ?? { head: [t('chart.kit.name'), t('chart.kit.amount'), ...(props.shares ? [t('chart.kit.share')] : [])], rows: [...map.value.tiles.map(({ item, share }) => ({ key: item.key, cells: [item.name, say.full(item.value), ...(props.shares ? [say.share(share)] : [])] })), ...map.value.left.map((item) => ({ key: item.key, cells: [item.name, say.full(item.value), ...(props.shares ? [''] : [])] }))] });
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :notes="said" :table="table" :height="height" :state="state === 'ready' && tiles.length === 0 ? 'empty' : state">
    <div ref="field" class="land" :style="{ blockSize: `${height}px`, ...toneOf(hue) }">
      <div v-for="(tile, index) in tiles" :key="tile.item.key" class="land__tile" :class="{ 'is-at': index === found, 'is-away': found !== null && index !== found, 'is-rest': tile.item.isRest, 'is-large': tile.isLarge, 'is-toned': tile.tone, 'is-strong': !tile.tone && tile.step > 62, 'is-whole': tile.step >= 98 }" :style="{ insetInlineStart: percent(tile.x), insetBlockStart: percent(tile.y), inlineSize: percent(tile.wide), blockSize: percent(tile.tall), '--much': `${tile.step}%`, ...toneOf(tile.tone) }" aria-hidden="true">
        <p v-if="tile.isNamed" :style="{ '--lines': tile.lines }"><bdi>{{ tile.item.name }}</bdi></p>
        <p v-if="tile.isFull" class="land__figure"><strong>{{ say.short(tile.item.value) }}</strong> <span v-if="shares">{{ say.share(tile.share) }}</span></p>
      </div>
      <div class="land__hold" tabindex="0" role="slider" :aria-label="label || title || ''" aria-valuemin="0" :aria-valuemax="tiles.length" :aria-valuenow="found === null ? 0 : found + 1" :aria-valuetext="spoken" @pointermove="on.pointermove" @pointerleave="on.pointerleave" @pointerdown="on.pointerdown" @click="on.click" @keydown="on.keydown" />
    </div>
    <p class="land__say" aria-hidden="true">{{ spoken ? isolateFigures(spoken) : '' }}</p>
  </ChartFrame>
</template>

<style scoped>
.land { position: relative; margin: -2.5px; }
.land__tile { position: absolute; display: flex; flex-direction: column; justify-content: space-between; padding: 0; border: 2.5px solid transparent; border-radius: var(--corner-inner); background: color-mix(in oklab, var(--of, var(--b)) var(--much), var(--behind)) padding-box; overflow: hidden; color: var(--text); transition: opacity var(--time-base) var(--spring); }
.land__tile.is-toned { background: linear-gradient(165deg, color-mix(in oklab, var(--b) 88%, var(--a)), var(--b)) padding-box; color: var(--ink-b); }
.land__tile.is-strong { color: var(--ink-b); }
/* The whole hue on black is a little too bright for the words on it. */
:root:not([data-theme='light']) .land__tile { --of: color-mix(in oklab, var(--b) 93%, black); }
/* On white the hue fades towards the light, and only the whole of it carries its own ink; paler ones are written on in black. */
:root[data-theme='light'] .land__tile.is-strong:not(.is-whole) { color: var(--text); }
:root[data-theme='light'] .ink .land__tile.is-strong:not(.is-whole) { color: var(--ink-b); }
.land__tile.is-away { filter: saturate(0.55); }
.land__tile p { margin: 0; padding: 0 15px; overflow: hidden; font-size: var(--type-1); line-height: var(--leading-head); }
.land__tile bdi { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: calc(var(--lines) + 1); }
.land__tile p:first-child { padding-block-start: 11px; font-weight: var(--weight-word); }
.land__tile .land__figure { flex: none; padding-block-end: var(--space-3); white-space: nowrap; }
.land__figure strong { font-size: var(--type-3); font-weight: var(--weight-figure); }
.is-large .land__figure strong { font-size: var(--type-5); line-height: var(--leading-tight); }
.land__figure span { font-size: var(--type-0); }
.land__tile.is-rest { background: var(--hatching) padding-box; }
.land__tile.is-at { box-shadow: 0 0 0 1px var(--behind), 0 0 0 3.5px var(--now); }
.land__hold { position: absolute; inset: 0; cursor: crosshair; touch-action: pan-y; }
.land__hold:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 3px; border-radius: var(--corner-inner); }
.land__say { min-block-size: 20px; margin: var(--space-2) 0 0; color: var(--text-2); font-size: var(--type-0); }
</style>
