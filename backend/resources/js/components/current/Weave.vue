<script setup>
/*
 * Threads from where a matter was asked about to how it stands: one thread a matter, all of one thickness, so a bundle is as thick as there are
 * matters in it. A thread has the hue of how its matter stands from end to end; the questions are told by their words and their place. What
 * nothing is known of is a broken thread. Pointing at a matter, or coming to it by the keyboard, lights its thread. A narrow place has no
 * room for threads: there the states stand under one another, each a block a matter, and open the matters they hold.
 *
 *     <Weave :label :groups="[{ key, name, rows: [{ key, name, held, unit, to, state, says }] }]" :states="[{ key, name, hue, isUnsure }]" />
 */
import { computed, ref } from 'vue';
import { turned } from '../marks/words.js';
import { useWidth } from '../charts/width.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ label: { type: String, required: true }, groups: { type: Array, required: true }, states: { type: Array, required: true }, row: { type: Number, default: 17.6 }, gap: { type: Number, default: 13 }, names: { type: Number, default: 236 }, asks: { type: Number, default: 118 }, end: { type: Number, default: 128 } });
const { locale } = useI18n();
const opens = useOpenable();
const host = ref(null);
const width = useWidth(host, 850);
const near = ref(null);
const nearState = ref(null);
const isRtl = computed(() => locale.value === 'ar');
const r = (value) => Number(value.toFixed(1));

/** In a narrow place what was asked stands over its rows, and the names give way to the threads. */
const slim = computed(() => width.value < 760);
const isListed = computed(() => width.value < 560);
const listed = computed(() => props.states.map((state) => ({ ...state, held: props.groups.flatMap((group) => group.rows.filter((one) => one.state === state.key).map((one) => ({ ...one, asks: group.name }))) })).filter(({ held }) => held.length > 0));
const asks = computed(() => (slim.value ? 14 : props.asks));
const names = computed(() => (slim.value ? Math.min(props.names, width.value * 0.44) : props.names));
const end = computed(() => (slim.value ? 78 : props.end));
const head = computed(() => (slim.value ? 28 : 0));
/** A row is as tall as its name turned over the lines it needs; under a finger never lower than a finger's breadth of two rows. */
const tallOf = (one) => Math.max(slim.value ? 23 : props.row, (turned(one.name, names.value - 20 - String(one.held ?? '').length * 8 - String(one.unit ?? '').length * 6, { each: 6.3, most: 4 })?.length ?? 2) * 13 + 7);
const woven = computed(() => {
    const order = new Map(props.states.map(({ key }, n) => [key, n]));
    let y = 0;
    const groups = props.groups.filter(({ rows }) => rows.length > 0).map((group) => {
        y += head.value;
        const top = y;
        const rows = [...group.rows].sort((a, b) => (order.get(a.state) ?? 9) - (order.get(b.state) ?? 9)).map((one) => { const tall = tallOf(one); const at = { ...one, group: group.key, tall, y: y + tall / 2 }; y += tall; return at; });
        const height = y - top;
        y += props.gap;

        return { ...group, top, height, rows };
    });
    const height = Math.max(1, y - props.gap);
    const threads = groups.flatMap(({ rows }) => rows);
    const thick = slim.value ? 8 : 11;
    const states = props.states.map((state) => ({ ...state, held: threads.filter((one) => one.state === state.key) })).filter(({ held }) => held.length > 0);
    const room = states.map(({ held }) => Math.max(held.length * thick, 46));
    const between = states.length > 1 ? Math.max(6, (height - head.value - room.reduce((a, b) => a + b, 0)) / (states.length - 1)) : 0;
    let at = head.value;
    const [xa, xb] = [names.value + asks.value + 14, width.value - end.value - 14];
    const m = (xb - xa) * 0.52;
    const gates = states.map((state, n) => {
        const top = at + (room[n] - state.held.length * thick) / 2;
        at += room[n] + between;

        return { ...state, top, height: state.held.length * thick, mid: top + (state.held.length * thick) / 2 };
    });
    const paths = gates.flatMap((gate) => gate.held.map((one, n) => { const ye = gate.top + n * thick + thick / 2; return { ...one, gate, d: `M${xa} ${r(one.y)}C${r(xa + m)} ${r(one.y)} ${r(xb - m)} ${r(ye)} ${xb} ${r(ye)}` }; }));

    return { groups, gates, paths, height, xa, xb, thick };
});
const lit = computed(() => woven.value.paths.find(({ key }) => key === near.value) ?? null);
const quiet = (one) => (near.value !== null ? one.key !== near.value : nearState.value !== null && one.state !== nearState.value);
</script>

