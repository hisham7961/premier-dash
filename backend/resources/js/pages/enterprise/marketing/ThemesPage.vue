<script setup>
/* What each creative is about, in a word of the company. The platforms neither tell it nor see it. */
import { computed } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { listOver } from '../../../composables/centerList.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const word = (key, values) => t(`enterprise.marketing.themes.${key}`, values);
const api = useEnterpriseApi();
const list = listOver(useEnterpriseView, useEnterpriseResource)((ask, own) => ask('/creative-themes', own), ['search', 'without']);
const { rows, meta, filters, set } = list;
const known = computed(() => list.resource.data.value?.themes ?? []);
const mayWrite = computed(() => useAuthStore().can('enterprise.improve'));
const dialog = useDialog(list.resource.load);
const creatives = computed(() => rows.value.map((one) => ({ ...one, id: `${one.source}:${one.key}` })));
const columns = () => [{ key: 'headline', label: word('creative'), primary: true }, { key: 'account', label: word('account') }, { key: 'format', label: word('format') }, { key: 'theme', label: word('theme') }, ...(mayWrite.value ? [{ key: 'act', label: '' }] : [])];
const say = (one) => dialog.ask({
    title: word('say'), action: t('app.save'), body: word('means'), said: word('kept'), held: { theme: one.theme ?? '' },
    fields: [{ key: 'theme', type: 'text', label: word('theme'), hint: word('hint'), options: known.value.map((value) => ({ value, label: value })), wide: true }],
    send: ({ theme }) => api.put('/creative-themes', { source: one.source, creatives: [one.key], theme: theme ?? null }),
});
</script>

<template>
  <EnterprisePage :title="t('enterprise.marketing.pages.themes')" :subtitle="word('subtitle')">
    <FilterBar>
      <SearchField id="themes-search" :label="word('search')" :model-value="filters.search" @update:model-value="set({ search: $event })" />
      <UiField :label="word('theme')" for-id="themes-without"><UiSelect id="themes-without" :model-value="filters.without" :options="[{ value: '', label: word('all') }, { value: '1', label: word('without') }]" @update:model-value="set({ without: $event })" /></UiField>
    </FilterBar>
    <ResourceState :resource="list.resource" :rows="6">
      <NothingYet v-if="rows.length === 0" :text="word(list.isNarrowed.value ? 'noneFits' : 'nothing')"><UiButton v-if="list.isNarrowed.value" size="sm" @click="list.clear()">{{ word('showAll') }}</UiButton></NothingYet>
      <template v-else>
        <DataTable :columns="columns()" :rows="creatives" framed>
          <template #cell-headline="{ row }"><bdi class="name">{{ row.headline ?? row.key }}</bdi></template>
          <template #cell-account="{ row }"><bdi>{{ row.account }}</bdi></template>
          <template #cell-format="{ row }">{{ word(`formats.${row.format ?? 'unknown'}`) }}</template>
          <template #cell-theme="{ row }"><bdi v-if="row.theme">{{ row.theme }}</bdi><span v-else class="none">{{ word('notSaid') }}</span></template>
          <template #cell-act="{ row }"><UiButton size="sm" variant="secondary" :aria-label="word('sayOf', { name: row.headline ?? row.key })" @click="say(row)">{{ word(row.theme ? 'changeIt' : 'say') }}</UiButton></template>
        </DataTable>
        <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="(page) => set({ page })" />
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.name { overflow-wrap: anywhere; }
.none { font-size: var(--type-1); color: var(--text-muted); }
</style>
