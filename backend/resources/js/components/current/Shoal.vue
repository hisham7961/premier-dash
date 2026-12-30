<script setup>
/*
 * A field of bodies in water: along, how long ago; up, how much is owed, with a surface at nought and under it what is owed to them; as large as
 * what each is worth; and in the hue of how it behaves. One nobody knows that of is hatched. No scale is cut off: along is a
 * logarithm and up a square root, so the near and the small have room, and the marks at the edges say so.
 *
 *     <Shoal :label :bodies="[{ key, name, along, up, worth, hue, to, facts: [{ name, value }] }]" :along="[7, 30, …]" :say :height />
 */
import { computed, ref, useId } from 'vue';
import { nameOf } from '../charts/looks.js';
import { known, wideAs } from '../charts/scale.js';
import { usePointer } from '../charts/pointer.js';
import { useWidth } from '../charts/width.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ label: { type: String, required: true }, bodies: { type: Array, required: true }, marks: { type: Array, default: () => [7, 14, 30, 60, 120, 365] }, say: { type: Function, required: true }, sayAlong: { type: Function, required: true }, height: { type: Number, default: 440 }, largest: { type: Number, default: 50 }, named: { type: Number, default: 9 }, hues: { type: Object, default: () => ({}) }, off: { type: Array, default: () => [] } });
const { locale } = useI18n();
const host = ref(null);
const id = useId();
const shades = computed(() => [...new Set(props.bodies.map(({ hue }) => hue && nameOf(hue)).filter(Boolean))]);
const width = useWidth(host, 780);
const chosen = ref(null);
const isRtl = computed(() => locale.value === 'ar');
const root = (v) => Math.sign(v) * Math.sqrt(Math.abs(v)) * (v < 0 ? 0.5 : 1);
const EDGE = computed(() => ({ start: 46, end: Math.min(props.largest + 4, width.value * 0.12), top: 56, foot: 66 }));
const placed = computed(() => {
    const rows = props.bodies.filter((one) => known(one.along) !== null && known(one.up) !== null);
    const far = Math.max(30, ...rows.map(({ along }) => Number(along)));
    const near = Math.max(1, Math.min(7, ...rows.map(({ along }) => Number(along))) * 0.86);
    const [low, high] = [Math.min(0, ...rows.map(({ up }) => Number(up))), Math.max(1, ...rows.map(({ up }) => Number(up)))];
    const best = Math.max(1, ...rows.map(({ worth }) => known(worth) ?? 0));
    const x = (days) => { const s = EDGE.value.start + ((Math.log(Math.max(near, days)) - Math.log(near)) / (Math.log(far * 1.06) - Math.log(near))) * (width.value - EDGE.value.start - EDGE.value.end); return isRtl.value ? width.value - s : s; };
    const y = (v) => EDGE.value.top + ((root(high) - root(v)) / (root(high) - root(low) || 1)) * (props.height - EDGE.value.top - EDGE.value.foot);
    const spots = rows.map((one) => ({ ...one, x: x(Number(one.along)), y: y(Number(one.up)), r: Math.max(4.5, Math.sqrt((known(one.worth) ?? 0) / best) * Math.min(props.largest, width.value * 0.06 + 4)) })).sort((a, b) => Number(Boolean(a.hue)) - Number(Boolean(b.hue)) || b.r - a.r);
    const step = [1e3, 1e4, 5e4, 1e5, 2.5e5, 5e5, 1e6, 5e6, 1e7].filter((v) => v < high * 1.02 && v > high * 0.06);

    return { spots, x, y, zero: y(0), far, rows: step.slice(-4) };
});
const { at, on } = usePointer({
    count: () => placed.value.spots.length, chosen, mirrored: () => isRtl.value, to: (n) => placed.value.spots[n]?.to ?? null,
    find: (event, box) => {
        const [px, py] = [event.clientX - box.left, event.clientY - box.top];
        let [found, near] = [null, 22];
        placed.value.spots.forEach((spot, n) => { const away = Math.hypot(spot.x - px, spot.y - py) - spot.r; if (away < near || (away < 0 && found !== null && spot.r < placed.value.spots[found].r)) { near = Math.max(away, -1); found = n; } });

        return found;
    },
});
/** The days that find room at the foot: a mark whose words would lie on the one before it stays a line. */
const days = computed(() => props.marks.filter((m) => m <= placed.value.far * 1.04).reduce((kept, m) => (kept.every((one) => Math.abs(placed.value.x(one) - placed.value.x(m)) > 58) ? [...kept, m] : kept), []));
const shown = computed(() => (at.value === null ? null : placed.value.spots[at.value] ?? null));
/**
 * The names of the largest: in the body where it is wide enough, else beside it, else further off and tied to it by a line. A name lies on no
 * body, on no other name and not on the surface. One without a free place is read by pointing.
 */
