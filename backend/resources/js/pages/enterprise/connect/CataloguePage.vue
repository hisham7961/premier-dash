<script setup>
/* Every provider that is known here: what it can tell, what it asks of the owner, how far its connection is proven, and what can be brought by file instead. */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import StatusChip from '../../../components/StatusChip.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { CONNECTOR } from '../../../lib/enterprise/connecting.js';
import { formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.catalogue.${key}`, values);
const route = useRoute();
const router = useRouter();
const named = (one) => inLanguage(locale.value, one.name, one.name_ar);
const list = (all) => all.join(locale.value === 'ar' ? '، ' : ', ');

const known = useEnterpriseResource(async (ask) => {
    const [connectors, accounts] = await Promise.all([ask('/connectors'), ask('/accounts')]);

    return { connectors: connectors.data, accounts: accounts.data };
});
const AREAS = ['commerce', 'marketing', 'payments', 'banking', 'logistics', 'technology', 'own'];
const area = computed(() => (AREAS.includes(route.query.area) ? route.query.area : ''));
const search = computed(() => String(route.query.search ?? ''));
const set = (changes) => router.replace({ query: Object.fromEntries(Object.entries({ ...route.query, ...changes }).filter(([, value]) => value)) });
const areas = computed(() => [{ value: '', label: word('everyArea') }, ...AREAS.map((value) => ({ value, label: word(`areas.${value}`) }))]);

const accountsOf = (one) => (known.data.value?.accounts ?? []).filter(({ provider, state }) => provider.key === one.key && !['disconnected', 'retired'].includes(state)).length;
const fits = (one) => {
    const typed = search.value.trim().toLocaleLowerCase();

    return typed === '' || [one.name, one.name_ar, one.key, ...one.datasets.flatMap((it) => [it.name, it.name_ar])].some((text) => text.toLocaleLowerCase().includes(typed));
};
const groups = computed(() => AREAS.filter((key) => area.value === '' || area.value === key)
    .map((key) => ({ key, rows: (known.data.value?.connectors ?? []).filter((one) => one.area === key && fits(one)).map((one) => ({ ...one, id: one.key, accounts: accountsOf(one) })) }))
    .filter(({ rows }) => rows.length > 0));
const asks = (one) => (one.signs_in === null ? null : one.has_consent ? word('consent') : word(`signs.${one.signs_in}`));
const columns = computed(() => [
    { key: 'name', width: '18%', label: word('provider'), primary: true }, { key: 'tells', width: '27%', label: word('tells'), nothing: ({ datasets }) => datasets.length === 0 }, { key: 'asks', width: '17%', label: word('asks'), nothing: (row) => asks(row) === null },
    { key: 'state', width: '22%', label: word('proven') }, { key: 'file', width: '16%', label: word('byFile'), nothing: ({ by_file_named: files }) => files.length === 0 },
]);
</script>

<template>
  <EnterprisePage :title="t('enterprise.center.pages.catalogue')" :subtitle="word('subtitle')">
    <FilterBar>
      <SearchField id="catalogue-search" :model-value="search" :label="word('search')" :placeholder="word('searchHint')" @update:model-value="set({ search: $event })" />
      <UiField :label="word('area')" for-id="catalogue-area"><UiSelect id="catalogue-area" :model-value="area" :options="areas" @update:model-value="set({ area: $event })" /></UiField>
    </FilterBar>
    <ResourceState :resource="known" :rows="10">
      <NothingYet v-if="groups.length === 0" :text="word('noneFits')"><UiButton size="sm" @click="set({ search: '', area: '' })">{{ word('showAll') }}</UiButton></NothingYet>
      <PageSection v-for="group in groups" :key="group.key" :title="word(`areas.${group.key}`)" framed>
        <DataTable :columns="columns" :rows="group.rows" row-key="key" :row-to="(row) => ({ path: `/enterprise/integrations/catalogue/${row.key}`, query: route.query.entity ? { entity: route.query.entity } : {} })">
          <template #cell-name="{ row }"><bdi class="name">{{ named(row) }}</bdi><span v-if="row.accounts > 0" class="line quiet">{{ isolateFigures(tn('enterprise.center.catalogue.connected', row.accounts, { n: formatNumber(row.accounts, { locale }) })) }}</span></template>
          <template #cell-tells="{ row }"><span class="line tells">{{ list(row.datasets.map(named)) }}</span></template>
          <template #cell-asks="{ row }">{{ asks(row) }}<span v-if="row.costs" class="line quiet why">{{ inLanguage(locale, row.costs.en, row.costs.ar) }}</span></template>
          <template #cell-state="{ row }"><StatusChip :tone="CONNECTOR[row.state] ?? 'neutral'" :label="inLanguage(locale, row.state_label, row.state_label_ar)" /><span v-if="row.why" class="line quiet why">{{ isolateFigures(inLanguage(locale, row.why, row.why_ar)) }}</span></template>
          <template #cell-file="{ row }"><span class="line">{{ list(row.by_file_named.map(named)) }}</span></template>
        </DataTable>
      </PageSection>
      <div class="else">
        <p><OpenableLink to="/enterprise/integrations/files">{{ word('file') }}</OpenableLink> {{ word('fileSays') }}</p>
        <p><OpenableLink to="/enterprise/connectors/written">{{ word('written') }}</OpenableLink> {{ word('writtenSays') }}</p>
      </div>
    </ResourceState>
  </EnterprisePage>
</template>

<style scoped>
.name { font-weight: 500; }
.line { display: block; font-size: var(--type-1); line-height: var(--leading-body); }
.tells { max-width: 40ch; }
.quiet { color: var(--text-muted); }
/* The whole of it stands on the page of the provider. */
.why { display: -webkit-box; overflow: hidden; max-width: 34ch; -webkit-box-orient: vertical; -webkit-line-clamp: 2; }
.else { display: grid; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.else p { margin: 0; }
.else a { display: block; font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
