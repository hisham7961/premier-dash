<script setup>
/*
 * The AI employees of the office: everyone who has a desk in one picture of the team, by what they are at now, and beside it whose work did not
 * hold in everything. Then all of them as a table: how each stands, what it is at, how good its work was, for whom it works and how far it may go.
 * What it is at and how it fared come from the office and from the performance, and where one of them is closed to the reader it is not there.
 */
import { computed } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import FellShort from '../../../components/workforce/people/FellShort.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import HowGood from '../../../components/workforce/shared/HowGood.vue';
import LeadArea from '../../../components/layout/LeadArea.vue';
import LevelNote from '../../../components/workforce/shared/LevelNote.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OpenableName from '../../../components/OpenableName.vue';
import Register from '../../../components/layout/Register.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import StateBlock from '../../../components/StateBlock.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import TablePager from '../../../components/TablePager.vue';
import TeamPicture from '../../../components/workforce/people/TeamPicture.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import SortField from '../../../components/SortField.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import { STATES } from '../../../lib/workforce/states.js';
import { formatDate } from '../../../lib/format.js';
import { inLocale, inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { measured, theMeasure } from '../../../lib/workforce/quality.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useI18n } from '../../../i18n/index.js';
import { useComing } from '../../../composables/useComing.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const { t, locale } = useI18n();
const word = (key) => t(`workforce.people.employees.${key}`);
const list = useWorkforceList((ask, { state, ...params }) => ask('/employees', { ...params, ...(state ? { 'state[]': state } : {}) }), ['q', 'state', 'sort', 'direction']);

const states = computed(() => [{ value: '', label: word('anyState') }, ...Object.keys(STATES.deployment).filter((one) => one !== 'unknown').map((value) => ({ value, label: t(`workforce.parts.states.deployment.${value}`) }))]);
const [office, fared] = [useWorkforceResource((ask) => ask('/now')), useWorkforceResource((ask) => ask('/performance'))];
/** Their picture is drawn once both are there: who is at work, and of whom something was counted. */
const isComing = useComing(office, fared);
const nowOf = computed(() => Object.fromEntries((office.data.value?.data?.figures ?? []).map((one) => [one.id, one])));
const goodOf = computed(() => Object.fromEntries((fared.data.value?.data?.staff ?? []).map((one) => [one.who.id, one.measures])));
const columns = computed(() => [
    { key: 'name', label: word('name'), sortable: true }, { key: 'state', label: word('stands'), sortable: true },
    ...(office.data.value ? [{ key: 'now', label: word('now'), nothing: (row) => !nowOf.value[`d${row.id}`]?.doing }] : []),
    ...(fared.data.value ? [{ key: 'good', label: word('good'), nothing: (row) => theMeasure(goodOf.value[`d${row.id}`]) === null }] : []),
    { key: 'manager', label: word('manager') }, { key: 'level', label: word('level'), sortable: true }, { key: 'since', label: word('since'), sortable: true, nowrap: true },
]);
const rows = computed(() => list.rows.value.map((one) => ({ ...one, who: whoOf({ ...one, kind: 'employee' }), doing: nowOf.value[`d${one.id}`]?.doing ?? null })));
/** Who is in the office now, where the reader may see it, and of whom something was counted. */
const team = computed(() => (office.data.value?.data?.figures ?? []).filter(({ being }) => being === 'ai'));
const counted = computed(() => (fared.data.value?.data?.staff ?? []).filter(({ measures }) => measures.some((one) => measured(one, t, locale.value) !== null)));
/** What could not be read is named: its column and its picture are missing, and the list of everybody stands all the same. What is closed to the reader is not there. */
const failed = computed(() => [{ of: office, name: word('inOffice') }, { of: fared, name: word('good') }].filter(({ of }) => of.data.value === null && ['error', 'offline'].includes(of.state.value)));
const leftOut = computed(() => (fared.data.value?.data?.staff ?? []).reduce((all, one) => all + (one.left_out ?? 0), 0));
/** What most rows say stands once under them. */
const isSmall = useNarrow('row');
const orders = computed(() => columns.value.filter(({ sortable }) => sortable).map(({ key, label }) => ({ key, label, first: 'asc' })));
const dayOf = (row) => formatDate(row.state_at, locale.value);
const usual = computed(() => (rows.value.length < 8 ? {} : { state: mostOf(({ state }) => state), level: mostOf(({ level }) => level), since: mostOf(dayOf) }));
const usually = computed(() => {
    const { state, level, since } = usual.value;
    const parts = [state && `${word('stands')}: ${t(`workforce.parts.states.deployment.${state}`)}`, level && t(`workforce.parts.level.names.${level}`), since && `${word('since')} ${since}`].filter(Boolean);

    return parts.length > 0 ? isolateFigures(t('workforce.people.employees.usual', { what: inOneLine(parts, locale.value) })) : null;
});
function mostOf(read) {
    const [most] = [...Map.groupBy(rows.value, read)].sort(([, one], [, other]) => other.length - one.length);

    return most && most[0] !== null && most[1].length * 2 > rows.value.length ? most[0] : null;
}
</script>

<template>
  <WorkforcePage :title="t('workforce.people.pages.employees')" :subtitle="word('subtitle')">
    <template #actions>
      <OpenableLink class="way" to="/workforce/organisation">{{ word('organisation') }}</OpenableLink>
      <OpenableLink class="way" to="/workforce/studio">{{ word('studio') }}</OpenableLink>
    </template>
    <PageComing v-if="isComing" state="loading" form="lead" :rows="[675]" />
    <LeadArea v-else-if="team.length > 0" class="first" form="step" :rows="[190, 190]" :label="word('inOffice')" :metric="{ value: office.data.value.data.counts?.employees ?? team.length, state: 'ok' }" kind="count">
      <TeamPicture :team="team" />
      <template v-if="counted.length > 0" #beside="{ grips }"><FellShort :staff="counted" :left-out="leftOut" :grips="grips" /></template>
    </LeadArea>
    <StateBlock v-for="{ of, name } in failed" :key="name" :state="of.state.value" :over="name" @retry="of.load()" />
    <Register :label="t('workforce.people.pages.employees')" :noun="t('workforce.people.pages.employees')" :held="list.meta.value?.total ?? null" :opening="isComing || team.length > 0 ? 'line' : 'band'">
      <template #bar>
        <FilterBar>
          <SearchField id="employees-q" :model-value="list.filters.value.q" :label="word('find')" @update:model-value="(q) => list.set({ q })" />
          <UiField :label="word('state')" for-id="employees-state"><UiSelect id="employees-state" :model-value="list.filters.value.state" :options="states" @update:model-value="(state) => list.set({ state })" /></UiField>
          <!-- On a phone the headings are gone that a desk presses to put the rows in order. -->
          <SortField v-if="isSmall" :sort="list.filters.value.sort || null" :direction="list.filters.value.direction || 'asc'" :fields="orders" @sort="(by) => list.set(by)" />
        </FilterBar>
      </template>
      <ResourceState :resource="list.resource" :rows="8">
        <NothingYet v-if="rows.length === 0" class="none" :text="list.isNarrowed.value ? t('workforce.parts.region.narrowed') : word('none')" />
        <DataTable v-else :columns="columns" :rows="rows" :sort="list.filters.value.sort || null" :direction="list.filters.value.direction || 'asc'" @sort="(by) => list.set(by)">
          <template #cell-name="{ row }"><WhoLine :who="row.who" /></template>
          <template #cell-state="{ row }"><div class="cell"><span v-if="row.state === usual.state" class="sr-only">{{ t(`workforce.parts.states.deployment.${row.state}`) }}</span><StateMark v-else of="deployment" :state="row.state" /><small v-if="row.held_back.length > 0">{{ word('held') }}</small></div></template>
          <template #cell-now="{ row }"><span v-if="row.doing" class="now" :title="row.doing.title ?? null"><OpenableName :to="row.doing.to ?? null"><bdi>{{ row.doing.title ?? t('workforce.ops.list.closed') }}</bdi></OpenableName></span></template>
          <template #cell-good="{ row }"><HowGood :measures="goodOf[`d${row.id}`]" short /></template>
          <template #cell-manager="{ row }"><bdi>{{ inLocale(row.manager, 'name', locale) ?? t('workforce.parts.nobody') }}</bdi></template>
          <template #cell-level="{ row }"><LevelNote :level="row.level" short :class="{ 'sr-only': row.level === usual.level }" /></template>
          <template #cell-since="{ row }"><span :class="{ 'sr-only': dayOf(row) === usual.since }">{{ dayOf(row) }}</span></template>
        </DataTable>
        <p v-if="usually" class="usual">{{ usually }}</p>
      </ResourceState>
      <template v-if="list.meta.value?.last_page > 1 || list.meta.value?.total > 25" #foot><TablePager :meta="list.meta.value" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" /></template>
    </Register>
  </WorkforcePage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 44px; padding-inline: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.first { margin-block-end: var(--space-5); }
.usual { margin: 0; padding: var(--space-3) var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.cell { display: grid; justify-items: start; gap: var(--space-1); }
.cell small { font-size: var(--type-1); color: var(--watch); }
.now { display: -webkit-box; max-inline-size: 28ch; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; }
@media (max-width: 640px) { .now { display: block; max-inline-size: none; } }
.none { background: none; }
</style>
