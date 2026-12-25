<script setup>
/*
 * What a result says, whole: its answer, and under it the figures, tables and findings the answer rests on,
 * what stayed unknown, what was assumed and where it was read. Every figure was measured by an engine and says
 * of which day it is; a text by a model stands apart and names who wrote it.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FigureValue from '../../FigureValue.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import GapsNote from '../../strategy/GapsNote.vue';
import ModelWords from '../../strategy/ModelWords.vue';
import SaidLines from '../../strategy/SaidLines.vue';
import SeverityChip from '../../strategy/SeverityChip.vue';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { kindOf, metricOf, reasonsOf } from '../../../lib/workforce/quality.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** As `GET results/{id}` and the `result.content` of a review tell it. */
    result: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.result.${key}`, values);
const reasons = computed(() => reasonsOf(props.result));
const partOf = computed(() => new Map(props.result.parts.map((one) => [one.key, saidIn(one.title, locale.value)])));
const figures = computed(() => props.result.figures.map((one, index) => ({ ...one, id: index, metric: metricOf(one, reasons.value), kind: kindOf(one) })));
/** Only where they differ: said once above the table where every figure is of one day. */
const days = computed(() => [...new Set(props.result.figures.map((one) => one.as_of).filter(Boolean))]);
const figureColumns = computed(() => [
    { key: 'label', label: word('figure') },
    ...(days.value.length > 1 ? [{ key: 'as_of', label: word('day'), nowrap: true }] : []),
    { key: 'value', label: word('value'), numeric: true, sentence: true, align: 'end' },
]);
const whyNone = (metric) => (metric.state === 'unavailable' ? (locale.value === 'ar' ? metric.detail_ar : metric.detail) : null);

const tables = computed(() => props.result.tables.map((table) => ({
    ...table,
    name: saidIn(table.title, locale.value),
    shown: table.columns.map((column) => ({ key: column.key, label: saidIn(column.label, locale.value) ?? column.key, kind: column.kind, ...(column.kind === 'figure' ? { numeric: true, sentence: true, align: 'end' } : {}) })),
    lines: table.rows.map((row, id) => ({ ...row, row_number: id })),
})));
/** A figure stands in its cell with its currency, or as the bare number of a statement. */
const figureOf = (cell, kind) => (cell !== null && typeof cell === 'object' && ('value' in cell || 'low' in cell) ? cell
    : kind === 'figure' && typeof cell !== 'object' && cell !== '' && Number.isFinite(Number(cell)) ? { value: String(cell) } : null);
const isBothWays = (cell) => cell !== null && typeof cell === 'object' && ('en' in cell || 'ar' in cell);
const written = (cell, kind) => {
    if (cell === null || cell === undefined || cell === '') return t('strategy.parts.notKnown');
    if (kind === 'day') return formatDate(cell, locale.value);
    if (isBothWays(cell)) return saidIn(cell, locale.value);

    return typeof cell === 'object' ? inLocale(cell, 'name', locale.value) ?? inLocale(cell, 'title', locale.value) ?? inLocale(cell, 'text', locale.value) ?? '' : String(cell);
};

const unknown = computed(() => props.result.unknown.map(({ why }) => why).filter(Boolean));
/** Steps that were to give something and did not. */
const without = computed(() => props.result.parts.filter((one) => one.why !== null).map((one) => ({ text: `${saidIn(one.title, 'en')}: ${one.why.text}`, text_ar: `${saidIn(one.title, 'ar')}: ${one.why.text_ar}` })));
const bothWays = (list) => list.map(({ words }) => ({ text: words.en, text_ar: words.ar }));
const coverage = computed(() => props.result.coverage.map((one) => word('covered', {
    part: partOf.value.get(one.part) ?? word('all'), n: formatNumber(one.covered, { locale: locale.value }), all: formatNumber(one.of, { locale: locale.value }),
})));
const words = computed(() => props.result.words);
</script>

<template>
  <div class="content">
    <div v-if="result.answer.length > 0" class="content__answer"><p v-for="(line, index) in result.answer" :key="index" dir="auto">{{ isolateFigures(inLocale(line, 'text', locale)) }}</p></div>
    <p v-else class="content__none">{{ word('noAnswer') }}</p>
    <ModelWords v-if="words" :words="words" :by="word('wordedBy', { model: words.model, when: formatDateTime(words.at, locale) })" />

    <section v-if="figures.length > 0">
      <h3>{{ word('figures') }}</h3>
      <p v-if="days.length === 1" class="content__note">{{ isolateFigures(word('ofDay', { day: formatDate(days[0], locale) })) }}</p>
      <DataTable :columns="figureColumns" :rows="figures" :most="12" framed>
        <template #cell-label="{ row }">{{ saidIn(row.label, locale) }}</template>
        <template #cell-as_of="{ row }">{{ row.as_of ? formatDate(row.as_of, locale) : t('strategy.parts.notKnown') }}</template>
        <template #cell-value="{ row }">
          <span class="content__value"><FigureValue :metric="row.metric" :kind="row.kind" /><small v-if="row.estimated">{{ word('estimated') }}</small><small v-if="whyNone(row.metric)">{{ whyNone(row.metric) }}</small></span>
        </template>
      </DataTable>
    </section>

    <section v-for="table in tables" :key="`${table.part}.${table.key}`">
      <h3>{{ table.name }}</h3>
      <DataTable :columns="table.shown" :rows="table.lines" row-key="row_number" :most="10" framed>
        <template v-for="column in table.shown" :key="column.key" #[`cell-${column.key}`]="{ row }">
          <FigureValue v-if="figureOf(row[column.key], column.kind)" :metric="metricOf(figureOf(row[column.key], column.kind), reasons)" :kind="kindOf(figureOf(row[column.key], column.kind))" />
          <bdi v-else>{{ written(row[column.key], column.kind) }}</bdi>
        </template>
      </DataTable>
    </section>

    <section v-if="result.findings.length > 0">
      <h3>{{ word('findings') }}</h3>
      <ul class="content__found">
        <li v-for="(one, index) in result.findings" :key="index"><SeverityChip v-if="one.severity" :severity="one.severity" /><span dir="auto">{{ isolateFigures(saidIn(one.words, locale)) }}</span></li>
      </ul>
    </section>

    <SaidLines v-if="result.advice.length > 0" :title="word('advice')" :said="bothWays(result.advice)" />
    <GapsNote v-if="unknown.length > 0" :gaps="unknown" />
    <SaidLines v-if="without.length > 0" :title="word('without')" :said="without" />
    <SaidLines v-if="result.assumptions.length > 0" :title="word('assumptions')" :said="bothWays(result.assumptions)" />
    <FoldedPart v-if="result.sources.length > 0" :label="tn('workforce.parts.result.evidence', result.sources.length)">
      <ul class="content__sources">
        <li v-for="(one, index) in result.sources" :key="index"><bdi>{{ one.title ?? partOf.get(one.part) ?? word('record') }}</bdi><small v-if="one.as_of">{{ isolateFigures(word('ofDay', { day: formatDate(one.as_of, locale) })) }}</small></li>
      </ul>
    </FoldedPart>
    <SaidLines v-if="coverage.length > 0" :title="word('coverage')" :said="coverage" />
  </div>
</template>

<style scoped>
.content { display: grid; grid-template-columns: minmax(0, 1fr); gap: 18px; }
.content > * { min-width: 0; }
.content__answer { max-width: 46rem; font-size: 15px; line-height: 1.8; }
.content__answer p { margin: 0 0 6px; overflow-wrap: anywhere; }
.content__answer p:first-child { font-size: 16.5px; font-weight: 600; }
.content h3 { margin: 0 0 6px; font-size: 14.5px; line-height: 1.6; }
.content__none, .content__note { margin: 0 0 6px; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
.content__value { display: inline-grid; justify-items: end; }
.content__value small { max-width: 20rem; font-size: 12.5px; line-height: 1.6; color: var(--text-muted); white-space: normal; }
.content__found, .content__sources { display: grid; gap: 8px; margin: 0; padding: 0; list-style: none; font-size: 14px; line-height: 1.7; }
.content__found li { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 10px; }
.content__sources li { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 16px; }
.content__sources small { font-size: 12.5px; color: var(--text-muted); }
</style>
