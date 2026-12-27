<script setup>
/* Who did what in this office, and when. It is read out of the one trail of the platform; nothing in it is changed or deleted here. */
import { computed } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import OpenableName from '../../../components/OpenableName.vue';
import TablePager from '../../../components/TablePager.vue';
import UiField from '../../../components/UiField.vue';
import UiInput from '../../../components/UiInput.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { formatDateTime, formatList } from '../../../lib/format.js';
import { nameOf, namesOf, pageOfEntry } from '../../../lib/workforce/gov.js';
import { toldAs } from '../../../lib/workforce/states.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t, locale } = useI18n();
const word = (key, values, otherwise) => t(`workforce.gov.trail.${key}`, values, otherwise);
const list = useWorkforceList((ask, params) => ask('/trail', params), ['action', 'person', 'from', 'to']);
const actionOf = (key) => t(`admin.audit.actions.${key}`, {}, word('another'));

const actions = computed(() => [{ value: '', label: word('allActions') }, ...(list.meta.value?.actions ?? []).map((key) => ({ value: key, label: actionOf(key) })).sort((one, other) => one.label.localeCompare(other.label, locale.value))]);
const people = computed(() => [{ value: '', label: word('allPeople') }, ...(list.meta.value?.people ?? []).map((one) => ({ value: String(one.id), label: one.name }))]);
const columns = computed(() => ['at', 'action', 'by', 'about', 'said'].map((key) => ({ key, label: word(`columns.${key}`), ...(key === 'at' ? { nowrap: true, width: '180px' } : { nowrap: ['by', 'about'].includes(key), nothing: (row) => key === 'said' && row.said.length === 0 }) })));

const aboutOf = (about) => (about ? word('about', { kind: word(`kinds.${about.kind}`, {}, word('record')), n: String(about.id) }) : null);
function sayOf(one) {
    if (one.names) return formatList(namesOf(one.names, locale.value), locale.value);
    const [from, to] = [one.from, one.to].map((side) => side && (one.what === 'state' ? stateOf(one.of, side) : nameOf(side, locale.value)));

    return from ? word('fromTo', { from, to: to ?? word('nothing') }) : to ?? word('nothing');
}
const stateOf = (of, state) => t(`workforce.parts.states.${of}.${toldAs(of, state).key}`);
</script>

<template>
  <WorkforcePage :title="t('workforce.gov.pages.trail')" :subtitle="word('subtitle')">
    <div class="narrow">
      <UiField :label="word('action')" for-id="trail-action"><UiSelect id="trail-action" :model-value="list.filters.value.action" :options="actions" @update:model-value="(action) => list.set({ action })" /></UiField>
      <UiField :label="word('person')" for-id="trail-person"><UiSelect id="trail-person" :model-value="list.filters.value.person" :options="people" @update:model-value="(person) => list.set({ person })" /></UiField>
      <UiField :label="word('from')" for-id="trail-from"><UiInput id="trail-from" type="date" :model-value="list.filters.value.from" @update:model-value="(from) => list.set({ from })" /></UiField>
      <UiField :label="word('to')" for-id="trail-to"><UiInput id="trail-to" type="date" :model-value="list.filters.value.to" @update:model-value="(to) => list.set({ to })" /></UiField>
    </div>
    <WorkforceRegion quiet framed :title="t('workforce.gov.pages.trail')" :resource="list.resource" :is-empty="(answer) => answer.data.length === 0" :empty="word(list.isNarrowed.value ? 'noneOfThese' : 'none')" :rows="8">
      <DataTable :columns="columns" :rows="list.rows.value">
        <template #cell-at="{ row }"><time :datetime="row.at">{{ formatDateTime(row.at, locale) }}</time></template>
        <template #cell-action="{ row }"><strong>{{ actionOf(row.action) }}</strong></template>
        <template #cell-by="{ row }"><bdi>{{ row.by?.name ?? word('platform') }}</bdi></template>
        <template #cell-about="{ row }"><OpenableName v-if="pageOfEntry(row.about)" :to="pageOfEntry(row.about)">{{ aboutOf(row.about) }}</OpenableName><template v-else>{{ aboutOf(row.about) }}</template></template>
        <template #cell-said="{ row }"><div><p v-for="one in row.said" :key="one.what" class="said"><span>{{ word(`said.${one.what}`) }}</span> {{ sayOf(one) }}</p></div></template>
      </DataTable>
      <TablePager :meta="list.meta.value" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" />
    </WorkforceRegion>
  </WorkforcePage>
</template>

<style scoped>
.narrow { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr)); gap: var(--space-3) var(--space-4); }
.said { margin: 0; line-height: var(--leading-body); overflow-wrap: anywhere; }
.said span { color: var(--text-muted); }
strong { font-weight: 500; }
</style>
