<script setup>
/*
 * One company, from its dated record: who it is, who owns and runs it, what it does, its money, what
 * its bodies decided and what became of it.
 *
 * The company is in the address, and the other pages of the centre follow it.
 */
import { computed, watch } from 'vue';
import { useRoute } from 'vue-router';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import ActivitiesPart from '../../components/legal/entity/ActivitiesPart.vue';
import AskButton from '../../components/AskButton.vue';
import CompanyHere from '../../components/legal/entity/CompanyHere.vue';
import DecisionsPart from '../../components/legal/entity/DecisionsPart.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import LifecyclePart from '../../components/legal/entity/LifecyclePart.vue';
import ModuleTabs from '../../components/legal/ModuleTabs.vue';
import MoneyPart from '../../components/legal/entity/MoneyPart.vue';
import OwnershipPart from '../../components/legal/entity/OwnershipPart.vue';
import PeoplePart from '../../components/legal/entity/PeoplePart.vue';
import ResourceState from '../../components/ResourceState.vue';
import StandingPart from '../../components/legal/entity/StandingPart.vue';
import StatusChip from '../../components/StatusChip.vue';
import WhoPart from '../../components/legal/entity/WhoPart.vue';
import { ENTITY_PARTS, partNamed, partPath } from '../../lib/entityParts.js';
import { nameIn } from '../../lib/legalRisk.js';
import { nameOf, SOURCE_TONES, whereOf } from '../../lib/entityWords.js';
import { provideEntityRecord } from '../../composables/useEntityRecord.js';
import { useAuthStore } from '../../stores/auth.js';
import { useFilterStore } from '../../stores/filters.js';
import { useI18n } from '../../i18n/index.js';
import { useRecordId } from '../../composables/useLegalScope.js';

const PARTS = {
    standing: StandingPart, who: WhoPart, ownership: OwnershipPart, people: PeoplePart,
    activities: ActivitiesPart, money: MoneyPart, decisions: DecisionsPart, lifecycle: LifecyclePart,
};

/** The pages about this company that not everybody who reads it can open. */
const WAYS = [['legal.entity-file', 'legal.fromFile.title'], ['legal.entity-access', 'legal.access.link'], ['legal.engagements', 'legal.modules.advisors'], ['legal.data-rooms', 'legal.modules.dataRoom']];

const { t, locale } = useI18n();
const route = useRoute();
const auth = useAuthStore();
const filters = useFilterStore();
const named = useRecordId('entity');
const entityId = computed(() => Number(named.value));
const { company, dialog, held } = provideEntityRecord(entityId);

watch(entityId, (id) => filters.setEntity(id), { immediate: true });

const part = computed(() => partNamed(route.params.part));
const tabs = computed(() => ENTITY_PARTS.map(({ key }) => ({ to: partPath(entityId.value, key), label: t(`legal.parts.${key}`) })));

/** A part that shows what is on record waits for it, and says so where it could not be read. */
const isOnRecord = computed(() => ENTITY_PARTS.find(({ key }) => key === part.value).sections.length > 0);

const title = computed(() => (company.value ? nameOf(company.value, locale.value) : t('legal.entities.title')));
const says = computed(() => (company.value === null ? null : [
    t(`legal.entities.kind.${company.value.kind}`), whereOf(company.value, locale.value), nameIn(company.value.registration_number),
].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ')));
</script>

<template>
  <LegalPage :title="title" :whose="says ?? false">
    <div v-if="company" class="company__state">
      <StatusChip v-if="company.kind !== 'planned' && company.status !== 'active'" tone="warning" :label="t(`legal.governance.entityStatus.${company.status}`)" />
      <StatusChip :tone="SOURCE_TONES[company.source] ?? 'neutral'" :label="t(`legal.entities.source.${company.source}`)" />
      <AskButton kind="legal_entity" :id="company.id" :label="title" />
      <span class="company__links">
        <OpenableLink v-if="!auth.isFromOutside && company.kind !== 'planned'" :to="{ name: 'legal.entity-day', params: { entity: company.id } }">{{ t('legal.onADay.link') }}</OpenableLink>
        <OpenableLink v-for="[name, words] in WAYS" :key="name" :to="{ name, ...(name.startsWith('legal.entity-') ? { params: { entity: company.id } } : { query: { entity: company.id } }) }">{{ t(words) }}</OpenableLink>
      </span>
    </div>
    <CompanyHere>
      <ModuleTabs :tabs="tabs" :label="title" />
      <ResourceState v-if="isOnRecord" :resource="held" :rows="8"><component :is="PARTS[part]" :key="entityId" /></ResourceState>
      <component :is="PARTS[part]" v-else :key="entityId" />
    </CompanyHere>
    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.company__state { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.company__links { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin-inline-start: auto; font-size: var(--type-1); font-weight: var(--weight-word); }
.company__links a { min-block-size: 32px; align-content: center; color: var(--text-2); text-decoration: none; }
.company__links a:hover { color: var(--text); text-decoration: underline; }
</style>
