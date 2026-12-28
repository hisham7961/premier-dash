<script setup>
/*
 * One bubble for one of them, as large as its amount: the largest in the middle and the others packed round it, so that how much
 * hangs on how few is seen at once. `items`: { key, name, value, kind, to }; a `kind` of `open` is a ring.
 */
import { wideAs } from '../charts/scale.js';
import { computed, ref } from 'vue';
import { useWidth } from '../charts/width.js';
import { usePointer } from '../charts/pointer.js';
import { turned } from './words.js';
import { formatDecimal, formatPercent } from '../../lib/money.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ items: { type: Array, required: true }, label: { type: String, required: true }, height: { type: Number, default: 260 }, currency: { type: String, default: '' }, decimals: { type: Number, default: 0 } });
const { locale, t } = useI18n();
const missing = () => t('metric.unavailable');
const host = ref(null);
const width = useWidth(host, 700);
const chosen = ref(null);
const short = (v) => formatDecimal(String(v), { decimals: 0, locale: locale.value, compact: true });
const sum = computed(() => props.items.reduce((all, { value }) => all + Number(value), 0) || 1);

/** Out from the middle on a flat spiral, until there is room. Everything a little smaller where not all of them have any. */
function laid(all, w, h) {
    for (let scale = Math.sqrt((w * h * 0.7) / (Math.PI * sum.value)); scale > 0; scale *= 0.95) {
        const done = [];
        for (const one of all) {
            const r = Math.max(4, Math.sqrt(Number(one.value)) * scale);
            let place = null;
            for (let k = 0; k < 5200 && place === null; k += 1) {
                const a = k * 0.21, far = k * 0.02 * 1.0;
                const x = w / 2 + far * (w / h) * 1.7 * Math.cos(a), y = h / 2 + far * 1.7 * Math.sin(a);
                if (x - r < 1 || x + r > w - 1 || y - r < 1 || y + r > h - 1) continue;
                if (done.every((other) => (other.x - x) ** 2 + (other.y - y) ** 2 >= (other.r + r + 2.5) ** 2)) place = { ...one, x, y, r };
            }
            if (place === null) break;
            done.push(place);
        }
        if (done.length === all.length) return done;
    }

    return [];
}
const drawn = computed(() => laid([...props.items].filter(({ value }) => Number(value) > 0).sort((a, b) => Number(b.value) - Number(a.value)), Math.max(200, width.value), props.height));
/** A name stands in its bubble whole or not at all, and its figure under it where both have the room: pointing says them then. */
const lettered = computed(() => drawn.value.map((one, i) => { const lines = one.r > 25 ? turned(one.name, one.r * 1.62, { each: 6.8, most: one.r > 58 ? 3 : 2 }) : null; return { ...one, i, lines: lines ?? [], says: one.r > Math.max((lines?.length ?? 0) > 1 ? 37 : 21, wideAs(short(one.value), 7.6) / 1.7) }; }));
const { at: near, on } = usePointer({ count: () => drawn.value.length, chosen, to: (i) => drawn.value[i]?.to ?? null, find: (event, place) => { const [px, py] = [event.clientX - place.left, event.clientY - place.top]; const found = drawn.value.findIndex((one) => Math.hypot(one.x - px, one.y - py) <= one.r + 2); return found < 0 ? null : found; } });
const told = computed(() => (near.value === null ? null : drawn.value[near.value]));
const said = computed(() => `${props.label}: ${drawn.value.slice(0, 8).map((one) => `${one.name} ${short(one.value)}`).join('، ')}${unknown.value.length ? `. ${missing()}: ${unknown.value.join('، ')}` : ''}`);
/** Who has no figure has no body, and is named to whoever hears the page. */
const unknown = computed(() => props.items.filter(({ value }) => value === null || value === undefined).map(({ name }) => name));
</script>

<template>
  <div ref="host" class="bubbles" :class="{ 'bubbles--few': drawn.length <= 40 }">
    <svg :width="width" :height="height" role="img" tabindex="0" :aria-label="said" v-on="on">
      <g v-for="(one, i) in lettered" :key="one.key" class="bubble" :class="[`bubble--${one.kind ?? 'rest'}`, { near: near === i }]" :style="{ '--i': i }">
        <circle :cx="one.x" :cy="one.y" :r="one.r" />
        <text v-for="(words, n) in one.lines" :key="n" :x="one.x" :y="one.says ? one.y - 1 - 14 * (one.lines.length - 1 - n) : one.y + 4 + 14 * (n - (one.lines.length - 1) / 2)" class="bubble__name">{{ words }}</text>
        <text v-if="one.says" :x="one.x" :y="one.y + (one.lines.length ? 16 : 5)" class="bubble__figure">{{ short(one.value) }}</text>
      </g>
    </svg>
    <p v-if="told" class="bubbles__told" :style="{ insetInlineStart: 0 }"><bdi>{{ told.name }}</bdi><b class="num">{{ formatDecimal(String(told.value), { decimals, locale }) }} {{ currency }}</b><span>{{ formatPercent(String((told.value / sum) * 100), { locale, decimals: 1 }) }}</span></p>
  </div>
</template>

<style scoped>
.bubbles { position: relative; min-width: 0; }
svg { display: block; direction: ltr; font-family: var(--face); }
.bubble { cursor: pointer; transform-box: fill-box; transform-origin: 50% 50%; animation: blow 520ms var(--spring) both; animation-delay: calc(var(--i) * 6ms); }
@keyframes blow { from { opacity: 0; transform: scale(0.2); } }
.bubble circle { transition: fill var(--time-quick); }
.bubble--best circle { fill: var(--text); }
.bubble--best text { fill: var(--bubble-ink, var(--fill-b)); }
.bubble--rest circle { fill: var(--bubble-rest, var(--hue, var(--orchid-hue))); }
.bubble--rest text { fill: var(--bubble-rest-ink, var(--orchid-on)); }
.block .bubble--rest circle { fill: white; }
.block .bubble--rest text { fill: black; }
.bubble--open circle { fill: transparent; stroke: var(--text); stroke-width: 3; }
.bubble--open text { fill: var(--text); }
.bubble.near circle { fill: var(--now); }
.bubble.near text { fill: var(--on-now); stroke: none; }
.bubble__name { font-size: 12px; text-anchor: middle; }
.bubble__figure { font-size: 13px; font-weight: var(--weight-name); text-anchor: middle; }
.bubbles__told { position: absolute; inset-block-end: 0; display: flex; align-items: center; gap: 10px; margin: 0; padding: 7px 14px; border-radius: 99px; background: var(--bone); color: var(--on-bone); font-size: var(--type-1); pointer-events: none; }
.bubbles__told b { font-weight: var(--weight-name); }
</style>