<template>
  <div ref="host">
  <figure v-if="isListed" class="weave weave--listed" :aria-label="label">
    <details v-for="(state, n) in listed" :key="state.key" :open="n === 0" :style="{ '--of': `var(--${state.hue}-hue)`, '--ink-of': `var(--${state.hue}-ink)` }">
      <summary><b class="num">{{ state.held.length }}</b><span>{{ state.name }}</span><span class="weave__pills" aria-hidden="true"><i v-for="one in state.held" :key="one.key" :class="{ 'is-none': state.isUnsure }" /></span></summary>
      <ul>
        <li v-for="one in state.held" :key="one.key"><component :is="opens(one.to) ? 'router-link' : 'span'" :to="opens(one.to) ?? undefined">{{ one.name }}</component><span v-if="one.held !== null" class="weave__held"><b class="num">{{ one.held }}</b>{{ one.unit ? ` ${one.unit}` : '' }}</span><small>{{ one.asks }}</small></li>
      </ul>
    </details>
  </figure>
  <figure v-else :class="{ 'weave--slim': slim }" class="weave" :style="{ blockSize: `${woven.height}px` }" :aria-label="label" @pointerleave="near = null; nearState = null">
    <svg class="fits" :width="width" :height="woven.height" :viewBox="`0 0 ${width} ${woven.height}`" aria-hidden="true">
      <g :transform="isRtl ? `translate(${width} 0) scale(-1 1)` : null">
        <g v-for="(one, n) in woven.paths" :key="one.key" class="weave__thread" :class="{ 'is-quiet': quiet(one), 'is-lit': one.key === near }" :style="{ '--n': n }" @pointerenter="near = one.key">
          <path :d="one.d" :stroke="`var(--${one.gate.hue}-hue)`" :stroke-width="woven.thick - (slim ? 1.5 : 2.5)" :stroke-dasharray="one.gate.isUnsure ? '3 5' : null" />
        </g>
        <rect v-for="group in woven.groups" :key="group.key" :x="asks - 6" :y="group.top" width="5" :height="group.height" rx="2.5" class="weave__asked" />
        <rect v-for="gate in woven.gates" :key="gate.key" :x="woven.xb + 4" :y="gate.top" width="10" :height="gate.height" rx="5" :style="{ fill: gate.isUnsure ? 'url(#hatch-plain)' : `var(--${gate.hue}-hue)` }" />
      </g>
    </svg>
    <section v-for="group in woven.groups" :key="group.key" class="weave__group">
      <h3 class="weave__ask" :style="slim ? { inlineSize: '100%', insetBlockStart: `${group.top - 15}px` } : { inlineSize: `${asks - 16}px`, insetBlockStart: `${group.top + group.height / 2}px` }">{{ group.name }}</h3>
      <ul>
        <li v-for="one in group.rows" :key="one.key" class="weave__name" :class="{ 'is-quiet': quiet(one), 'is-lit': one.key === near }" :style="{ insetInlineStart: `${asks + 8}px`, inlineSize: `${names - 6}px`, blockSize: `${one.tall}px`, insetBlockStart: `${one.y - one.tall / 2}px` }" @pointerenter="near = one.key">
          <component :is="opens(one.to) ? 'router-link' : 'span'" :to="opens(one.to) ?? undefined" :title="one.says" @focus="near = one.key">{{ one.name }}</component>
          <span v-if="one.held !== null" class="weave__held"><b class="num">{{ one.held }}</b>{{ one.unit ? ` ${one.unit}` : '' }}</span>
          <span class="sr-only">{{ states.find(({ key }) => key === one.state)?.name }}. {{ one.says }}</span>
        </li>
      </ul>
    </section>
    <span v-for="gate in woven.gates" :key="gate.key" class="weave__gate" :style="{ inlineSize: `${end - 12}px`, insetBlockStart: `${gate.mid}px`, '--of': `var(--${gate.hue}-ink)` }" @pointerenter="near = null; nearState = gate.key"><b class="num">{{ gate.held.length }}</b><span>{{ gate.name }}</span></span>
    <p v-if="lit" class="weave__says mk-says" :style="{ insetBlockStart: `${Math.min(woven.height - 30, Math.max(18, lit.y))}px`, insetInlineStart: `${woven.xa + 26}px`, maxInlineSize: `${woven.xb - woven.xa - 60}px` }">{{ lit.says }}</p>
  </figure>
  </div>
