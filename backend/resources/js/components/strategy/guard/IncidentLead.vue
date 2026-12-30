<script setup>
/*
 * What was found, with the figure behind it month after month, and under it the days of the matter itself: found, taken, what was asked for and
 * what was begun, each day a bead at its place between the first sign and now, with a thread to what was done on it.
 */
import { computed } from 'vue';
import Course from '../../charts/Course.vue';
import ConfidenceNote from '../ConfidenceNote.vue';
import ResourceState from '../../ResourceState.vue';
import SeverityChip from '../SeverityChip.vue';
import Tile from '../../layout/Tile.vue';
import { courseDays } from '../../../lib/strategy/incidents.js';
import { courseOf, nameOf } from '../../../lib/strategy/guard.js';
import { figure, isolateFigures } from '../../figureText.js';
import { formatBucket, formatDate } from '../../../lib/format.js';
import { formatDecimal } from '../../../lib/money.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ incident: { type: Object, required: true }, grips: { type: Object, default: () => ({}) } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.incident.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);
const day = (value) => formatDate(value, locale.value);

const asked = useStrategyResource((ask) => ask(`/guard/incidents/${props.incident.id}/course`), { also: () => props.incident.id });
const course = computed(() => asked.data.value?.data ?? null);
const drawn = computed(() => (course.value ? courseOf(course.value) : null));
const steps = computed(() => drawn.value.points.map(({ bucket }) => ({ key: bucket, short: formatBucket(bucket, 'month', locale.value), name: formatBucket(bucket, 'month', locale.value, { long: true }) })));
const unit = computed(() => drawn.value.currency ?? (['percent', 'percentage'].includes(course.value.kind) ? '%' : null));
const cell = (value) => (value === null ? t('metric.unavailable') : figure(formatDecimal(value, { decimals: drawn.value.decimals, locale: locale.value }), unit.value));
const table = computed(() => ({ head: [t('chart.table.period'), t('chart.table.value')], rows: drawn.value.points.map((point, index) => ({ key: point.bucket, cells: [steps.value[index].name, cell(point.value)] })) }));
const says = computed(() => [
    word(drawn.value.partialFrom === null ? 'courseSays' : 'coursePart', { day: day(drawn.value.until) }),
    ...(course.value.of_all ? [word('courseAll')] : []),
].join(' '));

const went = computed(() => {
    const { days, more } = courseDays(props.incident, new Date().toISOString());

    return days.map((one, index) => ({
        ...one, middle: ((index + 0.5) / days.length) * 100, name: day(one.day),
        lines: one.isSeen ? [tn('strategy.guard.incident.foundTimes', props.incident.seen_times)] : one.said.length > 0 ? one.said.map((each) => said(each.said)) : [word('foundFirst')],
        more: index === 1 && more > 0 ? tn('strategy.guard.incident.moreBefore', more) : null,
    }));
});
</script>

<template>
  <Tile rank="lead" class="found" :title="word('foundTitle')" :wide="12" :grips="grips">
    <template #acts><SeverityChip :severity="incident.severity" /></template>
    <p class="found__says">{{ isolateFigures(said(incident.said)) }}</p>
    <ConfidenceNote class="found__sure" :confidence="incident.confidence" />
    <ResourceState class="found__asked" :resource="asked" :rows="5">
    <p v-if="!drawn" class="found__none">{{ word('courseNone') }}</p>
    <figure v-else class="found__course">
      <figcaption>{{ nameOf(course, locale) }}<small>{{ isolateFigures(says) }}</small></figcaption>
      <Course :label="nameOf(course, locale)" :steps="steps" :lines="[{ key: 'value', name: nameOf(course, locale), values: drawn.points.map(({ value }) => value) }]" :currency="unit" :decimals="drawn.decimals" :part-from="drawn.partialFrom" :table="table" hue="teal" :height="200" bare />
    </figure>
    </ResourceState>
    <div class="went" :style="{ '--of': went.length }">
      <svg viewBox="0 0 100 40" preserveAspectRatio="none" aria-hidden="true">
        <line x1="0" y1="6" x2="100" y2="6" />
        <path v-for="one in went" :key="one.day" :d="`M${one.at} 6 C${one.at} 26 ${one.middle} 18 ${one.middle} 40`" />
      </svg>
      <i v-for="one in went" :key="one.day" class="went__bead" :class="{ 'is-seen': one.isSeen }" :style="{ '--at': one.at }" aria-hidden="true" />
      <ol :aria-label="word('wentTitle')">
        <li v-for="one in went" :key="one.day" :dir="locale === 'ar' ? 'rtl' : 'ltr'">
          <small v-if="one.more">{{ one.more }}</small>
          <strong>{{ one.name }}</strong>
          <span v-for="(line, index) in one.lines" :key="index">{{ isolateFigures(line) }}</span>
        </li>
      </ol>
    </div>
    <p v-if="incident.reopened_times > 0" class="found__again">{{ tn('strategy.guard.incident.reopened', incident.reopened_times) }}</p>
  </Tile>
</template>

<style scoped>
.found p { margin: 0; }
.found .found__says { max-width: 44rem; font-size: var(--type-3); line-height: var(--leading-head); text-wrap: pretty; }
.found__sure { margin-block-start: var(--space-2); }
.found .found__none { margin-block-start: var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.found__course { min-width: 0; margin: var(--space-4) 0 0; }
.found__course figcaption { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin-block-end: var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
.found__course small { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
/* Time runs from left to right in both languages. */
.went { position: relative; margin-block-start: auto; padding-block-start: var(--space-4); direction: ltr; }
.went svg { display: block; width: 100%; height: 40px; overflow: visible; }
.went line, .went path { fill: none; stroke: var(--teal); stroke-width: 1.5; vector-effect: non-scaling-stroke; }
.went path { stroke: var(--text-3); }
.went__bead { position: absolute; inset-block-start: calc(var(--space-4) + 6px); left: clamp(6px, calc(var(--at) * 1%), calc(100% - 6px)); width: 12px; height: 12px; border-radius: var(--corner-pill); background: var(--teal); translate: -50% -50%; }
.went__bead.is-seen { background: var(--tile); box-shadow: inset 0 0 0 3px var(--teal); }
.went ol { display: grid; grid-template-columns: repeat(var(--of), minmax(0, 1fr)); gap: var(--space-3); margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.went li { display: grid; align-content: start; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); text-align: center; overflow-wrap: anywhere; }
.went li strong { font-weight: var(--weight-name); }
.went li span, .went li small { font-size: var(--type-1); color: var(--text-2); }
.found .found__again { margin-block-start: var(--space-3); font-size: var(--type-1); color: var(--text-2); }
@media (max-width: 640px) {
    .went { direction: inherit; padding-inline-start: var(--space-5); }
    .went svg, .went__bead { display: none; }
    .went ol { grid-template-columns: minmax(0, 1fr); gap: 0; border-inline-start: 2px solid var(--teal); }
    .went li { position: relative; padding: 0 var(--space-4) var(--space-4); text-align: start; }
    .went li::before { content: ''; position: absolute; inset-block-start: 5px; inset-inline-start: -7px; width: 12px; height: 12px; border-radius: var(--corner-pill); background: var(--teal); }
    .went li:last-child { padding-block-end: 0; }
}
</style>
