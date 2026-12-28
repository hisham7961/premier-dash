<script setup>
/*
 * What is ours stands up from the line and what is owed hangs under it: broad blocks on
 * one scale. `items`: { key, name, value, hue, down, to }.
 */
import { computed, ref } from 'vue';
import { useWidth } from '../charts/width.js';
import { barOf } from '../../lib/pieces.js';
import { formatDecimal } from '../../lib/money.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ items: { type: Array, required: true }, label: { type: String, required: true }, height: { type: Number, default: 240 }, currency: { type: String, default: '' }, decimals: { type: Number, default: 0 } });
const { locale } = useI18n();
const host = ref(null);
const width = useWidth(host, 400);
const short = (v) => formatDecimal(String(v), { decimals: 0, locale: locale.value, compact: true });
const up = computed(() => Math.max(0, ...props.items.filter((one) => !one.down).map(({ value }) => Number(value ?? 0))));
const down = computed(() => Math.max(0, ...props.items.filter((one) => one.down).map(({ value }) => Number(value ?? 0))));
const room = computed(() => props.height - 26 - (down.value > 0 ? 24 : 22));
const per = computed(() => room.value / ((up.value + down.value) || 1));
const line = computed(() => 24 + up.value * per.value);
const slot = computed(() => width.value / props.items.length);
const drawn = computed(() => props.items.map((one, i) => {
    const h = Math.max(4, Number(one.value ?? 0) * per.value), k = locale.value === 'ar' ? props.items.length - 1 - i : i, x = slot.value * k + 3, w = slot.value - 6;

    return { ...one, i, x, w, mid: x + w / 2, h, y: one.down ? line.value + 3 : line.value - h - 1, d: barOf(x, one.down ? line.value + 3 : line.value - h - 1, w, h, 20, 20) };
}));
const said = computed(() => `${props.label}: ${props.items.map((one) => `${one.name} ${one.value === null ? '–' : formatDecimal(String(one.value), { decimals: props.decimals, locale: locale.value })} ${props.currency}`).join('، ')}`);
</script>

<template>
  <div ref="host" class="blocks">
    <svg :width="width" :height="height" role="img" :aria-label="said">
      <line :x1="0" :x2="width" :y1="line + 1" :y2="line + 1" class="blocks__line" />
      <g v-for="one in drawn" :key="one.key" :class="`hue-${one.hue}`" :style="{ '--i': one.i }">
        <template v-if="one.value !== null">
          <path v-if="one.down" :d="one.d" class="blocks__edge" />
          <path :d="one.d" :fill="`url(#hue-${one.hue})`" class="block-body" :class="{ 'block-body--down': one.down }" />
          <text :x="one.mid" :y="one.down ? one.y + one.h + 18 : one.y - 8" class="blocks__figure">{{ short(one.value) }}</text>
        </template>
        <text :x="one.mid" :y="one.down ? line - 9 : line + 18" class="blocks__name">{{ one.name }}</text>
      </g>
    </svg>
  </div>
</template>

<style scoped>
.blocks { min-width: 0; }
svg { display: block; direction: ltr; overflow: visible; font-family: var(--face); font-variant-numeric: tabular-nums; }
.blocks__line { stroke: var(--rest-lit); }
.block-body { transform-box: fill-box; transform-origin: 50% 100%; animation: rise 560ms var(--spring) both; animation-delay: calc(var(--i) * 60ms); }
.block-body--down { transform-origin: 50% 0; }
.blocks__edge { fill: none; stroke: var(--hue); stroke-width: 1.5; }
@keyframes rise { from { transform: scaleY(0.05); } }
.blocks__figure { font-size: 15px; font-weight: 600; text-anchor: middle; fill: var(--text); }
.blocks__name { font-size: 12px; text-anchor: middle; fill: var(--text-2); }
</style>
