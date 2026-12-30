<script setup>
/*
 * So many lines of one paper, each a stroke, by what became of them: `full` came in, `open` would, `empty` did not or was taken
 * back. Under them the name of each part with its figure, which is what is read; the strokes are the picture of it. A long paper
 * has a stroke for several lines, and says for how many. The drawing takes whatever height its piece leaves it.
 *
 *     <Strokes :parts="[{ key, name, n, figure, hue, look }]" :beside="[{ key, name, figure }]" :each-says="(n) => …" />
 *
 * `figure` is null where a part is what is left over and nobody has counted it; `beside` are counts that are no lines of the paper.
 * With no part at all nobody has looked, and the whole is hatched.
 */
import { computed, ref } from 'vue';
import { fillOf } from '../charts/looks.js';
import { useI18n } from '../../i18n/index.js';
import { useWidth } from '../charts/width.js';

const props = defineProps({
    parts: { type: Array, required: true },
    beside: { type: Array, default: () => [] },
    eachSays: { type: Function, required: true },
});
const { locale } = useI18n();
const host = ref(null);
const width = useWidth(host, 800);
const near = ref(null);
const all = computed(() => props.parts.reduce((sum, { n }) => sum + n, 0));
/** How many lines one stroke stands for: as few as leave each at least nine wide. */
const each = computed(() => { const most = Math.max(12, Math.floor(width.value / 9)); for (let ten = 1; ; ten *= 10) for (const one of [1, 2, 5]) if (all.value / (one * ten) <= most) return one * ten; });
const strokes = computed(() => {
    const found = props.parts.flatMap((part) => Array.from({ length: Math.max(1, Math.round(part.n / each.value)) }, () => part));
    const pitch = 100 / found.length, wide = pitch * (found.length > 24 ? 0.62 : 0.86);

    return found.map((part, i) => ({ i, part, x: locale.value === 'ar' ? 100 - i * pitch - wide : i * pitch, wide }));
});
const told = computed(() => [...props.parts, ...props.beside]);
</script>

<template>
  <div ref="host" class="strokes">
    <svg width="100%" height="100%" aria-hidden="true" @pointerleave="near = null">
      <rect v-if="strokes.length === 0" width="100%" height="100%" rx="16" fill="url(#hatch-plain)" />
      <g v-for="one in strokes" :key="one.i" :class="[`hue-${one.part.hue}`, { 'steps-back': near && near !== one.part.key }]" @pointerenter="near = one.part.key">
        <rect :x="`${one.x}%`" y="0" :width="`${one.wide}%`" height="100%" :rx="strokes.length > 24 ? 4 : 12" :class="`is-${one.part.look}`" :fill="one.part.look === 'open' ? fillOf('hatch', one.part.hue) : null" />
      </g>
    </svg>
  </div>
  <dl v-if="told.length > 0" class="key">
    <div v-for="one in told" :key="one.key" :class="`hue-${one.hue ?? 'graphite'}`" @pointerenter="near = one.look ? one.key : null" @pointerleave="near = null">
      <dt><svg v-if="one.look" width="12" height="16" aria-hidden="true"><rect x="1" y="1" width="10" height="14" rx="3" :class="`is-${one.look}`" :fill="one.look === 'open' ? fillOf('hatch', one.hue) : null" /></svg>{{ one.name }}</dt>
      <dd v-if="one.figure !== null">{{ one.figure }}</dd>
    </div>
  </dl>
  <p v-if="each > 1" class="each">{{ eachSays(each) }}</p>
</template>

<style scoped>
.strokes.strokes { flex: 1 1 112px; display: grid; min-block-size: 112px; max-block-size: 240px; margin-block-start: var(--space-6); }
.strokes svg { display: block; overflow: visible; min-block-size: 0; }
.strokes g { transition: opacity var(--time-quick); }
.steps-back { opacity: .4; }
rect.is-full { fill: var(--hue); }
.hue-graphite rect.is-full { fill: var(--text-3); }
rect.is-empty { fill: none; stroke: var(--hue); stroke-width: 1.5; stroke-dasharray: 4 4; }
.hue-graphite rect.is-empty { stroke: var(--text-3); }
.key { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin: var(--space-4) 0 0; font-size: var(--type-1); }
.key div { display: flex; align-items: center; gap: var(--space-2); }
.key dt { display: flex; align-items: center; gap: var(--space-2); color: var(--text-2); }
.key dd { margin: 0; font-size: var(--type-3); font-weight: var(--weight-lead); font-variant-numeric: tabular-nums; }
.each { margin: var(--space-3) 0 0; font-size: var(--type-1); color: var(--text-3); }
@media (max-width: 640px) { .key { display: grid; gap: var(--space-2); } .key div { justify-content: space-between; } }
</style>
