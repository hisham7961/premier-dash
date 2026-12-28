<script setup>
/*
 * Thick columns with caps: one a period, in the hue of the matter, the lit one in lime with water in it. A second row stands beneath the
 * line where the matter has two sides (`under`). A column that has not happened, or not whole, is hatched.
 *
 *     <Pillars :items="[{ key, name, short, value, under, isOpen }]" hue="teal" under-hue="gold" :say="(value) => '1.2M'" />
 */
import { computed, ref } from 'vue';
import { known } from '../charts/scale.js';
import { usePointer } from '../charts/pointer.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    label: { type: String, required: true },
    items: { type: Array, required: true },
    hue: { type: String, default: 'teal' },
    underHue: { type: String, default: null },
    height: { type: Number, default: 110 },
    say: { type: Function, required: true },
    /** The key of the one that is lit while nobody points. */
    lit: { type: String, default: null },
    /** A line across all of them. */
    line: { type: Number, default: null },
    gap: { type: Number, default: 5 },
});
const { locale } = useI18n();
const chosen = ref(null);
const top = computed(() => Math.max(1e-9, props.line ?? 0, ...props.items.map((one) => known(one.value) ?? 0)));
const deep = computed(() => (props.underHue ? Math.max(0, ...props.items.map((one) => known(one.under) ?? 0)) : 0));
const whole = computed(() => top.value + deep.value);
const isRtl = computed(() => locale.value === 'ar');
const { at, on } = usePointer({
    count: () => props.items.length, chosen, mirrored: () => isRtl.value,
    find: (event, box) => { const share = (event.clientX - box.left) / box.width; return Math.min(props.items.length - 1, Math.max(0, Math.floor((isRtl.value ? 1 - share : share) * props.items.length))); },
});
const shown = computed(() => at.value ?? Math.max(0, props.items.findIndex((one) => one.key === props.lit)));
const high = (value) => `${(Math.max(0, known(value) ?? 0) / whole.value) * 100}%`;
const one = computed(() => props.items[shown.value] ?? null);
const style = computed(() => ({ '--a': `var(--${props.hue}-a)`, '--b': `var(--${props.hue}-b)`, '--c': `var(--${props.underHue ?? props.hue}-a)`, '--d': `var(--${props.underHue ?? props.hue}-b)`, '--gap': `${props.gap}px` }));
</script>

<template>
  <div class="pil" :style="style">
    <p v-if="one" class="pil__say"><span>{{ one.name }}</span><strong class="num">{{ say(one.value) }}</strong><strong v-if="underHue" class="num pil__second">{{ say(one.under) }}</strong></p>
    <div class="pil__row" :style="{ blockSize: `${height}px` }" role="img" tabindex="0" :aria-label="`${label}. ${items.map((i) => `${i.name}: ${say(i.value)}${underHue ? `, ${say(i.under)}` : ''}`).join('. ')}`" v-on="on">
      <i v-if="line !== null" class="pil__line" :style="{ insetBlockEnd: `calc(${(deep / whole) * 100}% + ${(line / whole) * 100}%)` }" />
      <span v-for="(item, n) in items" :key="item.key" class="pil__col" :class="{ 'is-lit': n === shown, 'is-open': item.isOpen, 'is-not': known(item.value) === null }" :style="{ '--n': n }">
        <i class="pil__up" :style="{ blockSize: high(item.value), insetBlockEnd: `${(deep / whole) * 100}%` }" />
        <i v-if="underHue" class="pil__down" :style="{ blockSize: high(item.under), insetBlockStart: `calc(${(top / whole) * 100}% + 2px)` }" />
      </span>
    </div>
    <div class="pil__names" aria-hidden="true"><span v-for="(item, n) in items" :key="item.key" :class="{ 'is-lit': n === shown }">{{ item.short }}</span></div>
  </div>
</template>

<style scoped>
.pil { min-width: 0; }
.pil__say { display: flex; align-items: baseline; gap: 8px; margin: 0 0 6px; font-size: var(--type-0); color: var(--text-3); white-space: nowrap; }
.pil__say strong { color: var(--text); font-size: var(--type-1); }
.pil__say .pil__second::before { content: ''; display: inline-block; inline-size: 8px; block-size: 8px; margin-inline-end: 5px; border-radius: 3px; background: var(--d); }
.pil__row { position: relative; display: flex; gap: var(--gap); cursor: crosshair; border-radius: 8px; }
.pil__col { position: relative; flex: 1 1 0; min-width: 0; border-radius: 8px; background: linear-gradient(180deg, transparent, color-mix(in srgb, var(--b) 9%, transparent)); }
.pil__up, .pil__down { position: absolute; inset-inline: 0; min-block-size: 3px; background: linear-gradient(180deg, var(--a), var(--b)); }
.pil__up { border-radius: 8px 8px 3px 3px; box-shadow: inset 0 3px 0 -1px var(--shine); transform-origin: bottom; }
.pil__down { border-radius: 3px 3px 8px 8px; background: linear-gradient(180deg, var(--c), var(--d)); transform-origin: top; }
.is-lit > .pil__up { background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='26' height='8'%3E%3Cpath d='M0 4C6.5 0 6.5 0 13 4S19.500 8 26 4' fill='none' stroke='%2304222a' stroke-opacity='.34' stroke-width='1.5'/%3E%3C/svg%3E"), linear-gradient(180deg, var(--lime-a), var(--lime-b)); }
.is-open > .pil__up { background: repeating-linear-gradient(135deg, var(--b) 0 2px, color-mix(in srgb, var(--b) 16%, transparent) 2px 7px); box-shadow: inset 0 0 0 1.5px var(--b); }
.is-open.is-lit > .pil__up { background: repeating-linear-gradient(135deg, var(--lime-b) 0 2.500px, color-mix(in srgb, var(--lime-b) 26%, transparent) 2.500px 7px); box-shadow: inset 0 0 0 1.500px var(--lime-b); }
.is-not > .pil__up { block-size: 100%; opacity: 0.3; background: repeating-linear-gradient(135deg, var(--hatch) 0 1.500px, transparent 1.500px 7px); box-shadow: none; }
.pil__line { position: absolute; inset-inline: 0; z-index: 1; border-block-start: 1.500px dashed var(--text-3); }
.pil__names { display: flex; gap: var(--gap); margin-block-start: 5px; font-size: 11px; line-height: 1.3; color: var(--text-3); }
.pil__names span { flex: 1 1 0; min-width: 0; text-align: center; white-space: nowrap; }
.pil__names .is-lit { color: var(--text); font-weight: 600; }
@media (prefers-reduced-motion: no-preference) { .pil__up, .pil__down { animation: mark-rise 0.6s cubic-bezier(0.2, 0.9, 0.3, 1) calc(var(--n) * 34ms + 120ms) both; } }
</style>
