<script setup>
/* The requests of the center for a yes, those that wait first. One the reader may not read is named and not opened up. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import FilterBar from '../../legal/FilterBar.vue';
import NothingYet from '../../legal/NothingYet.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { requestAt, REQUEST_STATES, REQUEST_TONES } from '../../../lib/strategy/board.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, locale } = useI18n();
const word = (key) => t(`strategy.board.requests.${key}`);
const { resource, rows: found, meta, filters, set, clear, isNarrowed } = useStrategyList((ask, params) => ask('/requests', params), ['status', 'operation']);

const every = computed(() => ({ value: '', label: t('strategy.board.all') }));
const states = computed(() => [every.value, ...REQUEST_STATES.map((value) => ({ value, label: t(`strategy.board.requests.states.${value}`) }))]);
const operations = computed(() => [every.value, ...(meta.value?.operations ?? []).map(({ key, name }) => ({ value: key, label: saidIn(name, locale.value) }))]);
const columns = computed(() => ['what', 'state', 'by', 'on', 'yours'].map((key) => ({ key, label: word(key), primary: key === 'what', prose: key === 'what' })));
const rows = computed(() => found.value.map((one) => ({
    id: one.id, one, what: one.withheld ? word('withheld') : asWritten(inLocale(one, 'title', locale.value)), operation: saidIn(one.operation_name, locale.value), state: t(`strategy.board.requests.states.${one.status}`), by: asWritten(one.requested_by?.name) || word('itself'),
    on: formatDate(one.requested_at, locale.value), yours: one.status !== 'pending' ? '' : word(one.may_answer ? 'waitsForYou' : 'waitsForOthers'),
})));
</script>

<template>
  <CenterRegion quiet framed :title="word('title')" :subtitle="word('subtitle')" :resource="resource" :rows="5">
    <FilterBar class="narrow">
      <UiField :label="word('state')" for-id="requests-state"><UiSelect id="requests-state" :options="states" :model-value="filters.status" @update:model-value="set({ status: $event })" /></UiField>
      <UiField :label="word('operation')" for-id="requests-operation"><UiSelect id="requests-operation" :options="operations" :model-value="filters.operation" @update:model-value="set({ operation: $event })" /></UiField>
    </FilterBar>
    <NothingYet v-if="rows.length === 0" :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')">
      <UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.board.showAll') }}</UiButton>
    </NothingYet>
    <DataTable v-else :columns="columns" :rows="rows" :row-to="(row) => requestAt(row.id)">
      <template #cell-what="{ row }"><span class="what"><strong>{{ isolateFigures(row.what) }}</strong><span>{{ row.operation }}</span></span></template>
      <template #cell-state="{ row }"><StatusChip :tone="REQUEST_TONES[row.one.status]" :label="row.state" /></template>
    </DataTable>
    <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
  </CenterRegion>
</template>

<style scoped>
.narrow { padding: var(--space-4) var(--space-4); }
.what { display: flex; flex-direction: column; gap: var(--space-1); }
.what span { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
