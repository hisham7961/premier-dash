<script setup>
/*
 * Papers on going into a market, with what each needs at its lowest point and brings back. None of them approves anything.
 * A state all of them share is said once under the table, and what stands in the way of one is said under its name.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FigureValue from '../../FigureValue.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatFacts, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf, STATE_TONES } from '../../../lib/strategy/markets.js';
import { sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useTellApart } from '../../../composables/useTellApart.js';
import NoteLine from '../../ui/NoteLine.vue';

const props = defineProps({ entries: { type: Array, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.entries.${key}`, values);
const columns = computed(() => [
    { key: 'name', label: word('name'), primary: true, prose: true }, { key: 'state', label: word('state') },
    { key: 'lowest', label: word('lowest'), numeric: true }, { key: 'net', label: word('net'), numeric: true }, { key: 'back', label: word('back'), numeric: true }, { key: 'open', label: word('open') },
]);
const about = (one) => formatFacts([asWritten(inLocale(one.market, 'name', locale.value)), word('version', { n: formatNumber(one.version, { locale: locale.value }), day: formatDate(one.changed_at, locale.value) })], locale.value);
const held = (one) => sentencesOf(one.in_the_way.map(({ said }) => said), locale.value).slice(0, 2);
const open = (one) => (one.asks_open > 0 ? isolateFigures(tn('strategy.markets.entries.openAsks', one.asks_open)) : word('allSettled'));
const grid = useTellApart(columns, () => props.entries, { keep: ['name', 'lowest', 'net', 'back'], of: (one, key) => (key === 'state' ? labelOf(one.state, locale.value) : key === 'open' ? open(one) : null) });
const link = (one) => `/strategy/expansion/${one.id}`;
</script>

<template>
  <DataTable :columns="grid.columns" :rows="entries" :row-to="link">
    <template #cell-name="{ row }">
      <span class="entry">
        <OpenableName :to="link(row)"><bdi>{{ row.name }}</bdi></OpenableName><small>{{ isolateFigures(about(row)) }}</small>
        <template v-if="row.in_the_way.length > 0"><small class="entry__held">{{ word('heldNow') }}</small><small v-for="said in held(row)" :key="said">{{ isolateFigures(said) }}</small></template>
      </span>
    </template>
    <template #cell-state="{ row }"><StatusChip :class="{ 'sr-only': grid.isQuiet(row, 'state') }" :tone="STATE_TONES[row.state.value]" :label="labelOf(row.state, locale)" /></template>
    <template #cell-lowest="{ row }"><FigureValue :metric="row.told.lowest_cash" /></template>
    <template #cell-net="{ row }"><FigureValue :metric="row.told.net_cash" /></template>
    <template #cell-back="{ row }"><FigureValue :metric="row.told.payback_months" kind="decimal" /></template>
    <template #cell-open="{ row }"><span :class="{ 'sr-only': grid.isQuiet(row, 'open') }">{{ open(row) }}</span></template>
  </DataTable>
  <NoteLine v-if="grid.notes.length > 0" :notes="grid.notes" />
</template>

<style scoped>
.entry { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; font-weight: 500; overflow-wrap: anywhere; }
.entry small { font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-3); }
.entry .entry__held { color: var(--watch); }
</style>
