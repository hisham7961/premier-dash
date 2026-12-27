<script setup>
/*
 * Which activities have been researched in which country.
 *
 * It exists for the rows with nothing in them. A country nobody has read the rules of is listed like
 * the others and says so, because an absence nobody shows is the one somebody relies on.
 */
import { computed, watch } from 'vue';
import FindingRows from '../../components/legal/FindingRows.vue';
import IndustryTabs from '../../components/legal/industries/IndustryTabs.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OpeningRows from '../../components/legal/OpeningRows.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import { industries as api } from '../../api/endpoints.js';
import { useCompanyResource, useLegalView } from '../../composables/useLegalScope.js';
import { useFilterStore } from '../../stores/filters.js';
import { useListQuery } from '../../composables/useListQuery.js';
import { useI18n } from '../../i18n/index.js';
import { isolateFigures } from '../../components/figureText.js';
import { counted } from '../../lib/legalRisk.js';
import { formatNumber } from '../../lib/format.js';
import { inLocale } from '../../lib/bilingual.js';
import { COVERAGE_TONES } from '../../lib/legalIndustries.js';

const { t, tn, locale } = useI18n();

const { query, setPage, setPerPage } = useListQuery({
    defaults: { per_page: 50 },
    onChange: () => resource.load(),
});
// Every activity comes with every country, so which one is read is decided here and not asked for.
const selection = useFilterStore();
const { view } = useLegalView(['place', 'day']);
const resource = useCompanyResource((signal) => api.coverage({ ...view.value, page: query.page, per_page: query.per_page }, signal), () => JSON.stringify(view.value));
watch(view, () => { if (query.page > 1) setPage(1); });

const meta = computed(() => resource.data.value?.meta ?? null);
const places = computed(() => resource.data.value?.data ?? []);
const activities = computed(() => meta.value?.activities ?? []);
const chosen = computed(() => activities.value.find((one) => one.code === selection.activity) ?? null);
const nameOf = (one) => inLocale(one, 'label', locale.value);

const approved = (place) => Object.values(place.activities).filter((one) => one.coverage === 'rules_approved').length;
const covered = computed(() => places.value.filter((place) => (chosen.value
    ? place.activities[chosen.value.code].coverage === 'rules_approved'
    : approved(place) > 0)).length);

const said = (one) => (one.recorded === 0 ? null : t('legal.industries.coverage.counts', {
    recorded: formatNumber(one.recorded, { locale: locale.value }),
    sourced: formatNumber(one.sourced, { locale: locale.value }),
    approved: formatNumber(one.approved, { locale: locale.value }),
}));

/* One activity, country by country. */
const forOne = computed(() => (chosen.value === null ? [] : places.value.map((place) => {
    const one = place.activities[chosen.value.code];

    return { key: place.id, name: inLocale(place, 'name', locale.value), state: t(`legal.industries.reason.${one.reason}`), tone: COVERAGE_TONES[one.reason], says: said(one) };
})));

/* Every activity, a country at a time. */
const forAll = computed(() => places.value.map((place) => ({
    ...place,
    key: place.id,
    name: inLocale(place, 'name', locale.value),
    about: tn('legal.industries.coverage.forEverybody', place.rules_for_everybody),
    state: approved(place) > 0 ? tn('legal.industries.coverage.approvedFor', approved(place)) : t('legal.industries.coverage.noneApproved'),
    tone: approved(place) > 0 ? 'positive' : 'neutral',
})));
</script>

<template>
  <LegalPage :title="t('legal.industries.title')" :subtitle="t('legal.industries.subtitle')" :follows="['place', 'activity', 'day']">
    <IndustryTabs />

    <ResourceState :resource="resource" :rows="6">
      <LeadFigure
        :label="chosen ? t('legal.industries.coverage.leadFor', { activity: nameOf(chosen) }) : t('legal.industries.coverage.lead')"
        :metric="meta.last_page === 1 ? counted(covered) : null"
        kind="count"
      >
        <p class="scope">{{ isolateFigures(tn('legal.industries.coverage.ofTotal', meta.total)) }}</p>
        <p class="scope">{{ inLocale(meta, 'note', locale) }}</p>
      </LeadFigure>

      <PageSection :title="t('legal.industries.coverage.title')" :subtitle="t('legal.industries.coverage.note')">
        <NothingYet v-if="places.length === 0" :text="t('legal.industries.coverage.none')" />
        <FindingRows v-else-if="chosen" :rows="forOne" />
        <OpeningRows v-else :rows="forAll">
          <template #default="{ row }">
            <ul class="lines">
              <li v-for="one in activities" :key="one.code">
                <span>{{ nameOf(one) }}</span>
                <span v-if="said(row.activities[one.code])" class="lines__counts">{{ isolateFigures(said(row.activities[one.code])) }}</span>
                <StatusChip :tone="COVERAGE_TONES[row.activities[one.code].reason]" :label="t(`legal.industries.reason.${row.activities[one.code].reason}`)" />
              </li>
            </ul>
          </template>
        </OpeningRows>
        <TablePager v-if="meta.last_page > 1" :meta="meta" @page="setPage" @per-page="setPerPage" />
      </PageSection>
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.scope { margin: 0 0 var(--space-2); }
.lines { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); }
.lines li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); padding-block: var(--space-2); }
.lines li + li { border-block-start: 1px solid var(--border); }
.lines li > :first-child { flex: 1 1 12rem; }
.lines li > :last-child { margin-inline-start: auto; }
.lines__counts { font-size: var(--type-1); color: var(--text-muted); }
</style>
