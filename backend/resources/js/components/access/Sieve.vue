<script setup>
/*
 * Files on their way in, and what looks at each of them. What it found something in falls out and lies beneath it, one bead a file: full
 * while somebody has to decide about it, open afterwards. Where nothing looks, the ring is hatched and nobody can say what went through.
 *
 *     <Sieve state="off | answering | silent" :waiting="1" :decided="4" :words="{ waits, over }" />
 */
import { computed, useId } from 'vue';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ state: { type: String, required: true }, waiting: { type: Number, default: 0 }, decided: { type: Number, default: 0 }, words: { type: Object, default: null } });
const id = useId();
const { locale } = useI18n();
const LANES = [30, 54, 78, 102, 126, 150, 174];
const ways = LANES.map((from, i) => {
    const near = 102 + (i - 3) * 15;

    return { key: i, before: `M0 ${from}C130 ${from} 170 ${near} 262 ${near}`, after: `M398 ${near}C500 ${near} 560 ${102 + (i - 3) * 9} 720 ${102 + (i - 3) * 9}` };
});
/** No more than lie beside one another without touching. */
const beads = computed(() => [...Array.from({ length: Math.min(props.waiting, 14) }, () => 'waits'), ...Array.from({ length: Math.max(0, Math.min(props.decided, 14 - props.waiting)) }, () => 'over')]
    .map((is, i, all) => ({ is, x: 330 + (i % 7 - (Math.min(all.length, 7) - 1) / 2) * 26, y: 236 + Math.floor(i / 7) * 26 })));
</script>

<template>
  <div class="sifts">
  <svg class="sieve" :class="`sieve--${state}`" viewBox="0 0 720 280" aria-hidden="true">
    <defs>
      <linearGradient :id="`${id}-a`" gradientUnits="userSpaceOnUse" x1="0" x2="270" y1="0" y2="0"><stop offset="0" class="from" stop-opacity="0" /><stop offset="0.35" class="from" /><stop offset="1" class="to" /></linearGradient>
      <pattern :id="`${id}-h`" width="10" height="10" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="3" height="10" class="hatch" /></pattern>
    </defs>
    <path v-for="one in ways" :key="`b${one.key}`" :d="one.before" class="run" :stroke="`url(#${id}-a)`" />
    <path v-for="one in ways" :key="`a${one.key}`" :d="one.after" class="run run--after" />
    <path v-if="beads.length" d="M330 172V212" class="fall" />
    <circle cx="330" cy="102" r="60" class="ring" :fill="state === 'off' ? `url(#${id}-h)` : 'none'" />
    <path v-if="state !== 'off'" d="M304 102l18 18 34-36" class="tick" />
    <path v-else d="M314 88a17 17 0 1 1 24 16c-6 3-8 6-8 12m0 12v1" class="tick" />
    <circle v-for="(one, i) in beads" :key="i" :cx="one.x" :cy="one.y" r="9" :class="`bead bead--${one.is}`" />
  </svg>
  <ul v-if="words && beads.length" class="sifts__key">
    <li v-if="waiting"><i class="waits" aria-hidden="true" />{{ words.waits }} <b class="num">{{ formatNumber(waiting, { locale }) }}</b></li>
    <li v-if="decided"><i aria-hidden="true" />{{ words.over }} <b class="num">{{ formatNumber(decided, { locale }) }}</b></li>
  </ul>
  </div>
</template>

<style scoped>
.sieve { display: block; inline-size: 100%; max-inline-size: 760px; block-size: auto; }
html[dir='rtl'] .sieve { transform: scaleX(-1); }
html[dir='rtl'] .tick { transform: scaleX(-1); transform-origin: 330px 102px; }
.from { stop-color: var(--azure-hue); }
.to { stop-color: var(--sky-hue); }
.run, .fall, .tick { fill: none; stroke-width: 3; stroke-linecap: round; stroke-linejoin: round; }
.run--after { stroke: var(--teal-hue); }
.ring { stroke: var(--teal-hue); stroke-width: 10; }
.tick { stroke: var(--text); stroke-width: 8; }
.sieve--off :is(.run--after, .ring) { stroke: var(--text-3); }
.sieve--off .run--after { stroke-dasharray: 3 9; }
.sieve--off .ring { stroke-width: 3; stroke-dasharray: 8 8; }
.hatch { fill: var(--control-lit); }
.sieve--silent .ring { stroke: var(--coral-hue); stroke-dasharray: 60 34; }
.sieve--silent .run--after { stroke: var(--text-3); stroke-dasharray: 3 9; }
.fall { stroke: var(--coral-hue); stroke-dasharray: 2 9; }
.bead--waits { fill: var(--coral-hue); }
.bead--over { fill: none; stroke: var(--text-3); stroke-width: 2.5; }
.sifts { min-width: 0; }
.sifts__key { display: flex; flex-wrap: wrap; justify-content: center; gap: var(--space-1) var(--space-5); max-inline-size: 760px; margin: 0; padding: 0; color: var(--text-2); font-size: var(--type-1); list-style: none; }
.sifts__key li { display: flex; align-items: center; gap: var(--space-2); }
.sifts__key i { inline-size: 12px; block-size: 12px; border: 2px solid var(--text-3); border-radius: var(--corner-pill); }
.sifts__key .waits { border-color: var(--coral-hue); background: var(--coral-hue); }
</style>
