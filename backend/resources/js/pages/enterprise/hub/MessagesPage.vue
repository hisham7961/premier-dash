<script setup>
/* What providers tell by themselves: the address each source has for it, and every message with what became of it. */
import { computed } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import DoorList from '../../../components/enterprise/hub/DoorList.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StatusChip from '../../../components/StatusChip.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { STATE, aboutOf, say } from '../../../lib/enterprise/hub.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { listOver } from '../../../composables/centerList.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.hub.messages.${key}`, values);
const api = useEnterpriseApi();
const doors = useEnterpriseResource((ask) => ask('/hooks'));
const list = listOver(useEnterpriseView, useEnterpriseResource)((ask, own) => ask('/messages', own), ['state']);
const { rows, meta, filters, set } = list;
const states = computed(() => [{ value: '', label: word('anyState') }, ...(meta.value?.states ?? []).map((one) => ({ value: one.code, label: say(one, locale.value) }))]);

const dialog = useDialog(list.resource.load);
const again = (row) => dialog.ask({
    title: word('againTitle'), action: word('again'), said: word('againDone'),
    fields: [{ key: 'why', type: 'long', label: t('enterprise.hub.why'), hint: t('enterprise.hub.whyHint'), required: true, wide: true }],
    send: (body) => api.post(`/messages/${row.id}/again`, body),
});
const came = (row) => (row.why ? [say(row.why, locale.value)] : row.read.map((one) => `${say(one, locale.value)}: ${formatNumber(one.count, { locale: locale.value })}`));
const columns = computed(() => [
    { key: 'about', label: word('about'), primary: true }, { key: 'state', label: word('state') }, { key: 'came', label: word('came'), nothing: (row) => came(row).length === 0 }, { key: 'source', label: t('enterprise.hub.source') },
    { key: 'kind', label: word('kind') }, { key: 'at', label: word('received'), nowrap: true }, ...(rows.value.some(({ may }) => may.length > 0) ? [{ key: 'act', label: '', nothing: ({ may }) => may.length === 0 }] : []),
]);
const about = (row) => aboutOf({ about: row.dataset, about_key: row.key }, locale.value);
</script>

<template>
  <EnterprisePage :title="t('enterprise.hub.pages.messages')" :subtitle="word('subtitle')">
    <PageSection :title="word('doors')"><ResourceState :resource="doors" :rows="3"><DoorList :doors="doors.data.value.data" :days="doors.data.value.refused_days" @changed="doors.load()" /></ResourceState></PageSection>
    <PageSection :title="word('list')">
      <FilterBar><UiField :label="word('state')" for-id="messages-state"><UiSelect id="messages-state" :model-value="filters.state" :options="states" @update:model-value="set({ state: $event })" /></UiField></FilterBar>
      <ResourceState :resource="list.resource" :rows="6">
        <NothingYet v-if="rows.length === 0" :text="list.isNarrowed.value ? t('enterprise.hub.noneFits') : word('none')"><UiButton v-if="list.isNarrowed.value" size="sm" @click="list.clear()">{{ t('enterprise.hub.showAll') }}</UiButton></NothingYet>
        <template v-else>
          <DataTable :columns="columns" :rows="rows" framed>
            <template #cell-about="{ row }"><span class="name">{{ about(row) ?? row.kind }}</span><span v-if="row.is_withheld" class="line quiet">{{ t('enterprise.hub.withheld') }}</span></template>
            <template #cell-state="{ row }"><StatusChip :tone="STATE[row.state.code]" :label="say(row.state, locale)" /></template>
            <template #cell-came="{ row }"><span v-for="line in came(row)" :key="line" class="line">{{ isolateFigures(line) }}</span><span v-if="row.next_at && row.tries > 0" class="line quiet">{{ isolateFigures(t('enterprise.hub.trace.next', { at: formatDateTime(row.next_at, locale) })) }}</span></template>
            <template #cell-source="{ row }"><bdi>{{ row.source.name }}</bdi></template>
            <template #cell-kind="{ row }"><bdi class="mono">{{ row.kind }}</bdi></template>
            <template #cell-at="{ row }">{{ formatDateTime(row.received_at, locale) }}</template>
            <template #cell-act="{ row }"><UiButton v-if="row.may.includes('again')" size="sm" variant="ghost" @click="again(row)">{{ word('again') }}</UiButton></template>
          </DataTable>
          <TablePager v-if="meta && meta.last_page > 1" :meta="meta" :per-page-options="[]" @page="(page) => set({ page })" />
        </template>
      </ResourceState>
    </PageSection>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.name { font-weight: 500; overflow-wrap: anywhere; }
.line { display: block; font-size: var(--type-1); line-height: var(--leading-body); }
.quiet { color: var(--text-muted); }
.mono { font-family: var(--font-mono, monospace); font-size: var(--type-1); }
</style>
