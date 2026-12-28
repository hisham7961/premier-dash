<script setup>
/* What was tried in advertising: what runs first, with how it was compared beside what was seen. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StatusChip from '../../../components/StatusChip.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { STATES, STATE_TONES, hasEndedEarly } from '../../../lib/enterprise/experiments.js';
import { entityOf } from '../../../lib/enterprise/money.js';
import { formatDate } from '../../../lib/format.js';
import { listOver } from '../../../composables/centerList.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useExperimentActs } from '../../../composables/useExperimentActs.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const route = useRoute();
const word = (key, values) => t(`enterprise.marketing.${key}`, values);
const list = listOver(useEnterpriseView, useEnterpriseResource)((ask, own) => ask('/experiments', own), ['state']);
const { rows, meta, filters, set } = list;
const { dialog, write } = useExperimentActs(list.resource.load);
const mayWrite = computed(() => useAuthStore().can('enterprise.improve'));
const states = computed(() => ['', ...STATES].map((value) => ({ value, label: word(value ? `states.${value}` : 'everyState') })));
const columns = () => [{ key: 'title', label: word('title'), primary: true }, { key: 'state', label: word('state') }, { key: 'days', label: word('days') }, { key: 'how', label: word('howCompared') }, { key: 'verdict', label: word('seen') }];
const daysOf = ({ starts_on: from, ends_on: to }) => (from === null ? word('noDays') : to === null ? word('since', { from: formatDate(from, locale.value) }) : word('fromTo', { from: formatDate(from, locale.value), to: formatDate(to, locale.value) }));
</script>

<template>
  <EnterprisePage :title="t('enterprise.marketing.pages.experiments')" :subtitle="word('subtitle')">
    <template v-if="mayWrite" #actions><UiButton variant="primary" @click="write">{{ word('write.open') }}</UiButton></template>
    <FilterBar v-if="rows.length > 0 || list.isNarrowed.value">
      <UiField :label="word('state')" for-id="tried-state"><UiSelect id="tried-state" :model-value="filters.state" :options="states" @update:model-value="set({ state: $event })" /></UiField>
    </FilterBar>
    <ResourceState :resource="list.resource" :rows="5">
      <NothingYet v-if="rows.length === 0" :text="word(list.isNarrowed.value ? 'noneFits' : 'nothingTried')"><UiButton v-if="list.isNarrowed.value" size="sm" @click="list.clear()">{{ word('showAll') }}</UiButton></NothingYet>
      <template v-else>
        <DataTable :columns="columns()" :rows="rows" framed>
          <template #cell-title="{ row }"><OpenableLink class="name" :to="{ path: `/enterprise/marketing/experiments/${row.id}`, query: entityOf(route) }"><bdi>{{ row.title }}</bdi></OpenableLink></template>
          <template #cell-state="{ row }"><StatusChip :label="word(`states.${row.state}`)" :tone="STATE_TONES[row.state]" /></template>
          <template #cell-days="{ row }">{{ daysOf(row) }}</template>
          <template #cell-how="{ row }">{{ word(row.result ? `results.${row.result}` : `controls.${row.control}`) }}</template>
          <template #cell-verdict="{ row }"><span :class="{ none: !row.verdict }">{{ word(row.verdict ? `verdicts.${row.verdict}` : 'notRead') }}</span><span v-if="hasEndedEarly(row)" class="early">{{ word('endedBefore') }}</span></template>
        </DataTable>
        <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="(page) => set({ page })" />
        <p class="note">{{ word('chanceOnly') }}</p>
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.name { display: inline-flex; align-items: center; min-height: 32px; color: var(--brand-ink); font-weight: 600; overflow-wrap: anywhere; }
.none, .note { font-size: 13px; line-height: 1.7; color: var(--text-muted); }
.note { margin: 12px 0 0; }
.early { display: block; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
</style>
