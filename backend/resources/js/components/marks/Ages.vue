<script setup>
/*
 * What is owed by its age: bands beside each other, the oldest darkest, every one as tall as its amount. A band in credit hangs
 * under the line, and only its outline is drawn, because it is owed back. `items`: { key, name, value }.
 * Without `named` the names stand under it in words of the page, one of its columns under each band.
 */
import { computed, ref } from 'vue';
import { useWidth } from '../charts/width.js';
import { usePointer } from '../charts/pointer.js';
import { turned } from './words.js';
import { barOf } from '../../lib/pieces.js';
import { formatDecimal } from '../../lib/money.js';
import { comma } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ items: { type: Array, required: true }, label: { type: String, required: true }, height: { type: Number, default: 150 }, named: { type: Boolean, default: true } });
const { locale } = useI18n();
const host = ref(null);
const width = useWidth(host, 420);
const chosen = ref(null);
const { at, on } = usePointer({ count: () => props.items.length, chosen, mirrored: () => locale.value === 'ar', to: (i) => props.items[i]?.to ?? null, find: (event, place) => { const i = Math.floor((event.clientX - place.left) / slot.value); const k = locale.value === 'ar' ? props.items.length - 1 - i : i; return k >= 0 && k < props.items.length ? k : null; } });
const short = (v) => { const words = formatDecimal(String(v), { decimals: 0, locale: locale.value, compact: true }); return slot.value < 54 ? words.replace(/[.,٫]\d(?=K)/u, '') : words; };
const values = computed(() => props.items.map(({ value }) => Number(value ?? 0)));
const up = computed(() => Math.max(0, ...values.value));
const down = computed(() => Math.max(0, ...values.value.map((v) => -v)));
const rows = computed(() => (props.named ? Math.max(1, ...props.items.map((one) => (turned(one.short ?? one.name, width.value / props.items.length - 2, { each: 6.4, most: 3 }) ?? [0]).length)) : 0));
const room = computed(() => props.height - 22 - (props.named ? 8 : 2) - 14 * rows.value - (down.value > 0 ? 18 : 0));
const per = computed(() => room.value / ((up.value + down.value) || 1));
const floor = computed(() => 22 + up.value * per.value);
const slot = computed(() => width.value / props.items.length);
const drawn = computed(() => props.items.map((one, i) => {
    const v = values.value[i], h = v === 0 ? 0 : Math.max(4, Math.abs(v) * per.value), k = locale.value === 'ar' ? props.items.length - 1 - i : i, w = slot.value - 8, px = slot.value * k + 4;

    return { ...one, lines: turned(one.short ?? one.name, slot.value - 2, { each: 6.4, most: 3 }) ?? [one.short ?? one.name], i, v, h, mid: px + w / 2, d: barOf(px, v < 0 ? floor.value + 2 : floor.value - h, w, h, v < 0 ? 3 : 16, v < 0 ? 12 : 5), said: v < 0 ? floor.value + h + 16 : floor.value - h - 7 };
}));
const said = computed(() => `${props.label}: ${props.items.map((one) => `${one.name} ${one.value === null || one.value === undefined ? '–' : short(one.value)}`).join(comma(locale.value))}`);
</script>

<template>
  <div ref="host" class="ages" :class="{ 'ages--slim': slot < 54 }">
    <svg class="fits" :width="width" :height="height" role="img" tabindex="0" :aria-label="said" v-on="on">
      <line x1="0" :x2="width" :y1="floor + 0.5" :y2="floor + 0.5" class="ages__floor" />
      <g v-for="one in drawn" :key="one.key">
        <path v-if="one.h" :d="one.d" class="ages__band" :class="{ credit: one.v < 0 }" :style="{ '--i': one.i, opacity: (at === null || at === one.i ? 1 : 0.6) * (one.v < 0 ? 1 : 0.42 + (0.58 * one.i) / Math.max(1, items.length - 1)) }" />
        <text :x="one.mid" :y="one.said" class="ages__figure">{{ one.value === null || one.value === undefined ? '–' : short(one.value) }}</text>
        <template v-if="named"><text v-for="(words, n) in one.lines" :key="n" :x="one.mid" :y="height - 3 - 14 * (one.lines.length - 1 - n)" class="ages__name">{{ words }}</text></template>
      </g>
    </svg>
  </div>
</template>

<style scoped>
.ages { min-width: 0; }
svg { display: block; direction: ltr; overflow: visible; font-family: var(--face); }
.ages__band { fill: var(--text); }
.ages__band { transform-box: fill-box; transform-origin: 50% 100%; animation: rise var(--time-slow) var(--spring) backwards; animation-delay: calc(var(--i) * 50ms); }
@keyframes rise { from { transform: scaleY(0.02); } }
.ages__band.credit { fill: none; stroke: var(--text); stroke-width: 2; }
.ages__floor { stroke: var(--text); opacity: 0.6; }
.ages__figure { font-size: var(--type-1); font-weight: var(--weight-name); text-anchor: middle; fill: var(--text); }
.ages--slim .ages__figure { font-size: var(--type-1); }
.ages__name { font-size: var(--type-0); text-anchor: middle; fill: var(--text); }
</style>
