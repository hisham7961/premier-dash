<script setup>
/*
 * Columns as thick as a finger, each with a bead in its cap; the one that stands now carries the wave and says its figure over it.
 *
 *     <Posts :items="[{ key, name, value, more }]" hue="violet" currency="KWD" :label="…" :height="230" />
 *
 * Nought is the floor and draws nothing over it. The figure stands over every post and every point it covers, on a stem down to its own. What is not known is a hatched post without a height of its own. `more` is a second line of the bubble.
 * `line` is a second row of values drawn as a course of dots on the same scale: { name, values }.
 */
import { computed, ref } from 'vue';
import { useWidth } from '../charts/width.js';
import { usePointer } from '../charts/pointer.js';
import { fillOf, footOf } from '../charts/looks.js';
import { barOf, courseOf, stepsOf } from '../../lib/pieces.js';
import { formatDecimal } from '../../lib/money.js';
import { formatNumber } from '../../lib/format.js';
import { comma } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';
import { asStep } from '../charts/scale.js';

const props = defineProps({
    items: { type: Array, required: true },
    hue: { type: String, default: 'violet' },
    label: { type: String, required: true },
    currency: { type: String, default: null },
    decimals: { type: Number, default: 0 },
    height: { type: Number, default: 230 },
    /** Which stands now; the last one unless it is said. -1 for none. */
    now: { type: Number, default: null },
    axis: { type: Boolean, default: true },
    names: { type: Boolean, default: true },
    /** Written inside the foot of each post, where there is room. */
    feet: { type: Boolean, default: true },
    /** Days: the first and the last are written, and what fits evenly between them. */
    ends: { type: Boolean, default: false },
    line: { type: Object, default: null },
    kind: { type: String, default: 'money' },
});
const { locale } = useI18n();
const host = ref(null);
const width = useWidth(host, 700);
const chosen = ref(null);

