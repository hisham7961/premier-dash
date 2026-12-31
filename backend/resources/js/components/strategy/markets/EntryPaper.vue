<script setup>
/*
 * What one version of a paper says: its figures case by case, every line of the plan with its months drawn, what it is for and how it is
 * known, and what would stop us. What belongs beside the figures, as the law does for the newest version, stands in the slot `near`.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import EntryStops from './EntryStops.vue';
import LineMonths from './LineMonths.vue';
import ProjectFigures from '../ProjectFigures.vue';
import StatusChip from '../../StatusChip.vue';
import { BASIS_TONES, labelOf, spanWords } from '../../../lib/strategy/markets.js';
import { formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { known } from '../../charts/scale.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ version, plan, figures, what_for, stops, note, activity, offer_keys }`. */
    version: { type: Object, required: true },
    name: { type: String, required: true },
    offerName: { type: Function, default: () => null },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.entry.${key}`, values);
/** The highest amount of any line in one currency: what its columns are measured against. */
const top = (currency) => Math.max(1, ...props.version.plan.lines.filter((line) => line.currency === currency).flatMap(({ amounts }) => Object.values(amounts ?? {}).map((amount) => Math.abs(known(amount) ?? 0))));
const span = computed(() => Math.max(1, props.version.figures.months, ...props.version.plan.lines.map(({ amounts }) => Math.max(0, ...Object.keys(amounts ?? {}).map(Number)) + 1)));

/** In a hand a line is its name, its amount, its months and how it is known; where it is from is read once it is opened. */
const narrow = useNarrow('row');
const columns = computed(() => [
    { key: 'name', label: word('line'), primary: true, prose: true }, { key: 'months', label: t('strategy.markets.entry.cash') },
    { key: 'amount', label: word('amount'), prose: true, figure: true }, { key: 'basis', label: t('strategy.markets.numbers.basis'), prose: !narrow.value, beside: true },
    ...(narrow.value ? [{ key: 'source', label: t('strategy.markets.numbers.source'), prose: true }] : []),
]);
const rows = computed(() => props.version.plan.lines.map((line) => ({ ...line, id: line.key, about: formatFacts([labelOf(props.version.what_for[line.key], locale.value), t(`strategy.parts.project.kinds.${line.kind}`)], locale.value), amount: spanWords(line, { t, locale: locale.value }) })));
/** One case alone is a short list, and its lines stand beside it. */
const isOne = computed(() => Object.values(props.version.figures.cases).filter(Boolean).length === 1);
</script>

<template>
  <div class="paper" :class="{ 'paper--near': $slots.near, 'paper--one': !$slots.near && isOne }">
    <CenterRegion :title="word('figures')" :subtitle="word('figuresNote')"><ProjectFigures :figures="version.figures" :name="name" /></CenterRegion>
    <slot name="near" />
    <CenterRegion :title="word('lines')" :subtitle="word('linesNote')">
      <DataTable :columns="columns" :rows="rows" :most="15">
        <template #cell-name="{ row }"><span class="line"><bdi>{{ row.name }}</bdi><small>{{ row.about }}</small></span></template>
        <template #cell-months="{ row }"><LineMonths :amounts="row.amounts" :months="span" :top="top(row.currency)" :hue="row.kind === 'revenue' ? 'violet' : 'coral'" /></template>
        <template #cell-amount="{ row }">{{ isolateFigures(row.amount) }}</template>
        <template #cell-basis="{ row }"><span class="line line--basis"><StatusChip :tone="BASIS_TONES[row.basis]" :label="t(`strategy.parts.project.bases.${row.basis}`)" /><small v-if="!narrow">{{ t('strategy.markets.numbers.source') }}: <bdi>{{ row.source ?? word('noSource') }}</bdi></small></span></template>
        <template #cell-source="{ row }"><bdi>{{ row.source ?? word('noSource') }}</bdi></template>
      </DataTable>
    </CenterRegion>
    <CenterRegion v-if="$slots.near" :title="word('stops')" :subtitle="word('stopsNote')"><EntryStops :version="version" :offer-name="offerName" /></CenterRegion>
  </div>
</template>

<style scoped>
.paper { display: grid; grid-template-columns: minmax(0, 1fr); align-items: start; gap: var(--space-2); }
@media (min-width: 1100px) { .paper--near { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); } .paper--one { grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); } }
.line { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; font-weight: 500; overflow-wrap: anywhere; }
.line small { font-size: var(--type-1); font-weight: 400; color: var(--text-3); }
</style>
