<script setup>
/*
 * Every company the reader may see: those that exist, and apart from them those that are planned.
 *
 * The two are never one total. A company that does not exist yet has nothing to comply with, and
 * counting it with the others would change what every figure about them means.
 */
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import Bars from '../../components/charts/Bars.vue';
import CompanyPlates from '../../components/legal/entity/CompanyPlates.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import OnboardingList from '../../components/legal/entity/OnboardingList.vue';
import NoteLine from '../../components/ui/NoteLine.vue';
import PageComing from '../../components/layout/PageComing.vue';
import ResourceState from '../../components/ResourceState.vue';
import PlannedCompanies from '../../components/legal/entity/PlannedCompanies.vue';
import SearchField from '../../components/legal/SearchField.vue';
import StateBlock from '../../components/StateBlock.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import { counted } from '../../lib/legalRisk.js';
import { formatNumber } from '../../lib/format.js';
import { nameOf } from '../../lib/entityWords.js';
import { partPath } from '../../lib/entityParts.js';
import { isolateFigures } from '../../components/figureText.js';
import { entityRecord, legal as api } from '../../api/endpoints.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCompanyResource, useLegalView } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { useResource } from '../../composables/useResource.js';

const { t, locale } = useI18n();
const router = useRouter();
const mayWrite = useAuthStore().can('legal.manage_entities');

const search = ref('');
/* The server searches both names and the registration number. What is on screen stays until it answers. */
const { view, viewed } = useLegalView(['place', 'form']);
const list = useCompanyResource((signal) => api.entities({ ...view.value, ...(search.value ? { search: search.value } : {}) }, signal), () => JSON.stringify(view.value));
watch(search, () => list.load());

const all = computed(() => list.data.value?.data ?? []);
const standing = computed(() => all.value.filter(({ kind }) => kind === 'registered'));
const planned = computed(() => all.value.filter(({ kind }) => kind === 'planned'));
/** Those whose figures come from Odoo. The others are read from their own books. */
const onOdoo = computed(() => standing.value.filter(({ source }) => ['odoo_linked', 'multi_source'].includes(source)).length);
const isNarrowed = computed(() => search.value !== '' || viewed.value);

/** What somebody began to enter waits for them on the signal; without it there is none. */
const begun = useResource((signal) => entityRecord.onboardings(signal));
if (mayWrite) begun.load();
const waits = computed(() => mayWrite && (begun.blocked.value || (begun.data.value?.data.unfinished ?? []).length > 0));

const facts = computed(() => [
    { key: 'odoo', label: t('legal.folder.onOdoo'), metric: counted(onOdoo.value), kind: 'count' },
]);

/**
 * How much is on record of each company that exists, on one scale: the one nobody has written anything about stands out by having no
 * bar. One company alone has nothing to be measured against.
 */
const recorded = computed(() => [...standing.value].sort((a, b) => b.fact_count - a.fact_count)
    .map((row) => ({ key: row.id, name: nameOf(row, locale.value), value: row.fact_count, to: partPath(row.id, 'standing') })));
const isDrawn = computed(() => standing.value.length > 1 && standing.value.some(({ fact_count: held }) => held > 0));

/** What is planned has its own piece beside those that stand, and is named among the plates only where none stands. */
const listed = computed(() => (standing.value.length > 0 ? standing.value : all.value));

const connections = computed(() => list.data.value?.meta?.scope?.connection_ids?.length ?? 0);
</script>

<template>
  <LegalPage :title="t('legal.entities.title')" :subtitle="t('legal.entities.subtitle')" :follows="['place', 'form']">
    <template #choices>
      <SearchField id="company-search" v-model="search" class="companies__search" :label="t('legal.entities.search')" :placeholder="t('legal.entities.searchHint')" />
      <UiButton v-if="mayWrite" :variant="waits ? 'secondary' : 'primary'" @click="router.push({ name: 'legal.onboarding' })">{{ t('legal.entities.add') }}</UiButton>
    </template>

    <ResourceState :resource="list" :rows="6">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" @retry="again" /></template>
      <LeadArea v-if="standing.length > 0" :form="waits ? 'step' : null" :rows="waits ? [84, 150] : undefined" :label="t('legal.entities.title')" :metric="counted(standing.length)" kind="count" :facts="facts">
        <template v-if="isDrawn" #default><p class="companies__what" aria-hidden="true">{{ t('legal.entities.onRecord') }}</p><Bars bare kind="number" hue="sky" :label="t('legal.entities.onRecord')" :items="recorded" :height="Math.max(120, recorded.length * 36)" /></template>
        <template v-if="waits || planned.length > 0" #beside="{ grips }">
          <PlannedCompanies v-if="!waits" :companies="planned" :about="!isNarrowed" :grips="grips" />
          <Tile v-else rank="signal" :title="t('legal.onboarding.unfinished')" :grips="grips">
            <StateBlock v-if="begun.blocked.value" :state="begun.state.value" @retry="begun.load" />
            <OnboardingList v-else :answer="begun.data.value" />
          </Tile>
        </template>
        <template v-if="waits && planned.length > 0" #others><PlannedCompanies :companies="planned" :about="!isNarrowed" /></template>
      </LeadArea>
      <CompanyPlates v-if="listed.length > 0" :companies="listed" />
      <StateBlock v-else state="empty" :title="isNarrowed ? t('table.noResults') : t('legal.entities.noneBody')" :body="viewed && !search ? t('legal.view.nothing') : null" :retryable="false" />
      <NoteLine v-if="connections > 1" marked :notes="[isolateFigures(t('legal.entities.manyConnections', { n: formatNumber(connections, { locale }) }))]" />
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.companies__search { flex: 1 1 280px; max-width: 480px; }
.companies__what { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
