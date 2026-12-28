<script setup>
/*
 * One measure over the months that are over. A line is drawn only through months that were counted in the same way,
 * a month without a share is a gap, and the table beneath names the version that was at work in each.
 */
import { computed, ref } from 'vue';
import ChartFigure from '../../strategy/ChartFigure.vue';
import DataTable from '../../DataTable.vue';
import TrendChart from '../../TrendChart.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { countsOf, markOf, shareText } from '../../../lib/workforce/quality.js';
import { decimalsOf } from '../../../lib/money.js';
import { formatBucket, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import StateMark from '../shared/StateMark.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** As `GET performance/{deployment}` tells them, the oldest first. */
    months: { type: Array, required: true },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.months.${key}`, values);
const all = computed(() => new Map(props.months.flatMap(({ measures }) => measures).map((one) => [one.key, one])));
/** Opens on the first one a share is known of, so that a line is seen where there is one. */
const chosen = ref(null);
const key = computed(() => (all.value.has(chosen.value) ? chosen.value : props.months.flatMap(({ measures }) => measures).find(({ share }) => share !== null)?.key ?? [...all.value.keys()][0] ?? null));
const about = computed(() => all.value.get(key.value) ?? null);
const options = computed(() => [...all.value.values()].map((one) => ({ value: one.key, label: inLocale(one, 'name', locale.value) })));
const rows = computed(() => props.months.map((month, id) => ({ id, ...month, measure: month.measures.find((one) => one.key === key.value) ?? null })).filter(({ measure }) => measure !== null));
const method = computed(() => rows.value.at(-1)?.method_version ?? null);
const alike = computed(() => rows.value.filter((one) => one.method_version === method.value));
const points = computed(() => alike.value.map(({ from, measure }) => ({ bucket: from, value: measure.share })));
const decimals = computed(() => decimalsOf(points.value.find(({ value }) => value !== null)?.value, 0));
const isDrawn = computed(() => points.value.filter(({ value }) => value !== null).length > 1);
const month = (row) => formatBucket(row.from, 'month', locale.value, { long: true });
/** Where another version came to work. */
const changes = computed(() => alike.value.filter((row, index) => index > 0 && row.version !== alike.value[index - 1].version).map((row) => word('versionFrom', { n: formatNumber(row.version, { locale: locale.value }), month: month(row) })));
const says = computed(() => [...changes.value, alike.value.length < rows.value.length ? word('otherMethod') : null].filter(Boolean));
const columns = computed(() => [
    { key: 'month', label: word('month') }, { key: 'version', label: word('version'), numeric: true }, { key: 'share', label: word('share'), numeric: true, align: 'end' },
    { key: 'counts', label: t('workforce.quality.measures.from'), sentence: true }, { key: 'state', label: t('workforce.quality.measures.state') },
]);
</script>

<template>
  <div class="months">
    <UiField class="months__which" :label="word('which')" for-id="months-measure"><UiSelect id="months-measure" :model-value="key" :options="options" @update:model-value="(value) => { chosen = value; }" /></UiField>
    <ChartFigure v-if="isDrawn" :title="inLocale(about, 'name', locale)" :days="{ start: alike[0].from, end: alike.at(-1).until }" unit="%" :says="says" :method="inLocale(about, 'how', locale)">
      <TrendChart :points="points" :label="inLocale(about, 'name', locale)" grain="month" :decimals="decimals" currency="%" :height="220" />
    </ChartFigure>
    <p v-else class="months__note">{{ word('noLine') }}</p>
    <DataTable :columns="columns" :rows="[...rows].reverse()" :most="6" framed>
      <template #cell-month="{ row }">{{ month(row) }}</template>
      <template #cell-version="{ row }">{{ row.version === null ? t('strategy.parts.notKnown') : formatNumber(row.version, { locale }) }}</template>
      <template #cell-share="{ row }">{{ shareText(row.measure.share, locale) ?? t('strategy.parts.notKnown') }}</template>
      <template #cell-counts="{ row }">{{ isolateFigures(countsOf(row.measure, t, locale) ?? '') }}</template>
      <template #cell-state="{ row }"><StateMark :told="markOf('measure', row.measure.state)" /></template>
    </DataTable>
  </div>
</template>

<style scoped>
.months { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.months__which { max-width: 22rem; }
.months__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
