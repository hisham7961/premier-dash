<script setup>
/*
 * How a sum came together: every period is a step that stands on the ones before it, as tall as what it brought, so the last one
 * ends where the whole ends. One scale for all of it. `before` is the way the same sum went a year ago, as a broken line.
 *
 *     <Climb :items="[{ key, name, short, value, isOpen, to }]" :total="…" :before="[…]" hue="violet" currency="KWD" :label="…" />
 *
 * A step that goes down is coral and carries its sign. A period that is not known leaves its place hatched and adds nothing, and
 * the drawing says so with the word of the caller (`note`).
 */
import { computed, ref } from 'vue';
import { barOf } from '../../lib/pieces.js';
import { usePointer } from '../charts/pointer.js';
import { known, thinned, wideAs } from '../charts/scale.js';
import { useWidth } from '../charts/width.js';
import { useSays } from './says.js';
import { fillOf } from '../charts/looks.js';

const props = defineProps({
    items: { type: Array, required: true },
    /** The whole, as it was sent. It is written at the head of the way. */
    total: { type: [String, Number], default: null },
    /** The running sum of the time before, one for each period, as it was sent. */
    before: { type: Array, default: () => [] },
    label: { type: String, required: true },
    hue: { type: String, default: 'violet' },
    height: { type: Number, default: 230 },
    kind: { type: String, default: 'money' }, currency: { type: String, default: null }, decimals: { type: Number, default: 0 },
});
const { short, full } = useSays(props);
const host = ref(null);
const width = useWidth(host, 560);
const chosen = ref(null);
const slot = computed(() => width.value / Math.max(1, props.items.length));
const { at, on } = usePointer({ count: () => props.items.length, chosen, to: (i) => props.items[i]?.to ?? null, find: (event, box) => { const i = Math.floor((event.clientX - box.left) / slot.value); return i >= 0 && i < props.items.length ? i : null; } });
const walk = computed(() => { let sum = 0; return props.items.map((one) => { const from = sum; sum += known(one.value) ?? 0; return { ...one, v: known(one.value), from, to: sum }; }); });
const ends = computed(() => { const all = [0, ...walk.value.flatMap(({ from, to }) => [from, to]), ...props.before.map(known).filter((v) => v !== null)]; return [Math.min(...all), Math.max(...all) || 1]; });
const y = (v) => 34 + ((ends.value[1] - v) / (ends.value[1] - ends.value[0] || 1)) * (props.height - 60);
const thick = computed(() => Math.max(3, slot.value - (slot.value > 26 ? 6 : 2)));
const steps = computed(() => walk.value.map((one, i) => {
    const x = slot.value * i + (slot.value - thick.value) / 2;
    const [top, foot] = [Math.min(y(one.from), y(one.to)), Math.max(y(one.from), y(one.to))];
    const tall = one.v === 0 ? 0 : Math.max(3, foot - top);
    const r = Math.min(12, thick.value / 2.6, tall / 2);

    return { ...one, i, x, mid: x + thick.value / 2, top, tall, d: barOf(x, one.v === null ? y(one.from) - 26 : top, thick.value, one.v === null ? 26 : tall, r, r), isLast: i === props.items.length - 1 };
}));
const past = computed(() => { const all = props.before.map(known); return all.some((v) => v === null) || all.length === 0 ? '' : all.map((v, i) => `${i ? 'V' : `M0 ${y(0)}V`}${y(v)}H${slot.value * (i + 1)}`).join(''); });
const written = computed(() => thinned(props.items.map((one) => one.short ?? one.name), width.value));
const told = computed(() => {
    const step = steps.value[at.value ?? steps.value.length - 1];
    if (!step) return null;
    const words = at.value === null ? short(props.total ?? null) : full(step.value);
    const w = wideAs(words, 8) + 24;

    return { ...step, words, w, left: Math.min(width.value - w, Math.max(0, step.mid - w / 2)), up: Math.max(0, step.top - 34) };
});
const said = computed(() => `${props.label}: ${props.items.map((one) => `${one.name} ${full(one.value)}`).join('، ')}${props.total === null ? '' : `. ${full(props.total)}`}`);
</script>

<template>
  <div ref="host" class="climb" :class="`hue-${hue}`" :style="{ '--pace': `${Math.min(34, 420 / Math.max(1, items.length)).toFixed(1)}ms` }">
    <svg class="fits" :width="width" :height="height" role="img" tabindex="0" :aria-label="said" v-on="on">
      <line x1="0" :x2="width" :y1="y(0)" :y2="y(0)" class="climb__floor" />
      <path v-for="step in steps.slice(0, -1)" :key="`w${step.key}`" class="climb__way" :d="`M${step.x + thick} ${y(step.to)}H${step.x + slot}`" />
      <path v-if="past" :d="past" class="climb__before" />
      <g v-for="step in steps" :key="step.key" class="climb__step" :class="{ 'is-quiet': at !== null && at !== step.i, 'is-now': step.isLast, 'is-down': step.v < 0, 'is-ahead': step.isOpen || step.v === null }" :style="{ '--i': step.i }">
        <path v-if="step.v !== 0" :d="step.d" :fill="step.v === null ? 'url(#hatch-plain)' : step.isOpen ? fillOf('hatch', step.v < 0 ? 'coral' : hue) : null" />
      </g>
      <g v-if="told" class="climb__says"><path :d="`M${told.mid - 6} ${told.up + 24}l6 7l6 -7z`" /><rect :x="told.left" :y="told.up" :width="told.w" height="25" rx="12.5" /><text :x="told.left + told.w / 2" :y="told.up + 17">{{ told.words }}</text></g>
      <text v-for="step in steps" v-show="written.has(step.i)" :key="`n${step.key}`" class="climb__name" :class="{ 'is-at': step.i === (at ?? steps.length - 1) }" :x="Math.min(width - 16, Math.max(16, step.mid))" :y="height - 5">{{ step.short ?? step.name }}</text>
    </svg>
  </div>
</template>

<style scoped>
.climb { min-width: 0; }
svg { display: block; direction: ltr; overflow: visible; font-family: var(--face); font-variant-numeric: tabular-nums; touch-action: pan-y; }
.climb__floor { stroke: var(--rest-lit); }
.climb__way { fill: none; stroke: var(--hue); stroke-width: 2; stroke-dasharray: 0.1 5; stroke-linecap: round; }
.climb__before { fill: none; stroke: var(--text-3); stroke-width: 1.6; stroke-dasharray: 5 5; }
.climb__step { transition: opacity var(--time-quick); }
.climb__step path { transform-box: fill-box; transform-origin: 50% 100%; animation: rise var(--time-slow) var(--spring) backwards; animation-delay: calc(var(--i) * var(--pace)); }
.climb__step:not(.is-ahead) path { fill: var(--hue); }
.climb__step.is-down:not(.is-ahead) path { fill: var(--coral-hue); }
.climb__step.is-now:not(.is-ahead, .is-down) path { fill: var(--now-fill); }
.climb__step.is-quiet { opacity: 0.45; }
@keyframes rise { from { opacity: 0; transform: translateY(12px); } }
.climb__says { pointer-events: none; }
.climb__says :is(rect, path) { fill: var(--now); }
.climb__says text { font-size: var(--type-1); font-weight: var(--weight-name); text-anchor: middle; fill: var(--on-now); }
.climb__name { font-size: var(--type-0); text-anchor: middle; fill: var(--text-3); }
.climb__name.is-at { fill: var(--text); font-weight: var(--weight-name); }
</style>
