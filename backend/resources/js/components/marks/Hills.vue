<script setup>
/* Parts of very different size on one floor: half discs, one behind the other, whose AREA is the figure. `items`: { key, name, value, hue }, the largest first. */
import { computed, ref } from 'vue';
import { useWidth } from '../charts/width.js';
import { formatDecimal } from '../../lib/money.js';
import { comma } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ items: { type: Array, required: true }, label: { type: String, required: true }, height: { type: Number, default: 200 }, currency: { type: String, default: '' }, decimals: { type: Number, default: 0 } });
const { locale } = useI18n();
const host = ref(null);
const width = useWidth(host, 400);
const id = `hill-${Math.random().toString(36).slice(2, 8)}`;
const short = (v) => formatDecimal(String(v), { decimals: 0, locale: locale.value, compact: true });
const largest = computed(() => Math.max(...props.items.map(({ value }) => Number(value))) || 1);
const R = computed(() => Math.min(props.height - 14, width.value / 2 - 2));
const rtl = computed(() => locale.value === 'ar');
const drawn = computed(() => props.items.map((one, i) => {
    const r = Math.max(5, Math.sqrt(Number(one.value) / largest.value) * R.value), start = 2, cx = rtl.value ? width.value - start - r : start + r;
    const a = Math.PI * (rtl.value ? 1.3 : 1.7);

    return { ...one, i, r, cx, bead: [cx + r * Math.cos(a), props.height - 4 + r * Math.sin(a)] };
}));
const said = computed(() => `${props.label}: ${props.items.map((one) => `${one.name} ${formatDecimal(String(one.value), { decimals: props.decimals, locale: locale.value })} ${props.currency}`).join(comma(locale.value))}`);
</script>

<template>
  <div ref="host" class="hills">
    <svg class="fits" :width="width" :height="height" role="img" :aria-label="said">
      <defs><linearGradient v-for="one in drawn" :id="`${id}-${one.i}`" :key="one.key" x1="0" y1="0" x2="0" y2="1" :class="`hue-${one.hue}`"><stop offset="0" stop-color="var(--hue)" stop-opacity=".95" /><stop offset="1" stop-color="var(--hue)" stop-opacity=".28" /></linearGradient></defs>
      <g v-for="one in drawn" :key="one.key" :class="`hue-${one.hue}`" class="hill" :style="{ '--i': one.i }">
        <path :d="`M${one.cx - one.r} ${height - 4}A${one.r} ${one.r} 0 0 1 ${one.cx + one.r} ${height - 4}Z`" :fill="`url(#${id}-${one.i})`" />
        <path :d="`M${one.cx - one.r} ${height - 4}A${one.r} ${one.r} 0 0 1 ${one.cx + one.r} ${height - 4}`" class="hill__edge" />
        <circle v-if="one.r > 30" :cx="one.bead[0]" :cy="one.bead[1]" r="5" class="hill__bead" />
      </g>
      <line x1="0" :x2="width" :y1="height - 4" :y2="height - 4" class="hills__floor" />
    </svg>
  </div>
</template>

<style scoped>
.hills { min-width: 0; }
svg { display: block; direction: ltr; overflow: visible; }
.hill__edge { fill: none; stroke: var(--hue-lit); stroke-width: 2.4; }
.hill__bead { fill: var(--text); stroke: var(--fill-b); stroke-width: 3; }
.hill { transform-origin: 50% 100%; animation: rise var(--time-slow) var(--spring) backwards; animation-delay: calc(var(--i) * 90ms); }
@keyframes rise { from { opacity: 0; transform: scale(0.7); } }
.hills__floor { stroke: var(--rest-lit); }
</style>
