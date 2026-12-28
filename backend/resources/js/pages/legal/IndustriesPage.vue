<script setup>
/*
 * What a business does, where, and what each activity brings with it.
 *
 * It leads with the requirements its own activities bring, and says beside them how many activities
 * they were read from: an activity nobody has confirmed is one no rule has read, and a short list
 * that kept quiet about it would look like a complete one.
 */
import { computed } from 'vue';
import ActivityRows from '../../components/legal/industries/ActivityRows.vue';
import BoxedRegion from '../../components/legal/BoxedRegion.vue';
import DataTable from '../../components/DataTable.vue';
import DatedRecords from '../../components/legal/DatedRecords.vue';
import FigureStrip from '../../components/FigureStrip.vue';
import IndustryTabs from '../../components/legal/industries/IndustryTabs.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import RequirementRows from '../../components/legal/industries/RequirementRows.vue';
import ResourceState from '../../components/ResourceState.vue';
import SeeToFirst from '../../components/legal/products/SeeToFirst.vue';
import UiButton from '../../components/UiButton.vue';
import { industries as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityResource, useLegalEntity, useLegalView } from '../../composables/useLegalScope.js';
import { useIndustryActs } from '../../components/legal/industries/useIndustryActs.js';
import { useI18n } from '../../i18n/index.js';
import { useAuthStore } from '../../stores/auth.js';
import { isolateFigures } from '../../components/figureText.js';
import { counted } from '../../lib/legalRisk.js';
import { countryName } from '../../lib/countries.js';
import { formatNumber } from '../../lib/format.js';
import { inLocale } from '../../lib/bilingual.js';
import { GROUPS, activityNames, requirementCounts } from '../../lib/legalIndustries.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const mayWrite = computed(() => auth.can('legal.manage_entities'));

const { entityId } = useLegalEntity();
const { view, viewed } = useLegalView(['place', 'activity', 'day']);
const resource = useEntityResource((entity, signal) => api.scope(entity, view.value, signal), () => JSON.stringify(view.value));
const scope = computed(() => resource.data.value?.data ?? null);
const listed = computed(() => resource.data.value?.meta.activities ?? []);

const dialog = useDialog(() => resource.load());
const acts = useIndustryActs(dialog, entityId, listed);

const counts = computed(() => requirementCounts(scope.value?.requirements));
const standing = (which) => scope.value.activities.filter((one) => one.standing === which).length;

const figures = computed(() => [
    { key: 'regardless', label: t('legal.industries.regardless'), metric: counted(counts.value.regardless), kind: 'count' },
    { key: 'exempt', label: t('legal.industries.letOff'), metric: counted(counts.value.exempt), kind: 'count' },
    { key: 'open', label: t('legal.industries.open'), metric: counted(counts.value.unknown), kind: 'count', tone: 'warning' },
    { key: 'confirm', label: t('legal.industries.toConfirm'), metric: counted(standing('not_confirmed')), kind: 'count', tone: 'warning' },
    { key: 'unlicensed', label: t('legal.industries.unlicensed'), metric: counted(standing('no_licence_on_record')), kind: 'count', tone: 'warning' },
]);

const readFrom = computed(() => t('legal.industries.readFrom', {
    activities: tn('legal.industries.activitiesRead', scope.value.activities.length - standing('not_confirmed')),
    places: tn('legal.industries.placesRead', scope.value.jurisdictions.length),
}));

/* The first two are always there, because each says something when it is empty. */
const groups = computed(() => GROUPS
    .map((key) => ({ key, rows: scope.value.requirements.filter((row) => row.group === key) }))
    .filter(({ key, rows }) => rows.length > 0 || key !== 'asks_about_another_activity'));

const placeColumns = computed(() => [
    { key: 'name', label: t('legal.shared.place'), primary: true },
    { key: 'reached', label: t('legal.shared.why'), sentence: true },
    { key: 'rules', label: t('legal.industries.rulesForAll'), numeric: true },
    { key: 'covered', label: t('legal.industries.activitiesCovered'), numeric: true },
]);

const placeRows = computed(() => {
    const coded = scope.value.activities.filter((one) => one.code !== null);

    return scope.value.jurisdictions.map((place) => ({
        ...place,
        key: place.id,
        reached: place.reached_through.length > 0 ? place.reached_through : ['here'],
        covered: t('legal.industries.of', {
            n: formatNumber(coded.filter((one) => one.coverage.some((row) => row.jurisdiction_id === place.id && row.coverage === 'rules_approved')).length, { locale: locale.value }),
            total: formatNumber(coded.length, { locale: locale.value }),
        }),
    }));
});

