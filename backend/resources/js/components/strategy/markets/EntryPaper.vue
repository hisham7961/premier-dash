<script setup>
/*
 * What one version of a paper says: its figures case by case, the money month by month, every line of the
 * plan with what it is for and how it is known, and what would stop us.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ChartFigure from '../ChartFigure.vue';
import DataTable from '../../DataTable.vue';
import FactList from '../../legal/FactList.vue';
import ForecastChart from '../../ForecastChart.vue';
import NothingYet from '../../legal/NothingYet.vue';
import ProjectFigures from '../ProjectFigures.vue';
import SaidLines from '../SaidLines.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { BASIS_TONES, labelOf, spanWords } from '../../../lib/strategy/markets.js';
import { formatFacts, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ version, plan, figures, what_for, stops, note, activity, offer_keys }`. */
    version: { type: Object, required: true },
    name: { type: String, required: true },
    offerName: { type: Function, default: () => null },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.entry.${key}`, values);
const base = computed(() => props.version.figures.cases.base);
/** Month nought is the start itself and has no month of its own; what is spent then is in the first month's sum. */
const months = computed(() => base.value.months.filter(({ month }) => month !== null));
const cash = computed(() => months.value.map((one) => ({ bucket: one.month, value: one.cash_so_far, state: 'estimated' })));
const days = computed(() => ({ start: months.value[0]?.month, end: months.value.at(-1)?.month }));

const columns = computed(() => [
    { key: 'name', label: word('line'), primary: true, prose: true },
    { key: 'amount', label: word('amount'), prose: true }, { key: 'basis', label: t('strategy.markets.numbers.basis') }, { key: 'source', label: t('strategy.markets.numbers.source'), prose: true },
]);
const rows = computed(() => props.version.plan.lines.map((line) => ({ ...line, id: line.key, about: formatFacts([labelOf(props.version.what_for[line.key], locale.value), t(`strategy.parts.project.kinds.${line.kind}`)], locale.value), amount: spanWords(line, { t, locale: locale.value }) })));
const facts = computed(() => [
    { key: 'activity', label: t('strategy.markets.form.activity'), value: props.version.activity },
    { key: 'offers', label: t('strategy.markets.form.offers'), value: formatList(props.version.offer_keys.map((key) => props.offerName(key)).filter(Boolean).map(asWritten), locale.value) || null, sentence: true },
    { key: 'note', label: t('strategy.markets.form.note'), value: props.version.note },
]);
</script>

<template>
  <CenterRegion :title="word('figures')" :subtitle="word('figuresNote')"><ProjectFigures :figures="version.figures" :name="name" /></CenterRegion>
  <CenterRegion :title="word('cash')">
    <ChartFigure :title="word('cashTitle')" :days="days" :unit="version.figures.currency" :method="[word('cashHow'), word('cashEstimate')]">
      <ForecastChart :history="cash" :label="word('cashTitle')" :currency="version.figures.currency" :currency-decimals="0" grain="month" :height="260" />
    </ChartFigure>
  </CenterRegion>
  <CenterRegion :title="word('lines')" :subtitle="word('linesNote')">
    <DataTable :columns="columns" :rows="rows" :most="15">
      <template #cell-name="{ row }"><span class="line"><bdi>{{ row.name }}</bdi><small>{{ row.about }}</small></span></template>
      <template #cell-amount="{ row }">{{ isolateFigures(row.amount) }}</template>
      <template #cell-basis="{ row }"><StatusChip :tone="BASIS_TONES[row.basis]" :label="t(`strategy.parts.project.bases.${row.basis}`)" /></template>
      <template #cell-source="{ row }"><bdi v-if="row.source">{{ row.source }}</bdi><span v-else class="line__none">{{ word('noSource') }}</span></template>
    </DataTable>
  </CenterRegion>
  <CenterRegion :title="word('stops')" :subtitle="word('stopsNote')">
    <SaidLines v-if="version.stops.length > 0" :said="version.stops" />
    <NothingYet v-else :text="word('noStops')" />
    <FactList class="about" :facts="facts" />
  </CenterRegion>
</template>

<style scoped>
.about { margin-block-start: var(--space-3); }
.line { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; font-weight: 500; overflow-wrap: anywhere; }
.line small { font-size: var(--type-1); font-weight: 400; color: var(--text-muted); }
.line__none { color: var(--text-muted); }
</style>
