<script setup>
/*
 * A field of dots that is a histogram: one dot is one thing, or as many as it says. `items`: { key, name, value }. The last
 * column stands now. The dots are as large as the room allows.
 */
import { computed, ref } from 'vue';
import { useWidth } from '../charts/width.js';
import { usePointer } from '../charts/pointer.js';
import { formatNumber } from '../../lib/format.js';
import { comma } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    items: { type: Array, required: true },
    label: { type: String, required: true },
    hue: { type: String, default: 'orchid' },
    height: { type: Number, default: 200 },
    names: { type: Boolean, default: true },
});
const { locale, t } = useI18n();
const host = ref(null);
const width = useWidth(host, 420);
const chosen = ref(null);
const { at: near, on } = usePointer({ count: () => props.items.length, chosen, to: (i) => props.items[i]?.to ?? null, find: (event, place) => { const i = Math.floor((event.clientX - place.left) / slot.value); return i >= 0 && i < props.items.length ? i : null; } });
const most = computed(() => Math.max(1, ...props.items.map(({ value }) => Number(value ?? 0))));
const under = computed(() => (props.names ? 24 : 2));
/** The most room there is for the dots. Where the columns are narrow the dots are small, and the drawing is only as high as they stand. */
const reach = computed(() => props.height - under.value);
const slot = computed(() => width.value / Math.max(1, props.items.length));
/** How many things one dot stands for, so that a dot stays a dot. */
const each = computed(() => [1, 2, 5, 10, 20, 50, 100, 200, 500, 1000].find((n) => (reach.value - 26) / Math.ceil(most.value / n) >= 7) ?? 1000);
const across = computed(() => { const rows = (n) => Math.ceil(most.value / each.value / n); let n = 1; while (n < 4 && slot.value / n > ((reach.value - 26) / rows(n)) * 1.55) n += 1; return n; });
const pitch = computed(() => Math.min((slot.value - 5) / across.value, (reach.value - 26) / Math.ceil(most.value / each.value / across.value)));
const floor = computed(() => Math.min(reach.value, Math.ceil(Math.ceil(most.value / each.value / across.value) * pitch.value) + 26));
const tall = computed(() => floor.value + under.value);
/** The dots of each column. A column falls into its place as one. */
const piles = computed(() => props.items.map((one, i) => Array.from({ length: Math.round(Number(one.value ?? 0) / each.value) }, (_, k) => ({
    k, x: slot.value * (i + 0.5) + ((k % across.value) - (across.value - 1) / 2) * pitch.value, y: floor.value - (Math.floor(k / across.value) + 0.5) * pitch.value,
}))));
const n = (v) => formatNumber(v, { locale: locale.value, decimals: 0 });
const at = computed(() => near.value ?? props.items.length - 1);
const heads = computed(() => props.items.map((one, i) => ({ ...one, i, x: slot.value * (i + 0.5), y: floor.value - Math.ceil(Math.round(Number(one.value ?? 0) / each.value) / across.value) * pitch.value - 7 })));
const every = computed(() => Math.max(1, Math.ceil((Math.max(...props.items.map((one) => String(one.short ?? one.name).length)) * 9 + 12) / slot.value)));
/** The name of the last stands under its own dots as far as the drawing goes, and never beyond it. */
const nameAt = (one) => { const half = String(one.short ?? one.name).length * 3.6; return Math.max(half, Math.min(width.value - half, one.x)); };
const said = computed(() => `${props.label}: ${props.items.map((one) => `${one.name} ${one.value === null ? '–' : n(one.value)}`).join(comma(locale.value))}`);
defineExpose({ each });
</script>

<template>
  <div ref="host" class="field" :class="`hue-${hue}`">
    <svg class="fits" :width="width" :height="tall" role="img" tabindex="0" :aria-label="said" v-on="on">
      <g v-for="(pile, i) in piles" :key="items[i].key" class="pile" :class="{ 'pile--now': i === at }" :style="{ '--i': i }"><circle v-for="dot in pile" :key="dot.k" :cx="dot.x" :cy="dot.y" :r="pitch * 0.43" /></g>
      <g v-for="one in heads" :key="one.key" class="head" :class="{ 'head--now': one.i === at }">
        <text v-if="slot > 20 || one.i === at" :x="one.x" :y="one.y" class="head__count">{{ one.value === null ? '–' : n(one.value) }}</text>
        <text v-if="names && one.i % every === (items.length - 1) % every" :x="nameAt(one)" :y="tall - 5" class="head__name">{{ one.short ?? one.name }}</text>
      </g>
    </svg>
    <p v-if="each > 1" class="field__each">{{ t('chart.kit.eachDot', { n: n(each) }) }}</p>
  </div>
</template>

<style scoped>
.field__each { margin: var(--space-2) 0 0; font-size: var(--type-0); color: var(--text-3); }
.field { min-width: 0; }
svg { display: block; direction: ltr; overflow: visible; font-family: var(--face); font-variant-numeric: tabular-nums; }
.pile { fill: var(--hue); animation: drop var(--time-slow) var(--spring) backwards; animation-delay: calc(var(--i) * 20ms); }
.pile--now { fill: var(--now); }
@keyframes drop { from { opacity: 0; transform: translateY(-14px); } }
.head text { text-anchor: middle; font-size: var(--type-0); fill: var(--text-3); }
.head--now text { fill: var(--text); font-weight: var(--weight-name); }
</style>
