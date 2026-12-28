<script setup>
/*
 * Which duties the approved rules put on the companies in view: how many apply, how many nobody can
 * decide, by place, by company and by what each of them does. Each row opens the step below it.
 *
 * A place nobody has rules for and a company nobody has gone through have no counts. A nought there
 * would say that nothing is owed.
 */
import { computed } from 'vue';
import DataTable from '../../components/DataTable.vue';
import DiscoveryTabs from '../../components/legal/duty/DiscoveryTabs.vue';
import DutiesByActivity from '../../components/legal/duty/DutiesByActivity.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FigureStrip from '../../components/FigureStrip.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import { duties as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useCompanyResource, useLegalView } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { inLocale } from '../../lib/bilingual.js';
import { formatNumber } from '../../lib/format.js';
import { counted } from '../../lib/legalDuty.js';
import { goneThrough, isGoneThrough, OTHER_ANSWERS } from '../../lib/whatApplies.js';

const { t, tn, locale } = useI18n();
const { view, viewed } = useLegalView(['place', 'activity']);
const found = useCompanyResource((signal) => api.whatApplies(view.value, signal), () => JSON.stringify(view.value));

const answer = computed(() => found.data.value?.data ?? {});
const counts = computed(() => answer.value.counts ?? {});

const covers = computed(() => [
    tn('legal.applies.ofAll', counts.value.in_all),
    answer.value.companies_never_gone_through > 0 && tn('legal.applies.neverGone', answer.value.companies_never_gone_through),
    answer.value.places_without_rules > 0 && tn('legal.applies.placesWithoutRules', answer.value.places_without_rules),
].filter(Boolean).map(isolateFigures));

const strip = computed(() => [...OTHER_ANSWERS, 'by_a_person'].map((key) => ({
    key, label: t(`legal.applies.counts.${key}`), metric: counted(counts.value[key]), kind: 'count',
})));

const ANSWERS = ['yes', ...OTHER_ANSWERS];
const answers = computed(() => ANSWERS.map((key) => ({ key, label: t(`legal.applies.columns.${key}`), numeric: true })));
const count = (value) => formatNumber(value, { locale: locale.value });

const places = computed(() => (answer.value.places ?? []).map((row) => ({
    ...row, ...row.counts,
    id: row.place.id,
    hasRules: row.subjects_spoken_for > 0,
    isKnown: row.subjects_spoken_for > 0 || row.counts.in_all > 0,
})));
const placeColumns = computed(() => [
    { key: 'place', label: t('legal.applies.place'), primary: true, prose: true },
    ...answers.value,
    { key: 'subjects_spoken_for', label: t('legal.applies.rules') },
]);

const companies = computed(() => (answer.value.companies ?? []).map((row) => ({
    ...row, ...row.counts, id: row.company.id, isKnown: isGoneThrough(row.pass) || row.counts.in_all > 0,
})));
const companyColumns = computed(() => [
    { key: 'company', label: t('legal.applies.company'), primary: true, prose: true },
    ...answers.value,
    { key: 'pass', label: t('legal.applies.goneThrough') },
]);

const dutiesOf = (company, place = undefined) => ({ name: 'legal.discovery.duties', query: { entity: company.id, jurisdiction_id: place } });
const notes = computed(() => ['howCounted', 'howSeveral', 'howUnknown', 'howOften'].map((key) => t(`legal.applies.${key}`)));
</script>

<template>
  <LegalPage :title="t('legal.applies.title')" :subtitle="t('legal.applies.subtitle')" :follows="['place', 'activity']">
    <DiscoveryTabs />
    <ResourceState :resource="found" :rows="8">
      <StateBlock
        v-if="companies.length === 0"
        state="empty"
        :title="viewed ? null : t('legal.applies.noCompany')"
        :body="t(viewed ? 'legal.view.nothing' : 'legal.applies.noCompanyBody')"
        :retryable="false"
      />
      <div v-else class="page">
        <div class="head">
          <LeadFigure :label="t('legal.applies.counts.yes')" :metric="counted(counts.yes)" kind="count">
            <ul class="covers figures"><li v-for="line in covers" :key="line">{{ line }}</li></ul>
          </LeadFigure>
          <FigureStrip :figures="strip" />
        </div>

        <PageSection :title="t('legal.applies.byPlace')" framed>
          <DataTable :columns="placeColumns" :rows="places">
            <template #cell-place="{ row }">
              <router-link :to="{ name: 'legal.discovery', query: { jurisdiction_id: row.id } }" class="name">{{ inLocale(row.place, 'name', locale) }}</router-link>
              <span class="under">
                <template v-for="(company, at) in row.companies" :key="company.id"><template v-if="at > 0">{{ locale === 'ar' ? '، ' : ', ' }}</template><router-link :to="dutiesOf(company, row.id)" class="whose"><bdi>{{ inLocale(company, 'name', locale) }}</bdi></router-link></template>
              </span>
            </template>
            <template v-for="{ key } in answers" :key="key" #[`cell-${key}`]="{ row, value }">
              <span :class="{ quiet: !row.isKnown || value === 0 }">{{ row.isKnown ? count(value) : '—' }}</span>
            </template>
            <template #cell-subjects_spoken_for="{ row, value }">
              <span v-if="row.hasRules" class="figures">{{ isolateFigures(t('legal.applies.spokenFor', { count: count(value), all: count(answer.subjects) })) }}</span>
              <StatusChip v-else tone="warning" :label="t(row.is_switched_off ? 'legal.place.off.is' : 'legal.tower.hasNoRules')" />
            </template>
          </DataTable>
        </PageSection>

        <PageSection :title="t('legal.applies.byCompany')" framed>
          <DataTable :columns="companyColumns" :rows="companies">
            <template #cell-company="{ row }">
              <router-link :to="dutiesOf(row.company)" class="name"><bdi>{{ inLocale(row.company, 'name', locale) }}</bdi></router-link>
              <span v-if="row.places_without_rules > 0" class="under">{{ isolateFigures(tn('legal.applies.inPlacesWithoutRules', row.places_without_rules)) }}</span>
            </template>
            <template v-for="{ key } in answers" :key="key" #[`cell-${key}`]="{ row, value }">
              <span :class="{ quiet: !row.isKnown || value === 0 }">{{ row.isKnown ? count(value) : '—' }}</span>
            </template>
            <template #cell-pass="{ value }">
              <span class="figures" :class="{ quiet: isGoneThrough(value) }">{{ isolateFigures(goneThrough(value, { t, locale })) }}</span>
            </template>
          </DataTable>
        </PageSection>

        <DutiesByActivity :view="view" />

        <ExplainNotes :notes="notes" />
      </div>
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.page { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.head { display: grid; gap: var(--space-3); }
.covers { margin: 0; padding: 0; list-style: none; }
.name { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.name:hover, .whose:hover { text-decoration: underline; }
.under { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.whose { color: var(--text-muted); text-decoration: none; }
.quiet { color: var(--text-muted); }
</style>
