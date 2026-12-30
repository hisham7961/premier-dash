<script setup>
/*
 * The days of one kind of data as a line: what is there, and where something is missing. The words beneath say the same.
 * With `axis` it stands on days it shares with others, so that one that begins later or ends earlier is seen to: its first
 * and its last day are then said only where they are not the ones of the axis.
 */
import { computed } from 'vue';
import { daysOf, daysOfHole, partsOf } from '../../../lib/enterprise/connecting.js';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    coverage: { type: Object, required: true },
    /** `{ begin, end }` in milliseconds, and `first`, `last` as the days are told. */
    axis: { type: Object, default: null },
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.reading.${key}`, values);
const parts = computed(() => partsOf(props.coverage));
const holes = computed(() => props.coverage.holes.map((one) => daysOfHole(one, (key, values) => t(`enterprise.center.${key}`, values), locale.value)));
const ends = computed(() => daysOf(props.coverage, locale.value));
const place = computed(() => {
    if (props.axis === null || parts.value.length === 0) return {};
    const whole = Math.max(1, props.axis.end - props.axis.begin);

    return { marginLeft: `${((parts.value[0].from - props.axis.begin) / whole) * 100}%`, width: `${Math.max(1, ((parts.value.at(-1).to - parts.value[0].from) / whole) * 100)}%` };
});
const isOwn = computed(() => props.axis === null || (props.coverage.first_day ?? props.coverage.from) !== props.axis.first || (props.coverage.last_day ?? props.coverage.to) !== props.axis.last);
/** A few are named; of many the first ones, and how many there are says the line above. */
const FEW = 4;
const said = computed(() => (holes.value.length === 0 ? word('whole') : tn('enterprise.center.reading.lineHoles', holes.value.length, { n: formatNumber(holes.value.length, { locale: locale.value }) })));
</script>

<template>
  <p v-if="coverage.to === null" class="quiet">{{ word('nothingYet') }}</p>
  <div v-else class="days">
    <!-- Handed out whole each time, so it has no first day. -->
    <p v-if="parts.length === 0" class="quiet">{{ word('fromTheStart') }}</p>
    <div v-else class="line" role="img" :style="place" :aria-label="`${word('line', ends)}. ${said}`">
      <span v-for="part in parts" :key="part.from" class="part" :class="{ 'part--hole': part.isHole }" :style="{ flexGrow: part.share }" />
    </div>
    <div v-if="parts.length > 0 && isOwn" class="ends" :style="place"><bdi>{{ ends.from }}</bdi><bdi>{{ ends.to }}</bdi></div>
    <p v-if="holes.length > 0" class="holes">{{ said }}: <span v-for="(hole, nth) in holes.slice(0, FEW)" :key="hole">{{ nth > 0 ? (locale === 'ar' ? '، ' : ', ') : '' }}{{ isolateFigures(hole) }}</span><template v-if="holes.length > FEW"> …</template></p>
  </div>
</template>

<style scoped>
.days { display: grid; gap: var(--space-1); }
.line { direction: ltr; display: flex; gap: var(--space-1); height: 12px; }
/* Teal is what came through, as everywhere in the center, and a gap is an empty frame and no other colour alone. Time runs from left to right. */
.part { flex-basis: 0; min-width: 3px; background: var(--teal-hue); }
.part:first-child { border-start-start-radius: var(--corner-pill); border-end-start-radius: var(--corner-pill); }
.part:last-child { border-start-end-radius: var(--corner-pill); border-end-end-radius: var(--corner-pill); }
.part--hole { background: none; border: 1.5px dashed var(--amber-hue); }
.ends { direction: ltr; display: flex; justify-content: space-between; gap: var(--space-2); min-width: fit-content; white-space: nowrap; font-size: var(--type-1); color: var(--text-muted); font-variant-numeric: tabular-nums; }
.holes { margin: 0; font-size: var(--type-1); color: var(--warning-text); }
.quiet { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
</style>
