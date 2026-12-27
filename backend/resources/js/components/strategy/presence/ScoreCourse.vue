<script setup>
/*
 * The score over time. Days that were worked out by another method, or from more or less than the ones after
 * them, are on no line together: they are listed, with a mark where that changed.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ChartFigure from '../ChartFigure.vue';
import DataTable from '../../DataTable.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import SaidLines from '../SaidLines.vue';
import TrendChart from '../../TrendChart.vue';
import { dayOf, stretchesOf } from '../../../lib/strategy/presence.js';
import { cutDecimalString, decimalsOf } from '../../../lib/money.js';
import { formatNumber } from '../../../lib/format.js';
import { pointsOf, shareOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ trend: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.score.${key}`, values);
const stretches = computed(() => stretchesOf(props.trend.points));
/** Cut after one place, as the score is said everywhere else. */
const line = computed(() => stretches.value.line.map(({ on, value }) => ({ bucket: on, value: cutDecimalString(value, 1) })));
/** Which method it was says something only where there was more than one. */
const hasMethods = computed(() => new Set(props.trend.points.map((one) => one.model_version)).size > 1);
const columns = computed(() => [{ key: 'on', label: word('day'), primary: true }, { key: 'value', label: word('value'), numeric: true }, { key: 'coverage', label: word('coverage'), numeric: true }, ...(hasMethods.value ? [{ key: 'version', label: word('version'), numeric: true }] : [])]);
const rows = computed(() => [...stretches.value.listed].reverse().map((one) => ({ ...one, id: one.on })));
const change = computed(() => {
    const { change: by } = props.trend;

    if (by === null) return null;

    return Number(by) === 0 ? word('same') : word('changed', { change: `\u2066${Number(by) > 0 ? '+' : ''}${pointsOf(by, locale.value)}\u2069` });
});
</script>

<template>
  <CenterRegion class="course" :title="word('course')" :subtitle="word('courseSays')">
    <template #actions><slot /></template>
    <p v-if="rows.length < 2" class="note">{{ word('noCourse') }}</p>
    <template v-else>
      <p v-if="change" class="note">{{ change }}</p>
      <SaidLines v-else :said="trend.why_not_compared" />
      <ChartFigure v-if="line.length > 2" class="chart" :title="word('title')" :days="{ start: line[0].bucket, end: line.at(-1).bucket }"><TrendChart :points="line" :decimals="decimalsOf(line[0].value)" grain="day" :label="word('title')" :height="200" /></ChartFigure>
      <component :is="line.length > 2 ? FoldedPart : 'div'" class="days" v-bind="line.length > 2 ? { label: word('allDays') } : {}"><DataTable :columns="columns" :rows="rows">
        <template #cell-on="{ row }"><div>{{ dayOf(row.on, locale) }} <span v-if="row.breaks" class="more">{{ word(row.breaks === 'method' ? 'method' : 'known') }}</span></div></template>
        <template #cell-value="{ row }">{{ pointsOf(row.value, locale) ?? t('strategy.presence.notKnown') }}</template>
        <template #cell-coverage="{ row }">{{ shareOf(row.coverage, locale) }}</template>
        <template #cell-version="{ row }">{{ formatNumber(row.model_version, { locale }) }}</template>
      </DataTable></component>
    </template>
  </CenterRegion>
</template>

<style scoped>
.course { margin-block-start: var(--space-5); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.chart, .days { margin-block-start: var(--space-3); }
.more { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
