<script setup>
/*
 * The AI employees of the office as a fleet: how many there are, and of each its face, how it stands, what it is at now,
 * how good its work was, for whom it works and how far it may go. What it is at and how it fared come from the office
 * and from the performance, and where one of them is closed to the reader its column is not there.
 */
import { computed } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import HowGood from '../../../components/workforce/shared/HowGood.vue';
import LevelNote from '../../../components/workforce/shared/LevelNote.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OpenableName from '../../../components/OpenableName.vue';
import Register from '../../../components/layout/Register.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import TablePager from '../../../components/TablePager.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import ResourceState from '../../../components/ResourceState.vue';
import { STATES } from '../../../lib/workforce/states.js';
import { formatDate } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { theMeasure } from '../../../lib/workforce/quality.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const { t, locale } = useI18n();
const word = (key) => t(`workforce.people.employees.${key}`);
const list = useWorkforceList((ask, { state, ...params }) => ask('/employees', { ...params, ...(state ? { 'state[]': state } : {}) }), ['q', 'state', 'sort', 'direction']);

const states = computed(() => [{ value: '', label: word('anyState') }, ...Object.keys(STATES.deployment).filter((one) => one !== 'unknown').map((value) => ({ value, label: t(`workforce.parts.states.deployment.${value}`) }))]);
const [office, fared] = [useWorkforceResource((ask) => ask('/now')), useWorkforceResource((ask) => ask('/performance'))];
const nowOf = computed(() => Object.fromEntries((office.data.value?.data?.figures ?? []).map((one) => [one.id, one])));
const goodOf = computed(() => Object.fromEntries((fared.data.value?.data?.staff ?? []).map((one) => [one.who.id, one.measures])));
const columns = computed(() => [
    { key: 'name', label: word('name'), sortable: true }, { key: 'state', label: word('stands'), sortable: true },
    ...(office.data.value ? [{ key: 'now', label: word('now'), nothing: (row) => !nowOf.value[`d${row.id}`]?.doing }] : []),
    ...(fared.data.value ? [{ key: 'good', label: word('good'), nothing: (row) => theMeasure(goodOf.value[`d${row.id}`]) === null }] : []),
    { key: 'manager', label: word('manager') }, { key: 'level', label: word('level'), sortable: true }, { key: 'since', label: word('since'), sortable: true, nowrap: true },
]);
const rows = computed(() => list.rows.value.map((one) => ({ ...one, who: whoOf({ ...one, kind: 'employee' }), doing: nowOf.value[`d${one.id}`]?.doing ?? null })));
</script>

<template>
  <WorkforcePage :title="t('workforce.people.pages.employees')" :subtitle="word('subtitle')">
    <Register :label="t('workforce.people.pages.employees')" :noun="t('workforce.people.pages.employees')" :held="list.meta.value?.total ?? null">
      <template #acts>
        <OpenableLink class="way" to="/workforce/organisation">{{ word('organisation') }}</OpenableLink>
        <OpenableLink class="way" to="/workforce/studio">{{ word('studio') }}</OpenableLink>
      </template>
      <template #bar>
        <div class="by">
          <SearchField id="employees-q" :model-value="list.filters.value.q" :label="word('find')" @update:model-value="(q) => list.set({ q })" />
          <UiField :label="word('state')" for-id="employees-state"><UiSelect id="employees-state" :model-value="list.filters.value.state" :options="states" @update:model-value="(state) => list.set({ state })" /></UiField>
        </div>
      </template>
      <ResourceState :resource="list.resource" :rows="8">
        <NothingYet v-if="rows.length === 0" class="none" :text="list.isNarrowed.value ? t('workforce.parts.region.narrowed') : word('none')" />
        <DataTable v-else :columns="columns" :rows="rows" :sort="list.filters.value.sort || null" :direction="list.filters.value.direction || 'asc'" @sort="(by) => list.set(by)">
          <template #cell-name="{ row }"><WhoLine :who="row.who" /></template>
          <template #cell-state="{ row }"><div class="cell"><StateMark of="deployment" :state="row.state" /><small v-if="row.held_back.length > 0">{{ word('held') }}</small></div></template>
          <template #cell-now="{ row }"><span v-if="row.doing" class="now"><OpenableName :to="row.doing.to ?? null"><bdi>{{ row.doing.title ?? t('workforce.ops.list.closed') }}</bdi></OpenableName></span></template>
          <template #cell-good="{ row }"><HowGood :measures="goodOf[`d${row.id}`]" short /></template>
          <template #cell-manager="{ row }"><bdi>{{ inLocale(row.manager, 'name', locale) ?? t('workforce.parts.nobody') }}</bdi></template>
          <template #cell-level="{ row }"><LevelNote :level="row.level" short /></template>
          <template #cell-since="{ row }">{{ formatDate(row.state_at, locale) }}</template>
        </DataTable>
      </ResourceState>
      <template v-if="list.meta.value?.last_page > 1 || list.meta.value?.total > 25" #foot><TablePager :meta="list.meta.value" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" /></template>
    </Register>
  </WorkforcePage>
</template>

<style scoped>
.by { display: flex; flex-wrap: wrap; align-items: flex-end; gap: var(--space-3) var(--space-4); }
.by > :first-child { flex: 1 1 260px; max-width: 420px; }
.way { display: inline-flex; align-items: center; min-height: 44px; padding-inline: var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text-2); }
.cell { display: grid; justify-items: start; gap: var(--space-1); }
.cell small { font-size: var(--type-1); color: var(--watch); }
.now { display: -webkit-box; max-inline-size: 28ch; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; }
.none { background: none; }
</style>
