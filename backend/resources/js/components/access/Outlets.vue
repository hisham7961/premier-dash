<script setup>
/*
 * What leaves this house, and to whom: the house at the start, a stream to each service. It runs where the service is on, stands
 * dashed where it is set up and not on, stops before a hatched end where nothing is set up, and is torn where it failed.
 *
 *     <Outlets :services="[{ key, name, says, state: 'on' | 'off' | 'none' | 'wrong' }]" />
 */
import { computed, useId } from 'vue';
import UiIcon from '../UiIcon.vue';

const props = defineProps({ services: { type: Array, required: true } });
const id = useId();
const ROW = 92;
const MARK = { on: 'check', off: 'pause', none: 'minus', wrong: 'alert' };
const high = computed(() => props.services.length * ROW);
/** Five threads to each: close where they leave, and close where they arrive. */
const threads = computed(() => props.services.flatMap((service, i) => [-2, -1, 0, 1, 2].map((k) => {
    const from = high.value / 2 + (i - (props.services.length - 1) / 2) * 30 + k * 5;
    const to = i * ROW + ROW / 2 + k * 5;
    const until = { on: 300, off: 300, wrong: 188 + k * 5, none: 150 - Math.abs(k) * 12 }[service.state];
    const d = `M0 ${from}C110 ${from} 170 ${to + k * 5} 300 ${to}`;

    return { key: `${service.key}${k}`, d, state: service.state, share: until / 300 };
})));
</script>

<template>
  <div class="outlets" :style="{ '--row': `${ROW}px` }">
    <span class="outlets__house" aria-hidden="true"><svg viewBox="0 0 40 40"><path d="M14 33V8h8.5a8 8 0 0 1 0 16H14" /></svg></span>
    <svg class="outlets__ways" :viewBox="`0 0 300 ${high}`" preserveAspectRatio="none" :style="{ blockSize: `${high}px` }" aria-hidden="true">
      <defs><linearGradient :id="id" gradientUnits="userSpaceOnUse" x1="0" x2="300" y1="0" y2="0"><stop offset="0" class="outlets__a" /><stop offset="1" class="outlets__b" /></linearGradient></defs>
      <path v-for="one in threads" :key="one.key" :d="one.d" pathLength="1" class="outlets__way" :class="`outlets__way--${one.state}`" :stroke="one.state === 'on' ? `url(#${id})` : null" :style="one.share < 1 ? { strokeDasharray: `${one.share} 1` } : null" />
    </svg>
    <ul class="outlets__ends">
      <li v-for="service in services" :key="service.key" class="outlets__end">
        <span class="outlets__mark" :class="`outlets__mark--${service.state}`" aria-hidden="true"><UiIcon :name="MARK[service.state]" :size="20" /></span>
        <span class="outlets__words"><b>{{ service.name }}</b><span>{{ service.says }}</span></span>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.outlets { display: grid; grid-template-columns: auto minmax(60px, 1fr) minmax(0, auto); align-items: center; }
.outlets__house { display: grid; place-items: center; inline-size: 96px; block-size: 96px; border-radius: var(--corner-tile) var(--corner-tile) var(--corner-tile) var(--corner-inner); background: var(--teal-fill); }
html[dir='rtl'] .outlets__house { border-radius: var(--corner-tile) var(--corner-tile) var(--corner-inner) var(--corner-tile); }
.outlets__house svg { inline-size: 58px; fill: none; stroke: var(--teal-on); stroke-width: 6.4; stroke-linecap: round; stroke-linejoin: round; }
.outlets__ways { display: block; inline-size: 100%; overflow: visible; }
html[dir='rtl'] .outlets__ways { transform: scaleX(-1); }
.outlets__a { stop-color: var(--teal-hue); }
.outlets__b { stop-color: var(--aqua-hue); }
.outlets__way { fill: none; stroke: var(--edge); stroke-width: 3; stroke-linecap: round; vector-effect: non-scaling-stroke; }
.outlets__way--on { stroke-width: 4; }
.outlets__way--off { opacity: 0.55; }
.outlets__way--none { opacity: 0.4; }
.outlets__way--wrong { stroke: var(--coral-hue); }
.outlets__ends { margin: 0; padding: 0; list-style: none; }
.outlets__end { display: flex; align-items: center; gap: var(--space-4); block-size: var(--row); }
.outlets__mark { flex: none; display: grid; place-items: center; inline-size: 56px; block-size: 56px; border-radius: var(--corner-pill); }
.outlets__mark--on { background: linear-gradient(150deg, var(--teal-from), var(--teal-to)); color: var(--teal-on); }
.outlets__mark--off { border: 2px solid var(--edge); color: var(--text-2); }
.outlets__mark--none { border: 1.5px dashed var(--edge); background: repeating-linear-gradient(45deg, var(--body) 0 2px, transparent 2px 7px); color: transparent; }
.outlets__mark--wrong { background: linear-gradient(150deg, var(--coral-from), var(--coral-to)); color: var(--coral-on); }
.outlets__words { display: grid; gap: var(--space-1); max-inline-size: 22rem; }
.outlets__words b { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.outlets__words span { color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-head); }
@media (max-width: 640px) { .outlets { grid-template-columns: auto minmax(28px, 1fr) minmax(0, 3fr); } .outlets__house { inline-size: 56px; block-size: 56px; border-radius: var(--corner-inner); } .outlets__house svg { inline-size: 34px; } .outlets__mark { inline-size: 40px; block-size: 40px; } }
</style>
