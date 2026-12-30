<script setup>
/*
 * What leaves this house, and to whom: the house at the start, a stream to each service. How far a stream comes says how it stands:
 *
 *     on        it runs whole into the service
 *     off       it is held at a bar just before it: set up, and not switched on
 *     unknown   it goes the whole way as dots, to a question: nobody has asked yet whether it answers
 *     none      it ends half way, in the open: nothing is set up
 *     wrong     it is torn
 *
 *     <Outlets :services="[{ key, name, says, state }]" />
 *
 * A service with an `own` colour (`--company-ink-dark` and its like, as `companyChipStyle` gives them) has its stream and its mark in it.
 * The slot `house` puts something else at the start. With `chosen` every end is a press that opens it. The slot `end` stands under the words of an end, `act` at the far side of it.
 */
import { computed, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import UiIcon from '../UiIcon.vue';

const props = defineProps({
    services: { type: Array, required: true },
    /** The least height of an end. It grows with its words, and the streams follow. */
    row: { type: Number, default: 92 },
    /** What the ends are called together, where one of them is chosen. */
    label: { type: String, default: null },
});
const chosen = defineModel('chosen', { type: [String, Number], default: undefined });
const id = useId();
const MARK = { on: 'check', off: 'pause', unknown: 'definitions', none: 'plus', wrong: 'alert' };
const presses = computed(() => chosen.value !== undefined);

/* The streams are drawn in the size they are seen in, so that each ends where its state says at every width. */
const way = ref(null);
const ends = ref(null);
const wide = ref(300);
const middles = ref([]);
const high = computed(() => Math.max(props.services.length * props.row, (middles.value.at(-1)?.end ?? 0)));
const middleOf = (i) => middles.value[i]?.middle ?? i * props.row + props.row / 2;
let sized = null;
function measure() {
    if (!way.value?.clientWidth || !ends.value?.children) return;
    wide.value = way.value.clientWidth;
    // A stream ends at the mark, which is not the middle of its row where the act stands under the words.
    middles.value = [...ends.value.children].map((one) => {
        const mark = one.firstElementChild;
        return { middle: one.offsetTop + (mark ? mark.offsetTop + mark.offsetHeight / 2 : one.offsetHeight / 2), end: one.offsetTop + one.offsetHeight };
    });
}
onMounted(() => {
    measure();
    if (typeof ResizeObserver === 'undefined') return;
    sized = new ResizeObserver(measure);
    sized.observe(way.value);
    sized.observe(ends.value);
});
onBeforeUnmount(() => sized?.disconnect());
watch(() => props.services, measure, { flush: 'post' });

const REACH = { on: 1, off: 0.86, unknown: 1, none: 0.52, wrong: 0.6 };
const mix = (a, b, t) => a + (b - a) * t;
/** A curve from one point to another as far as `share` of it, cut by its own geometry. */
function curve([x0, y0], [x3, y3], share) {
    const p = [[x0, y0], [mix(x0, x3, 0.42), y0], [mix(x0, x3, 0.55), y3], [x3, y3]];
    if (share >= 1) return p;
    const step = (points) => points.slice(1).map((one, i) => [mix(points[i][0], one[0], share), mix(points[i][1], one[1], share)]);
    const a = step(p); const b = step(a); const c = step(b);
    return [p[0], a[0], b[0], c[0]];
}
const d = ([a, b, c, e]) => `M${a.map(Math.round)}C${b.map(Math.round)} ${c.map(Math.round)} ${e.map(Math.round)}`;
/** Five threads to each: close where they leave, and close where they arrive. */
const threads = computed(() => props.services.flatMap((service, i) => [-2, -1, 0, 1, 2].map((k) => {
    const middle = props.services.length === 1 ? middleOf(0) : high.value / 2;
    const from = [0, middle + (i - (props.services.length - 1) / 2) * Math.min(26, 84 / props.services.length) + k * 4.5];
    const to = [wide.value, middleOf(i) + k * 5.5];
    const share = REACH[service.state] - (service.state === 'none' ? Math.abs(k) * 0.05 : service.state === 'wrong' ? (k + 2) * 0.03 : 0);
    const points = curve(from, to, share);

    return { key: `${service.key}${k}`, state: service.state, d: d(points), tip: points[3], service: service.key, k, own: service.own ?? null };
})));
/** Where a stream that is held back stands before its bar. */
const bars = computed(() => threads.value.filter((one) => one.state === 'off' && one.k === 0).map((one) => ({ key: one.service, x: one.tip[0] + 5, y: one.tip[1] })));
</script>

<template>
  <div class="outlets" :style="{ '--row': `${row}px` }">
    <span class="outlets__house" aria-hidden="true"><slot name="house"><svg viewBox="0 0 40 40"><path d="M14 33V8h8.5a8 8 0 0 1 0 16H14" /></svg></slot></span>
    <div ref="way" class="outlets__ways" aria-hidden="true">
      <svg :width="wide" :height="high" :viewBox="`0 0 ${wide} ${high}`">
        <defs><linearGradient :id="id" gradientUnits="userSpaceOnUse" x1="0" :x2="wide" y1="0" y2="0"><stop offset="0" class="outlets__a" /><stop offset="1" class="outlets__b" /></linearGradient></defs>
        <path v-for="one in threads" :key="one.key" :d="one.d" class="outlets__way" :class="[`outlets__way--${one.state}`, { outlets__own: one.own }]" :style="one.own" :stroke="one.state === 'on' && !one.own ? `url(#${id})` : null" />
        <path v-for="bar in bars" :key="bar.key" :d="`M${bar.x} ${bar.y - 19}V${bar.y + 19}`" class="outlets__bar" />
      </svg>
    </div>
    <ul ref="ends" class="outlets__ends" :aria-label="label">
      <li v-for="service in services" :key="service.key" class="outlets__end" :class="{ 'outlets__end--on': presses && service.key === chosen }">
        <span class="outlets__mark" :class="[`outlets__mark--${service.state}`, { outlets__own: service.own }]" :style="service.own" aria-hidden="true"><UiIcon :name="service.icon ?? MARK[service.state]" :size="20" /></span>
        <span class="outlets__words">
          <button v-if="presses" type="button" class="outlets__press" :aria-pressed="String(service.key === chosen)" @click="chosen = service.key"><bdi>{{ service.name }}</bdi></button>
          <b v-else><bdi>{{ service.name }}</bdi></b>
          <span class="outlets__says">{{ service.says }}</span>
          <slot name="end" :service="service" />
        </span>
        <span v-if="$slots.act" class="outlets__act"><slot name="act" :service="service" /></span>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.outlets { --house: 52px; container-type: inline-size; display: grid; grid-template-columns: auto minmax(60px, 1fr) minmax(0, max-content); align-items: center; }
.outlets__house { display: grid; place-items: center; inline-size: 96px; block-size: 96px; border-radius: var(--corner-tile) var(--corner-tile) var(--corner-tile) var(--corner-inner); background: var(--teal-fill); }
html[dir='rtl'] .outlets__house { border-radius: var(--corner-tile) var(--corner-tile) var(--corner-inner) var(--corner-tile); }
.outlets__house svg { inline-size: 58px; fill: none; stroke: var(--teal-on); stroke-width: 6.4; stroke-linecap: round; stroke-linejoin: round; }
.outlets__ways { align-self: stretch; min-inline-size: 0; overflow: hidden; }
.outlets__ways svg { display: block; }
html[dir='rtl'] .outlets__ways svg { transform: scaleX(-1); }
.outlets__a { stop-color: var(--teal-hue); }
.outlets__b { stop-color: var(--aqua-hue); }
.outlets__way { fill: none; stroke: var(--edge); stroke-width: 2.5; stroke-linecap: round; }
.outlets__way--on { stroke-width: 3.5; }
.outlets__way--unknown { stroke-dasharray: 0.1 8; stroke: var(--text-3); }
.outlets__way--wrong { stroke: var(--coral-hue); }
.outlets__own { --own: var(--company-ink-dark); }
:root[data-theme='light'] .outlets:not(.ink *) .outlets__own { --own: var(--company-ink-light); }
path.outlets__own { stroke: var(--own); }
.outlets__mark.outlets__own { border-color: var(--own); color: var(--own); }
.outlets__mark--on.outlets__own { background: var(--own); color: var(--on-bone); }
.outlets__bar { stroke: var(--text); stroke-width: 5; stroke-linecap: round; }
.outlets__ends { position: relative; display: grid; min-inline-size: 0; margin: 0; padding: 0; list-style: none; }
.outlets__end { display: flex; align-items: center; gap: var(--space-4); min-block-size: var(--row); padding: var(--space-2) var(--space-3) var(--space-2) var(--space-3); border-radius: var(--corner-tile); }
.outlets__end--on { background: color-mix(in srgb, var(--text) 9%, transparent); }
.outlets__mark { flex: none; display: grid; place-items: center; inline-size: 56px; block-size: 56px; border-radius: var(--corner-pill); }
.outlets__mark--on { background: linear-gradient(150deg, var(--teal-from), var(--teal-to)); color: var(--teal-on); }
.outlets__mark--off { border: 2px solid var(--edge); color: var(--text); }
.outlets__mark--unknown { border: 2px dotted var(--text-3); background: var(--hatched); color: var(--text); }
.outlets__mark--none { border: 1.5px dashed var(--edge); color: var(--text-3); }
.outlets__mark--wrong { background: linear-gradient(150deg, var(--coral-from), var(--coral-to)); color: var(--coral-on); }
.outlets__words { display: grid; flex: 1 1 auto; justify-items: start; gap: var(--space-1); max-inline-size: 34rem; min-inline-size: 0; overflow-wrap: anywhere; }
.outlets__words b, .outlets__press { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.outlets__press { padding: 0; border: 0; background: none; color: inherit; font-family: inherit; text-align: start; cursor: pointer; }
/* The whole end is the press; what else can be pressed on it lies above that. */
.outlets__end { position: relative; }
.outlets__press { position: static; }
.outlets__press::after { content: ''; position: absolute; inset: 0; border-radius: var(--corner-tile); }
.outlets__press:focus-visible { outline: none; }
.outlets__press:focus-visible::after { outline: 2px solid var(--text); outline-offset: -2px; }
.outlets__end:has(.outlets__press:hover):not(.outlets__end--on) { background: color-mix(in srgb, var(--text) 5%, transparent); }
.outlets__says { color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.outlets__act { position: relative; z-index: 1; flex: none; margin-inline-start: auto; }
@container (max-width: 640px) {
  .outlets__end { flex-wrap: wrap; align-content: center; gap: var(--space-3); padding-inline: var(--space-2) 0; }
  .outlets__words { flex: 1 1 calc(100% - 56px); }
  .outlets__act { margin-inline-start: var(--house); margin-block-start: var(--space-1); }
}
@media (max-width: 640px) {
  .outlets { grid-template-columns: auto minmax(32px, 1fr) minmax(0, 4fr); }
  .outlets__house { inline-size: var(--house); block-size: var(--house); border-radius: var(--corner-inner); }
  .outlets__house svg { inline-size: 32px; }
  .outlets__mark { inline-size: 40px; block-size: 40px; }
}
</style>
