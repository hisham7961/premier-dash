<script setup>
/*
 * Products by the growth of their market and by our share of it beside the largest rival's. It is drawn only of
 * shares that are known or say what they stand for. Where they are not, it says so and shows what our own books
 * can tell in its place, which is no share of any market.
 */
import { computed } from 'vue';
import ChangeBadge from '../../ChangeBadge.vue';
import DataTable from '../../DataTable.vue';
import ExplainNotes from '../../ExplainNotes.vue';
import FigureValue from '../../FigureValue.vue';
import Tile from '../../layout/Tile.vue';
import KindShape from '../../marks/KindShape.vue';
import SaidLines from '../SaidLines.vue';
import ScatterPlot from '../ScatterPlot.vue';
import { inOneLine } from '../../../lib/bilingual.js';
import { daysOf, sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    drawn: { type: Object, required: true },
    /** What leads the page, or what stands under it (`rest`). */
    part: { type: String, default: 'lead' },
    /** What is missing stands beside it, where a product is added. */
    isToldBeside: Boolean,
});
const { t, locale } = useI18n();
const narrow = useNarrow('bar');
const word = (key, values) => t(`strategy.plans.fields.${key}`, values);

/** What the server tells as a bare number of a hundred, as the parts that write a figure take it. */
const ofAHundred = (value) => (value === null || value === undefined ? null : { state: 'ok', value });
/** As many as have room for a name each on the picture, where the window is wide. In a hand each has its number. */
const MOST_NAMED = 8;
const points = computed(() => props.drawn.drawn.map((one) => ({ key: one.item_id, name: `${one.name} (${sentenceOf(one.field.label, locale.value)})`, across: one.relative_share, up: one.growth, group: one.is_a_proxy ? 'proxy' : 'published' })));
const groups = computed(() => ['published', 'proxy'].filter((key) => points.value.some(({ group }) => group === key)).map((key) => ({ key, label: word(key) })));
const columns = computed(() => [
    { key: 'name', label: word(`by.${props.drawn.instead.by}`), primary: true },
    { key: 'sales', label: word('sales'), numeric: true }, { key: 'growth', label: word('salesGrowth'), numeric: true, figure: true },
    { key: 'share', label: word('ourOwnShare'), numeric: true, share: (row) => (row.share ? Number(row.share.value) / 100 : null) }, { key: 'margin', label: word('margin'), numeric: true },
]);
const rows = computed(() => props.drawn.instead.rows.map((one, index) => ({
    id: index, sales: one.sales, margin: one.margin, growth: ofAHundred(one.growth), share: ofAHundred(one.share_of_our_sales),
    name: inOneLine(Object.values(one.labels ?? {}).map((label) => (typeof label === 'object' ? sentenceOf(label, locale.value) : label)), locale.value) || word('unnamed'),
})));
</script>

<template>
  <Tile v-if="part === 'rest'" :title="word('instead')" :period="daysOf({ start: drawn.instead.from, end: drawn.instead.to }, locale)" :wide="12">
    <p class="fields__none">{{ sentenceOf(drawn.instead.said, locale) }}</p>
    <p v-if="rows.length === 0" class="fields__none">{{ sentenceOf(drawn.instead.why_none, locale) }}</p>
    <DataTable v-else :columns="columns" :rows="rows" :most="12">
      <template #cell-sales="{ row }"><FigureValue :metric="row.sales" /></template>
      <template #cell-growth="{ row }"><ChangeBadge v-if="row.growth" :percent="row.growth" /><FigureValue v-else :metric="null" /></template>
      <template v-for="key in ['share', 'margin']" :key="key" #[`cell-${key}`]="{ row }"><FigureValue :metric="row[key]" kind="percent" /></template>
    </DataTable>
  </Tile>
  <div v-else class="fields">
    <template v-if="points.length > 0">
      <p class="fields__none">{{ word('says') }}</p>
      <ScatterPlot
        :points="points" :groups="groups" :named="!narrow && points.length <= MOST_NAMED" :height="400"
        :across="{ label: word('across'), kind: 'number', min: 0, line: drawn.lines.share, lineLabel: word('shareLine') }"
        :up="{ label: word('up'), kind: 'percent', line: drawn.lines.growth, lineLabel: word('growthLine') }"
      />
      <ExplainNotes :title="t('strategy.parts.chart.method')" :notes="[...sentencesOf(drawn.notes, locale), drawn.lines_are_usual ? word('usualLines') : null].filter(Boolean)" />
    </template>
    <template v-if="drawn.refusal">
      <div class="fields__empty"><KindShape kind="bcg" is-open /><div><p class="fields__first">{{ sentenceOf(drawn.refusal, locale) }}</p><SaidLines v-if="!isToldBeside && drawn.missing.length > 0" :said="drawn.missing" /></div></div>
    </template>
    <SaidLines v-else-if="drawn.missing.length > 0" :said="drawn.missing" :title="word('missing')" />
  </div>
</template>

<style scoped>
.fields { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
/* The field with nothing on it yet, and beside it what would fill it. */
.fields__empty { --shape: clamp(160px, 20vw, 280px); --mark: var(--violet-lit); display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-6); }
.fields__empty > div { flex: 1 1 16rem; min-width: 0; }
.fields__first { margin: 0; max-width: 24ch; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); text-wrap: balance; }
.fields__first + * { margin-block-start: var(--space-4); }
@media (max-width: 640px) { .fields__empty { gap: var(--space-4); } .fields__empty .fields__first { font-size: var(--type-4); font-weight: var(--weight-name); } }
.fields__none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
