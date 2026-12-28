<script setup>
/*
 * What has to be true, one after the other, before something works: a stream goes through a gate for each. It stops at the first that is
 * shut, and what comes after it is only drawn as a way that would be there.
 *
 *     <WayThrough :gates="[{ key, on, says, when? }]" :arrived="ready" />
 */
import { computed, useId } from 'vue';
import UiIcon from '../UiIcon.vue';

const props = defineProps({ gates: { type: Array, required: true }, arrived: { type: Boolean, default: false } });
const id = useId();
const [WIDE, HIGH, THREADS] = [900, 180, 7];
const at = (i) => ((i + 0.5) / props.gates.length) * WIDE;
/** The first that is shut, or how many there are where none is. */
const shut = computed(() => { const i = props.gates.findIndex((gate) => !gate.on); return i < 0 ? props.gates.length : i; });

const lane = (i, spread) => HIGH / 2 + (i - (THREADS - 1) / 2) * spread;
/** Wide where it begins, narrow in a gate, a little wider between two. */
const threads = computed(() => Array.from({ length: THREADS }, (_, i) => {
    let d = `M0 ${lane(i, 21).toFixed(1)}`;
    let from = [0, lane(i, 21)];
    const goTo = (x, y) => {
        const half = (from[0] + x) / 2;
        d += `C${half.toFixed(1)} ${from[1].toFixed(1)} ${half.toFixed(1)} ${y.toFixed(1)} ${x.toFixed(1)} ${y.toFixed(1)}`;
        from = [x, y];
    };
    for (let gate = 0; gate < shut.value; gate += 1) {
        goTo(at(gate), lane(i, 6));
        if (gate + 1 < props.gates.length && gate + 1 !== shut.value) goTo((at(gate) + at(gate + 1)) / 2, lane(i, 9.5));
    }
    if (shut.value < props.gates.length) goTo(at(shut.value) - 16, lane(i, 17));
    else goTo(WIDE, lane(i, 6));

    return { key: i, d, ends: (from[1] / HIGH) * 100 };
}));
const stopped = computed(() => (shut.value < props.gates.length ? ((at(shut.value) - 16) / WIDE) * 100 : null));
const share = (i) => `${((i + 0.5) / props.gates.length) * 100}%`;
</script>

<template>
  <div class="way">
    <div class="way__in" aria-hidden="true">
      <svg :viewBox="`0 0 ${WIDE} ${HIGH}`" preserveAspectRatio="none">
        <defs><linearGradient :id="id" gradientUnits="userSpaceOnUse" x1="0" :x2="WIDE" y1="0" y2="0"><stop offset="0" class="way__a" /><stop offset="0.6" class="way__b" /><stop offset="1" class="way__c" /></linearGradient></defs>
        <path v-if="stopped !== null" class="way__would" :d="`M${at(shut) + 18} ${HIGH / 2}H${WIDE}`" />
        <path v-for="one in threads" :key="one.key" class="way__one" :d="one.d" :stroke="`url(#${id})`" />
      </svg>
      <template v-if="stopped !== null"><i v-for="one in threads" :key="one.key" class="way__stop" :style="{ insetInlineStart: `${stopped}%`, insetBlockStart: `${one.ends}%` }" /></template>
      <span v-for="(gate, i) in gates" :key="gate.key" class="gate" :class="{ 'gate--shut': !gate.on, 'gate--after': i > shut }" :style="{ insetInlineStart: share(i) }"><i /><i /></span>
      <span class="way__end" :class="{ 'way__end--there': arrived }"><UiIcon v-if="arrived" name="check" :size="34" /></span>
    </div>
    <ol class="way__says" :style="{ '--gates': gates.length }">
      <li v-for="gate in gates" :key="gate.key" :class="{ no: !gate.on }"><UiIcon :name="gate.on ? 'check' : 'watch'" :size="16" /><span>{{ gate.says }}<small v-if="gate.when"><bdi>{{ gate.when }}</bdi></small></span></li>
    </ol>
  </div>
</template>

<style scoped>
.way { container-type: inline-size; display: grid; gap: var(--space-3); }
.way__in { position: relative; block-size: 180px; inline-size: calc(100% - 92px); }
.way__in > svg { position: absolute; inset: 0; inline-size: 100%; block-size: 100%; }
.way__in { --to: 1; }
html[dir='rtl'] .way__in { --to: -1; }
html[dir='rtl'] .way__in > svg { transform: scaleX(-1); }
.way__one { fill: none; stroke-width: 3; vector-effect: non-scaling-stroke; }
.way__would { fill: none; stroke: var(--text-3); stroke-width: 2; stroke-dasharray: 3 8; stroke-linecap: round; vector-effect: non-scaling-stroke; }
.way__a { stop-color: var(--azure-hue); }
.way__b { stop-color: var(--teal-hue); }
.way__c { stop-color: var(--now); }
.way__stop { position: absolute; inline-size: 10px; block-size: 10px; translate: calc(-50% * var(--to)) -50%; border-radius: var(--corner-pill); background: var(--amber-hue); }
.gate { position: absolute; inset-block: 0; display: grid; grid-template-rows: 1fr 1fr; gap: var(--space-7); inline-size: 14px; translate: calc(-50% * var(--to)); }
.gate i { border-radius: var(--corner-pill); background: var(--bone); }
.gate--shut { gap: 0; }
.gate--shut i { background: var(--amber-hue); }
.gate--shut i:first-child { border-end-start-radius: 0; border-end-end-radius: 0; }
.gate--shut i:last-child { border-start-start-radius: 0; border-start-end-radius: 0; }
.gate--after { opacity: 0.45; }
.way__end { position: absolute; inset-block: 0; inset-inline-end: -92px; display: grid; place-items: center; inline-size: 76px; block-size: 76px; margin-block: auto; border: 2px dashed var(--text-3); border-radius: var(--corner-pill); }
.way__end--there { border: 0; background: var(--now); color: var(--on-now); }
.way__says { display: grid; grid-template-columns: repeat(var(--gates), minmax(0, 1fr)); inline-size: calc(100% - 92px); margin: 0; padding: 0; list-style: none; }
.way__says li { display: grid; justify-items: center; align-content: start; gap: var(--space-1); padding-inline: var(--space-2); font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); text-align: center; }
.way__says .no { color: var(--warning-text); }
.way__says small { display: block; color: var(--text-3); font-size: var(--type-0); font-weight: 400; }
@container (max-width: 560px) {
  .way__in { block-size: 120px; inline-size: calc(100% - 66px); }
  .gate { inline-size: 10px; }
  .gate:not(.gate--shut) { gap: var(--space-6); }
  .way__end { inset-inline-end: -66px; inline-size: 52px; block-size: 52px; }
  .way__says { grid-template-columns: minmax(0, 1fr); gap: var(--space-2); inline-size: auto; }
  .way__says li { display: flex; align-items: center; gap: var(--space-2); padding: 0; text-align: start; }
}
</style>