const { at: near, on } = usePointer({ count: () => props.items.length, chosen, to: (i) => props.items[i]?.to ?? null, find: (event, place) => { const i = Math.floor((event.clientX - place.left - box.value.left) / slot.value); return i >= 0 && i < props.items.length ? i : null; } });
const numbers = computed(() => props.items.map(({ value }) => (value === null || value === undefined ? null : Number(value))));
const seconds = computed(() => (props.line?.values ?? []).map((value) => (value === null ? null : Number(value))));
const high = computed(() => Math.max(0, ...numbers.value.filter((v) => v !== null), ...seconds.value.filter((v) => v !== null)) || 1);
const low = computed(() => Math.min(0, ...numbers.value.filter((v) => v !== null)));
/** So many of them come up one after the other that the last is there within half a second. */
const pace = computed(() => `${Math.min(26, 420 / Math.max(1, props.items.length)).toFixed(1)}ms`);
/** Nothing but noughts is a floor and one figure: it wants no height, and it says its nought. */
const isFlat = computed(() => numbers.value.some((v) => v === 0) && [...numbers.value, ...seconds.value].every((v) => !v));
const height = computed(() => (isFlat.value ? Math.min(props.height, 116) : props.height));
const steps = computed(() => (high.value === 1 && low.value === 0 && numbers.value.every((v) => !v) ? [0] : stepsOf(low.value, high.value * 1.04, props.height > 230 ? 4 : props.height > 170 ? 3 : 2)));
const top = computed(() => Math.max(high.value * 1.04, steps.value.at(-1) ?? 0));
const box = computed(() => ({ left: props.axis ? 46 : 0, right: width.value, top: 34, bottom: height.value - (props.names ? 26 : 4) }));
const y = (v) => box.value.bottom - ((v - low.value) / (top.value - low.value)) * (box.value.bottom - box.value.top);
const slot = computed(() => (box.value.right - box.value.left) / Math.max(1, props.items.length));
const thick = computed(() => Math.min(76, Math.max(2, slot.value - (slot.value > 30 ? 10 : slot.value > 14 ? 5 : 2))));
const short = (v) => (props.kind === 'count' ? formatNumber(v, { locale: locale.value, decimals: 0 }) : formatDecimal(String(v), { decimals: 0, locale: locale.value, compact: true }));
const full = (v) => (v === null || v === undefined ? '–' : props.kind === 'count' ? formatNumber(v, { locale: locale.value, decimals: 0 }) : `${formatDecimal(String(v), { decimals: props.decimals, locale: locale.value })} ${props.currency ?? ''}`);
const nowAt = computed(() => props.now ?? props.items.length - 1);
/** At rest the one that stands now says its figure. A nought says nothing there: beside a tall neighbour it would read as the neighbour's. */
const at = computed(() => near.value ?? (nowAt.value >= 0 && (isFlat.value || numbers.value[nowAt.value] !== 0) ? nowAt.value : null));
const posts = computed(() => props.items.map((one, i) => {
    const v = numbers.value[i], x = box.value.left + slot.value * i + (slot.value - thick.value) / 2;
    const from = v === null ? box.value.top + 20 : Math.min(y(v), y(0)), tall = v === null ? box.value.bottom - from : v === 0 ? 0 : Math.max(3, Math.abs(y(v) - y(0)));
    const r = Math.min(18, thick.value * 0.42);

    return { ...one, i, v, x, mid: x + thick.value / 2, y: from, tall, d: v !== null && v < 0 ? barOf(x, from, thick.value, tall, 3, r) : barOf(x, from, thick.value, tall, r, Math.min(7, r)), bead: thick.value >= 24 && tall > 34 && v > 0 };
}));
const every = computed(() => Math.max(1, Math.ceil((Math.max(...props.items.map((one) => String(one.short ?? one.name).length)) * (slot.value > 40 ? 6.4 : 7.6) + (slot.value > 40 ? 14 : 20)) / slot.value)));
const written = computed(() => {
    const last = props.items.length - 1;
    if (!props.ends) return new Set(props.items.map((_, i) => i).filter((i) => i % every.value === last % every.value));
    const need = Math.max(...props.items.map((one) => String(one.short ?? one.name).length)) * 7 + 12;
    // Whole steps from post to post: a name has its room at the narrowest of them too.
    const gaps = Math.max(1, Math.floor(last / Math.max(1, Math.ceil(need / slot.value))));

    return new Set(last < 1 ? [0] : Array.from({ length: gaps + 1 }, (_, i) => Math.round((i * last) / gaps)));
});
const course = computed(() => courseOf(seconds.value.map((v, i) => (v === null ? null : [posts.value[i]?.mid ?? 0, y(v)])).filter(Boolean)));
const said = computed(() => `${props.label}: ${props.items.map((one) => `${one.name} ${full(one.value)}`).join(comma(locale.value))}`);
const bubble = computed(() => {
    if (at.value === null || !posts.value[at.value]) return null;
    const post = posts.value[at.value];
    const words = near.value === null ? short(post.v ?? 0) : full(post.value);
    const w = Math.max(54, words.length * 7.6 + 22);

    // What went below the line says its figure below it, where no neighbour stands.
    const under = post.v < 0 && post.y + post.tall + 34 < box.value.bottom + 6;

    const left = Math.min(width.value - w, Math.max(0, post.mid - w / 2));
    const covered = posts.value.filter((one) => one.v !== null && one.x + thick.value > left - 3 && one.x < left + w + 3);
    const points = covered.map(({ i }) => seconds.value[i] ?? null).filter((v) => v !== null).map((v) => y(v) - 4);
    const over = Math.min(post.y, ...covered.map((one) => one.y), ...points);

    return { ...post, words, w, under, left, top: under ? post.y + post.tall + 8 : Math.max(0, over - 33), isApart: !under && post.y - over > 6 };
});
</script>

