<script setup>
/*
 * A course from what stands today into what is expected: today is a bead, the way after it is dashed over a hatched ground,
 * because it did not happen. Nought is a line across, steps at the side say the size, and the lowest point says its figure and its day. `points`: { key, name, value }, the
 * first of them today.
 */
import { computed, ref } from 'vue';
import { useWidth } from '../charts/width.js';
import { usePointer } from '../charts/pointer.js';
import { stepsOf } from '../../lib/pieces.js';
import { formatDecimal } from '../../lib/money.js';
import { comma } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';
import { asStep } from '../charts/scale.js';

const props = defineProps({ points: { type: Array, required: true }, label: { type: String, required: true }, height: { type: Number, default: 180 }, currency: { type: String, default: '' }, decimals: { type: Number, default: 0 } });
const { locale } = useI18n();
const host = ref(null);
const width = useWidth(host, 380);
const chosen = ref(null);
const id = `course-${Math.random().toString(36).slice(2, 8)}`;
const { at: near, on } = usePointer({ count: () => props.points.length, chosen, find: (event, place) => Math.min(props.points.length - 1, Math.max(0, Math.round(((event.clientX - place.left - 9) / (width.value - 18)) * (props.points.length - 1)))) });
const values = computed(() => props.points.map(({ value }) => Number(value)));
const high = computed(() => Math.max(0, ...values.value));
const low = computed(() => Math.min(0, ...values.value));
const y = (v) => 30 + ((high.value - v) / ((high.value - low.value) || 1)) * (props.height - 62);
const x = (i) => 9 + (i / Math.max(1, props.points.length - 1)) * (width.value - 18);
const steps = computed(() => values.value.map((v, i) => (i === 0 ? `M${x(0)} ${y(v)}` : `H${x(i)}V${y(v)}`)).join(''));
const lowest = computed(() => values.value.indexOf(low.value));
const short = (v) => formatDecimal(String(v), { decimals: 0, locale: locale.value, compact: true });
const full = (v) => `${formatDecimal(String(v), { decimals: props.decimals, locale: locale.value })} ${props.currency}`;
const marks = computed(() => (props.height < 150 ? [] : stepsOf(low.value, high.value, props.height > 240 ? 4 : 3).filter((v) => v !== 0)));
const at = computed(() => near.value ?? (lowest.value > 0 ? lowest.value : null));
const told = computed(() => {
    if (at.value === null) return null;
    const words = near.value === null ? short(props.points[at.value].value) : full(props.points[at.value].value), w = Math.max(words.length * 7.8 + 22, props.points[at.value].name.length * 6.6 + 20), px = x(at.value), py = y(values.value[at.value]);

    const left = Math.min(width.value - w, Math.max(0, px - w / 2));
    // Over the point it stands over the line as well, as far as it is wide, so that the way down to the lowest day is seen.
    const over = Math.min(...values.value.filter((_, i) => x(i + 1) >= left - 4 && x(i) <= left + w).map(y));
    const top = py > props.height - 84 ? Math.max(0, Math.min(py, over) - 52) : py + 12;

    return { words, w, px, py, left, top, foot: top < py ? top + 41 : null, name: props.points[at.value].name };
});
/** A step whose name would lie under the plate of the day that is told is drawn without it. */
const isClear = (v) => !told.value || told.value.left + told.value.w < width.value - 46 || y(v) - 18 > told.value.top + 41 || y(v) < told.value.top;
/** What the ground is drawn under gives the name of a step a plate, as every word on hatching has one. */
const plateOf = (v) => {
    const wide = asStep(short(v)).length * 7 + 10, [over, under] = [y(v) - 18, y(v) - 1];
    const lies = values.value.some((one, i) => x(i) > width.value - wide && Math.min(y(0), y(one)) < under && Math.max(y(0), y(one)) > over);

    return lies ? { x: width.value - wide, y: over, width: wide + 4, height: 17, rx: 6 } : null;
};
const said = computed(() => `${props.label}: ${props.points[0]?.name} ${full(props.points[0]?.value)}${comma(locale.value)}${props.points[lowest.value]?.name} ${full(low.value)}`);
</script>

<template>
  <div ref="host" class="course">
    <svg class="fits" :width="width" :height="height" role="img" tabindex="0" :aria-label="said" v-on="on">
      <defs><pattern :id="id" width="7" height="7" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="2.4" height="7" class="course__hatch" /></pattern></defs>
      <path :d="`${steps}V${y(0)}H${x(0)}Z`" :fill="`url(#${id})`" class="course__ground" />
      <g v-for="v in marks" :key="v"><line x1="0" :x2="width" :y1="y(v)" :y2="y(v)" class="course__step" /><rect v-if="isClear(v) && plateOf(v)" v-bind="plateOf(v)" class="course__under" /><text v-if="isClear(v)" :x="width - (plateOf(v) ? 3 : 0)" :y="y(v) - 5" class="course__nought course__name--end">{{ asStep(short(v)) }}</text></g>
      <line x1="0" :x2="width" :y1="y(0)" :y2="y(0)" class="course__floor" />
      <text v-if="isClear(0)" :x="width" :y="y(0) - 6" class="course__nought course__name--end">0</text>
      <path :d="steps" class="course__line" />
      <circle :cx="x(0)" :cy="y(values[0])" r="8" class="course__today" />
      <g v-if="told"><line v-if="told.foot !== null" :x1="told.px" :x2="told.px" :y1="told.foot" :y2="told.py" class="course__stem" /><circle :cx="told.px" :cy="told.py" r="6" class="course__point" /><rect :x="told.left" :y="told.top" :width="told.w" height="41" rx="14" class="course__plate" /><text :x="told.left + told.w / 2" :y="told.top + 17" class="course__figure">{{ told.words }}</text><text :x="told.left + told.w / 2" :y="told.top + 33" class="course__when">{{ told.name }}</text></g>
      <text :x="0" :y="height - 4" class="course__name">{{ points[0].name }}</text><text :x="width" :y="height - 4" class="course__name course__name--end">{{ points[points.length - 1].name }}</text>
    </svg>
  </div>
</template>

<style scoped>
.course { min-width: 0; }
svg { display: block; direction: ltr; overflow: visible; font-family: var(--face); font-variant-numeric: tabular-nums; touch-action: pan-y; }
.course__hatch { fill: var(--text); opacity: 0.42; }
.course__floor { stroke: var(--text); stroke-width: 1.5; opacity: 0.75; }
.course__line { fill: none; stroke: var(--text); stroke-width: 3; stroke-dasharray: 7 6; stroke-linecap: round; stroke-linejoin: round; }
.course__today { fill: var(--text); }
.course__point { fill: var(--text); }
.course__stem { stroke: var(--text); stroke-width: 1.5; }
.course__plate { fill: var(--text); }
.course__under { fill: var(--fill-b, var(--behind)); }
.course__figure { font-size: var(--type-1); font-weight: var(--weight-name); text-anchor: middle; fill: var(--fill-b); }
.course__when { font-size: var(--type-0); text-anchor: middle; fill: var(--fill-b); }
.course__step { stroke: var(--text); stroke-width: 1; stroke-dasharray: 1 6; stroke-linecap: round; opacity: 0.5; }
.course__name, .course__nought { font-size: var(--type-0); fill: var(--text); }
.course__name--end { text-anchor: end; }
</style>
