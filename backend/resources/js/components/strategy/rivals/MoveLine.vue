<script setup>
/*
 * What moved at them over time, on one line: a price that fell hangs under it and one that rose stands on it, each as far as it moved,
 * and whatever else changed is a mark on the line. A price of an offer is hatched, because it holds for a while only. Time runs from the
 * left in both languages. Where they stand too near each other for a finger they are looked at only: whoever draws this names each of them under it.
 *
 *     <MoveLine :items="[{ key, day: '2026-12-14', percent: '-18.6', isOffer, name, to }]" :label v-model:near="near" />
 */
import { computed, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { distanceOf, wayOf } from '../../../lib/strategy/rivals.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useWidth } from '../../charts/width.js';

const props = defineProps({ items: { type: Array, required: true }, label: { type: String, required: true }, height: { type: Number, default: null } });
const { locale } = useI18n();
const host = ref(null);
const width = useWidth(host, 700);
/** The one that is pointed at here or in the list under it. */
const near = defineModel('near', { type: [Number, String], default: null });
/** It fills the piece it leads, and is lower where the piece is as wide as a phone. */
const height = computed(() => props.height ?? (width.value < 560 ? 230 : 318));
const WIDE = 18;
const FOOT = 26;
const edge = 26;

const stamp = (day) => Date.parse(`${day}T00:00:00Z`);
const span = computed(() => { const all = props.items.map(({ day }) => stamp(day)); return [Math.min(...all), Math.max(...all)]; });
/** Marks of one day stand side by side, and neighbours give way to each other rather than lie on each other. */
const places = computed(() => {
    const [from, to] = span.value;
    const room = Math.max(1, width.value - 2 * edge);
    const sorted = [...props.items].sort((one, other) => stamp(one.day) - stamp(other.day));
    const wide = sorted.map(({ percent }) => (Number(percent ?? 0) === 0 ? 24 : 46));
    const asked = wide.reduce((sum, one) => sum + one, 0);
    const gaps = wide.map((one, n) => (n === 0 ? 0 : ((one + wide[n - 1]) / 2) * Math.min(1, room / asked)));
    const x = sorted.map(({ day }) => (to === from ? room / 2 : ((stamp(day) - from) / (to - from)) * room));
    for (let n = 1; n < x.length; n += 1) x[n] = Math.max(x[n], x[n - 1] + gaps[n]);
    const over = Math.max(0, (x.at(-1) ?? 0) - room);
    x[x.length - 1] -= over;
    for (let n = x.length - 2; n >= 0; n -= 1) x[n] = Math.min(x[n], x[n + 1] - gaps[n + 1]);

    return sorted.map((one, n) => ({ ...one, x: x[n] + edge }));
});
const sizes = computed(() => props.items.map(({ percent }) => Number(percent ?? 0)));
const low = computed(() => Math.min(0, ...sizes.value));
const high = computed(() => Math.max(0, ...sizes.value));
/** The room over and under the line is shared by what stands there, and either side keeps some for its figures. */
const zero = computed(() => { const room = height.value - FOOT - 60; return 30 + (room * high.value) / (high.value - low.value || 1); });
const unit = computed(() => (height.value - FOOT - 60) / (high.value - low.value || 1));
const marks = computed(() => places.value.map((one) => {
    const size = Number(one.percent ?? 0);
    const way = one.percent === null || one.percent === undefined ? 'same' : wayOf(one.percent);
    const tall = Math.max(WIDE, Math.abs(size) * unit.value);

    return { ...one, way, tall, top: way === 'above' ? zero.value - 5 - tall : zero.value + 5, words: way === 'same' ? null : isolateFigures(distanceOf(one.percent, locale.value)) };
}));
/** The first day, the last and those between them that have room for their names. */
const days = computed(() => { let last = -Infinity; const all = [...new Map(marks.value.map((one) => [one.day, one])).values()]; const end = all.at(-1); return all.filter((one) => { if (one !== end && (one.x - last < 84 || end.x - one.x < 84)) return false; last = one.x; return true; }).map((one) => ({ key: one.day, x: Math.min(width.value - 40, Math.max(40, one.x)), name: formatDate(one.day, locale.value) })); });
const isAnyNear = computed(() => marks.value.some(({ key }) => key === near.value));
const isTight = computed(() => marks.value.length * 40 > width.value);
</script>

<template>
  <div ref="host" class="line" role="group" :aria-label="label" :style="{ blockSize: `${height}px` }" @pointerleave="near = null">
    <i class="line__zero" aria-hidden="true" :style="{ top: `${zero - 1}px` }" />
    <component
      :is="one.to && !isTight ? RouterLink : 'span'" v-for="one in marks" :key="one.key" :to="isTight ? undefined : one.to" :role="one.to && !isTight ? undefined : 'img'" class="line__mark" :class="[`line__mark--${one.way}`, { 'is-offer': one.isOffer, 'is-near': near === one.key, 'is-quiet': isAnyNear && near !== one.key }]"
      :style="one.way === 'same' ? { left: `${one.x}px`, top: `${zero}px` } : { left: `${one.x}px`, top: `${one.top}px`, blockSize: `${one.tall}px` }"
      :aria-label="`${formatDate(one.day, locale)}: ${one.name}`" @pointerenter="near = one.key" @focus="near = one.key" @blur="near = null"
    ><b v-if="one.words && (!isTight || near === one.key)" class="num" aria-hidden="true">{{ one.words }}</b></component>
    <span v-for="day in days" :key="day.key" class="line__day" :style="{ left: `${day.x}px` }" aria-hidden="true"><bdi>{{ day.name }}</bdi></span>
  </div>
</template>

<style scoped>
.line { position: relative; direction: ltr; }
.line__zero { position: absolute; inset-inline: 0; block-size: 2px; border-radius: var(--corner-pill); background: var(--text-3); opacity: 0.55; }
.line__mark { position: absolute; inline-size: 18px; margin-inline-start: -9px; border-radius: var(--corner-pill); transition: opacity var(--time-quick); }
.line__mark::after { content: ''; position: absolute; inset: -3px; }
.line__mark--below { background: linear-gradient(var(--coral-lit), var(--coral-deep)); color: var(--coral-ink); }
.line__mark--above { background: linear-gradient(var(--teal-lit), var(--teal-deep)); color: var(--teal-ink); }
.line__mark--same { inline-size: 14px; block-size: 14px; margin: -7px 0 0 -7px; border-radius: 50%; background: var(--sky-hue); box-shadow: 0 0 0 3px var(--tile); }
.line__mark.is-offer { background: repeating-linear-gradient(135deg, var(--coral-hue) 0 4px, color-mix(in srgb, var(--coral-hue) 35%, transparent) 4px 8px); }
.line__mark--above.is-offer { background: repeating-linear-gradient(135deg, var(--teal-hue) 0 4px, color-mix(in srgb, var(--teal-hue) 35%, transparent) 4px 8px); }
.line__mark b { position: absolute; inset-inline-start: 50%; transform: translateX(-50%); color: var(--text); font-size: var(--type-1); font-weight: var(--weight-figure); white-space: nowrap; }
.line__mark--below b { inset-block-start: calc(100% + 4px); }
.line__mark--above b { inset-block-end: calc(100% + 4px); }
.line__mark.is-quiet { opacity: 0.4; }
.line__mark:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 3px; }
.line__day { position: absolute; inset-block-end: 0; transform: translateX(-50%); color: var(--text-3); font-size: var(--type-0); white-space: nowrap; }
</style>
