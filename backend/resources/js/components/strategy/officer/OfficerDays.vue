<script setup>
/* Every day the adviser worked, with what came of it. A day opens above, in the place of the last one. */
import { computed, watch } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import { countsOf, RUN_TONES } from '../../../lib/strategy/officer.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/legalDuty.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const props = defineProps({
    /** The address a day opens at: `(id) => address`. */
    at: { type: Function, required: true },
    /** Goes up when something was done, so that the days are read again. */
    turn: { type: Number, default: 0 },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.cso.officer.days.${key}`, values);
const n = (value) => formatNumber(value, { locale: locale.value });
const { resource, rows: runs, meta, set } = useStrategyList((ask, params) => ask('/officer/runs', { per_page: 10, ...params }));
watch(() => props.turn, () => resource.load());

const columns = computed(() => [
    { key: 'on', label: word('on'), primary: true }, { key: 'state', label: word('state') }, { key: 'came', label: word('came'), prose: true },
    { key: 'steps', label: word('steps'), numeric: true }, { key: 'minutes', label: word('minutes'), numeric: true },
]);
const rows = computed(() => runs.value.map((run) => ({
    id: run.id, state: run.state, on: formatDate(run.on_day, locale.value).replaceAll(' ', '\u00a0'), steps: n(run.used.steps), minutes: n(run.used.minutes),
    came: inOneLine(countsOf(run.steps_by_state).map(({ state, many }) => word(`counts.${state}`, { n: n(many) })), locale.value),
})));
</script>

<template>
  <CenterRegion :title="word('title')" :resource="resource" :is-empty="() => rows.length === 0" :empty="word('none')">
    <DataTable :columns="columns" :rows="rows" :most="5" :row-to="(row) => at(row.id)">
      <template #cell-state="{ row }"><StatusChip :tone="RUN_TONES[row.state]" :label="word(`states.${row.state}`)" /></template>
      <template #cell-came="{ row }">{{ isolateFigures(row.came) }}</template>
    </DataTable>
    <TablePager v-if="meta && meta.last_page > 1" :meta="meta" :per-page-options="[10, 25, 50]" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
  </CenterRegion>
</template>
