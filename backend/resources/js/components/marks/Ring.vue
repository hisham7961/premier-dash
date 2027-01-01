<script setup>
/*
 * A whole and its parts, as a ring of loose round pieces. `parts`: { key, name, value, hue, open } — `open` is hatched: a part
 * nobody named, or one that is an estimate. What stands in the middle is the slot, or the part under the pointer.
 */
import { computed, ref } from 'vue';
import { ringPart } from '../../lib/pieces.js';
import { formatPercent } from '../../lib/money.js';
import { comma } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';
import { fillOf } from '../charts/looks.js';

const props = defineProps({
    parts: { type: Array, required: true },
    label: { type: String, required: true },
    size: { type: Number, default: 210 },
    thick: { type: Number, default: 38 },
});
const near = defineModel('near', { type: String, default: null });
const { locale } = useI18n();
const sum = computed(() => props.parts.reduce((all, { value }) => all + Math.max(0, Number(value)), 0) || 1);
const drawn = computed(() => {
    let from = 0;

    return props.parts.filter(({ value }) => Number(value) > 0).map((one, i) => {
        const share = Number(one.value) / sum.value, at = from;
        from += share;

        return { ...one, i, share, d: ringPart(props.size / 2, props.size / 2, props.size / 2 - 3, props.size / 2 - 3 - props.thick, at, Math.min(from, at + 0.9999), 9, 4) };
    });
});
const told = computed(() => drawn.value.find(({ key }) => key === near.value) ?? null);
/** The parts one after the other by the arrow keys. */
function step(by) { const all = drawn.value; if (all.length === 0) return; const found = all.findIndex(({ key }) => key === near.value); const next = found < 0 ? 0 : found + (locale.value === 'ar' ? by : -by); near.value = all[(next + all.length) % all.length].key; }
const percent = (share) => formatPercent(String(share * 100), { locale: locale.value, decimals: 1 });
const said = computed(() => `${props.label}: ${drawn.value.map((one) => `${one.name} ${percent(one.share)}`).join(comma(locale.value))}`);
</script>

<template>
  <div class="whole" :style="{ inlineSize: `${size}px`, blockSize: `${size}px` }">
    <svg :width="size" :height="size" role="img" tabindex="0" :aria-label="said" @pointerleave="near = null" @keydown.arrow-left.prevent="step(1)" @keydown.arrow-right.prevent="step(-1)" @keydown.esc="near = null" @blur="near = null">
      <path v-for="one in drawn" :key="one.key" :d="one.d" :fill="one.open ? fillOf('hatch', one.hue ?? 'plain') : one.hue ? fillOf('hue', one.hue) : 'var(--rest-lit)'" class="ring__part" :class="{ 'ring__part--quiet': told && told.key !== one.key }" :style="{ '--i': one.i }" @pointerenter="near = one.key" />
    </svg>
    <div class="ring__middle"><template v-if="told"><b>{{ percent(told.share) }}</b><span>{{ told.name }}</span><small v-if="told.say" class="num">{{ told.say }}</small></template><slot v-else /></div>
  </div>
</template>

<style scoped>
.whole { position: relative; flex: none; }
svg { display: block; }
.ring__part { transform-origin: 50% 50%; animation: turn var(--time-slow) var(--spring) backwards; animation-delay: calc(var(--i) * 45ms); transition: opacity var(--time-quick); }
.ring__part--quiet { opacity: 0.35; }
@keyframes turn { from { opacity: 0; transform: rotate(-50deg) scale(0.92); } }
.ring__middle { position: absolute; inset: 24%; display: grid; place-content: center; justify-items: center; text-align: center; pointer-events: none; }
.ring__middle :deep(b) { font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-figure); direction: ltr; }
.ring__middle :deep(span) { font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-3); }
</style>
