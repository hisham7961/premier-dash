<script setup>
/*
 * What passes from a provider through one account to the company: a thread for each kind of data that was chosen, from where it
 * comes to where it goes. What came whole runs through. What is late or misses days runs on in dots behind the account, what
 * broke off and what is not read ends before it, and what never came is an outline.
 *
 *     <WhatPasses :from="{ name, to }" to="…" :its="health.evidence" />
 */
import { computed, ref, useId } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';
import { useWidth } from '../../charts/width.js';

const props = defineProps({ from: { type: Object, required: true }, to: { type: String, required: true }, /** `evidence` of `GET accounts/{account}/health`. */ its: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key) => t(`enterprise.center.account.passes.${key}`);
const heading = useId();
/** One thread stands for one kind; where there are more than fit, for as many as make them fit, in the order of the key. */
const MOST = 30;
const LOOKS = [['well', 'teal'], ['late', 'amber'], ['with_holes', 'amber'], ['broken', 'coral'], ['halted', 'amber'], ['never', 'graphite']];
const kinds = computed(() => {
    const its = props.its;
    const said = { ...its, never: Math.max(0, its.streams - its.well - its.late - its.with_holes - its.broken - its.halted) };
    return LOOKS.map(([key, hue]) => ({ key, hue, count: said[key] ?? 0 })).filter(({ count }) => count > 0);
});
const each = computed(() => Math.max(1, Math.ceil(kinds.value.reduce((sum, { count }) => sum + count, 0) / MOST)));

const host = ref(null);
const wide = useWidth(host, 760);
const RING = 21;
const count = computed(() => kinds.value.reduce((sum, { count: some }) => sum + Math.ceil(some / each.value), 0));
/** A few threads are cords, many are fine and take more room. */
const HIGH = computed(() => (count.value > 6 ? 132 : 92));
const thick = computed(() => (count.value > 12 ? 3 : count.value > 5 ? 4 : 7));
const threads = computed(() => {
    const all = kinds.value.flatMap(({ key, hue, count }) => Array.from({ length: Math.ceil(count / each.value) }, () => ({ key, hue })));
    const middle = wide.value / 2;
    const reach = Math.min(20, (HIGH.value - 24) / Math.max(1, all.length - 1));
    const close = Math.min(6, (2 * RING - 12) / Math.max(1, all.length - 1));

    return all.map((one, nth) => {
        const off = nth - (all.length - 1) / 2;
        const [far, near] = [HIGH.value / 2 + off * reach, HIGH.value / 2 + off * close];
        const before = `M0 ${far}C${middle * 0.5} ${far} ${middle * 0.55} ${near} ${middle - RING - 10} ${near}`;
        const after = `M${middle + RING + 10} ${near}C${middle * 1.45} ${near} ${middle * 1.5} ${far} ${wide.value} ${far}`;

        return { ...one, nth, before, after, isCut: ['broken', 'halted'].includes(one.key) };
    });
});
const isCut = computed(() => threads.value.length > 0 && threads.value.every((one) => one.isCut));
const n = (value) => formatNumber(value, { locale: locale.value });
</script>

<template>
  <div class="passes">
    <p class="ends"><span><OpenableLink :to="from.to">{{ from.name }}</OpenableLink></span><span><bdi>{{ to }}</bdi></span></p>
    <div ref="host" class="field">
      <svg :viewBox="`0 0 ${wide} ${HIGH}`" :width="wide" :height="HIGH" :style="{ '--thick': thick }" aria-hidden="true">
        <path v-if="threads.length === 0" class="none" :d="`M0 ${HIGH / 2}H${wide / 2 - RING - 10}M${wide / 2 + RING + 10} ${HIGH / 2}H${wide}`" />
        <g v-for="one in threads" :key="one.nth" :class="[`hue-${one.hue}`, `is-${one.key}`]"><path :d="one.before" /><path :d="one.after" class="after" /></g>
        <circle :cx="wide / 2" :cy="HIGH / 2" :r="RING" class="gate" :class="{ 'gate--shut': isCut || threads.length === 0 }" />
        <path v-if="isCut" class="bar" :d="`M${wide / 2 - 8} ${HIGH / 2}h16`" />
        <circle v-else-if="threads.length > 0" :cx="wide / 2" :cy="HIGH / 2" r="6" class="bead" />
      </svg>
    </div>
    <h3 :id="heading" class="heard">{{ word('kinds') }}</h3>
    <ul v-if="kinds.length > 0" class="key" :aria-labelledby="heading">
      <li v-for="one in kinds" :key="one.key" :class="[`hue-${one.hue}`, `is-${one.key}`]"><i aria-hidden="true" /><span>{{ word(one.key) }}</span><b class="num">{{ n(one.count) }}</b></li>
    </ul>
  </div>
</template>

<style scoped>
.passes { display: grid; gap: var(--space-2); min-inline-size: 0; }
.ends { display: flex; justify-content: space-between; gap: var(--space-5); margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.ends > :last-child { text-align: end; }
.field { min-inline-size: 0; overflow: hidden; }
.field svg { display: block; }
/* It passes with the reading: from the provider, where a line begins. */
[dir='rtl'] .field svg { transform: scaleX(-1); }
.field path { fill: none; stroke: var(--hue); stroke-width: var(--thick); stroke-linecap: round; }
.field .is-late .after { stroke-dasharray: 1 14; }
.field .is-with_holes .after { stroke-dasharray: 26 14; }
.field .is-broken .after, .field .is-halted .after, .field .is-never path, .field .none { stroke: color-mix(in srgb, var(--text) 26%, transparent); stroke-width: 2; stroke-dasharray: 5 7; }
.gate { fill: none; stroke: var(--text); stroke-width: 3; }
.gate--shut { stroke-dasharray: 5 6; }
.bead { fill: var(--text); }
.field .bar { stroke: var(--text); }
.key { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); }
.key li { display: flex; align-items: center; gap: var(--space-2); }
.key i { inline-size: 18px; border-block-start: 3px solid var(--hue); border-radius: var(--corner-pill); }
.key .is-late i, .key .is-with_holes i { border-block-start-style: dotted; }
.key .is-never i { border-block-start-style: dashed; }
.key b { font-size: var(--type-3); }
.heard { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
</style>
