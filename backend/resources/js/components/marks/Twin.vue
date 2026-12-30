<script setup>
/*
 * What each brought and how much of it was left: the outer bar is the first figure, the solid one inside it the second, on one
 * scale, and the share between them in words. Up to seven stand beside each other; in a narrow place, or with more, they lie.
 *
 *     <Twin :items="[{ key, name, first, second, share, to }]" :names="['Sales', 'Profit']" hue="violet" inner="azure" currency="KWD" :label="…" />
 *
 * `lying` lays them down whatever the room, for two or three in a wide place.
 *
 * `share` is written as it was sent. A second figure that is not known leaves the bar hatched, and a loss is a coral cap at the foot.
 */
import { computed, ref } from 'vue';
import { useOpening } from '../charts/pointer.js';
import { known } from '../charts/scale.js';
import { useWidth } from '../charts/width.js';
import { useSays } from './says.js';

const props = defineProps({
    items: { type: Array, required: true }, names: { type: Array, required: true }, label: { type: String, required: true },
    hue: { type: String, default: 'violet' }, inner: { type: String, default: 'azure' }, height: { type: Number, default: 170 },
    kind: { type: String, default: 'money' }, currency: { type: String, default: null }, decimals: { type: Number, default: 0 },
    /** They lie whatever the room: for a few in a wide place, where standing bars would be far apart. */
    lying: Boolean,
});
const { short, full } = useSays(props);
const { opens } = useOpening();
const host = ref(null);
const width = useWidth(host, 480);
const near = ref(null);
const lies = computed(() => props.lying || props.items.length > 7 || width.value / Math.max(1, props.items.length) < 78);
const most = computed(() => Math.max(1e-9, ...props.items.map(({ first }) => known(first) ?? 0)));
const part = (value) => `${Math.max(known(value) ? 1.5 : 0, ((known(value) ?? 0) / most.value) * 100)}%`;
const inside = (one) => { const [a, b] = [known(one.first), known(one.second)]; return !a || b === null ? '0%' : `${Math.min(100, Math.max(b < 0 ? 4 : 0, (b / a) * 100))}%`; };
</script>

<template>
  <div ref="host" class="twin" :class="{ 'twin--lies': lies, 'twin--row': lies && width >= 640 }" :style="{ '--outer': `var(--${hue}-hue)`, '--inner': `var(--${inner}-hue)`, '--tall': `${height}px` }" role="group" :aria-label="label">
    <p class="twin__key"><span><i />{{ names[0] }}</span><span><i class="is-inner" />{{ names[1] }}</span></p>
    <ul>
      <li v-for="(one, n) in items" :key="one.key" :class="{ 'is-quiet': near !== null && near !== one.key }" :style="{ '--n': n }" @pointerenter="near = one.key" @pointerleave="near = null">
        <component :is="opens(one.to) ? 'router-link' : 'span'" :to="opens(one.to) ?? undefined" class="twin__one" @focus="near = one.key" @blur="near = null">
          <span class="twin__name" dir="auto">{{ one.name }}</span>
          <span class="twin__field" aria-hidden="true"><span class="twin__bar" :class="{ 'is-none': known(one.first) === null }" :style="{ '--part': part(one.first) }"><b><span class="num">{{ short(one.first) }}</span></b><i :class="{ 'is-loss': known(one.second) < 0, 'is-none': known(one.second) === null }" :style="{ '--part': known(one.second) === null ? '100%' : inside(one) }" /></span></span>
          <span class="twin__share num">{{ one.share ?? '–' }}</span>
          <span class="sr-only">{{ names[0] }}: {{ full(one.first) }}. {{ names[1] }}: {{ full(one.second) }}</span>
        </component>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.twin { min-width: 0; }
