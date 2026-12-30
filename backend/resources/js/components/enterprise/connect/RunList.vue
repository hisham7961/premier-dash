<script setup>
/* The readings of an account or of one source: what was read and how, what came, and why one did not come to its end. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FilterBar from '../../legal/FilterBar.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { RUN } from '../../../lib/enterprise/connecting.js';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { listOver } from '../../../composables/centerList.js';
import { say } from '../../../lib/enterprise/hub.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';

/** `{ account }` or `{ source }`, by its number. */
const props = defineProps({ of: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.runs.${key}`, values);
const api = useEnterpriseApi();
const list = listOver(useEnterpriseView, useEnterpriseResource)((ask, own) => ask('/runs', { ...own, ...props.of }), ['state'], { under: 'runs', also: () => JSON.stringify(props.of) });
const { rows, meta, filters, set } = list;
useWhileUnderWay(() => rows.value.some(({ state }) => ['queued', 'running'].includes(state.code)), list.resource.load);

const n = (value) => formatNumber(value, { locale: locale.value });
const STATES = ['queued', 'running', 'whole', 'partial', 'stopped', 'failed'];
const states = computed(() => [{ value: '', label: word('anyState') }, ...STATES.map((value) => ({ value, label: t(`enterprise.center.runs.states.${value}`) }))]);
const came = (row) => {
    const { seen, fresh, changed, refused, gone } = row.rows;
    if (row.state.code === 'queued') return [];

    return [seen === 0 ? word('nothingNew') : word('rows', { seen: n(seen), fresh: n(fresh), changed: n(changed) }), refused > 0 ? tn('enterprise.center.runs.refused', refused, { n: n(refused) }) : null, gone > 0 ? tn('enterprise.center.runs.gone', gone, { n: n(gone) }) : null].filter(Boolean);
};
const daysOf = (row) => (row.from ? [formatDate(row.from, locale.value), row.to ? formatDate(row.to, locale.value) : null].filter(Boolean).join(locale.value === 'ar' ? ' إلى ' : ' to ') : null);
/** Words of the provider that nobody described yet, each with how often it was told. */
const words = (row) => Object.keys(row.unknown.words);
const columns = computed(() => [
    { key: 'what', label: word('what'), primary: true }, { key: 'state', label: word('state') }, { key: 'came', label: word('came'), nothing: (row) => came(row).length === 0 }, { key: 'when', label: word('when') },
    ...(rows.value.some(({ may }) => may.length > 0) ? [{ key: 'act', label: '', nothing: ({ may }) => may.length === 0 }] : []),
]);

const dialog = useDialog(list.resource.load);
const stop = (row) => dialog.ask({ title: word('stopTitle'), body: word('stopSays'), action: word('stop'), said: word('stopped'), fields: [], send: () => api.put(`/runs/${row.id}/stop`) });
const goOn = (row) => dialog.ask({ title: word('goOn'), action: word('goOn'), said: word('wentOn'), fields: [], send: () => api.delete(`/runs/${row.id}/stop`) });
</script>

<template>
  <div class="runs">
    <FilterBar><UiField :label="word('state')" for-id="runs-state"><UiSelect id="runs-state" :model-value="filters.state" :options="states" @update:model-value="set({ state: $event })" /></UiField></FilterBar>
    <ResourceState :resource="list.resource" :rows="6">
      <NothingYet v-if="rows.length === 0" :text="word(list.isNarrowed.value ? 'noneFits' : 'none')"><UiButton v-if="list.isNarrowed.value" size="sm" @click="list.clear()">{{ t('enterprise.center.catalogue.showAll') }}</UiButton></NothingYet>
      <template v-else>
        <DataTable :columns="columns" :rows="rows" framed>
          <template #cell-what="{ row }"><span class="name">{{ say(row.dataset, locale) }}</span><span class="line quiet">{{ say(row.mode, locale) }}<template v-if="daysOf(row)">, {{ isolateFigures(daysOf(row)) }}</template></span></template>
          <template #cell-state="{ row }"><StatusChip :tone="RUN[row.state.code] ?? 'neutral'" :label="say(row.state, locale)" /><span v-if="row.why" class="line why">{{ say(row.why, locale) }}</span></template>
          <template #cell-came="{ row }">
            <span v-for="line in came(row)" :key="line" class="line">{{ isolateFigures(line) }}</span>
            <span v-if="words(row).length > 0" class="line quiet">{{ isolateFigures(word('unknown', { words: inOneLine(words(row), locale) })) }}</span>
          </template>
          <template #cell-when="{ row }">
            {{ formatDateTime(row.ended_at ?? row.began_at ?? row.asked_at, locale) }}
            <span v-if="row.asked_by" class="line quiet">{{ isolateFigures(word('by', { name: asWritten(row.asked_by.name) })) }}</span>
            <span v-if="row.next_at && row.tries > 0" class="line quiet">{{ isolateFigures(word('next', { at: formatDateTime(row.next_at, locale) })) }}</span>
          </template>
          <template #cell-act="{ row }">
            <UiButton v-if="row.may.includes('stop')" size="sm" variant="ghost" @click="stop(row)">{{ word('stop') }}</UiButton>
            <UiButton v-if="row.may.includes('go_on')" size="sm" variant="ghost" @click="goOn(row)">{{ word('goOn') }}</UiButton>
          </template>
        </DataTable>
        <TablePager v-if="meta && meta.last_page > 1" :meta="meta" :per-page-options="[]" @page="(page) => set({ page })" />
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </div>
</template>

<style scoped>
.runs { display: grid; gap: var(--space-3); }
.name { font-weight: 500; }
.line { display: block; font-size: var(--type-1); line-height: var(--leading-body); }
.quiet { color: var(--text-muted); }
.why { max-width: 34ch; }
</style>