<template>
  <div ref="host" class="posts" :class="`hue-${hue}`" :style="{ '--pace': pace, '--foot-ink': footOf(hue) }">
    <svg class="fits" :width="width" :height="height" role="img" tabindex="0" :aria-label="said" v-on="on">
      <g v-if="axis" class="posts__axis">
        <g v-for="v in steps" :key="v"><line :x1="box.left" :x2="box.right" :y1="y(v)" :y2="y(v)" :class="{ floor: v === 0 }" /><text :x="0" :y="y(v) + 4">{{ asStep(short(v)) }}</text></g>
      </g>
      <line v-if="bubble && bubble.v !== null && axis" class="posts__level" :x1="box.left" :x2="box.right" :y1="bubble.y" :y2="bubble.y" />
      <g v-for="post in posts" :key="post.key" class="post" :class="{ 'post--now': post.i === nowAt, 'post--near': post.i === near }" :style="{ '--i': post.i }">
        <path v-if="post.v !== 0" :d="post.d" class="post__body" :fill="post.v === null ? 'url(#hatch-plain)' : post.i === nowAt ? undefined : fillOf('hue', hue)" />
        <template v-if="post.bead"><circle :cx="post.mid" :cy="post.y + 1" r="9" class="post__bite" /><circle :cx="post.mid" :cy="post.y + 1" r="4.6" class="post__bead" /></template>
        <text v-if="feet && thick >= 38 && post.tall > 58 && post.i !== at" class="post__foot" :x="post.mid" :y="box.bottom - 11">{{ short(post.v) }}</text>
        <text v-if="names && written.has(post.i)" class="post__name" :x="Math.max(String(post.short ?? post.name).length * 3.1, Math.min(post.mid, width - String(post.short ?? post.name).length * 3.1))" :y="height - 6">{{ post.short ?? post.name }}</text>
      </g>
      <path v-if="course" :d="course" class="posts__line" />
      <template v-if="course"><circle v-for="(v, i) in seconds" v-show="v !== null && slot > 20" :key="i" :cx="posts[i]?.mid" :cy="y(v ?? 0)" r="3.4" class="posts__dot" /></template>
      <g v-if="bubble && bubble.v !== null" class="posts__bubble">
        <template v-if="bubble.isApart"><line :x1="bubble.mid" :x2="bubble.mid" :y1="bubble.top + 28" :y2="bubble.y - 3" class="posts__stem" /><circle :cx="bubble.mid" :cy="bubble.y - 1" r="3" class="posts__root" /></template>
        <path :d="bubble.under ? `M${bubble.mid - 6} ${bubble.top + 1}l6 -7l6 7z` : `M${bubble.mid - 6} ${bubble.top + 24}l6 7l6 -7z`" /><rect :x="bubble.left" :y="bubble.top" :width="bubble.w" height="25" rx="12.5" /><text :x="bubble.left + bubble.w / 2" :y="bubble.top + 17">{{ bubble.words }}</text>
      </g>
    </svg>
  </div>
</template>

<style scoped>
.posts { min-width: 0; }
svg { display: block; direction: ltr; overflow: visible; font-family: var(--face); font-variant-numeric: tabular-nums; touch-action: pan-y; }
.posts__axis line { stroke: var(--line); stroke-dasharray: 2 5; }
.posts__axis line.floor { stroke-dasharray: none; stroke: var(--rest-lit); }
.posts__axis text { font-size: var(--type-0); fill: var(--text-3); }
.posts__level { stroke: var(--now); stroke-dasharray: 4 5; opacity: 0.75; }
.post__body { transform-box: fill-box; transform-origin: 50% 100%; animation: rise var(--time-slow) var(--spring) backwards; animation-delay: calc(var(--i) * var(--pace)); }
@keyframes rise { from { transform: scaleY(0.02); } }
.post--now .post__body { fill: var(--now-fill); }
.post--near:not(.post--now) .post__body { filter: brightness(1.18); }
.post__bite { fill: var(--fill-b); }
.post__bead { fill: var(--hue-lit); }
.post--now .post__bead { fill: var(--now); }
.post__foot { font-size: var(--type-0); font-weight: var(--weight-word); text-anchor: middle; fill: var(--foot-ink); }
.post--now .post__foot { fill: var(--on-now); font-weight: var(--weight-name); paint-order: stroke; stroke: var(--now); stroke-width: 5px; stroke-linejoin: round; }
.post__name { font-size: var(--type-0); text-anchor: middle; fill: var(--text-3); }
.post--now .post__name, .post--near .post__name { fill: var(--text); font-weight: var(--weight-name); }
.posts__line { fill: none; stroke: var(--line-hue, var(--text)); stroke-width: 2.4; stroke-linecap: round; }
.posts__dot { fill: var(--fill-b); stroke: var(--line-hue, var(--text)); stroke-width: 2.2; }
.posts__bubble { pointer-events: none; }
.posts__bubble :is(rect, path) { fill: var(--now); }
/* The stem crosses what stands between: it is lime with an edge of the piece round it. */
.posts__stem { stroke: var(--now); stroke-width: 2; paint-order: stroke; }
.posts__root { fill: var(--now); stroke: var(--fill-b); stroke-width: 1.5; }
.posts__bubble text { font-size: var(--type-1); font-weight: var(--weight-name); text-anchor: middle; fill: var(--on-now); }
</style>
