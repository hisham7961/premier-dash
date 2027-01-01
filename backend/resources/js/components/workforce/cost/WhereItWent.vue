<script setup>
/* The month told apart by one thing at a time, the dearest first, each with the way to its calls. What a row is made of is said under its amount only
 * where it is more than what was charged; what all of it took stands at the foot. */
import { computed, h, useId } from 'vue';
import DataTable from '../../DataTable.vue';
import Stretch from '../../marks/Stretch.vue';
import MoneyText from '../../MoneyText.vue';
import FilterBar from '../../legal/FilterBar.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import UsedLine from './UsedLine.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { WAYS, calledIn, digitsFor, shareOf, written } from '../../../lib/workforce/cost.js';
import { formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    month: { type: String, default: '' },
    way: { type: String, default: '' },
    /** `used` of the month: calls, tokens, runs and time together. */
    used: { type: Object, required: true },
});
const emit = defineEmits(['way']);

const { t, tn, locale } = useI18n();
const id = useId();
const say = (key) => t(`workforce.cost.by.${key}`);
const chosen = computed(() => (WAYS.includes(props.way) ? props.way : WAYS[0]));
const asked = computed(() => (props.month ? { month: props.month } : {}));
const answer = useWorkforceResource((ask) => ask(`/costs/by/${chosen.value}`, asked.value), { also: () => [chosen.value, asked.value] });

const PARTS = ['charged', 'estimated', 'held', 'total'];
/** The way the rows on screen were told apart by, which is the one chosen before until the next answer is there. */
const told = computed(() => answer.data.value?.data.by ?? chosen.value);
const rows = computed(() => (answer.data.value?.data.rows ?? []).map((row) => ({ ...row, id: row.of ?? 'none', name: calledIn(row, told.value, t, locale.value) })));
/** The dearest is the measure of the others. */
const most = computed(() => Math.max(0, ...rows.value.map(({ spent }) => Number(spent.total))));
const digits = computed(() => digitsFor(rows.value.flatMap(({ spent }) => PARTS.map((key) => spent[key]))));
const columns = computed(() => [
    { key: 'name', label: t(`workforce.cost.ways.${told.value}`) },
    { key: 'course', label: say('course'), nothing: () => true },
    { key: 'total', figure: true, label: `${t('workforce.cost.parts.total')} (USD)`, numeric: true, align: 'end' },
]);
/** What was estimated and what is held of an amount. Where nothing was charged beside it the word is enough. */
const partsOf = ({ spent }) => inOneLine(['charged', 'estimated', 'held'].filter((key, n, all) => Number(spent[key]) > 0 && all.some((one) => one !== 'charged' && Number(spent[one]) > 0))
    .map((key) => [t(`workforce.cost.parts.${key}`), Number(spent[key]) === Number(spent.total) ? null : written(spent[key], 'USD', locale.value, digits.value)].filter(Boolean).join(' ')), locale.value);
const took = ({ calls, tokens }) => inOneLine([tn('workforce.cost.lines.calls', calls, { n: formatNumber(calls, { locale: locale.value }) }), tokens === null ? t('workforce.cost.lines.tokensUnknown') : tn('workforce.cost.lines.tokens', tokens, { n: formatNumber(tokens, { locale: locale.value }) })], locale.value);
/** One bar, beside its name on a desk and under it in a hand, where the table has no place for it. */
const CourseOf = ({ row }) => h('span', { class: 'course', 'aria-hidden': 'true' }, [['charged', 'full'], ['estimated', 'open'], ['held', 'empty']].filter(([key]) => Number(row.spent[key]) > 0)
    .map(([part, look]) => h(Stretch, { key: part, look, hue: 'coral', round: 6, style: { inlineSize: `${shareOf(row.spent[part], most.value)}%` } })));
CourseOf.props = ['row'];
const linesOf = (row) => (row.of === null ? null : { path: '/workforce/costs/lines', query: { ...asked.value, [`of_${told.value}`]: String(row.of) } });
</script>

<template>
  <WorkforceRegion :title="say('title')" :subtitle="say('note')" :resource="answer" :is-empty="() => rows.length === 0" :empty="say('none')" framed>
    <template #actions>
      <FilterBar><UiField :label="say('choose')" :for-id="id">
        <UiSelect :id="id" :model-value="chosen" :options="WAYS.map((value) => ({ value, label: t(`workforce.cost.ways.${value}`) }))" @update:model-value="(way) => emit('way', way)" />
      </UiField></FilterBar>
    </template>
    <DataTable :columns="columns" :rows="rows" :row-to="linesOf" :most="10">
      <template #cell-course="{ row }"><CourseOf :row="row" /></template>
      <template #cell-name="{ row }"><div class="named"><div><bdi>{{ row.name }}</bdi></div><small>{{ isolateFigures(took(row)) }}</small><CourseOf class="course--hand" :row="row" /></div></template>
      <template #cell-total="{ row }"><span class="named"><MoneyText class="amount" :value="row.spent.total" currency="USD" :decimals="digits" :show-currency="false" /><small v-if="partsOf(row)">{{ isolateFigures(partsOf(row)) }}</small></span></template>
    </DataTable>
    <UsedLine :used="used" class="used" />
  </WorkforceRegion>
  <!-- What all of it took came with the month: it is told where the rows do not answer or are none. -->
  <UsedLine v-if="rows.length === 0" :used="used" class="used" />
</template>

<style scoped>
.named { display: grid; }
.named small { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.named > .course--hand { display: none; }
.course { display: flex; gap: var(--space-1); inline-size: 100%; min-inline-size: 160px; block-size: 28px; }
.amount { font-size: var(--type-3); font-weight: var(--weight-figure); }
.used { padding: var(--space-3) var(--space-5) var(--space-5); }
.course > * { flex: none; }
@media (max-width: 640px) {
    .named > .course--hand { display: flex; margin-block-start: var(--space-2); }
}
</style>