.twin ul { display: flex; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.twin li { flex: 1 1 0; min-width: 0; }
.twin__one { display: grid; justify-items: center; gap: var(--space-1); color: var(--text); text-align: center; text-decoration: none; }
.twin__key { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); margin: 0 0 var(--space-3); font-size: var(--type-0); color: var(--text-2); }
/* A sign and its name stay together where the line breaks. */
.twin__key span { display: inline-flex; align-items: center; gap: var(--space-2); }
.twin__key i { inline-size: 12px; block-size: 12px; border-radius: 4.5px; background: color-mix(in oklab, var(--outer) 42%, var(--fill-b)); }
.twin__key i { flex: none; }
.twin__key i.is-inner { background: var(--inner); }
.twin__field { display: flex; align-items: flex-end; justify-content: center; inline-size: 100%; block-size: var(--tall); padding-block-start: var(--space-5); }
.twin__bar { position: relative; inline-size: min(100%, 84px); block-size: var(--part); min-block-size: 6px; border-radius: var(--corner-small) var(--corner-small) var(--corner-mark) var(--corner-mark); background: color-mix(in oklab, var(--outer) 42%, var(--fill-b)); transform-origin: 50% 100%; animation: twin-up var(--time-slow) var(--spring) calc(var(--n) * var(--time-quick)) backwards; }
.twin__bar b { position: absolute; inset-block-end: calc(100% + 4px); inset-inline: -10px; text-align: center; font-size: var(--type-1); font-weight: var(--weight-name); }
.twin__bar i { position: absolute; inset-inline: 0; inset-block-end: 0; block-size: var(--part); border-radius: var(--corner-small) var(--corner-small) var(--corner-mark) var(--corner-mark); background: var(--inner); }
.twin__bar i.is-loss { background: var(--coral-hue); }
/* The bar steps back, its words stay to be read. */
.twin .is-quiet .twin__bar { background: color-mix(in oklab, var(--outer) 18%, var(--fill-b)); }
.twin .is-quiet .twin__bar i { opacity: 0.45; }
.twin .is-quiet .twin__one { color: var(--text-2); }
:is(.twin__bar, .twin__bar i).is-none { background: repeating-linear-gradient(135deg, var(--hatch) 0 2px, transparent 2px 7px); }
.twin__bar.is-none { block-size: 100%; }
.twin__name { order: 2; text-align: center; min-block-size: 2.7em; font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-2); overflow-wrap: anywhere; }
.twin__share { order: 1; font-size: var(--type-1); font-weight: var(--weight-name); }
.twin__one:is(a):hover .twin__name { text-decoration: underline; text-underline-offset: 3px; }
@keyframes twin-up { from { transform: scaleY(0.04); } }
/* Lying: the name over its bar, the share at the end of the line. */
.twin--lies ul { display: grid; gap: var(--space-3); }
.twin--lies .twin__one { grid-template-columns: minmax(0, 1fr) auto; justify-items: stretch; gap: var(--space-1) var(--space-2); text-align: start; }
.twin--lies .twin__name { order: 0; direction: inherit; text-align: start !important; min-block-size: 0; font-size: var(--type-1); color: var(--text); }
.twin--lies .twin__share { order: 0; }
.twin--lies .twin__field { order: 3; grid-column: 1 / -1; align-items: stretch; justify-content: flex-start; block-size: 22px; padding: 0 58px 0 0; }
.twin--lies .twin__field:dir(rtl) { padding: 0 0 0 58px; }
.twin--lies .twin__bar { inline-size: var(--part); block-size: 100%; border-radius: var(--corner-small); animation-name: twin-along; }
.twin--lies .twin__bar.is-none { inline-size: 100%; }
.twin--lies .twin__bar b { inset-block: 0; inset-inline: calc(100% + 8px) auto; line-height: var(--leading-body); }
.twin--lies .twin__bar i { inset-block: 0; inset-inline: 0 auto; block-size: auto; inline-size: var(--part); border-radius: var(--corner-small); }
@keyframes twin-along { from { opacity: 0; } }
/* Lying in a wide place: the name stands before its bar and the share after it, all in one line. */
.twin--row .twin__one { grid-template-columns: minmax(120px, 240px) minmax(0, 1fr) minmax(56px, auto); align-items: center; gap: var(--space-3); }
.twin--row .twin__field { order: 0; grid-column: auto; block-size: 26px; }
.twin--row .twin__share { text-align: end; }
</style>
