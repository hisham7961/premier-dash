<script setup>
/* Tables somebody brought in, and the way to bring another. Nothing is taken from one before a person looked at it. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import { formatDateTime } from '../../../lib/format.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow, useOpened } from '../../../composables/useKnow.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, locale } = useI18n();
const know = useKnow();
const api = useStrategyApi();
const opened = useOpened('import');
const word = (key, more) => t(`strategy.know.imports.${key}`, more);
const list = useStrategyList((ask, params) => ask('/evidence-imports', params), [], { under: 'tables' });
const dialog = useDialog((answer) => opened.open(answer.data.id));

const bring = () => dialog.ask({
    title: word('bringTitle'), body: word('bringBody'), action: word('bringAct'), said: null,
    fields: [
        { key: 'kind', type: 'choice', required: true, label: word('kind'), options: know.optionsOf('import_kinds') },
        { key: 'file', type: 'file', required: true, label: word('file'), hint: word('fileHint'), accept: '.csv,.xlsx' },
    ],
    send: ({ kind, file }) => { const form = new FormData(); form.append('kind', kind); form.append('file', file); return api.post('/evidence-imports', form); },
});

const TONES = { read: 'warning', taken: 'positive', dropped: 'neutral' };
const columns = computed(() => [{ key: 'file_name', label: word('file'), primary: true }, { key: 'kind', label: word('kind') }, { key: 'brought_by', label: word('broughtBy') }, { key: 'brought_at', label: word('broughtAt'), nowrap: true }, { key: 'state', label: word('state') }]);
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('note')" :resource="list.resource" :is-empty="(answer) => answer.data.length === 0" :empty="word('none')">
    <template #actions><UiButton size="sm" @click="bring">{{ word('bring') }}</UiButton></template>
    <DataTable :columns="columns" :rows="list.rows.value" :row-to="(row) => opened.at(row.id)">
      <template #cell-file_name="{ row }"><router-link class="name" :to="opened.at(row.id)" @click.stop><bdi>{{ row.file_name }}</bdi></router-link></template>
      <template #cell-kind="{ row }">{{ know.nameOf('import_kinds', row.kind) }}</template>
      <template #cell-brought_by="{ row }"><bdi>{{ row.brought_by?.name }}</bdi></template>
      <template #cell-brought_at="{ row }">{{ formatDateTime(row.brought_at, locale) }}</template>
      <template #cell-state="{ row }"><StatusChip :tone="TONES[row.state] ?? 'neutral'" :label="know.nameOf('import_states', row.state)" /></template>
    </DataTable>
    <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
  </CenterRegion>
  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.name { font-weight: 600; color: var(--text); overflow-wrap: anywhere; }
</style>
