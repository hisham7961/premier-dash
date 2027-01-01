<script setup>
/*
 * A whole laid out as one thick band and divided: each part is a loose piece as wide as its share, and the totals stand on the
 * borders between them. `parts`: { key, name, value, hue, open }, in the order they are taken. What is an estimate is hatched.
 */
import { computed, ref } from 'vue';
import { useTall } from '../charts/tall.js';
import { useWidth } from '../charts/width.js';
import { barOf } from '../../lib/pieces.js';
import { formatDecimal, formatPercent } from '../../lib/money.js';
import { comma } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';
import { fillOf } from '../charts/looks.js';

const props = defineProps({ parts: { type: Array, required: true }, label: { type: String, required: true }, height: { type: Number, default: 84 }, /** How high it may grow in a piece that is higher than it. */ most: { type: Number, default: 0 } });
const { locale } = useI18n();
const host = ref(null);
const width = useWidth(host, 800);
const room = ref(null);
const high = useTall(room, () => props.height, () => props.most);
const near = defineModel('near', { type: String, default: null });
const sum = computed(() => props.parts.reduce((all, { value }) => all + Number(value), 0) || 1);
const short = (v) => formatDecimal(String(v), { decimals: 0, locale: locale.value, compact: true });
/** The parts one after the other by the arrow keys. */
function step(by) { const all = drawn.value; if (all.length === 0) return; const found = all.findIndex(({ key }) => key === near.value); const next = found < 0 ? 0 : found + (locale.value === 'ar' ? by : -by); near.value = all[Math.min(all.length - 1, Math.max(0, next))].key; }
const percent = (share) => formatPercent(String(share * 100), { locale: locale.value, decimals: 1 });
const drawn = computed(() => {
    let gone = 0;
    const rtl = locale.value === 'ar';

    return props.parts.filter(({ value }) => Number(value) > 0).map((one, i) => {
        const share = Number(one.value) / sum.value, from = gone * width.value;
        gone += share;
        const wide = Math.max(3, share * width.value - 5), x = rtl ? width.value - from - wide : from;

        return { ...one, i, share, x, wide, mid: x + wide / 2, d: barOf(x, 0, wide, high.value, Math.min(20, wide / 2), Math.min(20, wide / 2)), big: wide > 210, fits: wide > 58, start: rtl ? x + wide - 20 : x + 20 };
    });
});
const said = computed(() => `${props.label}: ${drawn.value.map((one) => `${one.name} ${percent(one.share)}`).join(comma(locale.value))}`);
</script>

<template>
  <div ref="host" class="split" :class="{ grows: most }">
    <div ref="room" class="room" :style="{ minBlockSize: `${height}px` }">
    <svg class="fits" :width="width" :height="high" role="img" tabindex="0" :aria-label="said" @pointerleave="near = null" @keydown.arrow-left.prevent="step(1)" @keydown.arrow-right.prevent="step(-1)" @keydown.esc="near = null" @blur="near = null">
      <g v-for="one in drawn" :key="one.key" class="split__part" :class="[`hue-${one.hue}`, { quiet: near && near !== one.key }]" :style="{ '--i': one.i }" @pointerenter="near = one.key">
        <path :d="one.d" class="split__ground" />
        <path :d="one.d" :fill="one.open ? fillOf('hatch', one.hue) : fillOf('run', one.hue)" />
        <g v-if="one.fits"><rect class="split__plate" :x="one.mid - (one.big ? 58 : 27)" :y="high / 2 - (one.big ? 22 : 13)" :width="one.big ? 116 : 54" :height="one.big ? 44 : 26" :rx="one.big ? 22 : 13" /><text :x="one.mid" :y="high / 2 + (one.big ? 10 : 6)" class="split__share" :class="{ big: one.big }">{{ percent(one.share) }}</text></g>
      </g>
    </svg>
    </div>
    <ul class="split__names">
      <li v-for="one in drawn" :key="one.key" :class="`hue-${one.hue}`" @pointerenter="near = one.key" @pointerleave="near = null">
        <svg width="12" height="12" aria-hidden="true"><rect width="12" height="12" rx="4.5" :fill="one.open ? fillOf('hatch', one.hue) : 'var(--hue)'" /></svg>{{ one.name }}<b class="num">{{ short(one.value) }}</b>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.split { min-width: 0; }
.split svg.fits { display: block; direction: ltr; overflow: visible; font-family: var(--face); }
.grows { display: flex; flex-direction: column; }
/* The room is the piece's, the drawing lies over it. */
.grows > .room { position: relative; flex: 1 1 auto; }
.grows > .room > svg { position: absolute; inset-block-end: 0; inset-inline: 0; }
.split__part { animation: lay var(--time-slow) var(--spring) backwards; animation-delay: calc(var(--i) * 70ms); }
/* What steps back keeps its share readable: the colour pales, and the plate with the figure on it does not. */
.split__part > path { transition: opacity var(--time-quick); }
.split__part.quiet > path { opacity: 0.4; }
/* The pieces are laid down, and are never without their colour: a share is written on its piece from the first moment. */
@keyframes lay { from { transform: translateY(14px); } }
.split__ground { fill: color-mix(in srgb, var(--hue) 20%, transparent); }
.split__share { text-anchor: middle; font-size: var(--type-1); font-weight: var(--weight-name); fill: var(--text); }
.split__share.big { font-size: var(--type-5); }
/* A share stands on a plate of the ground, on a run of colour as on hatching: the run goes from its deep step to its light one, and no single ink reads at both ends. */
.split__plate { fill: var(--fill-b); }
.split__names { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-2); }
.split__names li { display: flex; align-items: center; gap: var(--space-2); }
.split__names b { color: var(--text); font-weight: var(--weight-name); }
</style>
