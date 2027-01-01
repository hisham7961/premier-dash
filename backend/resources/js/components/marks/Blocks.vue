<script setup>
/*
 * What is ours stands up from the line and what is owed hangs under it: broad blocks on
 * one scale. `items`: { key, name, value, hue, down, to }.
 */
import { computed, ref } from 'vue';
import { useTall } from '../charts/tall.js';
import { useWidth } from '../charts/width.js';
import { usePointer } from '../charts/pointer.js';
import { wideAs } from '../charts/scale.js';
import { turned } from './words.js';
import { barOf } from '../../lib/pieces.js';
import { formatDecimal } from '../../lib/money.js';
import { comma } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';
import { fillOf } from '../charts/looks.js';

const props = defineProps({ items: { type: Array, required: true }, label: { type: String, required: true }, height: { type: Number, default: 240 }, /** How high it may grow in a piece that is higher than it. */ most: { type: Number, default: 0 }, currency: { type: String, default: '' }, decimals: { type: Number, default: 0 } });
const { locale } = useI18n();
const host = ref(null);
const width = useWidth(host, 400);
const stands = ref(null);
const high = useTall(stands, () => props.height, () => props.most);
const chosen = ref(null);
const { at, on } = usePointer({ count: () => props.items.length, chosen, mirrored: () => locale.value === 'ar', to: (i) => props.items[i]?.to ?? null, find: (event, place) => { const i = Math.floor((event.clientX - place.left) / slot.value); const k = locale.value === 'ar' ? props.items.length - 1 - i : i; return k >= 0 && k < props.items.length ? k : null; } });
const full = (v) => `${formatDecimal(String(v), { decimals: props.decimals, locale: locale.value })} ${props.currency}`;
const short = (v) => formatDecimal(String(v), { decimals: 0, locale: locale.value, compact: true });
const up = computed(() => Math.max(0, ...props.items.filter((one) => !one.down).map(({ value }) => Number(value ?? 0))));
const down = computed(() => Math.max(0, ...props.items.filter((one) => one.down).map(({ value }) => Number(value ?? 0))));
/** Names stand on the other side of the line, and turn where a block is narrow. */
const turns = computed(() => Math.max(1, ...props.items.map((one) => (turned(one.name, width.value / props.items.length - 4, { most: 3 }) ?? [0]).length)));
const room = computed(() => high.value - 26 - (down.value > 0 ? 24 : 7 + 15 * turns.value));
const per = computed(() => room.value / ((up.value + down.value) || 1));
const line = computed(() => 24 + up.value * per.value);
const slot = computed(() => width.value / props.items.length);
const drawn = computed(() => props.items.map((one, i) => {
    const h = Number(one.value ?? 0) > 0 ? Math.max(4, Number(one.value) * per.value) : 0, k = locale.value === 'ar' ? props.items.length - 1 - i : i, x = slot.value * k + 3, w = slot.value - 6;

    return { ...one, i, x, w, lines: turned(one.name, w + 2, { most: 3 }) ?? [one.name], fits: one.value !== null && wideAs(full(one.value), 8.4) < width.value, mid: x + w / 2, h, y: one.down ? line.value + 3 : line.value - h - 1, d: barOf(x, one.down ? line.value + 3 : line.value - h - 1, w, h, 20, 20) };
}));
const said = computed(() => `${props.label}: ${props.items.map((one) => `${one.name} ${one.value === null ? '–' : formatDecimal(String(one.value), { decimals: props.decimals, locale: locale.value })} ${props.currency}`).join(comma(locale.value))}`);
</script>

<template>
  <div ref="host" class="blocks" :class="{ grows: most }">
    <div ref="stands" class="room" :style="{ minBlockSize: `${height}px` }">
    <svg class="fits" :width="width" :height="high" role="img" tabindex="0" :aria-label="said" v-on="on">
      <line :x1="0" :x2="width" :y1="line + 1" :y2="line + 1" class="blocks__line" />
      <g v-for="one in drawn" :key="one.key" :class="[`hue-${one.hue}`, { 'is-quiet': at !== null && at !== one.i }]" :style="{ '--i': one.i }">
        <template v-if="one.value !== null">
          <path v-if="one.down && one.h" :d="one.d" class="blocks__edge" />
          <path v-if="one.h" :d="one.d" :fill="fillOf('hue', one.hue)" class="block-body" :class="{ 'block-body--down': one.down }" />
          <text :x="one.mid" :y="one.down ? one.y + one.h + 18 : one.y - 8" class="blocks__figure">{{ at === one.i && one.fits ? full(one.value) : short(one.value) }}</text>
        </template>
        <text v-for="(words, n) in one.lines" :key="n" :x="one.mid" :y="one.down ? line - 9 - 15 * (one.lines.length - 1 - n) : line + 18 + 15 * n" class="blocks__name">{{ words }}</text>
      </g>
    </svg>
    </div>
  </div>
</template>

<style scoped>
.blocks { min-width: 0; }
.grows { display: flex; flex-direction: column; }
/* The room is the piece's, the drawing lies over it. */
.grows > .room { position: relative; flex: 1 1 auto; }
.grows > .room > svg { position: absolute; inset-block-end: 0; inset-inline: 0; }
svg { display: block; direction: ltr; overflow: visible; font-family: var(--face); font-variant-numeric: tabular-nums; }
.blocks g :not(text) { transition: opacity var(--time-quick); }
/* The block steps back, its figure and its name stay to be read. */
.is-quiet :not(text) { opacity: 0.45; }
.blocks__line { stroke: var(--rest-lit); }
.block-body { transform-box: fill-box; transform-origin: 50% 100%; animation: rise var(--time-slow) var(--spring) backwards; animation-delay: calc(var(--i) * 60ms); }
.block-body--down { transform-origin: 50% 0; }
.blocks__edge { fill: none; stroke: var(--hue); stroke-width: 1.5; }
@keyframes rise { from { transform: scaleY(0.05); } }
.blocks__figure { font-size: var(--type-2); font-weight: var(--weight-name); text-anchor: middle; fill: var(--text); }
.blocks__name { font-size: var(--type-0); text-anchor: middle; fill: var(--text-2); }
</style>