const LINE = 16;
const AROUND = [[0, -1], [0, 1], [1, 0], [-1, 0], [0.8, -0.6], [-0.8, -0.6], [0.8, 0.6], [-0.8, 0.6]];
const names = computed(() => {
    const kept = [];
    const [bodies, zero] = [placed.value.spots, placed.value.zero];
    // Those that are known lie over those that are not; the names go to the largest of either.
    const spots = [...bodies].sort((a, b) => b.r - a.r);
    const most = Math.min(props.named, Math.round(width.value / 72));
    const isFree = (box, self) => box.x - box.w / 2 > 48 && box.x + box.w / 2 < width.value - 48 && box.y > 9 && box.y < props.height - 34
        && Math.abs(box.y - zero) > LINE / 2 + 5
        && kept.every((other) => Math.abs(other.x - box.x) > (other.w + box.w) / 2 + 6 || Math.abs(other.y - box.y) > (other.h + box.h) / 2 + 2)
        && bodies.every((other) => other === self || Math.hypot(Math.max(0, Math.abs(other.x - box.x) - box.w / 2), Math.max(0, Math.abs(other.y - box.y) - box.h / 2)) > other.r + 3);
    // A body that lies on another one over its middle leaves no room for words in it.
    const isBare = (spot) => bodies.slice(bodies.indexOf(spot) + 1).every((other) => Math.hypot(other.x - spot.x, other.y - spot.y) > other.r + spot.r * 0.62);
    for (const spot of spots.slice(0, 30)) {
        if (kept.length >= most) break;
        const w = wideAs(spot.name, 6.8) + 6;
        if (spot.r > 30 && isBare(spot) && wideAs(spot.name, 6.8) < spot.r * 3 && Math.abs(spot.y - zero) > 22) { kept.push({ x: spot.x, y: spot.y, w: spot.r * 1.6, h: 28, isIn: true, spot }); continue; }
        const at = (gap) => AROUND.map(([dx, dy]) => ({ x: spot.x + dx * (spot.r + gap + w / 2), y: spot.y + dy * (spot.r + gap + LINE / 2), w, h: LINE, far: gap > 12, tie: [spot.x + dx * spot.r, spot.y + dy * spot.r, spot.x + dx * (spot.r + gap), spot.y + dy * (spot.r + gap)] }));
        const free = [...at(4).slice(0, 4), ...at(22), ...at(40)].find((box) => isFree(box, spot));
        if (free) kept.push({ ...free, spot });
    }

    return kept;
});
const isOff = (spot) => props.off.includes(spot.kind);
</script>

