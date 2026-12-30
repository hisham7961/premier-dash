<script setup>
/*
 * How few carry how much: above, everybody that was ranked, one mark each; below, the whole of the figure; and between the two a band for
 * each class, from those who are in it to what they carry. Where the first band opens downwards, a few carry most.
 *
 *     <FewAndMuch :classes="[{ key, name, count, share, say }]" :label="…" :of="['Customers', 'Invoiced']" />
 *
 * `share` is of a hundred, as it was sent, and `say` is how it is written. A class that is kept out of the whole is not drawn here.
 */
import { computed, ref } from 'vue';
import { useWidth } from '../charts/width.js';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    classes: { type: Array, required: true },
    label: { type: String, required: true },
    /** What the marks are, and what is carried. */
    of: { type: Array, required: true },
    height: { type: Number, default: 250 },
});
const { locale } = useI18n();
const host = ref(null);
const width = useWidth(host, 640);
const near = ref(null);
const HUES = ['violet', 'teal', 'graphite'];
const GAP = 6, TOP = 46, FOOT = 72;

const isRtl = computed(() => locale.value === 'ar');
const laid = computed(() => {
    const many = props.classes.reduce((sum, { count }) => sum + Number(count), 0) || 1;
    const whole = props.classes.reduce((sum, { share }) => sum + Math.max(0, Number(share)), 0) || 1;
    const room = width.value - GAP * (props.classes.length - 1);
    let [up, down] = [0, 0];

    return props.classes.map((one, n) => {
        const [above, below] = [(Number(one.count) / many) * room, (Math.max(0, Number(one.share)) / whole) * room];
        const at = { ...one, n, hue: HUES[n] ?? 'graphite', up: isRtl.value ? width.value - up - above : up, above, down: isRtl.value ? width.value - down - below : down, below };
        up += above + GAP;
        down += below + GAP;

        return at;
    });
});
/** One mark for each of them while a mark can be told from the next. */
const marksOf = (one) => { const each = one.above / Number(one.count); return each < 5 ? [] : Array.from({ length: Number(one.count) }, (_, i) => ({ i, x: one.up + each * i + 1.5, w: each - 3 })); };
const bandOf = (one) => { const [y0, y1] = [TOP + 3, props.height - FOOT - 3], m = (y0 + y1) / 2; return `M${one.up} ${y0}C${one.up} ${m} ${one.down} ${m} ${one.down} ${y1}H${one.down + one.below}C${one.down + one.below} ${m} ${one.up + one.above} ${m} ${one.up + one.above} ${y0}Z`; };
const said = computed(() => `${props.label}: ${props.classes.map(({ name, count, say }) => `${name}, ${formatNumber(count, { locale: locale.value })}, ${say}`).join('؛ ')}`);
</script>

<template>
  <figure ref="host" class="few">
    <figcaption class="few__of">{{ of[0] }}</figcaption>
    <svg class="fits" :width="width" :height="height" role="img" :aria-label="said" @pointerleave="near = null">
      <g v-for="one in laid" :key="one.key" :class="[`hue-${one.hue}`, { 'is-quiet': near !== null && near !== one.key }]" class="class" @pointerenter="near = one.key">
        <template v-if="marksOf(one).length"><rect v-for="mark in marksOf(one)" :key="mark.i" :x="mark.x" y="0" :width="mark.w" :height="TOP" :rx="Math.min(10, mark.w / 2)" class="class__one" /></template>
        <rect v-else :x="one.up" y="0" :width="one.above" :height="TOP" rx="10" class="class__one" />
        <path :d="bandOf(one)" class="class__band" />
        <rect :x="one.down" :y="height - FOOT" :width="Math.max(3, one.below)" :height="FOOT" :rx="Math.min(18, one.below / 2)" class="class__much" />
        <text v-if="one.above > 90" :x="one.up + one.above / 2" :y="TOP + 24" class="class__name">{{ one.name }}</text>
        <text v-if="one.above > 34" :x="one.up + one.above / 2" :y="TOP + (one.above > 90 ? 46 : 24)" class="class__count">{{ formatNumber(one.count, { locale }) }}</text>
        <text v-if="one.below > 62" :x="one.down + one.below / 2" :y="height - FOOT / 2 + (one.below > 200 ? 11 : 6)" class="class__share" :class="{ 'class__share--big': one.below > 200 }">{{ one.say }}</text>
      </g>
    </svg>
    <p class="few__of">{{ of[1] }}</p>
  </figure>
</template>

<style scoped>
.few { min-inline-size: 0; margin: 0; }
.few__of { margin: 0 0 var(--space-1); font-size: var(--type-1); color: var(--text-2); }
p.few__of { margin: var(--space-1) 0 0; }
svg { display: block; direction: ltr; font-family: var(--face); font-variant-numeric: tabular-nums; }
.class > * { transition: opacity var(--time-quick); }
.class.is-quiet :is(.class__one, .class__much) { opacity: 0.6; }
.class__count { text-anchor: middle; font-size: var(--type-2); font-variant-numeric: tabular-nums; fill: var(--text); }
.class__one { fill: var(--hue); }
.class__band { fill: var(--hue); opacity: 0.28; }
.class__much { fill: var(--hue); }
.class__name { text-anchor: middle; font-size: var(--type-1); font-weight: var(--weight-name); fill: var(--text); }
.class__share { text-anchor: middle; font-size: var(--type-3); font-weight: var(--weight-figure); fill: var(--on-hue); }
.class__share--big { font-size: var(--type-5); }
.hue-violet { --on-hue: var(--violet-on); }
.hue-teal { --on-hue: var(--teal-on); }
.hue-graphite { --on-hue: var(--graphite-on, white); }
</style>
