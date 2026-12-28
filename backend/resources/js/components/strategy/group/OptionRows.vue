<script setup>
/* Options for capital in a table: what each is, what it takes and at worst, when it begins and how it stands. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FigureValue from '../../FigureValue.vue';
import ListNotes from '../../legal/ListNotes.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import { countryName } from '../../../lib/countries.js';
import { formatFacts } from '../../../lib/format.js';
import { isAvailable } from '../../../lib/metric.js';
import { monthOf, optionAt, toneOf } from '../../../lib/strategy/group.js';
import { sayFiguresAreSupposed } from '../../../composables/useEstimates.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    options: { type: Array, required: true },
    /** What a company is called, by its number, where the options are of several. */
    called: { type: Function, default: null },
});

const { t, locale } = useI18n();
// Every one of them is, and it stands once below the table instead of beside each amount.
sayFiguresAreSupposed();
const word = (key) => t(`strategy.group.options.${key}`);
const columns = computed(() => [
    { key: 'title', label: word('option'), primary: true, prose: true },
    ...(props.called ? [{ key: 'company', label: word('company') }] : []),
    { key: 'need', label: word('need'), numeric: true }, { key: 'atWorst', label: word('atWorst'), numeric: true }, { key: 'begins', label: word('begins') }, { key: 'state', label: word('state') },
]);
const rows = computed(() => props.options.map((one) => ({
    ...one, company: props.called?.(one.company_id), begins: monthOf(one.begins_in, locale.value) ?? t('strategy.group.options.notSaid'),
    about: formatFacts([t(`strategy.group.acts.${one.act}`), t(`strategy.group.subjects.${one.subject}`), countryName(one.country, locale.value)].filter(Boolean), locale.value),
    atWorst: isAvailable(one.need_at_worst) ? one.need_at_worst : null,
})));
</script>

<template>
  <DataTable :columns="columns" :rows="rows" :row-to="optionAt">
    <template #cell-title="{ row }"><OpenableName class="name" :to="optionAt(row)" @click.stop><bdi>{{ row.title }}</bdi></OpenableName><span class="more">{{ row.about }}</span></template>
    <template #cell-company="{ row }"><bdi>{{ row.company }}</bdi></template>
    <template #cell-need="{ row }"><FigureValue :metric="row.need" /></template>
    <template #cell-atWorst="{ row }"><FigureValue v-if="row.atWorst" :metric="row.atWorst" /><span v-else class="more">{{ word('notSaid') }}</span></template>
    <template #cell-state="{ row }"><StatusChip :tone="toneOf(row.state)" :label="t(`strategy.group.states.${row.state}`)" /></template>
  </DataTable>
  <ListNotes :notes="[word('supposed')]" />
</template>

<style scoped>
.name { font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.more { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