<template>
  <div ref="host" class="shoal" :style="{ blockSize: `${height}px` }" tabindex="0" role="group" :aria-label="label" v-on="on">
    <svg class="fits" :width="width" :height="height" :viewBox="`0 0 ${width} ${height}`" aria-hidden="true">
      <defs>
        <linearGradient :id="`${id}-deep`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" style="stop-color: var(--azure-hue); stop-opacity: 0.30" /><stop offset="1" style="stop-color: var(--azure-hue); stop-opacity: 0.06" /></linearGradient>
        <radialGradient v-for="hue in shades" :id="`${id}-${hue}`" :key="hue" cx="0.34" cy="0.26" r="0.9"><stop offset="0" :style="{ stopColor: `var(--${hue}-lit)` }" /><stop offset="0.55" :style="{ stopColor: `var(--${hue}-hue)` }" /><stop offset="1" :style="{ stopColor: `var(--${hue}-deep)` }" /></radialGradient>
      </defs>
      <!-- Under the surface: what the house owes them. -->
      <rect x="0" :y="placed.zero" :width="width" :height="height - placed.zero - 22" :fill="`url(#${id}-deep)`" rx="14" />
      <path v-for="n in 3" :key="n" class="shoal__wave" :d="`M0 ${placed.zero + n * 11}Q${width / 8} ${placed.zero + n * 11 - 7} ${width / 4} ${placed.zero + n * 11}T${width / 2} ${placed.zero + n * 11}T${(width * 3) / 4} ${placed.zero + n * 11}T${width} ${placed.zero + n * 11}`" />
      <line class="shoal__surface" x1="0" :x2="width" :y1="placed.zero" :y2="placed.zero" />
      <g v-for="mark in marks.filter((m) => m <= placed.far * 1.04)" :key="mark"><line class="shoal__mark" :x1="placed.x(mark)" :x2="placed.x(mark)" y1="8" :y2="height - 22" /></g>
      <line v-for="v in placed.rows" :key="`r${v}`" class="shoal__mark" x1="0" :x2="width" :y1="placed.y(v)" :y2="placed.y(v)" />
      <g v-for="(spot, n) in placed.spots" :key="spot.key" class="shoal__body" :class="{ 'is-quiet': isOff(spot) || (at !== null && at !== n), 'is-lit': at === n }" :style="{ '--n': n }">
        <circle :cx="spot.x" :cy="spot.y" :r="spot.r + 2" class="shoal__edge" />
        <circle :cx="spot.x" :cy="spot.y" :r="spot.r" :fill="spot.hue ? `url(#${id}-${nameOf(spot.hue)})` : 'url(#hatch-plain)'" :class="{ 'shoal__none': !spot.hue }" />
        <circle v-if="at === n" :cx="spot.x" :cy="spot.y" :r="spot.r + 5" class="shoal__ring" />
      </g>
      <template v-if="at === null"><path v-for="one in names.filter(({ far }) => far)" :key="`t${one.spot.key}`" class="shoal__tie" :d="`M${one.tie[0]} ${one.tie[1]}L${one.tie[2]} ${one.tie[3]}`" /></template>
    </svg>
    <span v-for="mark in days" :key="`m${mark}`" class="shoal__day" :style="{ left: `${placed.x(mark)}px` }">{{ sayAlong(mark) }}</span>
    <span v-for="v in placed.rows" :key="`v${v}`" class="shoal__sum num" :style="{ top: `${placed.y(v)}px`, [isRtl ? 'right' : 'left']: 0 }">{{ say(v) }}</span>
    <span class="shoal__sum num" :style="{ top: `${placed.zero}px`, [isRtl ? 'right' : 'left']: 0 }">0</span>
    <span v-for="one in names" v-show="at === null" :key="`n${one.spot.key}`" class="shoal__name" :class="{ 'shoal__name--in': one.isIn }" :style="{ color: one.isIn && one.spot.hue ? `var(--${nameOf(one.spot.hue)}-on)` : null, left: `${one.x}px`, top: `${one.y}px` }" dir="auto">{{ one.spot.name }}</span>
    <div v-if="shown" class="shoal__card mk-says" :style="{ left: `${Math.min(width - 120, Math.max(120, shown.x))}px`, top: `${shown.y > height * 0.45 ? shown.y - shown.r - 14 : shown.y + shown.r + 14}px`, translate: shown.y > height * 0.45 ? '-50% -100%' : '-50% 0' }" aria-live="polite">
      <b dir="auto">{{ shown.name }}</b><span v-for="fact in shown.facts" :key="fact.name">{{ fact.name }} <strong>{{ fact.value }}</strong></span>
    </div>
    <slot />
  </div>
</template>

<style scoped>
.shoal { position: relative; border-radius: var(--corner-inner); cursor: crosshair; }
.shoal svg { position: absolute; inset: 0; display: block; overflow: visible; }
.shoal__wave { fill: none; stroke: var(--azure-hue); stroke-opacity: 0.4; stroke-width: 1.6; }
.shoal__surface { stroke: var(--azure-hue); stroke-width: 2.5; }
.shoal__mark { stroke: var(--text-3); stroke-opacity: 0.28; stroke-dasharray: 1 6; stroke-linecap: round; }
.shoal__body { transition: opacity var(--time-base) var(--spring); }
.shoal__body.is-quiet { opacity: 0.28; }
.shoal__edge { fill: var(--behind, var(--fill-b)); }
.shoal__none { stroke: var(--rest-lit); stroke-width: 1.5; }
.shoal__tie { fill: none; stroke: var(--text-2); stroke-width: 1; }
.shoal__ring { fill: none; stroke: var(--now); stroke-width: 3; }
.shoal__day { position: absolute; inset-block-end: 0; translate: -50% 0; font-size: var(--type-0); color: var(--text-3); white-space: nowrap; }
.shoal__sum { position: absolute; translate: 0 -115%; font-size: var(--type-0); color: var(--text-3); }
.shoal__name { position: absolute; translate: -50% -50%; font-size: var(--type-0); font-weight: var(--weight-word); color: var(--text); white-space: nowrap; pointer-events: none; }
.shoal__name--in { max-inline-size: 78px; line-height: var(--leading-tight); text-align: center; white-space: normal; }
.shoal__card { display: grid; gap: 0; min-inline-size: 200px; }
.shoal__card b { font-size: var(--type-2); }
.shoal__card span { display: flex; justify-content: space-between; gap: var(--space-3); }
@media (prefers-reduced-motion: no-preference) { .shoal__body { animation: body-up var(--time-slow) cubic-bezier(0.2, 0.9, 0.3, 1.1) calc(var(--n) * var(--time-quick) + var(--time-quick)) backwards; } }
@keyframes body-up { from { opacity: 0; transform: translateY(26px); } }
</style>
