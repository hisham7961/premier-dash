<script setup>
/*
 * What is owed by its age: bands beside each other, the oldest darkest, every one as tall as its amount. A band in credit hangs
 * under the line, and only its outline is drawn, because it is owed back. `items`: { key, name, value }.
 */
import { computed, ref } from 'vue';
import { useWidth } from '../charts/width.js';
import { barOf } from '../../lib/pieces.js';
import { formatDecimal } from '../../lib/money.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ items: { type: Array, required: true }, label: { type: String, required: true }, height: { type: Number, default: 150 } });
const { locale } = useI18n();
const host = ref(null);
const width = useWidth(host, 420);
const short = (v) => formatDecimal(String(v), { decimals: 0, locale: locale.value, compact: true });
const values = computed(() => props.items.map(({ value }) => Number(value ?? 0)));
const up = computed(() => Math.max(0, ...values.value));
const down = computed(() => Math.max(0, ...values.value.map((v) => -v)));
const room = computed(() => props.height - 22 - 22 - (down.value > 0 ? 18 : 0));
const per = computed(() => room.value / ((up.value + down.value) || 1));
const floor = computed(() => 22 + up.value * per.value);
const slot = computed(() => width.value / props.items.length);
const drawn = computed(() => props.items.map((one, i) => {
    const v = values.value[i], h = Math.max(4, Math.abs(v) * per.value), k = locale.value === 'ar' ? props.items.length - 1 - i : i, w = slot.value - 8, px = slot.value * k + 4;

    return { ...one, i, v, h, mid: px + w / 2, d: barOf(px, v < 0 ? floor.value + 2 : floor.value - h, w, h, v < 0 ? 3 : 16, v < 0 ? 12 : 5), said: v < 0 ? floor.value + h + 16 : floor.value - h - 7 };
}));
const said = computed(() => `${props.label}: ${props.items.map((one) => `${one.name} ${short(one.value ?? 0)}`).join('، ')}`);
</script>

<template>
  <div ref="host" class="ages">
    <svg :width="width" :height="height" role="img" :aria-label="said">
      <line x1="0" :x2="width" :y1="floor + 0.5" :y2="floor + 0.5" class="ages__floor" />
      <g v-for="one in drawn" :key="one.key">
        <path :d="one.d" class="ages__band" :class="{ credit: one.v < 0 }" :style="{ '--i': one.i, opacity: one.v < 0 ? 1 : 0.42 + 0.145 * one.i }" />
        <text :x="one.mid" :y="one.said" class="ages__figure">{{ short(one.value ?? 0) }}</text>
        <text :x="one.mid" :y="height - 3" class="ages__name">{{ one.short ?? one.name }}</text>
      </g>
    </svg>
  </div>
</template>

<style scoped>
.ages { min-width: 0; }
svg { display: block; direction: ltr; overflow: visible; font-family: var(--face); }
.ages__band { fill: var(--text); }
.ages__band { transform-box: fill-box; transform-origin: 50% 100%; animation: rise 620ms var(--spring) both; animation-delay: calc(var(--i) * 50ms); }
@keyframes rise { from { transform: scaleY(0.02); } }
.ages__band.credit { fill: none; stroke: var(--text); stroke-width: 2; }
.ages__floor { stroke: var(--text); opacity: 0.6; }
.ages__figure { font-size: 14px; font-weight: 600; text-anchor: middle; fill: var(--text); }
.ages__name { font-size: 12px; text-anchor: middle; fill: var(--text); direction: rtl; }
</style>