const markets = computed(() => scope.value.markets.map((fact) => ({
    ...fact,
    says: `${countryName(fact.value.country, locale.value)}: ${t(`legal.industries.reached.${fact.kind}`)}`,
    // It stands in no list of places, so this row is where a reader is told.
    note: fact.jurisdiction_id === null ? t('legal.industries.nothingHeld') : fact.source_note,
})));

const dashboardOnly = computed(() => scope.value.dashboard.only_on_the_dashboard);
</script>

<template>
  <LegalPage :title="t('legal.industries.title')" :subtitle="t('legal.industries.subtitle')" entity :follows="['place', 'activity', 'day']">
    <IndustryTabs />

    <ResourceState :resource="resource" :rows="6">
      <LeadFigure :label="t('legal.industries.brought')" :metric="counted(counts.brought)" kind="count">
        <p class="scope">{{ isolateFigures(readFrom) }}</p>
        <p class="scope">{{ inLocale(resource.data.value.meta, 'note', locale) }}</p>
      </LeadFigure>

      <FigureStrip :figures="figures" />

      <PageSection :title="t('legal.industries.does')" :subtitle="t('legal.industries.doesNote')">
        <template #actions>
          <UiButton v-if="mayWrite && scope.activities.length > 0" size="sm" @click="acts.activity()">{{ t('legal.industries.record') }}</UiButton>
        </template>
        <ActivityRows v-if="scope.activities.length > 0" :scope="scope" :topics="resource.data.value.meta.topics" :may-write="mayWrite" @record="acts.activity" @confirm="acts.confirm" @end="acts.end" />
        <NothingYet v-else :text="t(viewed ? 'legal.view.nothing' : 'legal.industries.doesNothing')">
          <UiButton v-if="mayWrite" size="sm" @click="acts.activity()">{{ t('legal.industries.record') }}</UiButton>
        </NothingYet>
        <NothingYet
          v-if="dashboardOnly.length > 0"
          class="beneath"
          :text="tn('legal.industries.dashboardOnly', dashboardOnly.length, { activities: activityNames(dashboardOnly.map((one) => one.code), dashboardOnly, locale) })"
        />
      </PageSection>

      <PageSection :title="t('legal.industries.asked')" :subtitle="t('legal.industries.askedNote')">
        <div class="groups">
          <section v-for="group in groups" :key="group.key">
            <h3>{{ t(`legal.industries.group.${group.key}`) }}</h3>
            <RequirementRows v-if="group.rows.length > 0" :requirements="group.rows" :activities="listed" />
            <NothingYet v-else :text="t(viewed ? 'legal.view.nothing' : `legal.industries.groupEmpty.${group.key}`)" />
          </section>
        </div>
      </PageSection>

      <PageSection :title="t('legal.industries.places')" :subtitle="t('legal.industries.placesNote')">
        <template #actions>
          <UiButton v-if="mayWrite" size="sm" @click="acts.place()">{{ t('legal.industries.recordPlace') }}</UiButton>
        </template>
        <div class="framed">
          <DataTable :columns="placeColumns" :rows="placeRows" row-key="key">
            <template #cell-name="{ row }"><bdi>{{ inLocale(row, 'name', locale) }}</bdi></template>
            <template #cell-reached="{ value }">
              <div><span v-for="way in value" :key="way" class="way">{{ t(`legal.industries.reached.${way}`) }}</span></div>
            </template>
            <template #cell-rules="{ row }">{{ formatNumber(row.rules_for_everybody, { locale }) }}</template>
            <template #cell-covered="{ value }">{{ isolateFigures(value) }}</template>
          </DataTable>
        </div>
        <template v-if="markets.length > 0">
          <h3 class="records">{{ t('legal.industries.placeRecords') }}</h3>
          <BoxedRegion>
            <DatedRecords :records="markets" :may-write="mayWrite" @confirm="acts.confirm" @end="acts.end" />
          </BoxedRegion>
        </template>
      </PageSection>

    </ResourceState>

    <SeeToFirst :entity-id="entityId">
      <template #actions><router-link to="/legal/products" class="all">{{ t('legal.products.title') }}</router-link></template>
    </SeeToFirst>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.scope { margin: 0 0 var(--space-2); }
.beneath { margin-block-start: var(--space-3); }
.groups { display: grid; gap: var(--space-4); }
h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text); }
.way { display: block; }
.records { margin-block-start: var(--space-4); }
.all { color: var(--brand-ink); font-weight: 500; font-size: var(--type-1); text-decoration-line: underline; }
.all:hover { text-decoration: underline; }
@media (min-width: 641px) {
    .framed {
        overflow: hidden;
        background: var(--surface);
        border-radius: var(--radius-lg);
    }
}
</style>
