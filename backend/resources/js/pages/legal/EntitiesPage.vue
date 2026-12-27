<script setup>
/*
 * Every company the reader may see: those that exist, and apart from them those that are planned.
 *
 * The two are never one total. A company that does not exist yet has nothing to comply with, and
 * counting it with the others would change what every figure about them means.
 */
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import DataTable from '../../components/DataTable.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import OnboardingList from '../../components/legal/entity/OnboardingList.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import SearchField from '../../components/legal/SearchField.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import { nameOf, SOURCE_TONES, whereOf } from '../../lib/entityWords.js';
import { formatNumber } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';
import { legal as api } from '../../api/endpoints.js';
import { partPath } from '../../lib/entityParts.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCompanyResource, useLegalView } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const router = useRouter();
const mayWrite = useAuthStore().can('legal.manage_entities');

const search = ref('');
/* The server searches both names and the registration number. What is on screen stays until it answers. */
const { view, viewed } = useLegalView(['place', 'form']);
const list = useCompanyResource((signal) => api.entities({ ...view.value, ...(search.value ? { search: search.value } : {}) }, signal), () => JSON.stringify(view.value));
watch(search, () => list.load());

const rows = (kind) => (list.data.value?.data ?? []).filter((row) => row.kind === kind).map((row) => ({
    ...row, name: nameOf(row, locale.value), where: whereOf(row, locale.value),
}));
const groups = computed(() => ['registered', 'planned'].map((kind) => ({
    kind, rows: rows(kind),
    columns: [
        { key: 'name', label: t('legal.entities.company'), primary: true },
        // A company that is not formed yet is registered nowhere and has no standing.
        ...(kind === 'planned' ? [{ key: 'where', label: t('legal.entities.plannedIn') }] : [
            { key: 'where', label: t('legal.entities.where') },
            { key: 'registration_number', label: t('legal.entities.number') },
            { key: 'source', label: t('legal.entities.books') },
            { key: 'status', label: t('legal.entities.standing') },
        ]),
    ],
})).filter(({ rows: held }) => held.length > 0));

const connections = computed(() => list.data.value?.meta?.scope?.connection_ids?.length ?? 0);
</script>

<template>
  <LegalPage :title="t('legal.entities.title')" :subtitle="t('legal.entities.subtitle')" :follows="['place', 'form']">
    <template v-if="mayWrite" #actions>
      <UiButton variant="primary" @click="router.push({ name: 'legal.onboarding' })">{{ t('legal.entities.add') }}</UiButton>
    </template>
    <template #choices>
      <SearchField id="company-search" v-model="search" class="companies__search" :label="t('legal.entities.search')" :placeholder="t('legal.entities.searchHint')" />
    </template>

    <OnboardingList v-if="mayWrite" />

    <ResourceState :resource="list" :rows="6">
      <PageSection
        v-for="group in groups"
        :key="group.kind"
        :title="tn(`legal.entities.group.${group.kind}`, group.rows.length)"
        :subtitle="group.kind === 'planned' ? t('legal.entities.plannedBody') : null"
        framed
      >
        <DataTable :columns="group.columns" :rows="group.rows" :row-to="(row) => partPath(row.id, 'standing')">
          <template #cell-name="{ value }"><bdi>{{ value }}</bdi></template>
          <template #cell-registration_number="{ value }"><bdi v-if="value">{{ value }}</bdi><span v-else class="companies__none">{{ t('legal.record.notRecorded') }}</span></template>
          <template #cell-source="{ value }"><StatusChip :tone="SOURCE_TONES[value] ?? 'neutral'" :label="t(`legal.entities.source.${value}`)" /></template>
          <template #cell-status="{ value }"><StatusChip :tone="value === 'active' ? 'neutral' : 'warning'" :label="t(`legal.governance.entityStatus.${value}`)" /></template>
        </DataTable>
      </PageSection>
      <p v-if="groups.length === 0" class="companies__empty">{{ search ? t('table.noResults') : t(viewed ? 'legal.view.nothing' : 'legal.entities.noneBody') }}</p>
      <p v-if="connections > 1" class="companies__note">{{ isolateFigures(t('legal.entities.manyConnections', { n: formatNumber(connections, { locale }) })) }}</p>
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.companies__search { flex: 1 1 280px; max-width: 480px; }
.companies__none { color: var(--text-muted); }
.companies__empty { margin: 0; padding: var(--space-3) var(--space-4); border: 1px dashed var(--border-control); border-radius: var(--radius-lg); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.companies__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
