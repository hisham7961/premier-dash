<script setup>
/* The AI employees of the office: found by name, title, department and standing, each with whom it works for and how far it may go. */
import { computed } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import LevelNote from '../../../components/workforce/shared/LevelNote.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import TablePager from '../../../components/TablePager.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { STATES } from '../../../lib/workforce/states.js';
import { formatDate } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const { t, locale } = useI18n();
const word = (key) => t(`workforce.people.employees.${key}`);
const list = useWorkforceList((ask, { state, ...params }) => ask('/employees', { ...params, ...(state ? { 'state[]': state } : {}) }), ['q', 'state', 'sort', 'direction']);

const states = computed(() => [{ value: '', label: word('anyState') }, ...Object.keys(STATES.deployment).filter((one) => one !== 'unknown').map((value) => ({ value, label: t(`workforce.parts.states.deployment.${value}`) }))]);
const columns = computed(() => [
    { key: 'name', label: word('name'), sortable: true }, { key: 'state', label: word('stands'), sortable: true }, { key: 'manager', label: word('manager') },
    { key: 'level', label: word('level'), sortable: true }, { key: 'since', label: word('since'), sortable: true, nowrap: true },
]);
const rows = computed(() => list.rows.value.map((one) => ({ ...one, who: whoOf({ ...one, kind: 'employee' }) })));
</script>

<template>
  <WorkforcePage :title="t('workforce.people.pages.employees')" :subtitle="word('subtitle')">
    <template #actions>
      <OpenableLink class="way" to="/workforce/organisation">{{ word('organisation') }}</OpenableLink>
      <OpenableLink class="way" to="/workforce/studio">{{ word('studio') }}</OpenableLink>
    </template>
    <div class="by">
      <SearchField id="employees-q" :model-value="list.filters.value.q" :label="word('find')" @update:model-value="(q) => list.set({ q })" />
      <UiField :label="word('state')" for-id="employees-state"><UiSelect id="employees-state" :model-value="list.filters.value.state" :options="states" @update:model-value="(state) => list.set({ state })" /></UiField>
    </div>
    <WorkforceRegion :title="t('workforce.people.pages.employees')" quiet framed :resource="list.resource" :is-empty="(answer) => answer.data.length === 0" :empty="word('none')" :rows="8">
      <DataTable :columns="columns" :rows="rows" :sort="list.filters.value.sort || null" :direction="list.filters.value.direction || 'asc'" @sort="(by) => list.set(by)">
        <template #cell-name="{ row }"><WhoLine :who="row.who" /></template>
        <template #cell-state="{ row }"><div class="cell"><StateMark of="deployment" :state="row.state" /><small v-if="row.held_back.length > 0">{{ word('held') }}</small></div></template>
        <template #cell-manager="{ row }"><bdi>{{ inLocale(row.manager, 'name', locale) ?? t('workforce.parts.nobody') }}</bdi></template>
        <template #cell-level="{ row }"><LevelNote :level="row.level" short /></template>
        <template #cell-since="{ row }">{{ formatDate(row.state_at, locale) }}</template>
      </DataTable>
      <TablePager v-if="list.meta.value?.last_page > 1 || list.meta.value?.total > 25" class="pager" :meta="list.meta.value" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" />
    </WorkforceRegion>
  </WorkforcePage>
</template>

<style scoped>
.by { display: flex; flex-wrap: wrap; align-items: flex-end; gap: var(--space-3) var(--space-4); }
.by > :first-child { flex: 1 1 260px; max-width: 420px; }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.pager { padding-inline: var(--space-4); }
.cell { display: grid; justify-items: start; gap: var(--space-1); }
.cell small { font-size: var(--type-0); color: var(--text-muted); }
</style>
