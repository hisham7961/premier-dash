<script setup>
/*
 * What stands between everybody and one account. Everything that comes meets the first gate, the password, and a part of it passes.
 * With a second step there is a second gate, and one thread gets in; without it that gate is hatched and open, and all that passed the
 * first is inside. It draws a state and no count: the words beside it say the same.
 */
import { computed, useId } from 'vue';

const props = defineProps({ second: { type: Boolean, required: true } });
const id = useId();
const MATTERS = ['violet', 'azure', 'sky', 'teal', 'orchid', 'coral', 'amber', 'violet', 'azure', 'teal', 'orchid', 'coral', 'sky'];
const MIDDLE = 6;
const at = (k) => 150 + (k - MIDDLE) * 21;

const threads = computed(() => MATTERS.map((hue, k) => {
    const near = Math.abs(k - MIDDLE);
    const start = `M-20 ${at(k) + (k % 3) * 8 - 8}C70 ${at(k) - 14} 130 ${at(k) + 10}`;
    if (near > 2) return { k, hue, d: `${start} 218 ${at(k)}`, end: [218, at(k)] };
    const thin = 150 + (k - MIDDLE) * 13;
    if (props.second && near > 0) return { k, hue, d: `${start} 236 ${thin}C290 ${thin} 330 ${at(k)} 398 ${150 + (k - MIDDLE) * 24}`, end: [398, 150 + (k - MIDDLE) * 24] };

    return { k, hue, d: `${start} 236 ${thin}H${props.second ? 440 : 420}C480 ${thin} 520 ${150 + (k - MIDDLE) * 9} 580 ${150 + (k - MIDDLE) * 9}`, in: true };
}));
</script>

<template>
  <svg class="gates" viewBox="0 0 640 300" aria-hidden="true" focusable="false">
    <defs>
      <linearGradient v-for="one in threads" :id="`${id}${one.k}`" :key="one.k" gradientUnits="userSpaceOnUse" x1="0" x2="600" y1="0" y2="0">
        <stop offset="0" :style="{ stopColor: `var(--${one.hue}-hue)`, stopOpacity: 0 }" /><stop offset="0.1" :style="{ stopColor: `var(--${one.hue}-hue)` }" />
        <stop offset="0.36" :style="{ stopColor: one.in ? 'var(--teal-hue)' : `var(--${one.hue}-hue)` }" /><stop offset="1" class="gates__now" />
      </linearGradient>
      <linearGradient :id="`${id}g`" x1="0" y1="0" x2="0.4" y2="1"><stop offset="0" class="gates__ta" /><stop offset="1" class="gates__tb" /></linearGradient>
      <pattern :id="`${id}h`" width="8" height="8" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="2.6" height="8" class="gates__hatch" /></pattern>
    </defs>
    <path v-for="one in threads" :key="one.k" :d="one.d" class="gates__thread" :class="{ 'gates__thread--in': one.in }" :stroke="`url(#${id}${one.k})`" />
    <circle v-for="one in threads.filter((thread) => thread.end)" :key="`e${one.k}`" :cx="one.end[0]" :cy="one.end[1]" r="5" :style="{ fill: `var(--${one.hue}-hue)` }" />
    <rect x="226" y="6" width="30" height="104" rx="15" class="gates__first" /><rect x="226" y="190" width="30" height="104" rx="15" class="gates__first" />
    <g :class="second ? 'gates__second' : 'gates__open'">
      <rect x="406" y="6" width="30" :height="second ? 126 : 90" rx="15" :fill="`url(#${id}${second ? 'g' : 'h'})`" /><rect x="406" :y="second ? 168 : 204" width="30" :height="second ? 126 : 90" rx="15" :fill="`url(#${id}${second ? 'g' : 'h'})`" />
    </g>
    <circle cx="580" cy="150" r="42" class="gates__core" /><path d="M566 152l10 10 19-22" class="gates__tick" />
  </svg>
</template>

<style scoped>
.gates { display: block; inline-size: 100%; block-size: auto; overflow: visible; }
html[dir='rtl'] .gates { transform: scaleX(-1); }
html[dir='rtl'] .gates__tick { transform-box: fill-box; transform-origin: center; transform: scaleX(-1); }
.gates__thread { fill: none; stroke-width: 5; stroke-linecap: round; }
.gates__thread--in { stroke-width: 7; }
.gates__now { stop-color: var(--lime-hue); }
.gates__ta { stop-color: var(--teal-lit); }
.gates__tb { stop-color: var(--teal-hue); }
.gates__first { fill: var(--text); }
.gates__open rect { stroke: var(--edge); stroke-width: 2; stroke-dasharray: 5 6; }
.gates__hatch { fill: var(--body); }
.gates__core { fill: var(--lime-hue); }
.gates__tick { fill: none; stroke: var(--lime-on); stroke-width: 7; stroke-linecap: round; stroke-linejoin: round; }
</style>
