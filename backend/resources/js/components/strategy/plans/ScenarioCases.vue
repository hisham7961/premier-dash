<script setup>
/* What the figures of the last twelve months would have been under each scenario, beside what they were. Every figure of a scenario is supposed and says so. */
import { computed } from 'vue';
import CompareTable from '../CompareTable.vue';
import FigureValue from '../../FigureValue.vue';
import LaidAmounts from './LaidAmounts.vue';
import ListNotes from '../../legal/ListNotes.vue';
import SaidLines from '../SaidLines.vue';
import { daysOf, sentenceOf } from '../../../lib/strategy/words.js';
import { isolateFigures } from '../../figureText.js';
import { formatList } from '../../../lib/format.js';
import Tile from '../../layout/Tile.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { isAvailable, unavailableText } from '../../../lib/metric.js';
import { formatPoints } from '../../../lib/money.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    drawn: { type: Object, required: true },
    /** What leads the page, or what stands under it (`rest`). */
    part: { type: String, default: 'lead' },
    /** What is changed in a case, by the key of the case: it stands under its bar, and the case opens to be read. */
    changes: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.scenarios.${key}`, values);
const LINES = [['revenue', 'money'], ['cost_of_sales', 'money'], ['gross_profit', 'money'], ['gross_margin_percent', 'percent'], ['operating_expenses', 'money'], ['net_profit', 'money']];

const things = computed(() => [{ key: 'now', name: word('now') }, ...props.drawn.cases.map((one) => ({ key: String(one.item_id), name: one.name, note: t('metric.estimate') }))]);
/** Every figure of a case is supposed: its column says so once, and no figure in it again. */
const sure = (metric) => (metric ? { ...metric, state: isAvailable(metric) ? 'ok' : metric.state } : metric);
const shownOf = (thing, metric) => (thing.key === 'now' ? metric : sure(metric));
/** By how much a case moves a line. What it leaves as it was says so. */
const movedOf = (change, kind) => (Number(change.value) === 0 ? word('now') : kind === 'percent' ? formatPoints(change.value, { locale: locale.value, unit: t('metric.pointsUnit') }) : null);
const all = computed(() => [...LINES.map(([key, kind]) => ({ key, kind, label: word(`figures.${key}`) })), { key: 'break_even', kind: 'money', label: word('figures.break_even') }]);
/** A line nobody can fill in for any case is named once beneath, with the reason, and takes no room of its own. */
const isKnown = (line) => things.value.some((thing) => isAvailable(cellOf(thing, line).figure));
const lines = computed(() => all.value.filter(isKnown));
const unknown = computed(() => all.value.filter((line) => !isKnown(line)).map(({ label }) => label));
function cellOf(thing, line) {
    if (thing.key === 'now') return { figure: line.key === 'break_even' ? null : props.drawn.baseline[line.key] };
    const one = props.drawn.cases.find(({ item_id: id }) => String(id) === thing.key);

    return line.key === 'break_even' ? { figure: one.break_even?.revenue } : { figure: one.scenario[line.key], change: one.impact[line.key]?.change };
}
/** What was left of the year, and what would have been under each case: the last one is supposed. */
const left = computed(() => things.value.map((thing) => { const { figure, change } = cellOf(thing, { key: 'net_profit' });

    return { key: thing.key, name: thing.name, metric: figure, change: isAvailable(change) ? sure(change) : null, look: thing.key === 'now' ? 'full' : 'open', hue: 'violet', notes: props.changes[thing.key] ?? [], opens: thing.key in props.changes }; }));
/** Why something is not known and what the model leaves out, each once. */
const notes = computed(() => [...new Set([
    unknown.value.length > 0 ? word('unknown', { names: formatList(unknown.value, locale.value) }) : null,
    ...Object.values(props.drawn.baseline ?? {}).filter((one) => one && !isAvailable(one)).map((one) => unavailableText(one, t, locale.value)),
    ...props.drawn.cases.flatMap((one) => (one.warnings ?? []).map((it) => inLocale(it, 'message', locale.value))),
    ...props.drawn.cases.map((one) => (one.break_even ? inLocale(one.break_even, 'assumes', locale.value) : null)),
])].filter(Boolean));
</script>

<template>
  <Tile v-if="part === 'rest'" class="cases__all" :title="word('caption')" :wide="12">
    <CompareTable :things="things" :lines="lines" :caption="word('caption')">
      <template v-for="line in lines" :key="line.key" #[`cell-${line.key}`]="{ thing }">
        <span class="cases__cell">
          <FigureValue v-if="cellOf(thing, line).figure" :metric="shownOf(thing, cellOf(thing, line).figure)" :kind="line.kind" /><span v-else aria-hidden="true">–</span>
          <small v-if="isAvailable(cellOf(thing, line).change)"><template v-if="movedOf(cellOf(thing, line).change, line.kind)">{{ isolateFigures(movedOf(cellOf(thing, line).change, line.kind)) }}</template><FigureValue v-else :metric="sure(cellOf(thing, line).change)" signed /></small>
        </span>
      </template>
    </CompareTable>
    <ListNotes :notes="notes" />
  </Tile>
  <div v-else class="cases">
    <SaidLines v-if="drawn.why_none" :said="[drawn.why_none]" :title="word('none')" />
    <template v-else-if="drawn.cases.length > 0">
      <p>{{ isolateFigures(`${sentenceOf(drawn.note, locale)} ${daysOf(drawn.days, locale)}`) }}</p>
      <LaidAmounts :rows="left" against="now"><template #opened="{ row }"><slot name="opened" :id="row.key" /></template></LaidAmounts>
    </template>
  </div>
</template>

<style scoped>
.cases__all { --box-inset: 0px; --box-ground: transparent; }
.cases { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.cases p { margin: 0; max-width: 75ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.cases__cell { display: grid; justify-items: start; font-weight: 500; }
.cases__cell small { font-weight: 400; color: var(--text-3); }
</style>
