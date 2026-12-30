<script setup>
/*
 * One table somebody brought: which column says what, what each row would be, and then taking it in or
 * leaving it. What is taken waits in the registers until somebody confirms it.
 */
import { computed, ref, watch } from 'vue';
import DataTable from '../../DataTable.vue';
import DecisionBar from '../DecisionBar.vue';
import FactList from '../../legal/FactList.vue';
import FormFields from '../../legal/FormFields.vue';
import OpenedRecord from './OpenedRecord.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import PageSection from '../../PageSection.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import RowCounts from './RowCounts.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime, formatFacts, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow } from '../../../composables/useKnow.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ id: { type: Number, required: true } });
const emit = defineEmits(['back', 'changed']);
const { t, locale } = useI18n();
const know = useKnow();
const api = useStrategyApi();
const word = (key, more) => t(`strategy.know.imports.${key}`, more);
const n = (value) => formatNumber(value ?? 0, { locale: locale.value });

const state = ref('');
const page = ref(1);
const table = useStrategyResource((ask) => ask(`/evidence-imports/${props.id}`, { ...(state.value ? { state: state.value } : {}), page: page.value }), { also: () => [props.id, state.value, page.value] });
const one = computed(() => table.data.value?.data ?? null);
const isWaiting = computed(() => one.value?.state === 'read');

const mapping = ref({});
watch(() => JSON.stringify([one.value?.id, one.value?.mapping]), () => {
    mapping.value = Object.fromEntries((one.value?.may_say ?? []).map((column) => [column, one.value.mapping[column] === undefined ? '' : String(one.value.mapping[column])]));
}, { immediate: true });
const fields = computed(() => one.value.may_say.map((column) => ({
    key: column, type: 'choice', label: know.nameOf('columns', column), placeholder: word('noColumn'), required: one.value.missing.includes(column),
    options: one.value.headings.map((heading, index) => ({ value: String(index), label: heading || word('column', { n: n(index + 1) }) })),
})));
const { busy, refusals, run } = useAct();
async function map() {
    const chosen = Object.fromEntries(Object.entries(mapping.value).filter(([, at]) => at !== '').map(([column, at]) => [column, Number(at)]));
    if (await run(() => api.put(`/evidence-imports/${props.id}/mapping`, { mapping: chosen }))) { page.value = 1; table.load(); }
}

const STATES = ['new', 'differs', 'known', 'problem', 'withheld'];
const TONES = { new: 'positive', differs: 'warning', known: 'neutral', problem: 'danger', withheld: 'warning' };
const tabs = computed(() => [{ value: '', label: word('every') }, ...STATES.filter((value) => value !== 'withheld' || one.value.counts?.withheld > 0).map((value) => ({ value, label: one.value.counts?.[value] === undefined ? know.nameOf('row_states', value) : `${know.nameOf('row_states', value)} (${n(one.value.counts[value])})` }))]);
const columns = computed(() => [
    { key: 'line', label: word('line'), numeric: true, width: '72px' },
    ...one.value.may_say.filter((column) => one.value.mapping[column] !== undefined).map((column, index) => ({ key: column, label: know.nameOf('columns', column), primary: index === 0 })),
    { key: 'becomes', label: word('becomes'), prose: true },
]);
const rows = computed(() => one.value.rows.map((row) => ({ ...row.said, line: n(row.line), becomes: row.state, why: formatList(row.details.map(({ en, ar }) => inLocale({ text: en, text_ar: ar }, 'text', locale.value)), locale.value) })));

const facts = computed(() => [
    { key: 'kind', label: word('kind'), value: know.nameOf('import_kinds', one.value.kind) },
    { key: 'brought', label: word('broughtBy'), value: formatFacts([one.value.brought_by ? asWritten(one.value.brought_by.name) : null, formatDateTime(one.value.brought_at, locale.value)], locale.value), sentence: true },
    { key: 'taken', label: word(one.value.state === 'dropped' ? 'droppedBy' : 'takenBy'), value: one.value.taken_by ? formatFacts([asWritten(one.value.taken_by.name), formatDateTime(one.value.taken_at, locale.value)], locale.value) : null, sentence: true },
    { key: 'counts', label: word('came'), value: one.value.state === 'taken' ? word('counts', { new: n(one.value.counts.new), known: n(one.value.counts.known), left: n(one.value.counts.left) }) : null, sentence: true },
]);

const acts = computed(() => (isWaiting.value ? [
    ...(one.value.missing.length === 0 ? [{ key: 'take', label: word('take'), main: true, body: word('takeBody'), said: word('taken') }] : []),
    { key: 'drop', label: word('drop'), danger: true, body: word('dropBody'), said: word('dropped') },
] : []));
const act = (key) => api.post(`/evidence-imports/${props.id}/${key}`, {});
const REGISTERS = { offers: '/strategy/brands?tab=offers&state=proposed', assets: '/strategy/assets?state=proposed', statements: '/strategy/knowledge?tab=waiting&state=proposed' };
</script>

<template>
  <OpenedRecord :resource="table" :back="word('back')" @back="emit('back')">
    <template v-if="one">
      <Tile rank="lead" :title="know.nameOf('import_states', one.state)" :wide="12">
        <h3 class="name"><bdi>{{ one.file_name }}</bdi></h3>
        <RowCounts v-if="one.counts && isWaiting" :counts="one.counts" />
        <template #foot><DecisionBar :acts="acts" :act="act" @done="table.load(); emit('changed')" /><router-link v-if="one.state === 'taken'" class="way" :to="REGISTERS[one.kind]">{{ word('toWhatWaits') }}</router-link></template>
      </Tile>
      <PageSection :title="word('about')"><FactList :facts="facts" /></PageSection>
      <template v-if="isWaiting">
        <!-- The columns were matched by their headings: they are read through where one is missing, and are one press away where all are there. -->
        <FoldedPart :label="word('mapping')" :says="word('mappingNote')" :open="one.missing.length > 0">
          <form class="map" @submit.prevent="map">
            <FormFields v-model="mapping" :fields="fields" />
            <p v-if="one.missing.length > 0" class="note">{{ isolateFigures(word('missing', { columns: formatList(one.missing.map((column) => know.nameOf('columns', column)), locale) })) }}</p>
            <RefusalNote :reasons="refusals" />
            <div><UiButton type="submit" :loading="busy">{{ word('map') }}</UiButton></div>
          </form>
        </FoldedPart>
        <PageSection v-if="one.missing.length === 0" :title="word('rows')" :subtitle="word('rowsNote')">
          <template #actions><SegmentedTabs :model-value="state" :options="tabs" :aria-label="word('becomes')" @update:model-value="state = $event; page = 1" /></template>
          <DataTable :columns="columns" :rows="rows" row-key="line" :empty-text="word('noRows')">
            <template #cell-becomes="{ row }"><StatusChip :tone="TONES[row.becomes]" :label="know.nameOf('row_states', row.becomes)" /><span v-if="row.why" class="note why">{{ row.why }}</span></template>
          </DataTable>
          <TablePager v-if="one.meta.last_page > 1" :meta="one.meta" :per-page-options="[one.meta.per_page]" @page="page = $event" />
        </PageSection>
      </template>
    </template>
  </OpenedRecord>
</template>

<style scoped>
.map { display: grid; gap: var(--space-3); padding: var(--space-4); background: var(--tile); border-radius: var(--corner-tile); }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.why { display: block; margin-block-start: var(--space-1); }
.way { font-size: var(--type-1); font-weight: 500; color: var(--text); text-decoration-line: underline; }
.name { margin: auto 0 var(--space-3); font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
</style>