</template>

<style scoped>
.weave { position: relative; margin: 0; }
.weave--listed { display: grid; gap: var(--space-2); }
.weave summary { display: grid; grid-template-columns: 2.6em 5.5em minmax(0, 1fr) auto; align-items: center; gap: var(--space-1); min-block-size: 44px; font-size: var(--type-1); cursor: pointer; list-style: none; }
.weave summary::before { display: none; }
.weave summary::after { content: ''; position: static; inline-size: 8px; block-size: 8px; margin-inline: auto 6px; border-inline-end: 1.8px solid var(--text-3); border-block-end: 1.8px solid var(--text-3); rotate: 45deg; }
.weave [open] > summary::after { rotate: 225deg; }
.weave summary:dir(rtl)::after { rotate: -45deg; }
.weave [open] > summary:dir(rtl)::after { rotate: 135deg; }
.weave__pills { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.weave summary b { font-size: var(--type-4); line-height: var(--leading-tight); color: var(--ink-of); }
.weave summary > span { min-inline-size: 0; font-weight: var(--weight-name); }
.weave summary i { inline-size: 11px; block-size: 22px; border-radius: var(--corner-mark); background: var(--of); }
.weave summary i.is-none { background: repeating-linear-gradient(135deg, var(--hatch) 0 1.5px, transparent 1.5px 5px); }
.weave--listed li { position: relative; display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 var(--space-3); padding: var(--space-2) var(--space-4); font-size: var(--type-1); line-height: var(--leading-head); }
.weave--listed li::before { content: ''; position: absolute; inset-inline-start: 0; inset-block: 10px; inline-size: 4px; border-radius: 2px; background: var(--of); }
.weave--listed li :is(a, span) { color: var(--text); }
.weave--listed li a { text-decoration: none; }
.weave--listed li a { position: static; }
.weave--listed li a::after { content: ''; position: absolute; inset: 0; }
.weave--listed small { grid-column: 1 / -1; font-size: var(--type-0); color: var(--text-3); }
.weave__asked { fill: var(--rest-lit); }
.weave__held { flex: none; font-size: var(--type-0); color: var(--text-2); white-space: nowrap; }
.weave > svg { position: absolute; inset: 0; display: block; overflow: visible; }
.weave__thread { transition: opacity var(--time-base) var(--spring); }
.weave__thread path { fill: none; stroke-linecap: round; }
.weave__thread.is-quiet { opacity: 0.13; }
.weave ul { margin: 0; padding: 0; list-style: none; }
.weave__ask { position: absolute; inset-inline-start: 0; margin: 0; translate: 0 -50%; font-size: var(--type-1); line-height: var(--leading-head); font-weight: var(--weight-name); }
.weave--slim .weave__gate b { font-size: var(--type-4); }
.weave__name { position: absolute; display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); font-size: var(--type-0); line-height: var(--leading-tight); color: var(--text-2); }
.weave__name > :first-child { padding-block: 2px; color: inherit; text-decoration: none; }
.weave__name:is(:hover, .is-lit) { color: var(--text); }
.weave__name.is-lit a { text-decoration: underline; text-underline-offset: 3px; }
.weave__name b { font-size: var(--type-1); color: var(--text); }
.weave__name.is-quiet, .weave__name.is-quiet b { color: var(--text-3); }
.weave__gate { position: absolute; inset-inline-end: 0; display: grid; translate: 0 -50%; font-size: var(--type-1); line-height: var(--leading-tight); color: var(--text-2); cursor: default; }
.weave__gate b { font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-figure); color: var(--of); text-align: start; justify-self: start; }
/* A name of two lines: Arabic hangs further under its line than the figure over it does. */
.weave__gate > span { line-height: var(--leading-body); }
.weave__says { position: absolute; z-index: 2; inline-size: max-content; margin: 0; translate: 0 -50%; }
@media (prefers-reduced-motion: no-preference) { .weave__thread { animation: weave-in var(--time-slow) cubic-bezier(0.3, 0.1, 0.2, 1) calc(var(--n) * var(--time-quick)) backwards; } }
@keyframes weave-in { from { clip-path: inset(-20px 100% -20px 0); } to { clip-path: inset(-20px -20px -20px -20px); } }
</style>
