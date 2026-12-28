<script setup>
/* The days of one kind of data as a line: what is there, and where something is missing. The words beneath say the same. */
import { computed } from 'vue';
import { daysOf, daysOfHole, partsOf } from '../../../lib/enterprise/connecting.js';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ coverage: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.reading.${key}`, values);
const parts = computed(() => partsOf(props.coverage));
const holes = computed(() => props.coverage.holes.map((one) => daysOfHole(one, (key, values) => t(`enterprise.center.${key}`, values), locale.value)));
const ends = computed(() => daysOf(props.coverage, locale.value));
/** A few are named; of many the first ones, and how many there are says the line above. */
const FEW = 4;
const said = computed(() => (holes.value.length === 0 ? word('whole') : tn('enterprise.center.reading.lineHoles', holes.value.length, { n: formatNumber(holes.value.length, { locale: locale.value }) })));
</script>

<template>
  <p v-if="coverage.to === null" class="quiet">{{ word('nothingYet') }}</p>
  <div v-else class="days">
    <!-- Handed out whole each time, so it has no first day. -->
    <p v-if="parts.length === 0" class="quiet">{{ word('fromTheStart') }}</p>
    <div v-else class="line" role="img" :aria-label="`${word('line', ends)}. ${said}`">
      <span v-for="part in parts" :key="part.from" class="part" :class="{ 'part--hole': part.isHole }" :style="{ flexGrow: part.share }" />
    </div>
    <div v-if="parts.length > 0" class="ends"><span>{{ isolateFigures(ends.from) }}</span><span>{{ isolateFigures(ends.to) }}</span></div>
    <p v-if="holes.length > 0" class="holes">{{ said }}: <span v-for="(hole, nth) in holes.slice(0, FEW)" :key="hole">{{ nth > 0 ? (locale === 'ar' ? '، ' : ', ') : '' }}{{ isolateFigures(hole) }}</span><template v-if="holes.length > FEW"> …</template></p>
  </div>
</template>

<style scoped>
.days { display: grid; gap: var(--space-1); }
.line { display: flex; gap: var(--space-1); height: 10px; }
/*
 * Solid is what came through, and it is drawn in ink rather than in green: a bar that is whole carries one colour from
 * end to end on every kind of data, and a colour every line carries says nothing. The gap is the news, so the gap keeps
 * its colour.
 */
.part { flex-basis: 0; min-width: 3px; background: var(--text-3); }
.part:first-child { border-start-start-radius: var(--corner-mark); border-end-start-radius: var(--corner-mark); }
.part:last-child { border-start-end-radius: var(--corner-mark); border-end-end-radius: var(--corner-mark); }
/* An empty frame and not another colour: a gap is seen without telling two greens apart. */
.part--hole { background: none; border: 1.5px solid var(--warning-text); }
.ends { display: flex; justify-content: space-between; font-size: var(--type-1); color: var(--text-muted); font-variant-numeric: tabular-nums; }
.holes { margin: 0; font-size: var(--type-1); color: var(--warning-text); }
.quiet { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
</style>
