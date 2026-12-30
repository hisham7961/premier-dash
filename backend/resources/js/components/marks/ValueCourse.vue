<script setup>
/*
 * What a followed figure was and is, as the steps it took between our visits, up to the last one; from there to now it is hatched, because
 * nobody has looked. Time runs from the left in both languages.
 *
 *     <ValueCourse :steps="[{ at, value, says }]" :until="time of the last visit" :label :days="[first, last, now]" />
 */
import { computed, ref } from 'vue';
import { useWidth } from '../charts/width.js';

const props = defineProps({ steps: { type: Array, required: true }, until: { type: Number, required: true }, label: { type: String, required: true }, days: { type: Array, required: true }, height: { type: Number, default: 190 } });
const host = ref(null);
const width = useWidth(host, 640);
const drawn = computed(() => {
    const now = Math.max(Date.now(), props.until);
    const from = props.steps[0].at;
    const room = width.value - 12;
    const x = (time) => 6 + ((time - from) / Math.max(1, now - from)) * room;
    const values = props.steps.map(({ value }) => value);
    const [low, high] = [Math.min(...values), Math.max(...values)];
    const [top, foot] = [40, props.height - 44];
    const y = (value) => (high === low ? (top + foot) / 2 : foot - ((value - low) / (high - low)) * (foot - top));
    const points = props.steps.map((one, n) => ({ ...one, x: x(one.at), y: y(one.value), end: x(n + 1 < props.steps.length ? props.steps[n + 1].at : props.until) }));

    return { points, end: x(props.until), now: x(now), line: points.map((one, n) => `${n === 0 ? 'M' : 'V'}${n === 0 ? `${one.x} ` : ''}${one.y}H${one.end}`).join('') };
});
</script>

<template>
  <figure ref="host" class="course">
    <svg class="fits" :width="width" :height="height" :viewBox="`0 0 ${width} ${height}`" role="img" :aria-label="label">
      <defs><pattern id="course-unseen" width="7" height="7" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><path d="M0 0V7" class="unseen" /></pattern></defs>
      <rect :x="drawn.end" y="22" :width="Math.max(0, drawn.now - drawn.end)" :height="height - 48" rx="10" fill="url(#course-unseen)" />
      <path :d="`${drawn.line}V${height - 26}H${drawn.points[0].x}Z`" class="under" />
      <path :d="drawn.line" class="line" />
      <g v-for="(one, at) in drawn.points" :key="one.at"><circle :cx="one.x" :cy="one.y" r="6" /><text :x="at === 0 ? Math.max(one.x, 2) : one.x + 12" :y="one.y - 14">{{ one.says }}</text></g>
      <circle :cx="drawn.end" :cy="drawn.points.at(-1).y" r="10" class="last" />
      <text x="2" :y="height - 6" class="day">{{ days[0] }}</text><text v-if="drawn.end > 180 && drawn.end < width - 190" :x="drawn.end" :y="height - 6" text-anchor="middle" class="day">{{ days[1] }}</text><text :x="width - 2" :y="height - 6" text-anchor="end" class="day">{{ days[2] }}</text>
    </svg>
  </figure>
</template>

<style scoped>
.course { direction: ltr; margin: auto 0 0; min-width: 0; }
.course svg { display: block; max-width: 100%; }
.line { fill: none; stroke: var(--sky-hue); stroke-width: 4; stroke-linejoin: round; }
.under { fill: var(--sky-hue); opacity: .13; }
.course circle { fill: var(--sky-hue); }
.course .last { fill: var(--text); }
.unseen { stroke: var(--rest-lit); stroke-width: 2; }
.course text { font-size: var(--type-2); font-weight: var(--weight-figure); fill: var(--text); unicode-bidi: isolate; }
.course .day { font-size: var(--type-1); font-weight: var(--weight-text); fill: var(--text-3); }
</style>
