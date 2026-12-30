<script setup>
/*
 * Products by the growth of their market and by our share of it beside the largest rival's. It is drawn only of
 * shares that are known or say what they stand for. Where they are not, it says so and shows what our own books
 * can tell in its place, which is no share of any market.
 */
import { computed } from 'vue';
import ChartFigure from '../ChartFigure.vue';
import DataTable from '../../DataTable.vue';
import FigureValue from '../../FigureValue.vue';
import PageSection from '../../PageSection.vue';
import SaidLines from '../SaidLines.vue';
import ScatterPlot from '../ScatterPlot.vue';
import { inOneLine } from '../../../lib/bilingual.js';
import { daysOf, sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ drawn: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.fields.${key}`, values);

const points = computed(() => props.drawn.drawn.map((one) => ({ key: one.item_id, name: `${one.name} (${sentenceOf(one.field.label, locale.value)})`, across: one.relative_share, up: one.growth, group: one.is_a_proxy ? 'proxy' : 'published' })));
const groups = computed(() => ['published', 'proxy'].filter((key) => points.value.some(({ group }) => group === key)).map((key) => ({ key, label: word(key) })));
const columns = computed(() => [
    { key: 'name', label: word(`by.${props.drawn.instead.by}`), primary: true },
    { key: 'sales', label: word('sales'), numeric: true }, { key: 'growth', label: word('salesGrowth'), numeric: true },
    { key: 'share', label: word('ourOwnShare'), numeric: true }, { key: 'margin', label: word('margin'), numeric: true },
]);
const rows = computed(() => props.drawn.instead.rows.map((one, index) => ({
    id: index, sales: one.sales, margin: one.margin, growth: one.growth, share: one.share_of_our_sales,
    name: inOneLine(Object.values(one.labels ?? {}).map((label) => (typeof label === 'object' ? sentenceOf(label, locale.value) : label)), locale.value) || word('unnamed'),
})));
</script>

<template>
  <div class="fields">
    <ChartFigure v-if="points.length > 0" :title="word('title')" :says="word('says')" :method="[...sentencesOf(drawn.notes, locale), drawn.lines_are_usual ? word('usualLines') : null].filter(Boolean)">
      <ScatterPlot
        :points="points" :groups="groups"
        :across="{ label: word('across'), kind: 'number', min: 0, line: drawn.lines.share, lineLabel: word('shareLine') }"
        :up="{ label: word('up'), kind: 'percent', line: drawn.lines.growth, lineLabel: word('growthLine') }"
      />
    </ChartFigure>
    <SaidLines v-if="drawn.refusal" :said="[drawn.refusal, ...drawn.missing]" :title="word('notDrawn')" />
    <SaidLines v-else-if="drawn.missing.length > 0" :said="drawn.missing" :title="word('missing')" />
    <PageSection v-if="drawn.instead" :title="word('instead')" :subtitle="`${sentenceOf(drawn.instead.said, locale)} ${daysOf({ start: drawn.instead.from, end: drawn.instead.to }, locale)}`">
      <p v-if="rows.length === 0" class="fields__none">{{ sentenceOf(drawn.instead.why_none, locale) }}</p>
      <DataTable v-else class="fields__table" :columns="columns" :rows="rows" :most="12">
        <template #cell-sales="{ row }"><FigureValue :metric="row.sales" /></template>
        <template v-for="key in ['growth', 'share', 'margin']" :key="key" #[`cell-${key}`]="{ row }"><FigureValue :metric="row[key]" kind="percent" /></template>
      </DataTable>
    </PageSection>
  </div>
</template>

<style scoped>
.fields { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.fields__none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
@media (min-width: 761px) { .fields__table { overflow: clip; background: var(--tile); border-radius: var(--corner-tile); } }
</style>
