<script setup>
/* Every day the adviser worked, in words and figures: the table under the drawing of its days, folded, with the way to the days before those drawn. */
import { computed } from 'vue';
import ResourceState from '../../ResourceState.vue';
import DataTable from '../../DataTable.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import ListNotes from '../../legal/ListNotes.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import { countsOf, RUN_TONES } from '../../../lib/strategy/officer.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useTellApart } from '../../../composables/useTellApart.js';

const props = defineProps({
    /** The address a day opens at: `(id) => address`. */
    at: { type: Function, required: true },
    /** What `useStrategyList` gave for the days, which the drawing above is made of as well. */
    list: { type: Object, required: true },
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.cso.officer.days.${key}`, values);
const n = (value) => formatNumber(value, { locale: locale.value });
const { resource, rows: runs, meta, set } = props.list;

const columns = computed(() => [
    { key: 'on', label: word('on'), primary: true }, { key: 'state', label: word('state') }, { key: 'came', label: word('came'), prose: true },
    { key: 'steps', label: word('steps'), numeric: true }, { key: 'minutes', label: word('minutes'), numeric: true },
]);
const rows = computed(() => runs.value.map((run) => ({
    id: run.id, state: run.state, said: word(`states.${run.state}`), on: formatDate(run.on_day, locale.value).replaceAll(' ', '\u00a0'), steps: n(run.used.steps), minutes: n(run.used.minutes),
    came: inOneLine(countsOf(run.steps_by_state).map(({ state, many }) => word(`counts.${state}`, { n: n(many) })), locale.value),
})));
const grid = useTellApart(columns, rows, { keep: ['on', 'came', 'steps'], of: (row, key) => (key === 'state' ? row.said : row[key]) });
</script>

<template>
  <FoldedPart :label="word('title')" :says="meta ? tn('strategy.cso.officer.days.many', meta.total, { n: n(meta.total) }) : ''" :open="(meta?.page ?? 1) > 1 || Boolean(resource.error.value)">
   <ResourceState :resource="resource" :rows="4">
    <DataTable :columns="grid.columns" :rows="rows" :most="5" :row-to="(row) => at(row.id)">
      <template #cell-state="{ row }"><StatusChip :class="{ 'sr-only': grid.isQuiet(row, 'state') }" :tone="RUN_TONES[row.state]" :label="row.said" /></template>
      <template #cell-minutes="{ row }"><span class="num" :class="{ 'sr-only': grid.isQuiet(row, 'minutes') }">{{ row.minutes }}</span></template>
      <template #cell-came="{ row }">{{ isolateFigures(row.came) }}</template>
    </DataTable>
    <ListNotes v-if="grid.notes.length > 0" :notes="grid.notes" />
    <TablePager v-if="meta && meta.last_page > 1" :meta="meta" :per-page-options="[10, 25, 50]" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
   </ResourceState>
  </FoldedPart>
</template>
